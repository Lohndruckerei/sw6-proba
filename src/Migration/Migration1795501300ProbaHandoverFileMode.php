<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Übergabe 1.8 (p25-2 c, Admin-API 0.13): `file_mode` je Übergabe – merged (ein zusammengeführtes PDF) oder parts
 * (Teile `_a`, `_b` … einzeln, je Lieferant einstellbar); null bei einer Datei und für Übergaben bis 1.7.
 */
class Migration1795501300ProbaHandoverFileMode extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795501300;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_proba_handover', 'file_mode')) {
            $connection->executeStatement('ALTER TABLE `ld_proba_handover` ADD COLUMN `file_mode` VARCHAR(8) NULL AFTER `files`');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
