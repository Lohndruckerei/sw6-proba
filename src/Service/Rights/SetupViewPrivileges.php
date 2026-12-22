<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Rights;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Proba\Controller\Admin\ProbaAcl;
use Psr\Log\LoggerInterface;

/**
 * Leserechte hinter `ld_proba.setup_view` (Ordo-Vertrag 1.50.1, 5.29.2 Punkt 6): Die Administration trägt sie beim Speichern einer
 * Rolle selbst ein; vergibt Ordo (Arbeitsplätze, Nachlauf) oder ein Skript nur den Schlüssel, ergänzt Proba sie hier, damit die
 * Einrichtung nicht mit 403 lädt. Rollen mit `ld_proba.admin` ohne `setup_view` (vor F3 gespeichert) bekommen Schlüssel und
 * Leserechte ebenso, wie beim erneuten Speichern. Nur hinzufügen, nie entfernen.
 */
final class SetupViewPrivileges
{
    public const KEYS = [ProbaAcl::SETUP_VIEW, ProbaAcl::ADMIN];

    /**
     * Fehlende Einträge einer Rolle; leer, wenn sie keinen der Schlüssel hat oder schon alles da ist.
     *
     * @param list<mixed> $current
     *
     * @return list<string>
     */
    public static function missing(array $current): array
    {
        if (array_intersect(self::KEYS, $current) === []) {
            return [];
        }

        return array_values(array_diff(ProbaAcl::expand([ProbaAcl::SETUP_VIEW]), $current));
    }

    /**
     * Ergänzt in allen (bzw. den genannten) Rollen mit einem der Schlüssel die fehlenden Einträge. Schreibt direkt per SQL, damit
     * kein neues `acl_role.written` entsteht. Gibt die Zahl geänderter Rollen zurück. Ein Fehler bei einer Rolle wird geloggt,
     * die übrigen kommen trotzdem dran (Ordo-Vertrag 1.50.3).
     *
     * @param list<string>|null $roleIds Hex-IDs; null = alle Rollen
     */
    public static function complete(Connection $connection, ?array $roleIds = null, ?LoggerInterface $logger = null): int
    {
        $sql = 'SELECT LOWER(HEX(`id`)), `privileges` FROM `acl_role` WHERE (JSON_CONTAINS(`privileges`, :view) OR JSON_CONTAINS(`privileges`, :admin))';
        $params = [
            'view' => json_encode(ProbaAcl::SETUP_VIEW, \JSON_THROW_ON_ERROR),
            'admin' => json_encode(ProbaAcl::ADMIN, \JSON_THROW_ON_ERROR),
        ];
        $types = [];
        if ($roleIds !== null) {
            $roleIds = array_values(array_filter($roleIds, static fn (string $id): bool => preg_match('/^[0-9a-f]{32}$/i', $id) === 1));
            if ($roleIds === []) {
                return 0;
            }
            $sql .= ' AND `id` IN (:ids)';
            $params['ids'] = array_map(static fn (string $id): string => (string) hex2bin($id), $roleIds);
            $types['ids'] = ArrayParameterType::BINARY;
        }

        $changed = 0;
        foreach ($connection->fetchAllKeyValue($sql, $params, $types) as $id => $json) {
            try {
                $current = json_decode((string) $json, true, 512, \JSON_THROW_ON_ERROR);
                if (!\is_array($current)) {
                    continue;
                }
                $missing = self::missing(array_values($current));
                if ($missing === []) {
                    continue;
                }
                $connection->executeStatement(
                    'UPDATE `acl_role` SET `privileges` = :privileges, `updated_at` = NOW(3) WHERE `id` = :id',
                    ['privileges' => json_encode([...array_values($current), ...$missing], \JSON_THROW_ON_ERROR), 'id' => hex2bin((string) $id)],
                );
                ++$changed;
            } catch (\Throwable $e) {
                $logger?->error('Proba: Leserechte zu ld_proba.setup_view für Rolle ' . $id . ' nicht ergänzt: ' . $e->getMessage());
            }
        }

        return $changed;
    }
}
