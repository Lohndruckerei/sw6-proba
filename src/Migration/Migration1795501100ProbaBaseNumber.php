<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Grundnummer an der Akte (Store-API 0.9 (2), Admin-API 0.13, Nummernschema Stand 2): `base_number` „270001 - 1“ =
 * Bestellnummer + „ - “ + Position der obersten Bestellposition (Ordo F27). Für Suche und Auswertungen gespeichert;
 * bestehende Akten werden einmal nachgetragen (Kindpositionen bis zwei Ebenen nach oben, Live-Version).
 */
class Migration1795501100ProbaBaseNumber extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795501100;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_proba_artwork', 'base_number')) {
            $connection->executeStatement('ALTER TABLE `ld_proba_artwork` ADD COLUMN `base_number` VARCHAR(64) NULL AFTER `order_line_item_version_id`,
                ADD INDEX `idx.ld_proba_artwork.base_number` (`base_number`)');
        }
        $connection->executeStatement(
            'UPDATE `ld_proba_artwork` a
             JOIN `order` o ON o.`id` = a.`order_id` AND o.`version_id` = a.`order_version_id`
             JOIN `order_line_item` li ON li.`id` = a.`order_line_item_id` AND li.`version_id` = a.`order_line_item_version_id`
             LEFT JOIN `order_line_item` p1 ON p1.`id` = li.`parent_id` AND p1.`version_id` = li.`version_id`
             LEFT JOIN `order_line_item` p2 ON p2.`id` = p1.`parent_id` AND p2.`version_id` = p1.`version_id`
             SET a.`base_number` = IF(
                 COALESCE(IF(p1.`id` IS NULL, li.`position`, IF(p2.`id` IS NULL, p1.`position`, p2.`position`)), 0) >= 1,
                 CONCAT(o.`order_number`, \' - \', IF(p1.`id` IS NULL, li.`position`, IF(p2.`id` IS NULL, p1.`position`, p2.`position`))),
                 o.`order_number`)
             WHERE a.`base_number` IS NULL AND o.`order_number` IS NOT NULL AND o.`order_number` <> \'\''
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
