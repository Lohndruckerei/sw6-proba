<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Gesamttest 20.12., G-23 und B3: In den Proba-Mails fehlte nach der Positionszeile der Zeilenumbruch („…Version 1)Das ist uns
 * aufgefallen:“, Twig verschluckt den Umbruch nach einem Tag), und der Gruß hieß „Ihr Team von <Verkaufskanal>“. Jetzt steht
 * einheitlich „Lohndruckerei.eu“ darunter. Es werden nur genau diese Textstellen ersetzt; selbst geänderte Vorlagen bleiben
 * sonst unberührt, und ein zweiter Lauf ändert nichts mehr.
 */
class Migration1795550400ProbaMailTexts extends MigrationStep
{
    /** @var array<string, string> */
    private const REPLACE = [
        'Ihr Team von {{ salesChannel.translated.name }}' => 'Lohndruckerei.eu',
        'Your team at {{ salesChannel.translated.name }}' => 'Lohndruckerei.eu',
        "{% endif %}\n{% if artwork.message %}\n" => "{% endif %}\n\n{% if artwork.message %}\n",
        "{{ artwork.message }}\n{% endif %}\nNeue Daten hochladen" => "{{ artwork.message }}\n{% endif %}\n\nNeue Daten hochladen",
        "{{ artwork.message }}\n{% endif %}\nUpload new data" => "{{ artwork.message }}\n{% endif %}\n\nUpload new data",
    ];

    public function getCreationTimestamp(): int
    {
        return 1795550400;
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
