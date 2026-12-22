<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Volltest 3 (W-7): Das Auftragsblatt geht an den Lieferanten und darf nie im Kundenkonto stehen. Die Belegeinstellungen
 * (vom Lieferschein kopiert, Migration1795500600) und schon erzeugte Blätter bekommen displayInCustomerAccount = false.
 */
class Migration1795551000ProbaJobSheetHidden extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795551000;
    }

    public function update(Connection $connection): void
    {
        foreach (['document_base_config' => 'document_type_id', 'document' => 'document_type_id'] as $table => $column) {
            $connection->executeStatement(
                'UPDATE `' . $table . '` x JOIN `document_type` t ON t.`id` = x.`' . $column . '`
                    SET x.`config` = JSON_SET(x.`config`, \'$.displayInCustomerAccount\', CAST(\'false\' AS JSON))
                  WHERE t.`technical_name` = \'ld_proba_job_sheet\' AND x.`config` IS NOT NULL'
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
