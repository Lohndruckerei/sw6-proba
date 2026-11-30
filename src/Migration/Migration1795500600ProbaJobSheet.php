<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Migration\Traits\ImportTranslationsTrait;
use Shopware\Core\Migration\Traits\Translations;

/**
 * Übergabe 1.5 (uebergabe.md 4.1, Q23): Auftragsblatt als eigener Shopware-Dokumenttyp `ld_proba_job_sheet`
 * mit Nummernkreis `document_ld_proba_job_sheet` (AB-{n}) und globalen Grundeinstellungen (Einstellungen → Dokumente;
 * Firmenangaben aus dem Lieferschein übernommen). Dazu `ld_proba_handover.job_sheet` (Dokument-ID, Nummer, Deep-Link,
 * Dateiname, Fehler).
 */
class Migration1795500600ProbaJobSheet extends MigrationStep
{
    use ImportTranslationsTrait;

    public const TYPE = 'ld_proba_job_sheet';
    public const NUMBER_RANGE = 'document_ld_proba_job_sheet';

    public function getCreationTimestamp(): int
    {
        return 1795500600;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_proba_handover', 'job_sheet')) {
            $connection->executeStatement('ALTER TABLE `ld_proba_handover` ADD COLUMN `job_sheet` JSON NULL AFTER `files`, ADD CONSTRAINT `json.ld_proba_handover.job_sheet` CHECK (JSON_VALID(`job_sheet`))');
        }

        $now = (new \DateTime())->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $typeId = $connection->fetchOne('SELECT `id` FROM `document_type` WHERE `technical_name` = :name', ['name' => self::TYPE]);
        if ($typeId === false) {
            $typeId = Uuid::randomBytes();
            $connection->insert('document_type', ['id' => $typeId, 'technical_name' => self::TYPE, 'created_at' => $now]);
            $this->importTranslation('document_type_translation', new Translations(
                ['document_type_id' => $typeId, 'name' => 'Auftragsblatt Druckdaten'],
                ['document_type_id' => $typeId, 'name' => 'Job sheet artwork'],
            ), $connection);
        }

        $hasConfig = $connection->fetchOne('SELECT 1 FROM `document_base_config` WHERE `document_type_id` = :id AND `global` = 1', ['id' => $typeId]);
        if ($hasConfig === false) {
            // Firmenangaben wie beim Lieferschein, damit Kopf und Fuß sofort stimmen
            $base = $connection->fetchOne(
                'SELECT b.`config` FROM `document_base_config` b JOIN `document_type` t ON t.`id` = b.`document_type_id`
                  WHERE t.`technical_name` = \'delivery_note\' AND b.`global` = 1 LIMIT 1'
            );
            $config = \is_string($base) ? (json_decode($base, true) ?: []) : [];
            $config = array_merge($config, [
                'displayPrices' => false,
                'displayLineItems' => false,
                'fileTypes' => ['pdf'],
                'pageSize' => 'a4',
                'pageOrientation' => 'portrait',
            ]);
            $connection->insert('document_base_config', [
                'id' => Uuid::randomBytes(),
                'name' => self::TYPE,
                'filename_prefix' => 'auftragsblatt_',
                'global' => 1,
                'document_type_id' => $typeId,
                'config' => json_encode($config, \JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
        }

        $rangeTypeId = $connection->fetchOne('SELECT `id` FROM `number_range_type` WHERE `technical_name` = :name', ['name' => self::NUMBER_RANGE]);
        if ($rangeTypeId === false) {
            $rangeTypeId = Uuid::randomBytes();
            $connection->insert('number_range_type', ['id' => $rangeTypeId, 'technical_name' => self::NUMBER_RANGE, 'global' => 0, 'created_at' => $now]);
            $this->importTranslation('number_range_type_translation', new Translations(
                ['number_range_type_id' => $rangeTypeId, 'type_name' => 'Auftragsblatt Druckdaten'],
                ['number_range_type_id' => $rangeTypeId, 'type_name' => 'Job sheet artwork'],
            ), $connection);
            $rangeId = Uuid::randomBytes();
            $connection->insert('number_range', ['id' => $rangeId, 'type_id' => $rangeTypeId, 'global' => 1, 'pattern' => 'AB-{n}', 'start' => 1000, 'created_at' => $now]);
            $this->importTranslation('number_range_translation', new Translations(
                ['number_range_id' => $rangeId, 'name' => 'Auftragsblätter Druckdaten'],
                ['number_range_id' => $rangeId, 'name' => 'Job sheets artwork'],
            ), $connection);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
