<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Volltest 2, V-5: Die Mails sagten „antworten Sie einfach auf diese E-Mail“ (Absender info@), das Kundenkonto nennt
 * daten@lohndruckerei.eu. Jetzt nennen alle Proba-Mails dieselbe Adresse wie das Konto. Nur genau diese Textstellen werden
 * ersetzt; ein zweiter Lauf ändert nichts mehr.
 */
class Migration1795550600ProbaMailReplyAddress extends MigrationStep
{
    /** @var array<string, string> */
    private const REPLACE = [
        'Bei Fragen antworten Sie einfach auf diese E-Mail.' => 'Bei Fragen schreiben Sie uns an daten@lohndruckerei.eu.',
        'Bitte antworten Sie einfach auf diese E-Mail.' => 'Bitte antworten Sie per E-Mail an daten@lohndruckerei.eu.',
        'Antworten Sie einfach auf diese E-Mail oder rufen Sie uns an.' => 'Schreiben Sie uns an daten@lohndruckerei.eu oder rufen Sie uns an.',
        'If you have questions, simply reply to this email.' => 'If you have questions, write to us at daten@lohndruckerei.eu.',
        'Please simply reply to this email.' => 'Please reply by email to daten@lohndruckerei.eu.',
        'simply reply to this email or call us.' => 'write to us at daten@lohndruckerei.eu or call us.',
    ];

    public function getCreationTimestamp(): int
    {
        return 1795550600;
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
