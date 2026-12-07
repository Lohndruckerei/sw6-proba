<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Versionen mit mehreren Dateien und Zeitpunkten (Store-API 0.9 (1)/(3), Admin-API 0.13):
 * - `parts`: Teile a, b … einer zusammengeführten Version [{key, uploadId, fileName, size, sha256, mimeType, type,
 *   storagePath, pageCount, pageOffset}], null = eine Datei; die Originale bleiben im privaten Dateisystem.
 * - `checked_at` (Prüfung abgeschlossen), `approved_at` + `approved_by` (customer|staff|automatic), `handed_over_at`
 *   (erste Übergabe), je null solange offen.
 * Bestand: erste Übergabe aus `ld_proba_handover`, Freigabe aus `ld_proba_approval` (Kunde), sonst ab der ersten
 * Übergabe (wer freigab, bleibt unbekannt); `checked_at` = Freigabe.
 */
class Migration1795501200ProbaVersionParts extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795501200;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_proba_artwork_file', 'parts')) {
            $connection->executeStatement('ALTER TABLE `ld_proba_artwork_file`
                ADD COLUMN `parts` JSON NULL AFTER `answers`,
                ADD COLUMN `checked_at` DATETIME(3) NULL AFTER `superseded_at`,
                ADD COLUMN `approved_at` DATETIME(3) NULL AFTER `checked_at`,
                ADD COLUMN `approved_by` VARCHAR(16) NULL AFTER `approved_at`,
                ADD COLUMN `handed_over_at` DATETIME(3) NULL AFTER `approved_by`,
                ADD CONSTRAINT `json.ld_proba_artwork_file.parts` CHECK (JSON_VALID(`parts`))');

            $connection->executeStatement(
                'UPDATE `ld_proba_artwork_file` f
                 JOIN (SELECT `artwork_file_id`, MIN(`created_at`) AS `first` FROM `ld_proba_handover` GROUP BY `artwork_file_id`) h
                   ON h.`artwork_file_id` = f.`id`
                 SET f.`handed_over_at` = h.`first`'
            );
            $connection->executeStatement(
                'UPDATE `ld_proba_artwork_file` f
                 JOIN (SELECT `artwork_file_id`, MIN(`decided_at`) AS `decided` FROM `ld_proba_approval`
                       WHERE `result` = \'approved\' AND `decided_at` IS NOT NULL GROUP BY `artwork_file_id`) a
                   ON a.`artwork_file_id` = f.`id`
                 SET f.`approved_at` = a.`decided`, f.`approved_by` = \'customer\''
            );
            $connection->executeStatement(
                'UPDATE `ld_proba_artwork_file` SET `approved_at` = `handed_over_at` WHERE `approved_at` IS NULL AND `handed_over_at` IS NOT NULL'
            );
            $connection->executeStatement('UPDATE `ld_proba_artwork_file` SET `checked_at` = `approved_at` WHERE `checked_at` IS NULL');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
