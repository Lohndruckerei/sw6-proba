<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\QuickCheck;

use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Analysis\FileAnalyzer;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Service\Upload\FileTypeDetector;

/**
 * Schnellprüfung direkt nach dem Upload (PRUEFREGELN Abschnitt 2), reines PHP, nur Kopfdaten.
 *
 * check() liest die Datei einmal (Typ, Lesbarkeit, Kopfdaten) und bewertet sie; evaluate() bewertet gespeicherte
 * Kopfdaten erneut gegen neue Sollwerte (Route quick-check), ohne die Datei zu lesen.
 */
class QuickCheckService
{
    /** Spielraum beim Beschnitt in mm (Benutzer 20.12., F-8): 4,5 mm bei 5 mm gelten noch als ok */
    private const BLEED_TOLERANCE = 0.5;

    private const FORMAT_TOLERANCE = 1.0; // mm
    private const RATIO_TOLERANCE = 0.01; // 1 %
    private const IMAGE_RATIO_TOLERANCE = 0.02;
    private const MAX_BLEED_GUESS = 30.0; // mm: größerer Rand gilt nicht als Beschnitt

    public function __construct(
        private readonly FileTypeDetector $detector,
        private readonly FileAnalyzer $analyzer,
        private readonly PagesCheck $pagesCheck,
    ) {
    }

    /**
     * Liest die Datei einmal: Typ und Lesbarkeit am Inhalt, dann die Kopfdaten (Rohdaten, ohne Sollwerte).
     *
     * @return array{type: string, raw: array<string, mixed>}
     */
    public function read(string $path, string $fileName): array
    {
        $detected = $this->detector->detect($path, $fileName);
        $type = $detected['type'] ?? 'other';
        $raw = ['detected' => $detected, 'fileName' => $fileName];
        if ($detected['type'] !== null && $detected['type'] !== 'other' && $detected['issue'] === null) {
            $raw += $this->analyzer->analyze($path, $type);
        }

        return ['type' => $type, 'raw' => $raw];
    }

    /**
     * Bewertet gespeicherte Rohdaten gegen Sollwerte.
     *
     * @param array<string, mixed>      $raw     Rohdaten aus read()
     * @param array<string, mixed>|null $target
     * @param array<string, mixed>      $profile
     *
     * @return array{analysis: array<string, mixed>, quickCheck: array<string, mixed>, pageCount: int|null, colorSpace: string|null}
     */
    public function evaluate(string $type, array $raw, ?array $target, array $profile, string $locale, string $uploadId): array
    {
        $detected = $raw['detected'] ?? ['type' => null, 'issue' => null, 'takeoverName' => null];
        $t = fn (string $key, array $params = []): string => ProbaTexts::get($key, $locale, array_map('strval', $params));
        $results = [];
        $view = ['raw' => $raw, 'preview' => self::preview($type)];
        // feste Punkte des Profils (Q48): intern in der Analyse (auch bei Übernahme offener Daten), nicht in der
        // Schnellprüfung, die der Kunde sieht
        $manualItems = ManualItems::normalize($profile['manualItems'] ?? []);
        if ($manualItems !== []) {
            $view['manualItems'] = $manualItems;
        }

        // file.readable: leer
        if ($detected['issue'] === FileTypeDetector::ISSUE_EMPTY) {
            $results[] = self::result('file.readable', CheckResult::ERROR, $t('file.readable.empty'), $t('file.readable.fix'));

            return $this->finish($view, $results, null, null);
        }

        // file.type
        $takeover = ($target['checkOption'] ?? null) === CheckOption::TAKEOVER;
        if ($detected['type'] === null) {
            if (!$takeover) {
                $results[] = self::result('file.type', CheckResult::ERROR, $t('file.type.unknown'), $t('file.type.unknown.fix'));

                return $this->finish($view, $results, null, null);
            }
            $detected['takeoverName'] = strtoupper((string) pathinfo((string) ($raw['fileName'] ?? ''), \PATHINFO_EXTENSION)) ?: '?';
        }
        if ($takeover) {
            // „Übernahme offener Daten“: keine Vorprüfung (KONZEPT 3.8)
            $message = $type === 'other'
                ? $t('file.type.takeover', ['name' => $detected['takeoverName'] ?? '?'])
                : $t('file.type.ok', ['type' => $t('type.' . $type)]);
            $results[] = self::result('file.type', CheckResult::OK, $message);
            $count = (int) ($raw['pageCount'] ?? 0);
            $view['pages'] = $this->pagesCheck->takeover($count, $target);

            return $this->finish($view, $results, $count, $raw['colorSpace'] ?? 'unknown', true);
        }
        if ($type === 'other' && ($detected['takeoverName'] ?? null) === 'ZIP') {
            // ZIP mit Druckdaten: Inhalt prüfen wir nach der Bestellung (offene Daten hängen nur an der Daten-Option)
            $results[] = self::result('file.type', CheckResult::NOT_CHECKED, $t('file.type.zip'));

            return $this->finish($view, $results, null, null);
        }
        if ($type === 'other') {
            $name = $detected['takeoverName'] ?? '?';
            $results[] = self::result('file.type', CheckResult::ERROR, $t('file.type.takeover_only', ['name' => $name]), $t('file.type.takeover_only.fix', ['name' => $name]));

            return $this->finish($view, $results, null, null);
        }
        $results[] = self::result('file.type', CheckResult::OK, $t('file.type.ok', ['type' => $t('type.' . $type)]));

        // file.readable: beschädigt, passwortgeschützt
        if ($detected['issue'] !== null) {
            $results[] = self::result('file.readable', CheckResult::ERROR, $t('file.readable.' . $detected['issue']), $t('file.readable.fix'));

            return $this->finish($view, $results, null, null);
        }

        $kind = $raw['kind'] ?? 'none';
        $failed = (bool) ($raw['failed'] ?? false);
        $view['colorSpace'] = $raw['colorSpace'] ?? 'unknown';
        $view['spotColors'] = $raw['spotColors'] ?? [];
        $view['cutContour'] = null;

        if ($kind === 'raster') {
            $results = array_merge($results, $this->raster($raw, $target, $profile, $t, $view));
        } else {
            $results = array_merge($results, $this->vector($raw, $kind, $failed, $target, $profile, $t, $view));
        }

        $results[] = $this->color($view['colorSpace'], $kind, $t);

        if ($kind === 'vector' && !$failed && (($target['cutType'] ?? null) === 'freeform' || $view['spotColors'] !== [])) {
            $names = array_column($view['spotColors'], 'name');
            $results[] = $names === []
                ? self::result('spot.colors', CheckResult::OK, $t('spot.none'), null, [])
                : self::result('spot.colors', CheckResult::OK, $t('spot.found', ['list' => implode(', ', $names)]), null, $names);
        }
        if (($target['cutType'] ?? null) === 'freeform') {
            $results[] = $this->contour($kind, $failed, $view, $profile, $t);
        }
        // ab 0.9 (m25-1 a): Weiß partiell bestellt, aber keine Volltonfarbe Weiß (bei unlesbarer Datei nicht beurteilbar)
        if (!$failed && ($kind === 'vector' || $kind === 'raster')) {
            $white = PrintSpec::whiteResult($target, array_column($view['spotColors'], 'name'), \is_array($profile['rules'] ?? null) ? $profile['rules'] : [], $t);
            if ($white !== null) {
                $results[] = $white;
            }
        }

        // Konturen zählen (Bohrungen, Schneidlinie; Vertrag 0.8): nur PDF, sonst contours null
        $contours = ContourCheck::evaluate($raw, $target, $profile, $view['cutContour']['selected'] ?? null, $t);
        $view['contours'] = $contours['contours'];
        $view['cutLines'] = $contours['cutLines'];
        $results = array_merge($results, $contours['results']);

        $pageCount = $kind === 'raster' ? 1 : (int) ($raw['pageCount'] ?? 0);
        if ($target !== null) {
            [$pages, $pagesResult] = $this->pagesCheck->check([['uploadId' => $uploadId, 'pageCount' => max(1, $pageCount)]], $target, $locale);
            $view['pages'] = $pages;
            if ($pagesResult !== null) {
                $results[] = $pagesResult;
            }
        }

        if ($profile['alwaysManual']) {
            $results[] = self::result('review.required', CheckResult::NOT_CHECKED, $t('review.required'));
        }

        return $this->finish($view, $results, $pageCount, $view['colorSpace']);
    }

    /**
     * Vorschau im Browser: PDF über pdf.js, JPG und PNG direkt. Server-Vorschauen kommen mit den freien Werkzeugen.
     *
     * @return array{browser: bool, server: bool}
     */
    public static function preview(string $type): array
    {
        return ['browser' => \in_array($type, ['pdf', 'jpg', 'png'], true), 'server' => false];
    }

    /**
     * PDF, AI, EPS: Endformat (format.size, format.ratio) und Beschnitt (bleed.present) je Seite.
     *
     * @param array<string, mixed>      $raw
     * @param array<string, mixed>|null $target
     * @param array<string, mixed>      $profile
     * @param array<string, mixed>      $view
     *
     * @return list<array<string, mixed>>
     */
    private function vector(array $raw, string $kind, bool $failed, ?array $target, array $profile, callable $t, array &$view): array
    {
        $results = [];
        $bleed = (float) $profile['bleedMm'];
        $width = isset($target['widthMm']) ? (float) $target['widthMm'] : null;
        $height = isset($target['heightMm']) ? (float) $target['heightMm'] : null;

        if ($failed || ($raw['pages'] ?? []) === []) {
            if ($width !== null) {
                $results[] = self::result('format.size', CheckResult::NOT_CHECKED, $t('format.size.not_checked'));
            }
            $results[] = self::result('bleed.present', CheckResult::NOT_CHECKED, $t('bleed.not_checked'));
            $view['pageList'] = [];

            return $results;
        }

        // Seiten bewerten; ohne TrimBox kann die Datei den Beschnitt schon enthalten (Medienformat = Endformat + 2 × Beschnitt)
        $pageList = [];
        $wrong = [];
        $first = null;
        foreach ($raw['pages'] as $page) {
            $trim = $page['trimMm'];
            $sides = $page['bleedMm'];
            if ($width !== null && $height !== null && !$page['hasTrimBox']) {
                $media = $page['mediaMm'];
                if (!self::fits($media['width'], $media['height'], $width, $height)) {
                    $guess = self::bleedGuess($media['width'], $media['height'], $width, $height);
                    if ($guess !== null) {
                        $trim = self::oriented($media['width'], $media['height'], $width, $height);
                        $sides = ['top' => $guess, 'right' => $guess, 'bottom' => $guess, 'left' => $guess];
                    }
                }
            }
            $pageList[] = ['page' => $page['page'], 'trimMm' => $trim, 'bleedMm' => $sides, 'effectiveDpi' => $page['effectiveDpi'] ?? null, 'safetyMm' => (float) ($profile['safetyMm'] ?? 3.0)];
            if ($width !== null && $height !== null && !self::fits($trim['width'], $trim['height'], $width, $height)) {
                $wrong[] = $page['page'];
                $first ??= $trim;
            }
        }
        $view['pageList'] = $pageList;
        $pagesField = \count($pageList) > 1 ? $wrong : [];

        if ($width !== null && $height !== null) {
            $expected = ['widthMm' => $width, 'heightMm' => $height];
            if ($wrong === []) {
                $trim = $pageList[0]['trimMm'];
                $results[] = self::result('format.size', CheckResult::OK, $t($kind === 'eps' ? 'format.size.ok_header' : 'format.size.ok', ['w' => self::n($width), 'h' => self::n($height)]), null,
                    ['widthMm' => $trim['width'], 'heightMm' => $trim['height']], $expected);
            } else {
                $value = ['widthMm' => $first['width'], 'heightMm' => $first['height']];
                $params = ['fw' => self::n($first['width']), 'fh' => self::n($first['height']), 'w' => self::n($width), 'h' => self::n($height),
                    'bw' => self::n($width + 2 * $bleed), 'bh' => self::n($height + 2 * $bleed), 'b' => self::n($bleed)];
                if (self::sameRatio($first['width'], $first['height'], $width, $height, self::RATIO_TOLERANCE)) {
                    $results[] = self::withSuggestion(self::result('format.size', CheckResult::WARNING, $t('format.size.scaled', $params), $t('format.size.scaled.fix'), $value, $expected, $pagesField), $first, $pagesField);
                    $results[] = self::result('format.ratio', CheckResult::OK, $t('format.ratio.ok'));
                } else {
                    $results[] = self::withSuggestion(self::result('format.size', CheckResult::ERROR, $t('format.size.error', $params), $t('format.size.error.fix', $params), $value, $expected, $pagesField), $first, $pagesField);
                    $results[] = self::result('format.ratio', CheckResult::WARNING, $t('format.ratio.differs', [
                        'fr' => self::ratio($first['width'], $first['height']), 'r' => self::ratio($width, $height),
                    ]));
                }
            }
        }

        if ($kind === 'eps') {
            $results[] = self::result('bleed.present', CheckResult::NOT_CHECKED, $t('bleed.not_checked'));

            return $results;
        }

        // bleed.present: kleinster Beschnitt über alle Seiten und Kanten
        $min = null;
        $short = [];
        foreach ($pageList as $page) {
            $pageMin = min($page['bleedMm']);
            $min = $min === null ? $pageMin : min($min, $pageMin);
            if ($pageMin < $bleed - self::BLEED_TOLERANCE) {
                $short[] = $page['page'];
            }
        }
        $min = round((float) $min, 1);
        $w = $width ?? $pageList[0]['trimMm']['width'];
        $h = $height ?? $pageList[0]['trimMm']['height'];
        $params = ['v' => self::n($min), 'b' => self::n($bleed), 'w' => self::n($w), 'h' => self::n($h),
            'bw' => self::n($w + 2 * $bleed), 'bh' => self::n($h + 2 * $bleed)];
        if ($short === []) {
            $results[] = self::result('bleed.present', CheckResult::OK, $t('bleed.ok', ['v' => self::n($min)]), null, $min, $bleed);
        } elseif (($target['cutType'] ?? null) === 'trim') {
            // Zuschnitt auf das Endformat: fehlender Beschnitt ist kein Fehler, ein Mitarbeiter prüft die Datei
            $results[] = self::result('bleed.present', CheckResult::NOT_CHECKED, $t($min <= 0.25 ? 'bleed.missing_manual' : 'bleed.short_manual', $params), $t('bleed.fix', $params), $min, $bleed,
                \count($pageList) > 1 ? $short : []);
        } else {
            $results[] = self::result('bleed.present', CheckResult::ERROR, $t($min <= 0.25 ? 'bleed.missing' : 'bleed.short', $params), $t('bleed.fix', $params), $min, $bleed,
                \count($pageList) > 1 ? $short : []);
        }

        // PT-4 (Benutzer 20.12.): Text zu nah an der Schnittkante – Warnung mit Bestätigung, die Vorschau markiert die Stellen
        $safety = (float) ($profile['safetyMm'] ?? 3.0);
        $near = array_values(array_filter(\is_array($raw['textNearEdge'] ?? null) ? $raw['textNearEdge'] : [], static fn ($s): bool => \is_array($s) && $s['distanceMm'] < $safety - 0.2));
        if ($near !== [] && ($profile['rules']['safety.margin']['enabled'] ?? true) !== false) {
            $result = self::result('safety.margin', CheckResult::WARNING,
                $t('safety.near', ['min' => self::n(max(0.0, (float) $near[0]['distanceMm'])), 'safety' => self::n($safety), 'page' => $near[0]['page']]),
                $t('safety.near.fix', ['safety' => self::n($safety)]), (float) $near[0]['distanceMm'], $safety,
                array_values(array_unique(array_column($near, 'page'))), true);
            $result['regions'] = array_map(static fn (array $s): array => ['page' => $s['page'], 'x' => $s['x'], 'y' => $s['y'], 'width' => $s['width'], 'height' => $s['height']], \array_slice($near, 0, 20));
            $results[] = $result;
        }

        // PT-3: Bilder im PDF – kleinste Auflösung im Endformat; eine zu kleine Datei (gleiches Seitenverhältnis) wird
        // auf das bestellte Format hochgerechnet, denn so würde sie gedruckt (F-3)
        $dpis = array_filter(array_column($pageList, 'effectiveDpi'), static fn ($d): bool => $d !== null);
        if ($dpis !== []) {
            $dpi = (float) min($dpis);
            if ($wrong !== [] && $first !== null && $width !== null && $height !== null && self::sameRatio($first['width'], $first['height'], $width, $height, self::RATIO_TOLERANCE) && $first['width'] < $width) {
                $dpi *= $first['width'] / $width;
            }
            $results[] = self::resolutionResult($dpi, $width, $height, ['width' => $width ?? $pageList[0]['trimMm']['width'], 'height' => $height ?? $pageList[0]['trimMm']['height']], $profile, $t);
        }

        return $results;
    }

    /**
     * JPG, PNG, TIFF, PSD: Seitenverhältnis, Beschnitt (wird ergänzt), effektive Auflösung.
     *
     * @param array<string, mixed>      $raw
     * @param array<string, mixed>|null $target
     * @param array<string, mixed>      $profile
     * @param array<string, mixed>      $view
     *
     * @return list<array<string, mixed>>
     */
    private function raster(array $raw, ?array $target, array $profile, callable $t, array &$view): array
    {
        $results = [];
        $image = $raw['image'] ?? [];
        $px = (int) ($image['widthPx'] ?? 0);
        $py = (int) ($image['heightPx'] ?? 0);
        $width = isset($target['widthMm']) ? (float) $target['widthMm'] : null;
        $height = isset($target['heightMm']) ? (float) $target['heightMm'] : null;
        $bleed = (float) $profile['bleedMm'];
        $dpi = null;
        $trim = null;

        if ($px > 0 && $py > 0 && $width !== null && $height !== null) {
            $trim = self::oriented((float) $px, (float) $py, $width, $height);
            $dpi = round(min($px / ($trim['width'] / 25.4), $py / ($trim['height'] / 25.4)), 1);
            $params = ['r' => self::ratio($width, $height), 'fr' => self::ratio($px, $py), 'w' => self::n($width), 'h' => self::n($height)];
            $results[] = self::sameRatio($px, $py, $width, $height, self::IMAGE_RATIO_TOLERANCE)
                ? self::result('format.ratio', CheckResult::OK, $t('format.ratio.image_ok', $params), null, $px . ' × ' . $py . ' px')
                : self::result('format.ratio', CheckResult::WARNING, $t('format.ratio.image_differs', $params), $t('format.ratio.image_differs.fix', $params), $px . ' × ' . $py . ' px');
        } elseif ($px > 0 && isset($image['dpiX']) && $image['dpiX'] > 0) {
            $dpi = (float) $image['dpiX'];
            $trim = ['width' => round($px / $dpi * 25.4, 1), 'height' => round($py / (float) ($image['dpiY'] ?: $dpi) * 25.4, 1)];
        }
        $view['pageList'] = $px > 0 ? [[
            'page' => 1,
            'trimMm' => $trim,
            'bleedMm' => ['top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0],
            'effectiveDpi' => $dpi,
            'safetyMm' => (float) ($profile['safetyMm'] ?? 3.0),
        ]] : [];

        if ($bleed > 0) {
            $results[] = self::result('bleed.present', CheckResult::WARNING, $t('bleed.image', ['b' => self::n($bleed)]), $t('bleed.image.fix'));
        }

        if ($dpi !== null) {
            $results[] = self::resolutionResult((float) $dpi, $width, $height, $trim, $profile, $t);
        }

        return $results;
    }

    /**
     * Auflösung im Endformat gegen die Grenzen des Prüfprofils (minDpi: mit Kundenfreigabe, warnDpi: Hinweis).
     *
     * @param array{width: float, height: float} $trim
     * @param array<string, mixed>               $profile
     *
     * @return array<string, mixed>
     */
    private static function resolutionResult(float $dpi, ?float $width, ?float $height, array $trim, array $profile, callable $t): array
    {
        $withTarget = $width !== null && $height !== null;
        $min = (int) $profile['minDpi'];
        $warn = (int) $profile['warnDpi'];
        if ($dpi < $min) {
            $params = ['dpi' => self::n(floor($dpi)), 'min' => $min, 'w' => self::n((float) $width), 'h' => self::n((float) $height)];
            if ($withTarget) {
                $params['mx'] = (int) ceil($trim['width'] / 25.4 * $min);
                $params['my'] = (int) ceil($trim['height'] / 25.4 * $min);
            }

            return self::result('image.resolution', CheckResult::WARNING,
                $t($withTarget ? 'resolution.too_low' : 'resolution.too_low_file', $params),
                $t($withTarget ? 'resolution.too_low.fix' : 'resolution.too_low_file.fix', $params), $dpi, $min, [], true);
        }
        if ($dpi < $warn) {
            return self::result('image.resolution', CheckResult::WARNING, $t('resolution.low', ['dpi' => self::n(floor($dpi))]), $t('resolution.low.fix', ['warn' => $warn]), $dpi, $warn);
        }

        return self::result('image.resolution', CheckResult::OK, $t($withTarget ? 'resolution.ok' : 'resolution.ok_file', ['dpi' => self::n(floor($dpi))]), null, $dpi);
    }

    /**
     * @return array<string, mixed>
     */
    private function color(string $space, string $kind, callable $t): array
    {
        return match ($space) {
            'cmyk' => self::result('color.space', CheckResult::OK, $t('color.cmyk')),
            'gray' => self::result('color.space', CheckResult::OK, $t('color.gray')),
            'rgb' => self::result('color.space', CheckResult::WARNING, $t($kind === 'raster' ? 'color.rgb_image' : 'color.rgb'), $t('color.fix'), 'rgb', 'cmyk', [], true),
            'mixed' => self::result('color.space', CheckResult::WARNING, $t('color.mixed'), $t('color.fix'), 'mixed', 'cmyk', [], true),
            default => self::result('color.space', CheckResult::NOT_CHECKED, $t('color.not_checked')),
        };
    }

    /**
     * cut.contour: Volltonfarbe der Schneidlinie anhand der Namen im Prüfprofil (PRUEFREGELN 2).
     *
     * @param array<string, mixed> $view
     * @param array<string, mixed> $profile
     *
     * @return array<string, mixed>
     */
    private function contour(string $kind, bool $failed, array &$view, array $profile, callable $t): array
    {
        if ($kind === 'eps' || ($kind === 'vector' && $failed)) {
            return self::result('cut.contour', CheckResult::NOT_CHECKED, $t('contour.not_checked'));
        }
        $known = array_map(static fn (string $n): string => self::normalize($n), $profile['contourNames']);
        // die Bohrfarbe ist nie die Schneidlinie
        $names = array_values(array_filter(array_column($view['spotColors'] ?? [], 'name'), static fn (string $n): bool => !ContourCheck::isHoleName($n, $profile)));
        $matches = array_values(array_filter($names, static fn (string $n): bool => \in_array(self::normalize($n), $known, true)));

        if (\count($matches) === 1) {
            $view['cutContour'] = ['status' => 'found', 'selected' => $matches[0], 'candidates' => $matches];

            return self::result('cut.contour', CheckResult::OK, $t('contour.found', ['name' => $matches[0]]), null, $matches[0]);
        }
        if ($matches !== [] || $names !== []) {
            $candidates = $matches !== [] ? $matches : $names;
            $view['cutContour'] = ['status' => 'choose', 'selected' => null, 'candidates' => $candidates];

            return self::result('cut.contour', CheckResult::WARNING, $t($matches !== [] ? 'contour.several' : 'contour.unclear'), $t('contour.choose.fix'), $candidates);
        }
        $view['cutContour'] = ['status' => 'missing', 'selected' => null, 'candidates' => []];

        // JPG/PNG/TIFF können keine Volltonfarbe tragen (Benutzer 20.12., F-2): anderer Text
        $raster = $kind !== 'vector' && $kind !== 'eps';

        return self::result('cut.contour', CheckResult::ERROR, $t($raster ? 'contour.missing.raster' : 'contour.missing'), $t($raster ? 'contour.missing.raster.fix' : 'contour.missing.fix'));
    }

    /**
     * @param array<string, mixed>       $view
     * @param list<array<string, mixed>> $results
     *
     * @return array{analysis: array<string, mixed>, quickCheck: array<string, mixed>, pageCount: int|null, colorSpace: string|null}
     */
    private function finish(array $view, array $results, ?int $pageCount, ?string $colorSpace, bool $skipped = false): array
    {
        $quickCheck = [
            'status' => $skipped ? CheckResult::SKIPPED : CheckResult::worst(array_column($results, 'status')),
            'results' => $results,
        ];
        if ($skipped) {
            $quickCheck['skipped'] = true;
        }

        return ['analysis' => $view, 'quickCheck' => $quickCheck, 'pageCount' => $pageCount, 'colorSpace' => $colorSpace];
    }

    /**
     * @param list<int> $pages
     *
     * @return array<string, mixed>
     */
    /**
     * Vorschlag „Endformat aus Datei übernehmen“ (Testtag 20.12., Benutzer): das Endformat der Datei ohne Beschnitt, auf 0,1 mm
     * gerundet. Nur bei einheitlichem Format (alle Seiten gleich, sonst gibt es kein eindeutiges Endformat der Datei).
     *
     * @param array<string, mixed> $result
     * @param array{width: float, height: float}|null $first
     * @param list<int> $pagesField betroffene Seiten (bei mehreren Seiten und Teilabweichung kein Vorschlag)
     *
     * @return array<string, mixed>
     */
    private static function withSuggestion(array $result, ?array $first, array $pagesField): array
    {
        if ($first === null || $pagesField !== [] || $first['width'] <= 0 || $first['height'] <= 0) {
            return $result;
        }
        $result['suggestion'] = ['widthMm' => round((float) $first['width'], 1), 'heightMm' => round((float) $first['height'], 1)];

        return $result;
    }

    public static function result(string $key, string $status, string $message, ?string $fix = null, mixed $value = null, mixed $expected = null, array $pages = [], bool $approval = false): array
    {
        $result = ['key' => $key, 'status' => $status, 'message' => $message];
        if ($fix !== null) {
            $result['fix'] = $fix;
        }
        if ($value !== null) {
            $result['value'] = $value;
        }
        if ($expected !== null) {
            $result['expected'] = $expected;
        }
        if ($pages !== []) {
            $result['pages'] = $pages;
        }
        if ($approval) {
            $result['customerApproval'] = true;
        }

        return $result;
    }

    private static function fits(float $w, float $h, float $tw, float $th): bool
    {
        $tol = self::FORMAT_TOLERANCE;

        return (abs($w - $tw) <= $tol && abs($h - $th) <= $tol) || (abs($w - $th) <= $tol && abs($h - $tw) <= $tol);
    }

    /**
     * Gleich breiter Rand rundum zwischen Medienformat und Endformat (auch gedreht) = Beschnitt.
     */
    private static function bleedGuess(float $w, float $h, float $tw, float $th): ?float
    {
        foreach ([[$tw, $th], [$th, $tw]] as [$a, $b]) {
            $gx = ($w - $a) / 2;
            $gy = ($h - $b) / 2;
            if ($gx > 0.25 && abs($gx - $gy) <= 0.5 && $gx <= self::MAX_BLEED_GUESS) {
                return round(($gx + $gy) / 2, 1);
            }
        }

        return null;
    }

    /**
     * Endformat in der Ausrichtung der Datei (hoch/quer).
     *
     * @return array{width: float, height: float}
     */
    private static function oriented(float $w, float $h, float $tw, float $th): array
    {
        $landscape = $w >= $h;

        return $landscape === ($tw >= $th) ? ['width' => $tw, 'height' => $th] : ['width' => $th, 'height' => $tw];
    }

    private static function sameRatio(float $w, float $h, float $tw, float $th, float $tolerance): bool
    {
        if ($w <= 0 || $h <= 0 || $tw <= 0 || $th <= 0) {
            return false;
        }
        $r = max($w, $h) / min($w, $h);
        $tr = max($tw, $th) / min($tw, $th);

        return abs($r - $tr) / $tr <= $tolerance;
    }

    /**
     * Seitenverhältnis als „3:2“ (gekürzt) bzw. „1,43:1“.
     */
    private static function ratio(float $w, float $h): string
    {
        $a = (int) round($w);
        $b = (int) round($h);
        if ($a > 0 && $b > 0 && abs($w - $a) < 0.05 && abs($h - $b) < 0.05) {
            $gcd = self::gcd($a, $b);
            if ($a / $gcd <= 50 && $b / $gcd <= 50) {
                return ($a / $gcd) . ':' . ($b / $gcd);
            }
        }

        return $w >= $h
            ? str_replace('.', ',', (string) round($w / $h, 2)) . ':1'
            : '1:' . str_replace('.', ',', (string) round($h / $w, 2));
    }

    private static function gcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return max(1, $a);
    }

    /**
     * Zahl für Kundentexte: ganze Zahlen ohne Nachkomma, sonst eine Stelle mit Komma.
     */
    private static function n(float|int $value): string
    {
        $rounded = round((float) $value, 1);

        return floor($rounded) === $rounded ? (string) (int) $rounded : str_replace('.', ',', (string) $rounded);
    }

    private static function normalize(string $name): string
    {
        return strtolower(preg_replace('/\s+/', '', $name) ?? $name);
    }
}
