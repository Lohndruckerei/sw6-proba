<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Store-API 0.5 (K2, Stufe 5): ld_proba_approval – Korrekturabzug zur Druckfreigabe über einen Link ohne Login.
 * Gespeichert wird nur der SHA-256 des Tokens; bei der Entscheidung Ergebnis, Zeitpunkt, IP, Wortlaut (mit Hash),
 * Name und Kommentar (Haftung). Höchstens ein offener Korrekturabzug je Position (ältere werden superseded).
 */
class Migration1795500400ProbaApproval extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795500400;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_proba_approval` (
    `id` BINARY(16) NOT NULL,
    `artwork_id` BINARY(16) NOT NULL,
    `artwork_file_id` BINARY(16) NOT NULL,
    `message_id` BINARY(16) NULL,
    `token_hash` VARCHAR(64) NOT NULL,
    `expires_at` DATETIME(3) NOT NULL,
    `result` VARCHAR(16) NULL,
    `decided_at` DATETIME(3) NULL,
    `superseded_at` DATETIME(3) NULL,
    `approval_text` LONGTEXT NULL,
    `approval_text_hash` VARCHAR(64) NULL,
    `name` VARCHAR(255) NULL,
    `comment` LONGTEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `new_file_id` BINARY(16) NULL,
    `customer_id` BINARY(16) NULL,
    `user_id` BINARY(16) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_proba_approval.token_hash` (`token_hash`),
    KEY `idx.ld_proba_approval.artwork` (`artwork_id`, `result`, `superseded_at`),
    CONSTRAINT `fk.ld_proba_approval.artwork_id` FOREIGN KEY (`artwork_id`)
        REFERENCES `ld_proba_artwork` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
