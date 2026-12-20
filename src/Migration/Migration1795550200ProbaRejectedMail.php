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
 * Testtag 20.12., Befund B2: Bei „Fehlermeldung senden“ kam keine Mail beim Kunden an, weil auf `proba.artwork.rejected`
 * kein Flow lag. Das Plugin liefert jetzt Mailtyp `ld_proba_rejected`, Vorlage (de-DE „Sie“, en-GB) und einen aktiven Flow
 * (Empfänger: Kunde der Bestellung) mit. Die Vorlage ist einfaches HTML ohne eigenen Rahmen (wie B6).
 *
 * Vorhandenes (Typ, Vorlage, Flow auf dem Ereignis) bleibt unverändert; die Migration legt nur an, was fehlt.
 */
class Migration1795550200ProbaRejectedMail extends MigrationStep
{
    use ImportTranslationsTrait;

    public const TYPE = 'ld_proba_rejected';
    public const EVENT = 'proba.artwork.rejected';
    public const FLOW_NAME = 'Proba: Mail „Fehlermeldung“ (neue Druckdaten nötig)';

    private const SUBJECT_DE = 'Wir brauchen neue Druckdaten – Bestellung {{ order.orderNumber }}';
    private const SUBJECT_EN = 'We need new print data – order {{ order.orderNumber }}';

    private const HTML_DE = <<<'TWIG'
<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.55;color:#21262c">
<p>{% if order.orderCustomer.salutation and order.orderCustomer.salutation.salutationKey != 'not_specified' and not order.orderCustomer.company %}{{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.lastName }}{% else %}Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}{% endif %},</p>
<p>wir haben Ihre Druckdaten zur Bestellung <strong>{{ order.orderNumber }}</strong> geprüft und brauchen eine neue Datei, bevor wir drucken können.</p>
<p>Position: {{ artwork.lineItemLabel }}{% if artwork.fileName %} ({{ artwork.fileName }}, Version {{ artwork.versionNumber }}){% endif %}</p>
{% if artwork.message %}<p><em>Das ist uns aufgefallen:</em></p><p style="white-space:pre-line">{{ artwork.message }}</p>{% endif %}
<p><a href="{{ artwork.uploadUrl }}" style="display:inline-block;background:#ff8500;color:#ffffff;padding:10px 18px;text-decoration:none;border-radius:4px;font-weight:bold">Neue Daten hochladen</a></p>
{% if artwork.linkExpiresAt %}<p>Der Link ist gültig bis {{ artwork.linkExpiresAt|format_date('long', locale='de-DE') }}.</p>{% endif %}
<p>Bei Fragen antworten Sie einfach auf diese E-Mail.</p>
<p>Mit freundlichen Grüßen<br>Ihr Team von {{ salesChannel.translated.name }}</p>
</div>
TWIG;

    private const PLAIN_DE = <<<'TWIG'
{% if order.orderCustomer.salutation and order.orderCustomer.salutation.salutationKey != 'not_specified' and not order.orderCustomer.company %}{{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.lastName }}{% else %}Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}{% endif %},

wir haben Ihre Druckdaten zur Bestellung {{ order.orderNumber }} geprüft und brauchen eine neue Datei, bevor wir drucken können.

Position: {{ artwork.lineItemLabel }}{% if artwork.fileName %} ({{ artwork.fileName }}, Version {{ artwork.versionNumber }}){% endif %}
{% if artwork.message %}
Das ist uns aufgefallen:
{{ artwork.message }}
{% endif %}
Neue Daten hochladen: {{ artwork.uploadUrl }}
{% if artwork.linkExpiresAt %}Der Link ist gültig bis {{ artwork.linkExpiresAt|format_date('long', locale='de-DE') }}.
{% endif %}
Bei Fragen antworten Sie einfach auf diese E-Mail.

Mit freundlichen Grüßen
Ihr Team von {{ salesChannel.translated.name }}
TWIG;

    private const HTML_EN = <<<'TWIG'
<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.55;color:#21262c">
<p>Hello {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},</p>
<p>we have checked your print data for order <strong>{{ order.orderNumber }}</strong> and need a new file before we can print.</p>
<p>Item: {{ artwork.lineItemLabel }}{% if artwork.fileName %} ({{ artwork.fileName }}, version {{ artwork.versionNumber }}){% endif %}</p>
{% if artwork.message %}<p><em>What we found:</em></p><p style="white-space:pre-line">{{ artwork.message }}</p>{% endif %}
<p><a href="{{ artwork.uploadUrl }}" style="display:inline-block;background:#ff8500;color:#ffffff;padding:10px 18px;text-decoration:none;border-radius:4px;font-weight:bold">Upload new data</a></p>
{% if artwork.linkExpiresAt %}<p>The link is valid until {{ artwork.linkExpiresAt|format_date('long', locale='en-GB') }}.</p>{% endif %}
<p>If you have questions, simply reply to this email.</p>
<p>Kind regards<br>Your team at {{ salesChannel.translated.name }}</p>
</div>
TWIG;

    private const PLAIN_EN = <<<'TWIG'
Hello {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},

we have checked your print data for order {{ order.orderNumber }} and need a new file before we can print.

Item: {{ artwork.lineItemLabel }}{% if artwork.fileName %} ({{ artwork.fileName }}, version {{ artwork.versionNumber }}){% endif %}
{% if artwork.message %}
What we found:
{{ artwork.message }}
{% endif %}
Upload new data: {{ artwork.uploadUrl }}
{% if artwork.linkExpiresAt %}The link is valid until {{ artwork.linkExpiresAt|format_date('long', locale='en-GB') }}.
{% endif %}
If you have questions, simply reply to this email.

Kind regards
Your team at {{ salesChannel.translated.name }}
TWIG;

    public function getCreationTimestamp(): int
    {
        return 1795550200;
    }

    /** Feste ID des mitgelieferten Flows (zum Wiederfinden). */
    public static function flowId(): string
    {
        return Uuid::fromStringToHex('ld_proba.flow.rejected');
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        [$typeId, $templateId] = $this->mailTemplate($connection, $now);

        // Gibt es schon einen Flow auf dem Ereignis (z. B. vom Testtag), bleibt er unverändert
        if ($connection->fetchOne('SELECT 1 FROM `flow` WHERE `event_name` = :event LIMIT 1', ['event' => self::EVENT])) {
            return;
        }
        $flowId = Uuid::fromHexToBytes(self::flowId());
        $connection->insert('flow', [
            'id' => $flowId,
            'name' => self::FLOW_NAME,
            'description' => 'Mitgeliefert von Proba. Schickt dem Kunden die Mail „Fehlermeldung“ mit dem Link zum Hochladen neuer Daten.',
            'event_name' => self::EVENT,
            'priority' => 1,
            'invalid' => 0,
            'active' => 1,
            'created_at' => $now,
        ]);
        $connection->insert('flow_sequence', [
            'id' => Uuid::fromHexToBytes(Uuid::fromStringToHex('ld_proba.flow.rejected.mail')),
            'flow_id' => $flowId,
            'action_name' => 'action.mail.send',
            'config' => json_encode([
                'recipient' => ['type' => 'default', 'data' => []],
                'mailTemplateId' => Uuid::fromBytesToHex($templateId),
                'mailTemplateTypeId' => Uuid::fromBytesToHex($typeId),
                'documentTypeIds' => [],
            ], \JSON_THROW_ON_ERROR),
            'position' => 1,
            'display_group' => 1,
            'true_case' => 0,
            'created_at' => $now,
        ]);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * @return array{0: string, 1: string} Bytes von Typ und Vorlage (vorhandene werden wiederverwendet)
     */
    private function mailTemplate(Connection $connection, string $now): array
    {
        $typeId = $connection->fetchOne('SELECT id FROM mail_template_type WHERE technical_name = :name', ['name' => self::TYPE]);
        if (!\is_string($typeId)) {
            $typeId = Uuid::randomBytes();
            $connection->insert('mail_template_type', [
                'id' => $typeId,
                'technical_name' => self::TYPE,
                'available_entities' => json_encode(['order' => 'order', 'salesChannel' => 'sales_channel'], \JSON_THROW_ON_ERROR),
                'template_data' => json_encode([
                    'order' => ['orderNumber' => '10061', 'orderCustomer' => ['firstName' => 'Max', 'lastName' => 'Mustermann']],
                    'salesChannel' => ['translated' => ['name' => 'Lohndruckerei']],
                    'artwork' => [
                        'lineItemLabel' => 'Flyer A5', 'fileName' => 'flyer.pdf', 'versionNumber' => 2, 'message' => 'Die Schrift ist nicht eingebettet.',
                        'uploadUrl' => 'https://shop.example/ld-proba/upload/abc', 'linkExpiresAt' => '2026-12-31T12:00:00+00:00',
                    ],
                ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
            ]);
            $this->importTranslation('mail_template_type_translation', new Translations(
                ['mail_template_type_id' => $typeId, 'name' => 'Proba: Fehlermeldung (neue Druckdaten)'],
                ['mail_template_type_id' => $typeId, 'name' => 'Proba: error report (new print data)'],
            ), $connection);
        }

        $templateId = $connection->fetchOne('SELECT id FROM mail_template WHERE mail_template_type_id = :type ORDER BY system_default DESC, created_at LIMIT 1', ['type' => $typeId]);
        if (!\is_string($templateId)) {
            $templateId = Uuid::randomBytes();
            $connection->insert('mail_template', [
                'id' => $templateId,
                'mail_template_type_id' => $typeId,
                'system_default' => 1,
                'created_at' => $now,
            ]);
            $this->importTranslation('mail_template_translation', new Translations(
                [
                    'mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => self::SUBJECT_DE,
                    'description' => 'Proba: Fehlermeldung an den Kunden mit Upload-Link', 'content_html' => self::HTML_DE, 'content_plain' => self::PLAIN_DE,
                ],
                [
                    'mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => self::SUBJECT_EN,
                    'description' => 'Proba: error report to the customer with upload link', 'content_html' => self::HTML_EN, 'content_plain' => self::PLAIN_EN,
                ],
            ), $connection);
        }

        return [$typeId, $templateId];
    }
}
