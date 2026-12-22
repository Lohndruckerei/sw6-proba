<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Volltest 2, F17 (Entscheidung des Benutzers 22.12.): Alle Kundenmails beginnen mit „Guten Tag Vorname Nachname“, nicht mehr mit
 * „Sehr geehrter Herr …“ je nach Anrede. Ersetzt nur die Anrede-Bedingung der deutschen Vorlagen (englisch bleibt „Hello …“).
 */
class Migration1795550800ProbaMailGreeting extends MigrationStep
{
    private const OLD = "{% if order.orderCustomer.salutation and order.orderCustomer.salutation.salutationKey != 'not_specified' and not order.orderCustomer.company %}{{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.lastName }}{% else %}Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}{% endif %}";
    private const NEW = 'Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}';

    public function getCreationTimestamp(): int
    {
        return 1795550800;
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
            $newHtml = str_replace(self::OLD, self::NEW, $html);
            $newPlain = str_replace(self::OLD, self::NEW, $plain);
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
