<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Kern-Datenmodell Stufe 1 (KONZEPT Abschnitt 4):
 * - ld_proba_upload:       Upload vor der Bestellung (Kontext/Kunde, Teilstücke, Schnellprüfung)
 * - ld_proba_artwork:      Druckdaten je Bestellposition (Status, Lieferweg, Daten-Option, Erinnerungen)
 * - ld_proba_artwork_file: Versionen der Druckdaten einer Position
 * - ld_proba_log:          Protokoll aller Status- und Datenänderungen
 *
 * Fremdschlüssel nur auf Shopware-Kern (Bestellung, Position) und innerhalb von Proba.
 * Kunden, Benutzer, Verkaufskanäle und Prüfprofile sind lose IDs (Daten bleiben bei Löschung nachvollziehbar).
 */
class Migration1795500000ProbaCore extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795500000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_proba_upload` (
    `id` BINARY(16) NOT NULL,
    `sales_channel_id` BINARY(16) NULL,
    `context_token` VARCHAR(255) NULL,
    `customer_id` BINARY(16) NULL,
    `file_name` VARCHAR(255) NOT NULL,
    `size` BIGINT UNSIGNED NOT NULL,
    `mime_type` VARCHAR(255) NULL,
    `sha256` CHAR(64) NULL,
    `type` VARCHAR(16) NULL,
    `state` VARCHAR(16) NOT NULL,
    `chunk_size` INT UNSIGNED NOT NULL,
    `chunk_count` INT UNSIGNED NOT NULL,
    `chunks_received` JSON NULL,
    `storage_path` VARCHAR(500) NULL,
    `check_option` VARCHAR(16) NULL,
    `page_count` INT UNSIGNED NULL,
    `color_space` VARCHAR(16) NULL,
    `analysis` JSON NULL,
    `quick_check` JSON NULL,
    `quick_check_status` VARCHAR(16) NULL,
    `artwork_file_id` BINARY(16) NULL,
    `expires_at` DATETIME(3) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_proba_upload.context_token` (`context_token`),
    KEY `idx.ld_proba_upload.customer` (`customer_id`),
    KEY `idx.ld_proba_upload.expires_at` (`expires_at`),
    KEY `idx.ld_proba_upload.sha256` (`sha256`),
    CONSTRAINT `json.ld_proba_upload.chunks_received` CHECK (JSON_VALID(`chunks_received`)),
    CONSTRAINT `json.ld_proba_upload.analysis` CHECK (JSON_VALID(`analysis`)),
    CONSTRAINT `json.ld_proba_upload.quick_check` CHECK (JSON_VALID(`quick_check`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_proba_artwork` (
    `id` BINARY(16) NOT NULL,
    `order_id` BINARY(16) NOT NULL,
    `order_version_id` BINARY(16) NOT NULL,
    `order_line_item_id` BINARY(16) NOT NULL,
    `order_line_item_version_id` BINARY(16) NOT NULL,
    `status` VARCHAR(32) NOT NULL,
    `delivery` VARCHAR(16) NULL,
    `external_channel` VARCHAR(16) NULL,
    `external_note` VARCHAR(500) NULL,
    `check_option` VARCHAR(16) NULL,
    `check_profile_id` BINARY(16) NULL,
    `current_file_id` BINARY(16) NULL,
    `cut_contour_color` VARCHAR(255) NULL,
    `target` JSON NULL,
    `received_at` DATETIME(3) NULL,
    `reminder_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_reminder_at` DATETIME(3) NULL,
    `reminders_stopped_at` DATETIME(3) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_proba_artwork.line_item` (`order_line_item_id`, `order_line_item_version_id`),
    KEY `idx.ld_proba_artwork.status` (`status`),
    KEY `idx.ld_proba_artwork.order` (`order_id`, `order_version_id`),
    CONSTRAINT `json.ld_proba_artwork.target` CHECK (JSON_VALID(`target`)),
    CONSTRAINT `fk.ld_proba_artwork.order` FOREIGN KEY (`order_id`, `order_version_id`)
        REFERENCES `order` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_proba_artwork.line_item` FOREIGN KEY (`order_line_item_id`, `order_line_item_version_id`)
        REFERENCES `order_line_item` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_proba_artwork_file` (
    `id` BINARY(16) NOT NULL,
    `artwork_id` BINARY(16) NOT NULL,
    `version_number` INT UNSIGNED NOT NULL,
    `status` VARCHAR(16) NOT NULL,
    `source` VARCHAR(16) NOT NULL,
    `upload_id` BINARY(16) NULL,
    `customer_id` BINARY(16) NULL,
    `user_id` BINARY(16) NULL,
    `file_name` VARCHAR(255) NOT NULL,
    `size` BIGINT UNSIGNED NOT NULL,
    `mime_type` VARCHAR(255) NULL,
    `sha256` CHAR(64) NULL,
    `type` VARCHAR(16) NULL,
    `storage_path` VARCHAR(500) NULL,
    `page_count` INT UNSIGNED NULL,
    `color_space` VARCHAR(16) NULL,
    `analysis` JSON NULL,
    `quick_check` JSON NULL,
    `quick_check_status` VARCHAR(16) NULL,
    `report` JSON NULL,
    `distribution` JSON NULL,
    `note` VARCHAR(500) NULL,
    `superseded_at` DATETIME(3) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_proba_artwork_file.version` (`artwork_id`, `version_number`),
    KEY `idx.ld_proba_artwork_file.status` (`status`),
    KEY `idx.ld_proba_artwork_file.upload` (`upload_id`),
    CONSTRAINT `json.ld_proba_artwork_file.analysis` CHECK (JSON_VALID(`analysis`)),
    CONSTRAINT `json.ld_proba_artwork_file.quick_check` CHECK (JSON_VALID(`quick_check`)),
    CONSTRAINT `json.ld_proba_artwork_file.report` CHECK (JSON_VALID(`report`)),
    CONSTRAINT `json.ld_proba_artwork_file.distribution` CHECK (JSON_VALID(`distribution`)),
    CONSTRAINT `fk.ld_proba_artwork_file.artwork` FOREIGN KEY (`artwork_id`)
        REFERENCES `ld_proba_artwork` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_proba_log` (
    `id` BINARY(16) NOT NULL,
    `artwork_id` BINARY(16) NULL,
    `artwork_file_id` BINARY(16) NULL,
    `upload_id` BINARY(16) NULL,
    `action` VARCHAR(64) NOT NULL,
    `old_value` JSON NULL,
    `new_value` JSON NULL,
    `reason` VARCHAR(1000) NULL,
    `actor_type` VARCHAR(16) NOT NULL,
    `user_id` BINARY(16) NULL,
    `customer_id` BINARY(16) NULL,
    `actor_name` VARCHAR(255) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_proba_log.upload` (`upload_id`),
    KEY `idx.ld_proba_log.created_at` (`created_at`),
    CONSTRAINT `json.ld_proba_log.old_value` CHECK (JSON_VALID(`old_value`)),
    CONSTRAINT `json.ld_proba_log.new_value` CHECK (JSON_VALID(`new_value`)),
    CONSTRAINT `fk.ld_proba_log.artwork` FOREIGN KEY (`artwork_id`)
        REFERENCES `ld_proba_artwork` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
