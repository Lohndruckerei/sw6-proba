<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * „Verschieben“ (Ordo-Vertrag 1.52, admin-api.md 5.34): letzte Verschiebung in die Datenprüfung an der Position
 * (moveId, Absender, Grund, Status davor) für das Kennzeichen „von …“ und für Rückgängig.
 */
class Migration1795551100ProbaMoveState extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795551100;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_proba_artwork', 'move_state')) {
            $connection->executeStatement('ALTER TABLE `ld_proba_artwork` ADD COLUMN `move_state` JSON NULL AFTER `external_request`,
                ADD CONSTRAINT `json.ld_proba_artwork.move_state` CHECK (JSON_VALID(`move_state`))');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
