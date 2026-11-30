<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Store-API 0.4:
 * - ld_proba_check_profile.safety_mm: Sicherheitsabstand vom Endformat nach innen (mm), Standardprofil 3 mm
 * - ld_proba_artwork_file.answers: Antworten des Kunden auf Fragen zu den Seiten je Version (z. B. Rückseite gleich)
 */
class Migration1795500300ProbaSafety extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795500300;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_proba_check_profile', 'safety_mm')) {
            $connection->executeStatement('ALTER TABLE `ld_proba_check_profile` ADD COLUMN `safety_mm` DOUBLE NULL AFTER `bleed_mm`');
        }
        if (!$this->columnExists($connection, 'ld_proba_artwork_file', 'answers')) {
            $connection->executeStatement('ALTER TABLE `ld_proba_artwork_file` ADD COLUMN `answers` JSON NULL AFTER `distribution`, ADD CONSTRAINT `json.ld_proba_artwork_file.answers` CHECK (JSON_VALID(`answers`))');
        }
        $connection->executeStatement('UPDATE `ld_proba_check_profile` SET `safety_mm` = 3 WHERE `is_default` = 1 AND `safety_mm` IS NULL');
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function columnExists(Connection $connection, string $table, string $column): bool
    {
        return $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        ) !== false;
    }
}
