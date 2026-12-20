<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Migration\Traits\ImportTranslationsTrait;
use Shopware\Core\Migration\Traits\Translations;

/**
 * Benutzer-Entscheidung 20.12. (M1/U2 „Alle fünf“): Proba liefert alle Kundenmails mit Flow mit. Fehlermeldung (B2) und
 * Druckfreigabe (B6) stehen in eigenen Migrationen; hier kommen Rückfrage, Datenerinnerung, Erinnerung an den Korrekturabzug
 * und „Link abgelaufen“. Je Mail Mailtyp, Vorlage (de-DE „Sie“, en-GB) und aktiver Flow (Empfänger: Kunde der Bestellung).
 * Einfaches HTML ohne eigenen Rahmen (Kopf und Fuß kommen aus dem Verkaufskanal). Vorhandenes bleibt unverändert, die
 * Migration legt nur an, was fehlt.
 */
class Migration1795550300ProbaCustomerMails extends MigrationStep
{
    use ImportTranslationsTrait;

    private const GREETING_DE = "{% if order.orderCustomer.salutation and order.orderCustomer.salutation.salutationKey != 'not_specified' and not order.orderCustomer.company %}{{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.lastName }}{% else %}Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}{% endif %}";
    private const GREETING_EN = 'Hello {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}';
    private const ITEM_DE = 'Position: {{ artwork.lineItemLabel }}';
    private const ITEM_EN = 'Item: {{ artwork.lineItemLabel }}';

    /**
     * Mails: Mailtyp => [Ereignis, Flow-Name, Betreff de/en, Absätze de/en, Knopf (Link-Feld, Text de/en) oder null].
     * Die Absätze enthalten Twig; `{message}` steht für den Nachrichtentext (nur wenn vorhanden).
     *
     * @return array<string, array<string, mixed>>
     */
    private static function mails(): array
    {
        return [
            'ld_proba_question' => [
                'event' => 'proba.artwork.question', 'flow' => 'Proba: Mail „Rückfrage“', 'name' => ['Proba: Rückfrage', 'Proba: question'],
                'subject' => ['Rückfrage zu Ihren Druckdaten – Bestellung {{ order.orderNumber }}', 'Question about your print data – order {{ order.orderNumber }}'],
                'body' => [
                    ['zu Ihren Druckdaten für die Bestellung <strong>{{ order.orderNumber }}</strong> haben wir eine Rückfrage. Bitte antworten Sie einfach auf diese E-Mail.',
                        'we have a question about your print data for order <strong>{{ order.orderNumber }}</strong>. Please simply reply to this email.'],
                ],
                'message' => ['Unsere Frage:', 'Our question:'], 'button' => null,
                'sample' => ['message' => 'Soll der Text farbig oder schwarz gedruckt werden?'],
            ],
            'ld_proba_reminder' => [
                'event' => 'proba.artwork.reminded', 'flow' => 'Proba: Mail „Erinnerung Druckdaten“', 'name' => ['Proba: Erinnerung Druckdaten', 'Proba: print data reminder'],
                'subject' => ['Erinnerung: Wir warten auf Ihre Druckdaten – Bestellung {{ order.orderNumber }}', 'Reminder: we are waiting for your print data – order {{ order.orderNumber }}'],
                'body' => [
                    ['für Ihre Bestellung <strong>{{ order.orderNumber }}</strong> fehlen uns noch Druckdaten (Erinnerung {{ artwork.reminderNumber }} von {{ artwork.maxReminders }}). Sobald die Datei da ist, geht Ihr Auftrag weiter.',
                        'we are still missing print data for your order <strong>{{ order.orderNumber }}</strong> (reminder {{ artwork.reminderNumber }} of {{ artwork.maxReminders }}). Your order continues as soon as the file arrives.'],
                ],
                'message' => null, 'button' => ['artwork.uploadUrl', 'Druckdaten hochladen', 'Upload print data'],
                'expires' => 'artwork.linkExpiresAt',
                'sample' => ['reminderNumber' => 1, 'maxReminders' => 3, 'uploadUrl' => 'https://shop.example/ld-proba/upload/abc', 'linkExpiresAt' => '2026-12-31T12:00:00+00:00'],
            ],
            'ld_proba_approval_reminder' => [
                'event' => 'proba.artwork.approval_reminded', 'flow' => 'Proba: Mail „Erinnerung Korrekturabzug“', 'name' => ['Proba: Erinnerung Korrekturabzug', 'Proba: proof reminder'],
                'subject' => ['Erinnerung: Bitte geben Sie Ihren Korrekturabzug frei – Bestellung {{ order.orderNumber }}', 'Reminder: please approve your print proof – order {{ order.orderNumber }}'],
                'body' => [
                    ['Ihr Korrekturabzug zur Bestellung <strong>{{ order.orderNumber }}</strong> wartet noch auf Ihre Freigabe (Erinnerung {{ artwork.reminderNumber }} von {{ artwork.maxReminders }}). Wir drucken erst nach Ihrer Freigabe.',
                        'your print proof for order <strong>{{ order.orderNumber }}</strong> is still waiting for your approval (reminder {{ artwork.reminderNumber }} of {{ artwork.maxReminders }}). We only print after your approval.'],
                ],
                'message' => null, 'button' => ['artwork.approvalUrl', 'Korrekturabzug ansehen und freigeben', 'View the proof and approve'],
                'expires' => 'artwork.approvalExpiresAt',
                'sample' => ['reminderNumber' => 1, 'maxReminders' => 3, 'approvalUrl' => 'https://shop.example/ld-proba/freigabe/abc', 'approvalExpiresAt' => '2026-12-31T12:00:00+00:00'],
            ],
            'ld_proba_approval_expired' => [
                'event' => 'proba.artwork.approval_expired', 'flow' => 'Proba: Mail „Freigabe-Link abgelaufen“', 'name' => ['Proba: Freigabe-Link abgelaufen', 'Proba: approval link expired'],
                'subject' => ['Ihr Freigabe-Link ist abgelaufen – Bestellung {{ order.orderNumber }}', 'Your approval link has expired – order {{ order.orderNumber }}'],
                'body' => [
                    ['der Link zur Freigabe Ihres Korrekturabzugs für die Bestellung <strong>{{ order.orderNumber }}</strong> ist abgelaufen. Wir schicken Ihnen gern einen neuen Link: Antworten Sie einfach auf diese E-Mail oder rufen Sie uns an. Gedruckt wird erst nach Ihrer Freigabe.',
                        'the link to approve your print proof for order <strong>{{ order.orderNumber }}</strong> has expired. We are happy to send you a new one: simply reply to this email or call us. We only print after your approval.'],
                ],
                'message' => null, 'button' => null,
                'sample' => ['approvalExpiresAt' => '2026-12-31T12:00:00+00:00'],
            ],
        ];
    }

    public function getCreationTimestamp(): int
    {
        return 1795550300;
    }

    public static function flowId(string $type): string
    {
        return Uuid::fromStringToHex('ld_proba.flow.' . $type);
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        foreach (self::mails() as $type => $mail) {
            [$typeId, $templateId] = $this->mailTemplate($connection, $type, $mail, $now);
            if ($connection->fetchOne('SELECT 1 FROM `flow` WHERE `event_name` = :event LIMIT 1', ['event' => $mail['event']])) {
                continue;
            }
            $flowId = Uuid::fromHexToBytes(self::flowId($type));
            $connection->insert('flow', [
                'id' => $flowId, 'name' => $mail['flow'], 'description' => 'Mitgeliefert von Proba (Benutzer-Entscheidung 20.12.). Schickt dem Kunden die Mail „' . $mail['name'][0] . '“.',
                'event_name' => $mail['event'], 'priority' => 1, 'invalid' => 0, 'active' => 1, 'created_at' => $now,
            ]);
            $connection->insert('flow_sequence', [
                'id' => Uuid::fromHexToBytes(Uuid::fromStringToHex('ld_proba.flow.' . $type . '.mail')), 'flow_id' => $flowId,
                'action_name' => 'action.mail.send',
                'config' => json_encode(['recipient' => ['type' => 'default', 'data' => []], 'mailTemplateId' => Uuid::fromBytesToHex($templateId),
                    'mailTemplateTypeId' => Uuid::fromBytesToHex($typeId), 'documentTypeIds' => []], \JSON_THROW_ON_ERROR),
                'position' => 1, 'display_group' => 1, 'true_case' => 0, 'created_at' => $now,
            ]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * @param array<string, mixed> $mail
     *
     * @return array{0: string, 1: string}
     */
    private function mailTemplate(Connection $connection, string $type, array $mail, string $now): array
    {
        $typeId = $connection->fetchOne('SELECT id FROM mail_template_type WHERE technical_name = :name', ['name' => $type]);
        if (!\is_string($typeId)) {
            $typeId = Uuid::randomBytes();
            $connection->insert('mail_template_type', [
                'id' => $typeId, 'technical_name' => $type,
                'available_entities' => json_encode(['order' => 'order', 'salesChannel' => 'sales_channel'], \JSON_THROW_ON_ERROR),
                'template_data' => json_encode([
                    'order' => ['orderNumber' => '10061', 'orderCustomer' => ['firstName' => 'Max', 'lastName' => 'Mustermann']],
                    'salesChannel' => ['translated' => ['name' => 'Lohndruckerei']],
                    'artwork' => ['lineItemLabel' => 'Flyer A5', 'message' => 'Bitte kurz antworten.'] + $mail['sample'],
                ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
            ]);
            $this->importTranslation('mail_template_type_translation', new Translations(
                ['mail_template_type_id' => $typeId, 'name' => $mail['name'][0]],
                ['mail_template_type_id' => $typeId, 'name' => $mail['name'][1]],
            ), $connection);
        }
        $templateId = $connection->fetchOne('SELECT id FROM mail_template WHERE mail_template_type_id = :type ORDER BY system_default DESC, created_at LIMIT 1', ['type' => $typeId]);
        if (!\is_string($templateId)) {
            $templateId = Uuid::randomBytes();
            $connection->insert('mail_template', ['id' => $templateId, 'mail_template_type_id' => $typeId, 'system_default' => 1, 'created_at' => $now]);
            $de = $this->render($mail, 0);
            $en = $this->render($mail, 1);
            $this->importTranslation('mail_template_translation', new Translations(
                ['mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => $mail['subject'][0],
                    'description' => 'Proba: ' . $mail['name'][0], 'content_html' => $de[0], 'content_plain' => $de[1]],
                ['mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => $mail['subject'][1],
                    'description' => 'Proba: ' . $mail['name'][1], 'content_html' => $en[0], 'content_plain' => $en[1]],
            ), $connection);
        }

        return [$typeId, $templateId];
    }

    /**
     * @param array<string, mixed> $mail
     *
     * @return array{0: string, 1: string} HTML und Text; $l = 0 (de-DE „Sie“) oder 1 (en-GB)
     */
    private function render(array $mail, int $l): array
    {
        $de = $l === 0;
        $greeting = $de ? self::GREETING_DE : self::GREETING_EN;
        $item = $de ? self::ITEM_DE : self::ITEM_EN;
        $locale = $de ? 'de-DE' : 'en-GB';
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.55;color:#21262c">' . "\n<p>" . $greeting . ",</p>\n";
        $text = $greeting . ",\n\n";
        foreach ($mail['body'] as $paragraph) {
            $html .= '<p>' . $paragraph[$l] . "</p>\n";
            $text .= strip_tags($paragraph[$l]) . "\n\n";
        }
        $html .= '<p>' . $item . "</p>\n";
        $text .= $item . "\n";
        if (\is_array($mail['message'])) {
            $html .= '{% if artwork.message %}<p><em>' . $mail['message'][$l] . '</em></p><p style="white-space:pre-line">{{ artwork.message }}</p>{% endif %}' . "\n";
            $text .= '{% if artwork.message %}' . "\n" . $mail['message'][$l] . "\n{{ artwork.message }}\n{% endif %}\n";
        }
        if (\is_array($mail['button'])) {
            [$field, $labelDe, $labelEn] = $mail['button'];
            $label = $de ? $labelDe : $labelEn;
            $html .= '<p><a href="{{ ' . $field . ' }}" style="display:inline-block;background:#ff8500;color:#ffffff;padding:10px 18px;text-decoration:none;border-radius:4px;font-weight:bold">' . $label . "</a></p>\n";
            $text .= "\n" . $label . ': {{ ' . $field . " }}\n";
            if (isset($mail['expires'])) {
                $valid = $de ? 'Der Link ist gültig bis' : 'The link is valid until';
                $html .= '<p>' . $valid . ' {{ ' . $mail['expires'] . "|format_date('long', locale='" . $locale . "') }}.</p>\n";
                $text .= $valid . ' {{ ' . $mail['expires'] . "|format_date('long', locale='" . $locale . "') }}.\n";
            }
        }
        $closing = $de ? ['Bei Fragen antworten Sie einfach auf diese E-Mail.', 'Mit freundlichen Grüßen', 'Ihr Team von'] : ['If you have questions, simply reply to this email.', 'Kind regards', 'Your team at'];
        $html .= '<p>' . $closing[0] . '</p>' . "\n" . '<p>' . $closing[1] . '<br>' . $closing[2] . " {{ salesChannel.translated.name }}</p>\n</div>";
        $text .= "\n" . $closing[0] . "\n\n" . $closing[1] . "\n" . $closing[2] . ' {{ salesChannel.translated.name }}';

        return [$html, $text];
    }
}
