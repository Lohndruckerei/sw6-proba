<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

/**
 * Sicherheitsabstand (PRUEFREGELN 3, `safety.margin`, Prüftest PT-4): Ghostscript `txtwrite` liefert zu jeder Seite die
 * Textzeilen mit Rahmen (pt, Ursprung links oben, Grundlinie). Hier wird gerechnet, wie nah Text an die Schnittkante
 * (Endformat) kommt. Nur Text: Bilder und Flächen dürfen bis in den Beschnitt laufen, Texte in Pfaden sieht txtwrite nicht.
 * Rein funktional, damit sie ohne Ghostscript getestet werden kann.
 */
final class SafetyMargin
{
    private const PT_TO_MM = 25.4 / 72;
    /** Schriftgröße → Höhe über der Grundlinie (Versalhöhe etwa 0,72) */
    private const ASCENT = 0.75;

    private function __construct()
    {
    }

    /**
     * @param string                          $xml      Ausgabe von `-sDEVICE=txtwrite -dTextFormat=0`
     * @param list<array<string, mixed>>      $pageList analysis.pageList (trimMm, bleedMm je Seite)
     *
     * @return array{minMm: float|null, page: int|null, pages: list<int>} kleinster Abstand zur Schnittkante; pages = Seiten unter safetyMm
     */
    public static function nearest(string $xml, array $pageList, float $safetyMm): array
    {
        $min = null;
        $minPage = null;
        $short = [];
        if (preg_match_all('~<page>(.*?)</page>~s', $xml, $pages) === 0) {
            return ['minMm' => null, 'page' => null, 'pages' => []];
        }
        foreach ($pages[1] as $index => $body) {
            $info = self::info($pageList, $index);
            if ($info === null || preg_match_all('~<span bbox="([-\d.]+) ([-\d.]+) ([-\d.]+) ([-\d.]+)"[^>]*size="([\d.]+)"~', $body, $spans, PREG_SET_ORDER) === 0) {
                continue;
            }
            [$width, $height, $bleed] = $info;
            $pageMin = null;
            foreach ($spans as $s) {
                $x0 = (float) $s[1] * self::PT_TO_MM;
                $x1 = (float) $s[3] * self::PT_TO_MM;
                $y = (float) $s[4] * self::PT_TO_MM; // Grundlinie
                $size = (float) $s[5] * self::PT_TO_MM;
                $top = $y - $size * self::ASCENT;
                $distance = min($x0 - $bleed['left'], $width - $x1 - $bleed['right'], $top - $bleed['top'], $height - $y - $bleed['bottom']);
                $pageMin = $pageMin === null ? $distance : min($pageMin, $distance);
            }
            if ($pageMin === null) {
                continue;
            }
            if ($pageMin < $safetyMm - 0.2) {
                $short[] = $index + 1;
            }
            if ($min === null || $pageMin < $min) {
                $min = $pageMin;
                $minPage = $index + 1;
            }
        }

        return ['minMm' => $min === null ? null : round($min, 1), 'page' => $minPage, 'pages' => $short];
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
