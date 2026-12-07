<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\QuickCheck;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;

/**
 * Druckangaben aus Mensura (m25-1 a, Store-API 0.9 (4)): Payload `ldMensura.print` bzw. im Konfigurator `detail.print`
 * {sides 1|2|null, white none|partial|full|null, whiteOrder under|over|only|null} (Mensura main 8dc8c41). Je Feld gilt:
 * null, fehlt oder unbekannt = Rückfall (Seiten aus der Farbigkeit `4-4`/`5-5-*`, Weiß unbekannt). `white: none` und
 * null bleiben getrennt. Dazu die Regel `white.missing` (PRUEFREGELN). Reines PHP.
 */
final class PrintSpec
{
    public const WHITE = ['none', 'partial', 'full'];
    public const WHITE_ORDER = ['under', 'over', 'only'];
    public const RULE_WHITE = 'white.missing';
    /** Volltonfarben für Weiß (ohne Groß/klein, Leerzeichen, _ und -); erweiterbar im Prüfprofil `rules.white.missing.names` */
    public const WHITE_NAMES = ['weiss', 'weiß', 'white'];

    /**
     * @return array{sides: ?int, white: ?string, whiteOrder: ?string}|null null, wenn nichts übergeben wurde
     */
    public static function normalize(mixed $print): ?array
    {
        if (!\is_array($print)) {
            return null;
        }
        $sides = $print['sides'] ?? null;

        return [
            'sides' => \in_array($sides, [1, 2, '1', '2'], true) ? (int) $sides : null,
            'white' => \in_array($print['white'] ?? null, self::WHITE, true) ? $print['white'] : null,
            'whiteOrder' => \in_array($print['whiteOrder'] ?? null, self::WHITE_ORDER, true) ? $print['whiteOrder'] : null,
        ];
    }

    /** Seiten je Motiv: `print.sides`, sonst der Rückfall aus der Farbigkeit. */
    public static function sides(?array $print, int $fallback): int
    {
        return ($print['sides'] ?? null) !== null ? (int) $print['sides'] : $fallback;
    }

    /**
     * @param list<string> $spotColors Namen der Volltonfarben im Datenstand
     * @param mixed        $names      Liste aus dem Prüfprofil (rules.white.missing.names), sonst WHITE_NAMES
     */
    public static function hasWhite(array $spotColors, mixed $names = null): bool
    {
        $list = \is_array($names) && $names !== [] ? array_map(static fn ($n): string => self::key((string) $n), $names) : self::WHITE_NAMES;
        foreach ($spotColors as $color) {
            $key = self::key((string) $color);
            foreach ($list as $name) {
                if ($name !== '' && str_contains($key, $name)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * `white.missing` (error) bei Weiß partiell ohne Volltonfarbe Weiß; sonst null (auch bei white none/full/unbekannt).
     *
     * @param array<string, mixed>|null $target  Sollwerte mit `print`
     * @param list<string>              $spotColors
     * @param array<string, mixed>      $rules   Regeln des Prüfprofils
     *
     * @return array<string, mixed>|null
     */
    public static function whiteResult(?array $target, array $spotColors, array $rules, callable $t): ?array
    {
        if (($target['print']['white'] ?? null) !== 'partial') {
            return null;
        }
        $rule = \is_array($rules[self::RULE_WHITE] ?? null) ? $rules[self::RULE_WHITE] : [];
        if (($rule['active'] ?? true) === false || self::hasWhite($spotColors, $rule['names'] ?? null)) {
            return null;
        }

        return QuickCheckService::result(self::RULE_WHITE, CheckResult::ERROR, $t('white.missing'), $t('white.missing.fix'),
            ['spotColors' => array_values($spotColors)], ['white' => 'partial']);
    }

    private static function key(string $name): string
    {
        return mb_strtolower(preg_replace('/[\s_\-]+/u', '', $name) ?? $name);
    }
}
