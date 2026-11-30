<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Erinnerung an offene Druckfreigaben (Q24, contract/README „Erinnerung an offene Druckfreigaben“): Zähler und
 * Zeitpunkte an ld_proba_approval, verschlüsselter Token für denselben Link in der Erinnerung, Zeitpunkt der Meldung
 * „Link abgelaufen“.
 */
class Migration1795500700ProbaApprovalReminder extends MigrationStep
{
    private const COLUMNS = [
        'link_token' => 'VARCHAR(255) NULL AFTER `token_hash`',
        'reminder_count' => 'INT NOT NULL DEFAULT 0 AFTER `expires_at`',
        'last_reminder_at' => 'DATETIME(3) NULL AFTER `reminder_count`',
        'reminders_stopped_at' => 'DATETIME(3) NULL AFTER `last_reminder_at`',
        'expired_notified_at' => 'DATETIME(3) NULL AFTER `reminders_stopped_at`',
    ];

    public function getCreationTimestamp(): int
    {
        return 1795500700;
    }

    public function update(Connection $connection): void
    {
        foreach (self::COLUMNS as $column => $definition) {
            if (!$this->columnExists($connection, 'ld_proba_approval', $column)) {
                $connection->executeStatement('ALTER TABLE `ld_proba_approval` ADD COLUMN `' . $column . '` ' . $definition);
            }
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
