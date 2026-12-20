<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

/**
 * Sicherheitsabstand (PRUEFREGELN 2, `safety.margin`, Prüftest PT-4, Benutzer 20.12.: Warnung mit Bestätigung, in der
 * Vorschau markiert). Ghostscript `txtwrite` liefert je Seite die Textzeilen mit Rahmen (pt, Ursprung links oben,
 * Grundlinie). Hier wird gerechnet, wie nah Text an die Schnittkante (Endformat) kommt. Nur Text: Bilder und Flächen
 * dürfen bis in den Beschnitt laufen, Texte in Pfaden sieht txtwrite nicht. Rein funktional, ohne Ghostscript testbar.
 */
final class SafetyMargin
{
    private const PT_TO_MM = 25.4 / 72;
    /** Höhe über der Grundlinie (Versalhöhe etwa 0,72 der Schriftgröße) und Gesamthöhe der Zeile */
    private const ASCENT = 0.75;
    private const HEIGHT = 0.95;
    /** Nur Zeilen, die näher als so viele mm an der Schnittkante liegen, werden festgehalten (Größe der Analyse) */
    public const KEEP_MM = 15.0;
    private const MAX_SPANS = 200;

    private function __construct()
    {
    }

    /**
     * Textzeilen nahe der Schnittkante, nach Abstand aufsteigend.
     *
     * @param string                     $xml      Ausgabe von `-sDEVICE=txtwrite -dTextFormat=0`
     * @param list<array<string, mixed>> $pageList Seiten mit trimMm und bleedMm
     *
     * @return list<array{page: int, distanceMm: float, x: float, y: float, width: float, height: float}> Rahmen in mm, Ursprung links oben am Endformat
     */
    public static function nearSpans(string $xml, array $pageList): array
    {
        $found = [];
        if (preg_match_all('~<page>(.*?)</page>~s', $xml, $pages) === 0) {
            return [];
        }
        foreach ($pages[1] as $index => $body) {
            $info = self::info($pageList, $index);
            if ($info === null || preg_match_all('~<span bbox="([-\d.]+) ([-\d.]+) ([-\d.]+) ([-\d.]+)"[^>]*size="([\d.]+)"~', $body, $spans, PREG_SET_ORDER) === 0) {
                continue;
            }
            [$width, $height, $bleed] = $info;
            foreach ($spans as $s) {
                $x0 = (float) $s[1] * self::PT_TO_MM;
                $x1 = (float) $s[3] * self::PT_TO_MM;
                $baseline = (float) $s[4] * self::PT_TO_MM;
                $size = (float) $s[5] * self::PT_TO_MM;
                $top = $baseline - $size * self::ASCENT;
                $distance = min($x0 - $bleed['left'], $width - $x1 - $bleed['right'], $top - $bleed['top'], $height - $baseline - $bleed['bottom']);
                if ($distance < self::KEEP_MM) {
                    $found[] = ['page' => $index + 1, 'distanceMm' => round($distance, 1), 'x' => round($x0 - $bleed['left'], 1), 'y' => round($top - $bleed['top'], 1),
                        'width' => round($x1 - $x0, 1), 'height' => round($size * self::HEIGHT, 1)];
                }
            }
        }
        usort($found, static fn (array $a, array $b): int => $a['distanceMm'] <=> $b['distanceMm']);

        return \array_slice($found, 0, self::MAX_SPANS);
    }

    /**
     * @param list<array<string, mixed>> $pageList
     *
     * @return array{0: float, 1: float, 2: array{top: float, right: float, bottom: float, left: float}}|null Seitenbreite, -höhe (mm, mit Beschnitt), Beschnitt
     */
    private static function info(array $pageList, int $index): ?array
    {
        $page = $pageList[$index] ?? null;
        if (!\is_array($page) || !is_numeric($page['trimMm']['width'] ?? null) || !is_numeric($page['trimMm']['height'] ?? null)) {
            return null;
        }
        $b = \is_array($page['bleedMm'] ?? null) ? $page['bleedMm'] : [];
        $bleed = ['top' => (float) ($b['top'] ?? 0), 'right' => (float) ($b['right'] ?? 0), 'bottom' => (float) ($b['bottom'] ?? 0), 'left' => (float) ($b['left'] ?? 0)];

        return [(float) $page['trimMm']['width'] + $bleed['left'] + $bleed['right'], (float) $page['trimMm']['height'] + $bleed['top'] + $bleed['bottom'], $bleed];
    }
}
