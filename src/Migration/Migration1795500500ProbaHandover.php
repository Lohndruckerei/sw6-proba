<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Übergabe 1.4 (Stufe 5, KONZEPT 4, uebergabe.md 6.): ld_proba_handover – Übergabe je Position und Version an die
 * interne Produktion (Opus) oder einen Lieferanten. Paket im privaten Dateisystem `ld-proba/handover/{id}/`,
 * Download-Link für Lieferanten (nur der SHA-256 des Tokens), Ergebnis des Versands über den LieferLotse.
 */
class Migration1795500500ProbaHandover extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795500500;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_proba_handover` (
    `id` BINARY(16) NOT NULL,
    `artwork_id` BINARY(16) NOT NULL,
    `artwork_file_id` BINARY(16) NOT NULL,
    `target` VARCHAR(16) NOT NULL,
    `supplier_id` BINARY(16) NULL,
    `supplier_name` VARCHAR(255) NULL,
    `target_source` VARCHAR(16) NULL,
    `interface_id` BINARY(16) NULL,
    `channel` VARCHAR(32) NOT NULL,
    `files` JSON NULL,
    `link_token_hash` VARCHAR(64) NULL,
    `link_token` VARCHAR(255) NULL,
    `link_expires_at` DATETIME(3) NULL,
    `status` VARCHAR(16) NOT NULL,
    `result` JSON NULL,
    `sent_at` DATETIME(3) NULL,
    `downloaded_at` DATETIME(3) NULL,
    `download_count` INT NOT NULL DEFAULT 0,
    `superseded_at` DATETIME(3) NULL,
    `superseded_by_id` BINARY(16) NULL,
    `user_id` BINARY(16) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_proba_handover.link_token_hash` (`link_token_hash`),
    KEY `idx.ld_proba_handover.artwork` (`artwork_id`, `status`),
    CONSTRAINT `json.ld_proba_handover.files` CHECK (JSON_VALID(`files`)),
    CONSTRAINT `json.ld_proba_handover.result` CHECK (JSON_VALID(`result`)),
    CONSTRAINT `fk.ld_proba_handover.artwork_id` FOREIGN KEY (`artwork_id`)
        REFERENCES `ld_proba_artwork` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
