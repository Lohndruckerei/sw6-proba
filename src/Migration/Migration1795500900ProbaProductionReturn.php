<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Zurück aus der Produktion (KONZEPT Q50, Admin-API 0.11, Opus 0.8): letzte Rückmeldung „Daten fehlerhaft“ an der
 * Position (Station, Grund, wer, Version, Anzahl, verarbeitete eventIds).
 */
class Migration1795500900ProbaProductionReturn extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795500900;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_proba_artwork', 'production_return')) {
            $connection->executeStatement('ALTER TABLE `ld_proba_artwork` ADD COLUMN `production_return` JSON NULL AFTER `reuse`,
                ADD CONSTRAINT `json.ld_proba_artwork.production_return` CHECK (JSON_VALID(`production_return`))');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
