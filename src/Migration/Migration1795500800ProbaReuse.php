<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Nachbestellung mit übernommenen Druckdaten (KONZEPT Q49, Admin-API 0.10): Herkunft an der Position
 * (Quellbestellung, -position, -version, Dateiname, geänderte Sollwerte) bzw. Nachbestellung ohne freigegebene Daten.
 */
class Migration1795500800ProbaReuse extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795500800;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_proba_artwork', 'reuse')) {
            $connection->executeStatement('ALTER TABLE `ld_proba_artwork` ADD COLUMN `reuse` JSON NULL AFTER `target`,
                ADD CONSTRAINT `json.ld_proba_artwork.reuse` CHECK (JSON_VALID(`reuse`))');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
