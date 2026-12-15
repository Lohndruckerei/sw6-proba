<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Station;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Service\Payment\PaymentHoldRules;
use Lohndruckerei\Proba\Service\Workflow\ArtworkQueryService;

/**
 * Stationen Stufe 5 (Ordo-Vertrag 1.25, admin-api.md 5.16.4; DESIGN 7.20/7.23): Probas Kacheln für die Startseiten, rein funktional.
 *
 * Rollengruppe `artwork`, drei Kennzahlen:
 * - `proba.to_check` „zu prüfen“: Bereich Prüfung (automatische Prüfung, manuelle Prüfung, in Arbeit)
 * - `proba.waiting_customer` „wartet auf Kunde“: Bereich Ausgang (Fehlermeldung, Rückfrage, Korrekturabzug)
 * - `proba.overdue` „überfällig“: Liefertermin der Position (`ldDeliveryDate`) vor heute, über alle offenen Bereiche; `err` bei
 *   überfälligen, `warn` bei nur heute fälligen; Abschnitt „Braucht Aufmerksamkeit“, sobald etwas überfällig ist
 * Je eigener Station hängt zusätzlich eine Kachel „überfällig“ bzw. „heute fällig“ an der Zählerkachel, aber nur, wenn es dort etwas gibt.
 * Bereiche wie im Arbeitsplatz (ArtworkQueryService::AREAS): angehaltene Positionen (Zahlungstor) und offene Anfragen von außen
 * zählen im Eingang; Übergebene zählen nicht. Texte sind Snippet-Schlüssel (die Startseite übersetzt sie).
 */
final class HomeTileRules
{
    public const EVENT = 'ordo.home_tiles.collect';
    public const ROLE_GROUP = 'artwork';
    public const PRIVILEGE = 'ld_proba.viewer';

    public const TILE_TO_CHECK = 'proba.to_check';
    public const TILE_WAITING = 'proba.waiting_customer';
    public const TILE_OVERDUE = 'proba.overdue';
    public const TILE_STATION = 'proba.station_due';

    /** Offene Bereiche (ohne Archiv) in der Reihenfolge des Arbeitsplatzes */
    public const AREAS = ['eingang', 'pruefung', 'ausgang', 'freigabe'];

    private const CHECK_TYPE = 'proba.check';

    private function __construct()
    {
    }

    /** Status, die die Abfrage lesen muss (Übergebene nur mit Zahlungstor oder Anfrage, wie im Arbeitsplatz) */
    public static function activeStatuses(): array
    {
        $statuses = [];
        foreach (ArtworkQueryService::AREAS as $area => $list) {
            foreach ($list as $status) {
                if ($status !== ArtworkStatus::RELEASED) {
                    $statuses[] = $status;
                }
            }
        }

        return $statuses;
    }

    /** Bereich einer Station: eigener Typ (`proba.*`) oder Station „Liste“ des Proba-Arbeitsplatzes; sonst null */
    public static function stationArea(array $station): ?string
    {
        $type = (string) ($station['typeKey'] ?? '');
        foreach (StationRules::STEPS as [$stepType, $area]) {
            if ($type === $stepType) {
                return $area;
            }
        }
        $prefix = 'list:' . StationRules::WORKSPACE_ROUTE . '/';
        if (str_starts_with($type, $prefix)) {
            $area = substr($type, \strlen($prefix));

            return \in_array($area, self::AREAS, true) ? $area : null;
        }

        return null;
    }

    /**
     * Eigene Stationen der Startseite (Plugin `proba` und ein offener Bereich).
     *
     * @param list<array<string, mixed>> $stations getStations()
     *
     * @return list<array<string, mixed>> mit zusätzlich `area`
     */
    public static function ownStations(array $stations): array
    {
        $own = [];
        foreach ($stations as $station) {
            if (!\is_array($station) || ($station['plugin'] ?? null) !== StationRules::PLUGIN || !\is_string($station['id'] ?? null)) {
                continue;
            }
            $area = self::stationArea($station);
            if ($area !== null) {
                $own[] = $station + ['area' => $area];
            }
        }

        return $own;
    }

    /** Bereich einer Position; null = zählt nicht (übergeben ohne Zahlungstor/Anfrage, unbekannt) */
    public static function rowArea(string $status, ?array $paymentHold, ?array $externalRequest): ?string
    {
        if (PaymentHoldRules::active($paymentHold) || StationRules::openRequest($externalRequest) !== null) {
            return 'eingang';
        }
        if ($status === ArtworkStatus::RELEASED) {
            return null;
        }
        $area = ArtworkQueryService::areaOf($status);

        return \in_array($area, self::AREAS, true) ? $area : null;
    }

    /** `overdue`, `today` oder `normal` gegen das Datum „heute“ (Y-m-d, Zeitzone der Startseite) */
    public static function urgency(?string $due, string $today): string
    {
        if ($due === null || preg_match('/^\d{4}-\d{2}-\d{2}/', $due) !== 1) {
            return 'normal';
        }
        $day = substr($due, 0, 10);

        return $day < $today ? 'overdue' : ($day === $today ? 'today' : 'normal');
    }

    /**
     * Zählen in einem Durchgang über die Zeilen der einen Abfrage.
     *
     * @param list<array<string, mixed>> $rows        `status`, `checkProfileId`, `paymentHold`, `externalRequest` (Arrays oder null), `due`
     * @param list<array<string, mixed>> $ownStations ownStations()
     *
     * @return array{areas: array<string, array{total: int, overdue: int, today: int}>, stations: array<string, array{total: int, overdue: int, today: int}>}
     */
    public static function tally(array $rows, string $today, array $ownStations = []): array
    {
        $zero = ['total' => 0, 'overdue' => 0, 'today' => 0];
        $areas = array_fill_keys(self::AREAS, $zero);
        $checkStations = array_values(array_filter($ownStations, static fn (array $s): bool => ($s['typeKey'] ?? null) === self::CHECK_TYPE));
        $checkTally = [];
        foreach ($rows as $row) {
            $area = self::rowArea((string) ($row['status'] ?? ''), self::arr($row['paymentHold'] ?? null), self::arr($row['externalRequest'] ?? null));
            if ($area === null) {
                continue;
            }
            $urgency = self::urgency(\is_string($row['due'] ?? null) ? $row['due'] : null, $today);
            self::count($areas[$area], $urgency);
            if ($area === 'pruefung' && $checkStations !== []) {
                $profile = \is_string($row['checkProfileId'] ?? null) && $row['checkProfileId'] !== '' ? $row['checkProfileId'] : null;
                foreach (StationRules::checkStations($profile, $checkStations) as $stationId) {
                    $checkTally[$stationId] ??= $zero;
                    self::count($checkTally[$stationId], $urgency);
                }
            }
        }
        $stations = [];
        foreach ($ownStations as $station) {
            $id = (string) $station['id'];
            $stations[$id] = ($station['typeKey'] ?? null) === self::CHECK_TYPE ? ($checkTally[$id] ?? $zero) : $areas[$station['area']];
        }

        return ['areas' => $areas, 'stations' => $stations];
    }

    /**
     * Kennzahlen der Rolle (ohne Station).
     *
     * @param array{areas: array<string, array{total: int, overdue: int, today: int}>} $tally
     *
     * @return list<array{tile: array<string, mixed>, section: string}>
     */
    public static function tiles(array $tally): array
    {
        $areas = $tally['areas'];
        $overdue = array_sum(array_column($areas, 'overdue'));
        $today = array_sum(array_column($areas, 'today'));

        $rows = [];
        foreach (self::AREAS as $area) {
            if ($areas[$area]['overdue'] > 0) {
                $rows[] = ['label' => 'ld-proba.workspace.areas.' . $area . '.title', 'value' => $areas[$area]['overdue'],
                    'to' => self::to($area, 'overdue')];
            }
        }
        if ($today > 0) {
            $rows[] = ['label' => 'ld-proba.home.dueToday', 'value' => $today, 'to' => self::to(self::busiest($areas, 'today'), 'today')];
        }

        return [
            ['section' => 'metrics', 'tile' => self::tile(self::TILE_TO_CHECK, 'ld-proba.home.toCheck', 'regular-search', $areas['pruefung']['total'],
                $areas['pruefung']['overdue'] > 0 ? 'warn' : 'ok', 'ld-proba.home.toCheckHint', self::to('pruefung'), 10, self::dueRows($areas['pruefung'], 'pruefung'))],
            ['section' => 'metrics', 'tile' => self::tile(self::TILE_WAITING, 'ld-proba.home.waitingCustomer', 'regular-user', $areas['ausgang']['total'],
                $areas['ausgang']['overdue'] > 0 ? 'warn' : 'ok', 'ld-proba.home.waitingCustomerHint', self::to('ausgang'), 20, self::dueRows($areas['ausgang'], 'ausgang'))],
            ['section' => $overdue > 0 ? 'attention' : 'metrics', 'tile' => self::tile(self::TILE_OVERDUE, 'ld-proba.home.overdue', 'regular-clock', $overdue,
                $overdue > 0 ? 'err' : ($today > 0 ? 'warn' : 'ok'), 'ld-proba.home.overdueHint',
                $overdue > 0 ? self::to(self::busiest($areas, 'overdue'), 'overdue') : ($today > 0 ? self::to(self::busiest($areas, 'today'), 'today') : null),
                5, $rows)],
        ];
    }

    /**
     * Kachel je eigener Station (hängt an der Zählerkachel): „überfällig“ (err) bzw. „heute fällig“ (warn), nur wenn es etwas gibt.
     *
     * @param list<array<string, mixed>> $ownStations
     * @param array{stations: array<string, array{total: int, overdue: int, today: int}>} $tally
     *
     * @return list<array{stationId: string, tile: array<string, mixed>}>
     */
    public static function stationTiles(array $ownStations, array $tally): array
    {
        $result = [];
        foreach ($ownStations as $station) {
            $id = (string) $station['id'];
            $count = $tally['stations'][$id] ?? null;
            if ($count === null || ($count['overdue'] === 0 && $count['today'] === 0)) {
                continue;
            }
            $late = $count['overdue'] > 0;
            $to = self::to((string) $station['area'], $late ? 'overdue' : 'today');
            $result[] = ['stationId' => $id, 'tile' => self::tile(self::TILE_STATION, $late ? 'ld-proba.home.overdue' : 'ld-proba.home.dueToday',
                'regular-clock', $late ? $count['overdue'] : $count['today'], $late ? 'err' : 'warn', null, $to, 5)];
        }

        return $result;
    }

    /**
     * ★-Widgets der Datenprüfung für `addWidget` (Ordo 1.32, 5.20.2): „Zu prüfen“ und „Wartet auf Kunden“. Der Schlüssel entspricht dem der
     * Kachel (`proba.to_check`, `proba.waiting_customer`), damit `wants()` und die Zahlen dieselben bleiben. Texte fertig in der Benutzersprache.
     *
     * @return list<array<string, mixed>>
     */
    public static function widgets(string $locale): array
    {
        $de = !str_starts_with($locale, 'en');

        return [
            [
                'key' => self::TILE_TO_CHECK, 'plugin' => StationRules::PLUGIN, 'area' => 'artwork',
                'label' => $de ? 'Zu prüfen' : 'To check',
                'description' => $de ? 'Druckdaten, die auf die Prüfung warten. Klick öffnet die Liste „Prüfen“.' : 'Print files waiting for the check. Click opens the “Check” list.',
                'size' => 'S', 'sizes' => ['S', 'M'], 'standard' => true, 'privilege' => self::PRIVILEGE, 'order' => 10,
                'to' => self::to('pruefung'),
            ],
            [
                'key' => self::TILE_WAITING, 'plugin' => StationRules::PLUGIN, 'area' => 'artwork',
                'label' => $de ? 'Wartet auf Kunden' : 'Waiting for customer',
                'description' => $de ? 'Fehlermeldung, Rückfrage oder Korrekturabzug beim Kunden. Klick öffnet die Liste „Kundenfreigabe“.' : 'Error report, question or proof with the customer. Click opens the “Customer approval” list.',
                'size' => 'S', 'sizes' => ['S', 'M'], 'standard' => true, 'privilege' => self::PRIVILEGE, 'order' => 20,
                'to' => self::to('ausgang'),
            ],
        ];
    }

    /** Ziel in Probas Arbeitsplatz (Admin-Route, Filter wie die Hinweise der Glocke) */
    public static function to(string $area, ?string $urgency = null): array
    {
        return ['name' => StationRules::WORKSPACE_ROUTE, 'params' => ['area' => $area], 'query' => $urgency !== null ? ['urgency' => $urgency] : (object) []];
    }

    /** @param array<string, array{total: int, overdue: int, today: int}> $areas */
    private static function busiest(array $areas, string $field): string
    {
        $best = 'pruefung';
        $max = -1;
        foreach (self::AREAS as $area) {
            if ($areas[$area][$field] > $max) {
                [$best, $max] = [$area, $areas[$area][$field]];
            }
        }

        return $best;
    }

    /** @param array{total: int, overdue: int, today: int} $count */
    private static function dueRows(array $count, string $area): array
    {
        $rows = [];
        if ($count['overdue'] > 0) {
            $rows[] = ['label' => 'ld-proba.home.overdue', 'value' => $count['overdue'], 'to' => self::to($area, 'overdue')];
        }
        if ($count['today'] > 0) {
            $rows[] = ['label' => 'ld-proba.home.dueToday', 'value' => $count['today'], 'to' => self::to($area, 'today')];
        }

        return $rows;
    }

    private static function tile(string $key, string $label, string $icon, int $value, string $state, ?string $hint, ?array $to, int $order, array $rows = []): array
    {
        return array_filter([
            'key' => $key,
            'plugin' => StationRules::PLUGIN,
            'label' => $label,
            'icon' => $icon,
            'value' => $value,
            'format' => 'number',
            'state' => $state,
            'hint' => $hint,
            'rows' => $rows,
            'to' => $to,
            'privilege' => self::PRIVILEGE,
            'order' => $order,
        ], static fn ($v): bool => $v !== null && $v !== []);
    }

    /** @param array{total: int, overdue: int, today: int} $count */
    private static function count(array &$count, string $urgency): void
    {
        ++$count['total'];
        if ($urgency === 'overdue') {
            ++$count['overdue'];
        } elseif ($urgency === 'today') {
            ++$count['today'];
        }
    }

    private static function arr(mixed $value): ?array
    {
        if (\is_string($value)) {
            $value = json_decode($value, true);
        }

        return \is_array($value) ? $value : null;
    }
}
