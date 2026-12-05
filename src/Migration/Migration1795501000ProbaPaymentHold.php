<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Zahlungstor (KONZEPT Q51, Admin-API 0.12, Ordo E30): Kennzeichen „Bestellung wartet auf die Zahlung“ an der Position
 * {since, reason} plus intern die verarbeiteten eventIds der Ordo-Ereignisse. null = geklärt bzw. ohne Ordo.
 */
class Migration1795501000ProbaPaymentHold extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795501000;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_proba_artwork', 'payment_hold')) {
            $connection->executeStatement('ALTER TABLE `ld_proba_artwork` ADD COLUMN `payment_hold` JSON NULL AFTER `production_return`,
                ADD CONSTRAINT `json.ld_proba_artwork.payment_hold` CHECK (JSON_VALID(`payment_hold`))');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
