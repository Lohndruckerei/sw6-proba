<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Gesamttest 20.12., G-20: Für „Schneidlinie als Fläche“ (`cut.count`) und den Sicherheitsabstand (`safety.margin`) gab es keinen
 * Textbaustein, deshalb war in der Fehlermeldung keiner vorgewählt. Legt die beiden neuen Standardbausteine an; vorhandene
 * (auch geänderte) bleiben unberührt.
 */
class Migration1795550500ProbaMessageBlocks extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795550500;
    }

    public function update(Connection $connection): void
    {
        (new Migration1795500200ProbaMessage())->insertDefaultBlocks($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
