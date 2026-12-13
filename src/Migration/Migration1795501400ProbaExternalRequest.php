<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Stationen Stufe 2 (Ordo-Vertrag 1.22, admin-api.md 5.13.5): letzte Anfrage an die Datenprüfung von außen an der Position
 * (requestId, Grund, wer, Stand offen/angenommen/abgelehnt, Entscheidung). Der Verlauf steht im Protokoll.
 */
class Migration1795501400ProbaExternalRequest extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795501400;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_proba_artwork', 'external_request')) {
            $connection->executeStatement('ALTER TABLE `ld_proba_artwork` ADD COLUMN `external_request` JSON NULL AFTER `production_return`,
                ADD CONSTRAINT `json.ld_proba_artwork.external_request` CHECK (JSON_VALID(`external_request`))');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
