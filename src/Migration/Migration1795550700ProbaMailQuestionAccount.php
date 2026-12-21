<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Volltest 2, V-5 (Entscheidung des Benutzers: Antwortfeld bauen): Die Rückfrage-Mail verweist auf das Kundenkonto (Bestellung →
 * Druckdaten → „Antwort senden“) und nennt daten@lohndruckerei.eu als Ausweg, auch für Gäste. Ersetzt nur diesen Satz.
 */
class Migration1795550700ProbaMailQuestionAccount extends MigrationStep
{
    /** @var array<string, string> */
    private const REPLACE = [
        'Bitte antworten Sie per E-Mail an daten@lohndruckerei.eu.' => 'Bitte antworten Sie bequem in Ihrem Kundenkonto (Bestellung öffnen, Druckdaten, „Antwort senden“) oder per E-Mail an daten@lohndruckerei.eu.',
        'Please reply by email to daten@lohndruckerei.eu.' => 'Please reply in your customer account (open the order, print files, “Send reply”) or by email to daten@lohndruckerei.eu.',
    ];

    public function getCreationTimestamp(): int
    {
        return 1795550700;
    }

    public function update(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT t.`mail_template_id`, t.`language_id`, t.`content_html`, t.`content_plain`
             FROM `mail_template_translation` t
             INNER JOIN `mail_template` m ON m.`id` = t.`mail_template_id`
             INNER JOIN `mail_template_type` y ON y.`id` = m.`mail_template_type_id`
             WHERE y.`technical_name` LIKE \'ld\_proba\_%\''
        );
        foreach ($rows as $row) {
            $html = (string) $row['content_html'];
            $plain = (string) $row['content_plain'];
            $newHtml = strtr($html, self::REPLACE);
            $newPlain = strtr($plain, self::REPLACE);
            if ($newHtml === $html && $newPlain === $plain) {
                continue;
            }
            $connection->update('mail_template_translation', ['content_html' => $newHtml, 'content_plain' => $newPlain], [
                'mail_template_id' => $row['mail_template_id'],
                'language_id' => $row['language_id'],
            ]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
