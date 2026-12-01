<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Proba\Controller\Admin\ProbaAcl;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Bereich Arbeitsplatz (Zeitstempel ab 1795550000): Rollenvorschläge aus ProbaAcl::ROLES, zurzeit
 * „Proba – Datenprüfung“ mit ld_proba.viewer, .editor und .release (KONZEPT 3.6). Eine Rolle wird nur angelegt,
 * wenn es keine (nicht gelöschte) Rolle mit diesem Namen gibt; vorhandene, auch von Hand angepasste Rollen bleiben
 * unverändert. Keine neuen Tabellen.
 */
class Migration1795550000ProbaRole extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795550000;
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        foreach (ProbaAcl::ROLES as $name => [$description, $keys]) {
            if ($connection->fetchOne('SELECT 1 FROM acl_role WHERE name = ? AND deleted_at IS NULL', [$name]) !== false) {
                continue;
            }
            $connection->insert('acl_role', [
                'id' => Uuid::randomBytes(),
                'name' => $name,
                'description' => $description,
                'privileges' => json_encode(ProbaAcl::expand($keys), \JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
