<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Stufe 3 (Arbeitsplatz, Vertrag admin-api 0.1):
 * - ld_proba_message:       Kommunikation je Position (Fehlermeldung, Rückfrage, Antwort, Notiz …) mit signiertem
 *                           Link „Neue Daten hochladen“ (nur der SHA-256 des Tokens wird gespeichert)
 * - ld_proba_message_block: Textbausteine für Fehlermeldungen und Rückfragen (übersetzbar), mit Standardbausteinen
 */
class Migration1795500200ProbaMessage extends MigrationStep
{
    /**
     * Standardbausteine: Schlüssel, passende Regel, Position, [Name, Text] Deutsch, [Name, Text] Englisch.
     */
    public const DEFAULT_BLOCKS = [
        ['bleed.missing', 'bleed.present', 10,
            ['Beschnitt fehlt', 'In Ihrer Datei fehlt der Beschnitt. Bitte legen Sie an jeder Seite die angegebene Beschnittzugabe an und ziehen Sie randabfallende Bilder und Flächen bis in den Beschnitt.'],
            ['Bleed missing', 'Your file has no bleed. Please add the stated bleed on each side and extend images and areas that reach the edge into the bleed.']],
        ['format.wrong', 'format.size', 20,
            ['Format passt nicht', 'Das Format Ihrer Datei passt nicht zum bestellten Endformat. Bitte legen Sie die Datei im bestellten Format an.'],
            ['Wrong format', 'The format of your file does not match the ordered final format. Please create the file in the ordered format.']],
        ['resolution.low', 'image.resolution', 30,
            ['Auflösung zu gering', 'Die Bilder in Ihrer Datei sind für das gewählte Format zu gering aufgelöst. Bitte senden Sie uns die Bilder in höherer Auflösung.'],
            ['Resolution too low', 'The images in your file have too low a resolution for the chosen format. Please send us the images in a higher resolution.']],
        ['color.rgb', 'color.space', 40,
            ['Farbraum RGB', 'Ihre Datei ist im Farbraum RGB angelegt. Für farbverbindlichen Druck legen Sie die Datei bitte in CMYK an.'],
            ['RGB colour space', 'Your file uses the RGB colour space. For colour-accurate printing please create the file in CMYK.']],
        ['contour.missing', 'cut.contour', 50,
            ['Schneidlinie fehlt', 'Für den Konturschnitt fehlt die Schneidlinie. Bitte legen Sie sie als Volltonfarbe „CutContour“ an (Linie, 100 % Magenta, überdruckend).'],
            ['Cut line missing', 'The cut line for contour cutting is missing. Please create it as spot colour “CutContour” (line, 100 % magenta, overprint).']],
        ['contour.filled', 'cut.count', 55,
            ['Schneidlinie als Fläche', 'Die Schneidlinie ist als Fläche angelegt. Bitte legen Sie sie als Kontur (Linie) ohne Füllung in der Volltonfarbe „CutContour“ an.'],
            ['Cut line as filled area', 'The cut line is set up as a filled area. Please draw it as a contour (line) without fill in the spot colour “CutContour”.']],
        ['safety.near', 'safety.margin', 65,
            ['Text zu nah am Rand', 'Texte liegen zu nah an der Schnittkante und könnten angeschnitten werden. Bitte rücken Sie sie mindestens den angegebenen Sicherheitsabstand nach innen.'],
            ['Text too close to the edge', 'Text is too close to the trim edge and may be cut off. Please move it inwards by at least the stated safety margin.']],
        ['fonts.missing', 'fonts.embedded', 60,
            ['Schriften nicht eingebettet', 'Nicht alle Schriften sind eingebettet. Bitte betten Sie die Schriften ein oder wandeln Sie sie in Pfade um.'],
            ['Fonts not embedded', 'Not all fonts are embedded. Please embed the fonts or convert them to outlines.']],
        ['pages.wrong', 'pages.count', 70,
            ['Seitenzahl passt nicht', 'Die Seitenzahl Ihrer Datei passt nicht zu den bestellten Motiven. Bitte senden Sie uns eine Datei mit einer Seite je Motiv (bei beidseitigem Druck Vorder- und Rückseite).'],
            ['Wrong number of pages', 'The number of pages in your file does not match the ordered designs. Please send us a file with one page per design (front and back for double-sided printing).']],
    ];

    public function getCreationTimestamp(): int
    {
        return 1795500200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_proba_message` (
    `id` BINARY(16) NOT NULL,
    `artwork_id` BINARY(16) NOT NULL,
    `artwork_file_id` BINARY(16) NULL,
    `direction` VARCHAR(16) NOT NULL,
    `kind` VARCHAR(32) NOT NULL,
    `text` LONGTEXT NOT NULL,
    `block_keys` JSON NULL,
    `notify_customer` TINYINT(1) NOT NULL DEFAULT 0,
    `link_token_hash` CHAR(64) NULL,
    `link_expires_at` DATETIME(3) NULL,
    `link_used_at` DATETIME(3) NULL,
    `user_id` BINARY(16) NULL,
    `customer_id` BINARY(16) NULL,
    `author_name` VARCHAR(255) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_proba_message.link_token_hash` (`link_token_hash`),
    KEY `idx.ld_proba_message.artwork` (`artwork_id`, `created_at`),
    CONSTRAINT `json.ld_proba_message.block_keys` CHECK (JSON_VALID(`block_keys`)),
    CONSTRAINT `fk.ld_proba_message.artwork` FOREIGN KEY (`artwork_id`)
        REFERENCES `ld_proba_artwork` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_proba_message_block` (
    `id` BINARY(16) NOT NULL,
    `key` VARCHAR(64) NOT NULL,
    `rule_key` VARCHAR(64) NULL,
    `position` INT NOT NULL DEFAULT 0,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_proba_message_block.key` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_proba_message_block_translation` (
    `ld_proba_message_block_id` BINARY(16) NOT NULL,
    `language_id` BINARY(16) NOT NULL,
    `name` VARCHAR(255) NULL,
    `text` LONGTEXT NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`ld_proba_message_block_id`, `language_id`),
    CONSTRAINT `fk.ld_proba_message_block_translation.block` FOREIGN KEY (`ld_proba_message_block_id`)
        REFERENCES `ld_proba_message_block` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_proba_message_block_translation.language` FOREIGN KEY (`language_id`)
        REFERENCES `language` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $this->insertDefaultBlocks($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /** Auch von späteren Migrationen genutzt (legt nur fehlende Standardbausteine an). */
    public function insertDefaultBlocks(Connection $connection): void
    {
        $languages = $connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(l.id)), lo.code FROM `language` l JOIN `locale` lo ON lo.id = l.locale_id'
        );
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s.v');

        foreach (self::DEFAULT_BLOCKS as [$key, $ruleKey, $position, $de, $en]) {
            if ($connection->fetchOne('SELECT 1 FROM `ld_proba_message_block` WHERE `key` = ?', [$key]) !== false) {
                continue;
            }
            $id = Uuid::randomBytes();
            // `key` ist in MySQL reserviert – deshalb eigenes SQL mit Backticks statt insert()
            $connection->executeStatement(
                'INSERT INTO `ld_proba_message_block` (`id`, `key`, `rule_key`, `position`, `active`, `created_at`) VALUES (?, ?, ?, ?, 1, ?)',
                [$id, $key, $ruleKey, $position, $now]
            );
            $written = [];
            foreach ($languages as $languageId => $code) {
                [$name, $text] = str_starts_with((string) $code, 'de') ? $de : $en;
                $connection->insert('ld_proba_message_block_translation', [
                    'ld_proba_message_block_id' => $id, 'language_id' => Uuid::fromHexToBytes((string) $languageId),
                    'name' => $name, 'text' => $text, 'created_at' => $now,
                ]);
                $written[(string) $languageId] = true;
            }
            // Systemsprache muss immer eine Übersetzung haben
            if (!isset($written[Defaults::LANGUAGE_SYSTEM])) {
                $connection->insert('ld_proba_message_block_translation', [
                    'ld_proba_message_block_id' => $id, 'language_id' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
                    'name' => $en[0], 'text' => $en[1], 'created_at' => $now,
                ]);
            }
        }
    }
}
