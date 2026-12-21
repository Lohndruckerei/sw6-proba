<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\QuickCheck;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Analysis\Pdf\ContourScanner;

/**
 * Konturen zählen (PRUEFREGELN 2, Vertrag 0.8/0.8.1, Mensura I8 b): macht aus den Rohdaten des PDF-Lesers
 * (`raw.contours`, je Seite und Farbe) das Feld `contours` {hole, cut} und die Regeln `hole.*` und `cut.count`.
 *
 * - Bohrfarbe nach Namen (HOLE_NAMES, im Prüfprofil unter rules['hole.contour'].names erweiterbar); 100 % Cyan ohne
 *   Namen zählt nicht, gibt nur den Hinweis `hole.cyan_unnamed`
 * - je Motiv gezählt (Vertrag 0.8.2, Benutzer i8-10 a): `pages[]` {page, motif, count} listet jede Seite, Motiv nach
 *   der Reihenfolge der Seiten (bei 4/4 Vorderseite = Motiv, Rückseite motif null); Mensura rechnet Σ je Motiv × Stück.
 *   count = höchste Zahl eines Motivs, nur Anzeige; verschiedene Motive → Info `hole.count_differs`;
 *   offene Stücke → count null + `hole.open`
 * - `hole.count_mismatch` gegen ein festes Bohrbild je Motiv (ein Motiv weicht ab → Hinweis)
 * - Mindestdurchmesser (rules['hole.min_diameter'].threshold, 4 mm) und Toleranz (rules['hole.diameter_mismatch']
 *   .threshold, ± 0,5 mm); Vergleich mit Mensura: Warenkorb `ldMensura.holes`, Konfigurator `configuration.holes`
 *   (Sollwert `holes`, TargetResolver). Kein Anzahlvergleich bei countSource file/pending bzw. source auto.
 *
 * Reines PHP ohne Shopware, damit Schnellprüfung, Warenkorb und Bestellung dieselbe Rechnung nutzen.
 */
final class ContourCheck
{
    /** Bekannte Namen der Bohrfarbe (Benutzer i8-7), Vergleich wie bei der Schneidlinie */
    public const HOLE_NAMES = ['bohrung', 'bohrloch', 'drill', 'hole', 'lochung'];

    public const MIN_DIAMETER = 4.0; // mm (Benutzer i8-1)
    public const TOLERANCE = 0.5; // mm (Benutzer i8-8)
    private const ROUND_TOLERANCE = 0.2; // mm: Breite und Höhe höchstens so weit auseinander

    /** Hinweise, mit denen die Position nach der Bestellung an die Freigabe geht (i8-5 a) */
    public const ORDER_DEVIATIONS = ['hole.count_mismatch', 'hole.diameter_mismatch'];

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed>      $raw      Rohdaten aus FileAnalyzer (kind, failed, spotColors, contours, pageCount)
     * @param array<string, mixed>|null $target   Sollwerte (TargetResolver), u. a. sides und holes
     * @param array<string, mixed>      $profile  wirksames Prüfprofil (contourNames, rules)
     * @param string|null               $cutColor gewählte Schneidlinie (cutContourColor bzw. erkannte Farbe)
     * @param callable(string, array<string, mixed>=): string $t Texte
     *
     * @return array{contours: array{hole: array<string, mixed>|null, cut: array<string, mixed>|null}|null, cutLines: array<string, mixed>|null, results: list<array<string, mixed>>}
     */
    public static function evaluate(array $raw, ?array $target, array $profile, ?string $cutColor, callable $t): array
    {
        $rules = \is_array($profile['rules'] ?? null) ? $profile['rules'] : [];
        $expect = self::expectations($target);
        $results = [];
        $readable = ($raw['kind'] ?? null) === 'vector' && !($raw['failed'] ?? false) && \is_array($raw['contours'] ?? null);

        if (!$readable || ($raw['contours']['truncated'] ?? false)) {
            if ($expect['auto'] || ($readable && self::holeColor($raw, $profile) !== null)) {
                $results[] = self::rule($rules, 'hole.contour', CheckResult::NOT_CHECKED,
                    $t($readable ? 'hole.contour.too_complex' : 'hole.contour.no_pdf'), $t('hole.contour.count.fix'));
            }

            return ['contours' => null, 'cutLines' => null, 'results' => array_values(array_filter($results))];
        }

        $byPage = self::byPage($raw['contours']['pages'] ?? []);
        $pageCount = max(1, (int) ($raw['pageCount'] ?? 1));
        $sides = (int) ($target['sides'] ?? 1) === 2 ? 2 : 1;

        // Bohrungen
        $holeColor = self::holeColor($raw, $profile);
        $hole = null;
        if ($holeColor !== null) {
            [$hole, $sizes, $counts] = self::count($holeColor, $byPage, $pageCount, $sides, true);
            $min = self::threshold($rules, 'hole.min_diameter', self::MIN_DIAMETER);
            $tolerance = self::threshold($rules, 'hole.diameter_mismatch', self::TOLERANCE);
            $diameters = array_map(static fn (array $s): float => round(($s[0] + $s[1]) / 2, 1), $sizes);
            $notRound = array_values(array_filter($sizes, static fn (array $s): bool => abs($s[0] - $s[1]) > self::ROUND_TOLERANCE));
            $listed = array_column($hole['diameters'], 'diameterMm');
            $value = ['count' => $hole['count'], 'diameterMm' => $listed];
            $expected = array_filter(['count' => $expect['count'], 'diameterMm' => $expect['diameterMm']], static fn ($v): bool => $v !== null);

            if ($hole['count'] !== null) {
                $results[] = self::rule($rules, 'hole.contour', CheckResult::OK, $t('hole.contour.ok', [
                    'count' => $hole['count'], 'name' => $holeColor, 'd' => self::list(array_values(array_unique(array_map(self::n(...), $listed)))),
                ]), null, $value, $expected !== [] ? $expected : null);
            } else {
                $results[] = self::rule($rules, 'hole.contour', CheckResult::NOT_CHECKED, $t('hole.contour.uncounted', ['name' => $holeColor]), $t('hole.contour.count.fix'), $value);
            }
            if ($hole['open'] > 0) {
                $results[] = self::rule($rules, 'hole.open', CheckResult::WARNING, $t('hole.open', ['n' => $hole['open']]), $t('hole.open.fix'), $hole['open']);
            }
            if (self::filled($holeColor, $byPage) > 0) {
                $results[] = self::rule($rules, 'hole.filled', CheckResult::WARNING, $t('hole.filled'), $t('hole.filled.fix'));
            }
            if ($notRound !== []) {
                $results[] = self::rule($rules, 'hole.not_round', CheckResult::WARNING, $t('hole.not_round', ['w' => self::n($notRound[0][0]), 'h' => self::n($notRound[0][1])]), $t('hole.not_round.fix'));
            }
            if ($diameters !== [] && min($diameters) < $min) {
                $results[] = self::rule($rules, 'hole.min_diameter', CheckResult::ERROR, $t('hole.min_diameter', ['d' => self::n(min($diameters)), 'min' => self::n($min)]),
                    $t('hole.min_diameter.fix', ['min' => self::n($min)]), min($diameters), $min);
            }
            if ($expect['diameterMm'] !== null && $diameters !== []) {
                $off = array_values(array_filter($diameters, static fn (float $d): bool => abs($d - $expect['diameterMm']) > $tolerance + 1e-9));
                if ($off !== []) {
                    $results[] = self::rule($rules, 'hole.diameter_mismatch', CheckResult::WARNING,
                        $t('hole.diameter_mismatch', ['d' => self::list(array_values(array_unique(array_map(self::n(...), $off)))), 'e' => self::n($expect['diameterMm'])]),
                        $t('hole.diameter_mismatch.fix', ['e' => self::n($expect['diameterMm'])]), $off[0], $expect['diameterMm']);
                }
            }
            $off = $expect['count'] !== null && $hole['count'] !== null ? self::motifsOff($counts, $expect['count']) : [];
            if ($off !== []) {
                $results[] = self::rule($rules, 'hole.count_mismatch', CheckResult::WARNING, \count(array_unique($counts)) > 1
                    ? $t('hole.count_mismatch.motif', ['motifs' => self::list(array_keys($off)), 'list' => self::list(array_values($off)), 'e' => $expect['count']])
                    : $t('hole.count_mismatch', ['count' => $hole['count'], 'e' => $expect['count']]),
                    $t('hole.count_mismatch.fix'), array_values($off)[0], $expect['count']);
            }
            if (\count(array_unique($counts)) > 1) {
                $results[] = self::rule($rules, 'hole.count_differs', CheckResult::OK, $t('hole.count_differs', ['list' => self::list(array_values($counts)), 'count' => max($counts)]),
                    null, array_values($counts));
            }
            $hole['warnings'] = array_values(array_unique(array_column(array_filter($results, static fn (?array $r): bool => $r !== null && $r['status'] !== CheckResult::OK && $r['key'] !== 'hole.contour'), 'key')));
        } elseif ($expect['auto']) {
            $results[] = self::rule($rules, 'hole.contour', CheckResult::ERROR, $t('hole.contour.missing'), $t('hole.contour.missing.fix'));
        }
        if ($holeColor === null && ($expect['auto'] || $expect['holes'])) {
            [$cyan] = self::count(ContourScanner::CYAN, $byPage, $pageCount, $sides, false);
            if ($cyan['closed'] > 0) {
                $results[] = self::rule($rules, 'hole.cyan_unnamed', CheckResult::OK, $t('hole.cyan_unnamed', ['n' => $cyan['closed']]), $t('hole.cyan_unnamed.fix'), $cyan['closed']);
            }
        }

        // Schneidlinie: gewählte bzw. erkannte Farbe, sonst genau ein bekannter Name
        $cut = null;
        $cutColor ??= self::cutColor($raw, $profile);
        if ($cutColor !== null && \in_array($cutColor, array_column($raw['spotColors'] ?? [], 'name'), true)) {
            [$cut] = self::count($cutColor, $byPage, $pageCount, $sides, false);
            $cut['warnings'] = [];
            $cutFilled = self::filled($cutColor, $byPage);
            if ($cut['closed'] === 0 && $cut['open'] === 0) {
                // PT-5: die Farbe ist da, aber ohne Linie (z. B. als Fläche angelegt): der Plotter hätte nichts zu fahren
                $results[] = self::rule($rules, 'cut.count', CheckResult::ERROR, $t($cutFilled > 0 ? 'cut.filled' : 'cut.none', ['name' => $cutColor]), $t('cut.none.fix', ['name' => $cutColor]), 0);
            } elseif ($cutFilled > 0) {
                $results[] = self::rule($rules, 'cut.filled', CheckResult::WARNING, $t('cut.filled.some', ['name' => $cutColor]), $t('cut.none.fix', ['name' => $cutColor]), $cutFilled);
            }
            $results[] = $cut['closed'] + $cut['open'] === 0 ? null : self::rule($rules, 'cut.count', CheckResult::OK, $cut['count'] !== null
                ? $t($cut['count'] === 1 ? 'cut.count.one' : 'cut.count', ['count' => $cut['count'], 'name' => $cutColor])
                : $t('cut.count.open', ['closed' => $cut['closed'], 'open' => $cut['open'], 'name' => $cutColor]), null, $cut['count']);
        }

        return ['contours' => ['hole' => $hole, 'cut' => $cut], 'cutLines' => self::cutLines($raw, $profile, $cutColor), 'results' => array_values(array_filter($results))];
    }

    /**
     * Linien der Schneidlinie für die Vorschau (Vertrag 0.9.6): je Volltonfarbe, die als Schneidlinie in Frage kommt
     * (gewählte bzw. erkannte Farbe zuerst, dazu bis zu vier Volltonfarben ohne Bohrfarbe), die Linien in mm, Ursprung links oben
     * am Endformat. Nur Anzeige, nie für Zählung oder Preis. null ohne Linien.
     *
     * @param array<string, mixed> $raw
     * @param array<string, mixed> $profile
     *
     * @return array{truncated: bool, colors: array<string, list<array{page: int, closed: bool, points: list<array{0: float, 1: float}>}>>}|null
     */
    private static function cutLines(array $raw, array $profile, ?string $cutColor): ?array
    {
        if (($raw['kind'] ?? null) !== 'vector' || !\is_array($raw['contours']['pages'] ?? null)) {
            return null;
        }
        $spots = array_values(array_filter(array_column($raw['spotColors'] ?? [], 'name'), static fn ($n): bool => \is_string($n) && !self::isHoleName($n, $profile)));
        $cutColor ??= self::cutColor($raw, $profile);
        // die Schneidlinie zuerst; die Vorschau wählt je nach gewählter Farbe (cutContour.selected)
        $wanted = \array_slice(array_values(array_unique(array_merge($cutColor !== null ? [$cutColor] : [], $spots))), 0, 4);
        $colors = [];
        foreach ($raw['contours']['pages'] as $page) {
            foreach ((array) ($page['colors'] ?? []) as $entry) {
                if (!\is_array($entry) || !\in_array($entry['color'] ?? null, $wanted, true)) {
                    continue;
                }
                foreach ((array) ($entry['lines'] ?? []) as $line) {
                    $colors[(string) $entry['color']][] = ['page' => (int) ($page['page'] ?? 1), 'closed' => (bool) ($line['closed'] ?? false), 'points' => $line['points']];
                }
            }
        }

        return $colors === [] ? null : ['truncated' => (bool) ($raw['contours']['truncated'] ?? false), 'colors' => $colors];
    }

    /**
     * Abweichungen der Bohrungen gegen die Bestellung (nach der Bestellung → Freigabe, i8-5 a).
     *
     * @param array<string, mixed>|null $hole   contours.hole aus dem Payload
     * @param array<string, mixed>|null $target Sollwerte mit holes
     * @param array<string, mixed>      $rules  Regeln des Prüfprofils
     *
     * @return list<string> Schlüssel aus ORDER_DEVIATIONS
     */
    public static function deviations(?array $hole, ?array $target, array $rules = []): array
    {
        if ($hole === null) {
            return [];
        }
        $expect = self::expectations($target);
        $found = [];
        $count = $hole['count'] ?? null;
        if (\is_int($count) && $expect['count'] !== null && self::motifsOff(self::motifCounts($hole), $expect['count']) !== [] && self::enabled($rules, 'hole.count_mismatch')) {
            $found[] = 'hole.count_mismatch';
        }
        $tolerance = self::threshold($rules, 'hole.diameter_mismatch', self::TOLERANCE);
        if ($expect['diameterMm'] !== null && self::enabled($rules, 'hole.diameter_mismatch')) {
            foreach ((array) ($hole['diameters'] ?? []) as $d) {
                if (\is_array($d) && is_numeric($d['diameterMm'] ?? null) && abs((float) $d['diameterMm'] - $expect['diameterMm']) > $tolerance + 1e-9) {
                    $found[] = 'hole.diameter_mismatch';
                    break;
                }
            }
        }

        return $found;
    }

    /**
     * Sollwerte für die Bohrungen, tolerant gelesen (fehlt etwas, wird nur gezählt):
     * - Warenkorb: `ldMensura.holes` {pattern, perPiece, countSource, diameterMm} – keine Anzahl bei file/pending
     * - Konfigurator: `configuration.holes` {count, source, diameterMm} – keine Anzahl bei source auto
     *
     * @param array<string, mixed>|null $target
     *
     * @return array{holes: bool, auto: bool, count: int|null, diameterMm: float|null}
     */
    public static function expectations(?array $target): array
    {
        $holes = \is_array($target['holes'] ?? null) ? $target['holes'] : null;
        if ($holes === null) {
            return ['holes' => false, 'auto' => false, 'count' => null, 'diameterMm' => null];
        }
        $countSource = \is_string($holes['countSource'] ?? null) ? $holes['countSource'] : null;
        $auto = \in_array($countSource, ['file', 'pending'], true)
            || ($countSource === null && ($holes['source'] ?? null) === 'auto');
        $count = $countSource !== null ? ($holes['perPiece'] ?? null) : ($holes['count'] ?? null);
        $diameter = $holes['diameterMm'] ?? null;

        return [
            'holes' => ($holes['pattern'] ?? null) !== 'none',
            'auto' => $auto,
            'count' => !$auto && is_numeric($count) && (int) $count >= 0 ? (int) $count : null,
            'diameterMm' => is_numeric($diameter) && (float) $diameter > 0 ? (float) $diameter : null,
        ];
    }

    /**
     * @param array<string, mixed> $profile
     *
     * @return list<string> normalisierte Namen der Bohrfarbe (Vorgabe + Prüfprofil)
     */
    public static function holeNames(array $profile): array
    {
        $extra = $profile['rules']['hole.contour']['names'] ?? [];
        $names = array_merge(self::HOLE_NAMES, \is_array($extra) ? array_filter($extra, 'is_string') : []);

        return array_values(array_unique(array_map(self::normalize(...), $names)));
    }

    public static function isHoleName(string $name, array $profile): bool
    {
        return \in_array(self::normalize($name), self::holeNames($profile), true);
    }

    /**
     * Wie beim Erkennen der Schneidlinie: ohne Groß-/Kleinschreibung und Leerzeichen.
     */
    public static function normalize(string $name): string
    {
        return strtolower(preg_replace('/\s+/', '', $name) ?? $name);
    }

    /**
     * @param array<string, mixed> $raw
     * @param array<string, mixed> $profile
     */
    private static function holeColor(array $raw, array $profile): ?string
    {
        foreach (array_column($raw['spotColors'] ?? [], 'name') as $name) {
            if (\is_string($name) && self::isHoleName($name, $profile)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $raw
     * @param array<string, mixed> $profile
     */
    private static function cutColor(array $raw, array $profile): ?string
    {
        $known = array_map(self::normalize(...), \is_array($profile['contourNames'] ?? null) ? $profile['contourNames'] : ContourNames::DEFAULT);
        $matches = array_values(array_filter(array_column($raw['spotColors'] ?? [], 'name'),
            static fn ($n): bool => \is_string($n) && \in_array(self::normalize($n), $known, true) && !self::isHoleName($n, $profile)));

        return \count($matches) === 1 ? $matches[0] : null;
    }

    /**
     * @param mixed $pages raw.contours.pages
     *
     * @return array<int, array<string, array<string, mixed>>> Seite → Farbe → Eintrag
     */
    private static function byPage(mixed $pages): array
    {
        $map = [];
        foreach (\is_array($pages) ? $pages : [] as $page) {
            foreach ((array) ($page['colors'] ?? []) as $entry) {
                if (\is_array($entry) && isset($entry['color'])) {
                    $map[(int) ($page['page'] ?? 0)][(string) $entry['color']] = $entry;
                }
            }
        }

        return $map;
    }

    /**
     * Zählung einer Farbe (upload.schema.json $defs/contourCount) plus alle Maße der Vorderseiten und die Zahl je Motiv.
     *
     * @param array<int, array<string, array<string, mixed>>> $byPage
     *
     * @return array{0: array<string, mixed>, 1: list<array{0: float, 1: float}>, 2: array<int, int>} [2]: Motiv → Zahl
     */
    private static function count(string $color, array $byPage, int $pageCount, int $sides, bool $diameters): array
    {
        $closed = 0;
        $open = 0;
        foreach ($byPage as $colors) {
            if (isset($colors[$color])) {
                $closed += (int) $colors[$color]['closed'];
                $open += (int) $colors[$color]['open'];
            }
        }
        // jede Seite mit ihrem Motiv (0.8.2): Reihenfolge der Seiten, bei 4/4 Vorder- und Rückseite je Motiv
        $pages = [];
        $last = max([$pageCount, ...array_keys($byPage)]);
        for ($page = 1; $page <= $last; ++$page) {
            $front = $sides === 1 || $page % 2 === 1;
            $pages[] = ['page' => $page, 'motif' => $front ? intdiv($page - 1, $sides) + 1 : null, 'count' => (int) ($byPage[$page][$color]['closed'] ?? 0)];
        }
        // je Stück: Vorderseiten (bei 4/4 jede zweite Seite), je Motiv eine Zahl
        $counts = [];
        $sizes = [];
        $first = null;
        for ($page = 1; $page <= $last; $page += $sides) {
            $entry = $byPage[$page][$color] ?? null;
            $counts[intdiv($page - 1, $sides) + 1] = (int) ($entry['closed'] ?? 0);
            foreach ((array) ($entry['sizes'] ?? []) as $size) {
                if (\is_array($size) && \count($size) === 2) {
                    $sizes[] = [(float) $size[0], (float) $size[1]];
                    $first ??= $page;
                }
            }
        }
        $result = [
            'count' => $open > 0 ? null : ($counts === [] ? 0 : max($counts)),
            'color' => $color === ContourScanner::CYAN ? null : $color,
            'closed' => $closed,
            'open' => $open,
            'pages' => $pages,
        ];
        if ($diameters) {
            $result['diameters'] = [];
            foreach ((array) ($byPage[$first ?? 0][$color]['sizes'] ?? []) as $size) {
                $result['diameters'][] = [
                    'diameterMm' => round(((float) $size[0] + (float) $size[1]) / 2, 1),
                    'round' => abs((float) $size[0] - (float) $size[1]) <= self::ROUND_TOLERANCE + 1e-9,
                    'page' => $first,
                ];
            }
        }
        $result['warnings'] = [];

        return [$result, $sizes, $counts];
    }

    /**
     * Zahl je Motiv aus `contours.hole` (Payload): `pages[].motif` (0.8.2), ohne Motiv die Reihenfolge der Einträge,
     * ohne `pages` die eine Zahl `count`.
     *
     * @param array<string, mixed> $hole
     *
     * @return array<int, int> Motiv → Zahl
     */
    public static function motifCounts(array $hole): array
    {
        $counts = [];
        $pages = \is_array($hole['pages'] ?? null) ? $hole['pages'] : [];
        $withMotif = array_filter($pages, static fn ($p): bool => \is_array($p) && \array_key_exists('motif', $p));
        foreach ($pages as $i => $p) {
            if (!\is_array($p) || !is_numeric($p['count'] ?? null)) {
                continue;
            }
            $motif = $withMotif !== [] ? ($p['motif'] ?? null) : $i + 1;
            if (is_numeric($motif) && (int) $motif >= 1) {
                $counts[(int) $motif] = max($counts[(int) $motif] ?? 0, (int) $p['count']);
            }
        }
        if ($counts === [] && is_numeric($hole['count'] ?? null)) {
            $counts[1] = (int) $hole['count'];
        }
        ksort($counts);

        return $counts;
    }

    /**
     * @param array<int, int> $counts Motiv → Zahl
     *
     * @return array<int, int> Motive, deren Zahl vom festen Bohrbild abweicht
     */
    private static function motifsOff(array $counts, int $expected): array
    {
        return array_filter($counts, static fn (int $c): bool => $c !== $expected);
    }

    /**
     * @param array<int, array<string, array<string, mixed>>> $byPage
     */
    private static function filled(string $color, array $byPage): int
    {
        $filled = 0;
        foreach ($byPage as $colors) {
            $filled += (int) ($colors[$color]['filled'] ?? 0);
        }

        return $filled;
    }

    /**
     * Ergebnis mit den Einstellungen des Prüfprofils: aus (enabled false) → keins, Schwere warning/error umstellbar.
     *
     * @param array<string, mixed> $rules
     *
     * @return array<string, mixed>|null
     */
    private static function rule(array $rules, string $key, string $status, string $message, ?string $fix = null, mixed $value = null, mixed $expected = null): ?array
    {
        if (!self::enabled($rules, $key)) {
            return null;
        }
        $severity = $rules[$key]['severity'] ?? null;
        if (\in_array($status, [CheckResult::WARNING, CheckResult::ERROR], true) && \in_array($severity, [CheckResult::WARNING, CheckResult::ERROR], true)) {
            $status = $severity;
        }

        return QuickCheckService::result($key, $status, $message, $fix, $value, $expected);
    }

    /**
     * @param array<string, mixed> $rules
     */
    private static function enabled(array $rules, string $key): bool
    {
        return ($rules[$key]['enabled'] ?? true) !== false;
    }

    /**
     * @param array<string, mixed> $rules
     */
    private static function threshold(array $rules, string $key, float $default): float
    {
        $value = $rules[$key]['threshold'] ?? null;

        return is_numeric($value) && (float) $value >= 0 ? (float) $value : $default;
    }

    /**
     * @param list<int|string> $values
     */
    private static function list(array $values): string
    {
        return implode(', ', array_map('strval', $values));
    }

    private static function n(float|int $value): string
    {
        $rounded = round((float) $value, 1);

        return floor($rounded) === $rounded ? (string) (int) $rounded : str_replace('.', ',', (string) $rounded);
    }
}
