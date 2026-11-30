<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Prüfung (KONZEPT Abschnitt 4, PRUEFREGELN Abschnitt 1 und 4):
 * - ld_proba_check_profile:   Druckdaten-Vorgaben je Kalkulation/Material/Daten-Option, mit Standardprofil
 * - ld_proba_acknowledgement: Kundenfreigabe von Hinweisen (S9), Nachweis für die Haftung
 * - ld_proba_check_item:      Checkliste je Version
 *
 * Kalkulation und Material sind lose IDs aus der Mensura-Konfiguration (ohne Fremdschlüssel).
 */
class Migration1795500100ProbaCheck extends MigrationStep
{
    /**
     * Bekannte Namen der Schneidkontur (PRUEFREGELN 2, „Konturfarbe erkennen“).
     */
    public const CONTOUR_NAMES = [
        'cutcontour', 'cutcontur', 'contour', 'kontur', 'konturschnitt', 'schnitt', 'schneidlinie', 'stanze',
        'stanzkontur', 'cut', 'thru-cut', 'cutline', 'plotter', 'perfcut', 'kisscut',
    ];

    public function getCreationTimestamp(): int
    {
        return 1795500100;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_proba_check_profile` (
    `id` BINARY(16) NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `description` LONGTEXT NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `is_default` TINYINT(1) NOT NULL DEFAULT 0,
    `calculation_id` BINARY(16) NULL,
    `material_id` BINARY(16) NULL,
    `check_option` VARCHAR(16) NULL,
    `bleed_mm` DOUBLE NULL,
    `always_manual` TINYINT(1) NOT NULL DEFAULT 0,
    `min_dpi` INT UNSIGNED NULL,
    `warn_dpi` INT UNSIGNED NULL,
    `contour_names` JSON NULL,
    `rules` JSON NULL,
    `manual_items` JSON NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_proba_check_profile.assignment` (`calculation_id`, `material_id`, `check_option`),
    KEY `idx.ld_proba_check_profile.material` (`material_id`),
    CONSTRAINT `json.ld_proba_check_profile.contour_names` CHECK (JSON_VALID(`contour_names`)),
    CONSTRAINT `json.ld_proba_check_profile.rules` CHECK (JSON_VALID(`rules`)),
    CONSTRAINT `json.ld_proba_check_profile.manual_items` CHECK (JSON_VALID(`manual_items`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_proba_acknowledgement` (
    `id` BINARY(16) NOT NULL,
    `upload_id` BINARY(16) NULL,
    `artwork_file_id` BINARY(16) NULL,
    `rule_key` VARCHAR(64) NOT NULL,
    `wording` LONGTEXT NOT NULL,
    `source` VARCHAR(16) NOT NULL,
    `customer_id` BINARY(16) NULL,
    `ip_address` VARCHAR(45) NULL,
    `acknowledged_at` DATETIME(3) NOT NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_proba_acknowledgement.upload` (`upload_id`),
    KEY `idx.ld_proba_acknowledgement.file` (`artwork_file_id`, `rule_key`),
    CONSTRAINT `fk.ld_proba_acknowledgement.artwork_file` FOREIGN KEY (`artwork_file_id`)
        REFERENCES `ld_proba_artwork_file` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_proba_check_item` (
    `id` BINARY(16) NOT NULL,
    `artwork_file_id` BINARY(16) NOT NULL,
    `rule_key` VARCHAR(64) NOT NULL,
    `result` VARCHAR(16) NOT NULL,
    `origin` VARCHAR(16) NOT NULL,
    `manual` TINYINT(1) NOT NULL DEFAULT 0,
    `message` VARCHAR(1000) NULL,
    `value` JSON NULL,
    `expected` JSON NULL,
    `done` TINYINT(1) NOT NULL DEFAULT 0,
    `done_by_user_id` BINARY(16) NULL,
    `done_at` DATETIME(3) NULL,
    `note` VARCHAR(1000) NULL,
    `position` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_proba_check_item.rule` (`artwork_file_id`, `rule_key`),
    CONSTRAINT `json.ld_proba_check_item.value` CHECK (JSON_VALID(`value`)),
    CONSTRAINT `json.ld_proba_check_item.expected` CHECK (JSON_VALID(`expected`)),
    CONSTRAINT `fk.ld_proba_check_item.artwork_file` FOREIGN KEY (`artwork_file_id`)
        REFERENCES `ld_proba_artwork_file` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $this->insertDefaultProfile($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * Standardprofil: gilt, wenn kein spezifischeres Profil passt. Ohne Angabe 2 mm Beschnitt (Q18).
     */
    private function insertDefaultProfile(Connection $connection): void
    {
        $exists = $connection->fetchOne('SELECT 1 FROM `ld_proba_check_profile` WHERE `is_default` = 1 LIMIT 1');
        if ($exists !== false) {
            return;
        }

        $connection->insert('ld_proba_check_profile', [
            'id' => Uuid::randomBytes(),
            'name' => 'Standard',
            'description' => 'Gilt für alle Produkte ohne eigenes Prüfprofil. Beschnitt 2 mm, Hinweis unter 150 dpi, '
                . 'Kundenfreigabe unter 72 dpi.',
            'active' => 1,
            'is_default' => 1,
            'bleed_mm' => 2.0,
            'always_manual' => 0,
            'min_dpi' => 72,
            'warn_dpi' => 150,
            'contour_names' => json_encode(self::CONTOUR_NAMES, \JSON_THROW_ON_ERROR),
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s.v'),
        ]);
    }
}
