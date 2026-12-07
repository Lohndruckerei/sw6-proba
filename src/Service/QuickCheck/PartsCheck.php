<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\QuickCheck;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Naming\VersionParts;

/**
 * Mehrere Dateien je Position (Store-API 0.9 (1), PRUEFREGELN `files.*`): Anzahl und Format beim Anhängen, gleiches
 * Endformat aller Teile (`files.size_mismatch`) und die Rohdaten der Teile als ein Datenstand für die Konturen
 * (`contours.hole.pages[]` fortlaufend mit `part`). Reines PHP.
 */
final class PartsCheck
{
    public const ONE_FILE_ONLY = 'PROBA__ONE_FILE_ONLY';
    public const TOO_MANY_FILES = 'PROBA__TOO_MANY_FILES';
    public const PARTS_PDF_ONLY = 'PROBA__PARTS_PDF_ONLY';
    public const RULE_SIZE = 'files.size_mismatch';
    public const RULE_PDF_ONLY = 'files.parts_pdf_only';
    /** Toleranz wie `size.mismatch` (QuickCheckService::FORMAT_TOLERANCE) */
    public const TOLERANCE_MM = 1.0;

    /**
     * Fehler beim Anhängen: zu viele Dateien (bei maxFiles 1 wie bis 0.8 `ONE_FILE_ONLY`) bzw. mehrere, aber nicht alle PDF.
     *
     * @param list<string|null> $types erkannte Typen der Uploads in Reihenfolge
     *
     * @return array{code: string, snippet: string, params: array<string, int|string>}|null
     */
    public static function attachError(array $types, int $maxFiles): ?array
    {
        $count = \count($types);
        if ($count > $maxFiles) {
            return $maxFiles <= 1
                ? ['code' => self::ONE_FILE_ONLY, 'snippet' => 'error.one_file_only', 'params' => []]
                : ['code' => self::TOO_MANY_FILES, 'snippet' => 'error.too_many_files', 'params' => ['max' => $maxFiles]];
        }
        if ($count > 1 && array_filter($types, static fn (?string $t): bool => $t !== 'pdf') !== []) {
            return ['code' => self::PARTS_PDF_ONLY, 'snippet' => 'error.parts_pdf_only', 'params' => []];
        }

        return null;
    }

    /**
     * Teile mit anderem Endformat als Teil a (erste Seite, TrimBox aus `pageList[].trimMm`, gedreht gleich, Toleranz 1 mm).
     *
     * @param list<array{key: string, pageList: mixed}> $parts
     *
     * @return list<array{key: string, value: array{widthMm: float, heightMm: float}, expected: array{widthMm: float, heightMm: float}}>
     */
    public static function sizeMismatches(array $parts, float $tolerance = self::TOLERANCE_MM): array
    {
        if (\count($parts) < 2) {
            return [];
        }
        $reference = self::trim($parts[0]['pageList'] ?? null);
        if ($reference === null) {
            return [];
        }
        $mismatches = [];
        foreach (\array_slice($parts, 1) as $part) {
            $size = self::trim($part['pageList'] ?? null);
            if ($size === null || self::same($size, $reference, $tolerance)) {
                continue;
            }
            $mismatches[] = [
                'key' => (string) $part['key'],
                'value' => ['widthMm' => $size[0], 'heightMm' => $size[1]],
                'expected' => ['widthMm' => $reference[0], 'heightMm' => $reference[1]],
            ];
        }

        return $mismatches;
    }

    /**
     * Ergebnis `files.size_mismatch` (error) für ein Teil, Aufbau wie die übrigen Ergebnisse der Schnellprüfung.
     *
     * @param array{key: string, value: array<string, float>, expected: array<string, float>} $mismatch
     *
     * @return array<string, mixed>
     */
    public static function sizeResult(array $mismatch, callable $t): array
    {
        $params = [
            'part' => strtoupper($mismatch['key']),
            'width' => self::n($mismatch['value']['widthMm']), 'height' => self::n($mismatch['value']['heightMm']),
            'expectedWidth' => self::n($mismatch['expected']['widthMm']), 'expectedHeight' => self::n($mismatch['expected']['heightMm']),
        ];

        return QuickCheckService::result(self::RULE_SIZE, CheckResult::ERROR, $t('files.size_mismatch', $params), $t('files.size_mismatch.fix'),
            $mismatch['value'] + ['part' => $mismatch['key']], $mismatch['expected']);
    }

    /**
     * Ergebnis ins `quickCheck` eines Uploads bzw. einer Version einfügen (ersetzt ein altes `files.size_mismatch`) und den
     * Gesamtstand neu bilden; ohne Ergebnis wird ein altes entfernt.
     *
     * @param array<string, mixed>      $quickCheck
     * @param array<string, mixed>|null $result
     *
     * @return array<string, mixed>
     */
    public static function withResult(array $quickCheck, ?array $result): array
    {
        $results = array_values(array_filter((array) ($quickCheck['results'] ?? []), static fn ($r): bool => !\is_array($r) || ($r['key'] ?? null) !== self::RULE_SIZE));
        if ($result !== null) {
            $results[] = $result;
        }
        $quickCheck['results'] = $results;
        if ($results !== [] || isset($quickCheck['status'])) {
            $quickCheck['status'] = CheckResult::worst(array_map(static fn ($r): string => \is_array($r) ? (string) ($r['status'] ?? CheckResult::NOT_CHECKED) : CheckResult::NOT_CHECKED, $results));
        }

        return $quickCheck;
    }

    /**
     * Rohdaten der Teile (Analyse `raw`) zu einem Datenstand: Seiten fortlaufend, Volltonfarben vereinigt. null, wenn ein
     * Teil nicht als Vektor-PDF lesbar ist (dann gilt wie bisher „nicht auswertbar“).
     *
     * @param list<array<string, mixed>> $raws in Reihenfolge der Teile
     *
     * @return array<string, mixed>|null
     */
    public static function mergeRaw(array $raws): ?array
    {
        if ($raws === []) {
            return null;
        }
        if (\count($raws) === 1) {
            return $raws[0];
        }
        $pages = [];
        $spot = [];
        $offset = 0;
        $truncated = false;
        foreach ($raws as $raw) {
            if (($raw['kind'] ?? null) !== 'vector' || ($raw['failed'] ?? false) || !\is_array($raw['contours'] ?? null)) {
                return null;
            }
            foreach ((array) ($raw['contours']['pages'] ?? []) as $page) {
                if (\is_array($page)) {
                    $page['page'] = (int) ($page['page'] ?? 1) + $offset;
                    $pages[] = $page;
                }
            }
            foreach ((array) ($raw['spotColors'] ?? []) as $color) {
                if (\is_array($color) && isset($color['name']) && !isset($spot[(string) $color['name']])) {
                    $spot[(string) $color['name']] = $color;
                }
            }
            $truncated = $truncated || (bool) ($raw['contours']['truncated'] ?? false);
            $offset += max(1, (int) ($raw['pageCount'] ?? 1));
        }

        return ['kind' => 'vector', 'failed' => false, 'pageCount' => $offset, 'spotColors' => array_values($spot),
            'contours' => ['pages' => $pages, 'truncated' => $truncated]] + $raws[0];
    }

    /**
     * `contours` der Position mit Teil je Seite (`pages[].part`), Seiten bleiben fortlaufend.
     *
     * @param array<string, mixed>|null       $contours ContourCheck::evaluate()['contours'] auf mergeRaw()
     * @param list<array<string, mixed>>|null $parts    VersionParts::build() bzw. cartView()
     *
     * @return array<string, mixed>|null
     */
    public static function tagParts(?array $contours, ?array $parts): ?array
    {
        if ($contours === null || $parts === null) {
            return $contours;
        }
        foreach (['hole', 'cut'] as $kind) {
            if (!\is_array($contours[$kind] ?? null)) {
                continue;
            }
            $contours[$kind]['pages'] = array_map(static function ($page) use ($parts) {
                if (!\is_array($page)) {
                    return $page;
                }
                $page['part'] = VersionParts::partOfPage($parts, (int) ($page['page'] ?? 1))['key'] ?? null;

                return $page;
            }, (array) ($contours[$kind]['pages'] ?? []));
        }

        return $contours;
    }

    /**
     * Teile a, b … zu den Werten **einer** Version (p25-1 a): Name von Teil a, Seiten summiert, Volltonfarben und
     * Seitenliste fortlaufend, Rohdaten zusammengeführt, Schnellprüfung je Regel das schlechteste Ergebnis plus
     * `files.size_mismatch`; `white.missing` nur, wenn kein Teil Weiß enthält. Größe und Prüfsumme kommen nach dem
     * Zusammenführen (ArtworkPartsService::merge). Bei einer Datei unverändert deren Werte.
     *
     * @param list<array<string, mixed>> $files je Teil {uploadId, fileName, size, mimeType, sha256, type, pageCount, colorSpace, analysis, quickCheck, quickCheckStatus, storagePath}
     *
     * @return array<string, mixed> Felder der Version (fileName, size, mimeType, sha256, type, pageCount, colorSpace, analysis, quickCheck, quickCheckStatus, parts)
     */
    public static function combine(array $files, callable $t): array
    {
        $files = array_values($files);
        $first = $files[0] ?? [];
        $values = [
            'fileName' => (string) ($first['fileName'] ?? ''), 'size' => (int) ($first['size'] ?? 0), 'mimeType' => $first['mimeType'] ?? null,
            'sha256' => $first['sha256'] ?? null, 'type' => $first['type'] ?? null, 'pageCount' => $first['pageCount'] ?? null,
            'colorSpace' => $first['colorSpace'] ?? null, 'analysis' => $first['analysis'] ?? null, 'quickCheck' => $first['quickCheck'] ?? [],
            'quickCheckStatus' => $first['quickCheckStatus'] ?? null, 'parts' => null,
        ];
        if (\count($files) < 2) {
            return $values;
        }
        $parts = VersionParts::build($files) ?? [];

        $pageList = [];
        $spot = [];
        $raws = [];
        $spaces = [];
        foreach ($files as $index => $file) {
            $analysis = \is_array($file['analysis'] ?? null) ? $file['analysis'] : [];
            $offset = (int) $parts[$index]['pageOffset'];
            foreach ((array) ($analysis['pageList'] ?? []) as $page) {
                if (\is_array($page)) {
                    $pageList[] = ['page' => (int) ($page['page'] ?? 1) + $offset, 'part' => $parts[$index]['key']] + $page;
                }
            }
            foreach ((array) ($analysis['spotColors'] ?? []) as $color) {
                $name = \is_array($color) ? ($color['name'] ?? null) : null;
                if (\is_string($name) && !isset($spot[$name])) {
                    $spot[$name] = $color;
                }
            }
            $raws[] = $analysis['raw'] ?? null;
            $spaces[(string) ($file['colorSpace'] ?? 'unknown')] = true;
        }
        $analysis = (\is_array($first['analysis'] ?? null) ? $first['analysis'] : []);
        $analysis['pageList'] = $pageList;
        $analysis['spotColors'] = array_values($spot);
        $analysis['raw'] = \in_array(null, $raws, true) ? null : self::mergeRaw(array_values(array_filter($raws, 'is_array')));
        $analysis['parts'] = array_map(static fn (array $p): array => ['key' => $p['key'], 'fileName' => $p['fileName'], 'pageCount' => $p['pageCount'], 'pageOffset' => $p['pageOffset']], $parts);

        // Schnellprüfung: je Regel das schlechteste Ergebnis (mit Teil), dann Formatvergleich
        $byKey = [];
        $whiteOk = false;
        foreach ($files as $index => $file) {
            $results = (array) (($file['quickCheck'] ?? [])['results'] ?? []);
            if (!\in_array(PrintSpec::RULE_WHITE, array_column(array_filter($results, 'is_array'), 'key'), true)) {
                $whiteOk = true;
            }
            foreach ($results as $result) {
                if (!\is_array($result) || !isset($result['key'])) {
                    continue;
                }
                $key = (string) $result['key'];
                $result['part'] = $parts[$index]['key'];
                if (!isset($byKey[$key]) || CheckResult::worst([(string) ($byKey[$key]['status'] ?? ''), (string) ($result['status'] ?? '')]) !== ($byKey[$key]['status'] ?? null)) {
                    $byKey[$key] = $result;
                }
            }
        }
        if ($whiteOk) {
            unset($byKey[PrintSpec::RULE_WHITE]);
        }
        $quickCheck = ['results' => array_values($byKey)];
        foreach (self::sizeMismatches(array_map(static fn (array $f, array $p): array => ['key' => $p['key'], 'pageList' => ($f['analysis'] ?? [])['pageList'] ?? null], $files, $parts)) as $mismatch) {
            $quickCheck['results'][] = self::sizeResult($mismatch, $t);
        }
        $quickCheck['status'] = CheckResult::worst(array_map(static fn (array $r): string => (string) ($r['status'] ?? CheckResult::NOT_CHECKED), $quickCheck['results']));

        return [
            'fileName' => (string) ($first['fileName'] ?? ''),
            'size' => array_sum(array_map(static fn (array $f): int => (int) ($f['size'] ?? 0), $files)),
            'mimeType' => 'application/pdf',
            'sha256' => null,
            'type' => 'pdf',
            'pageCount' => array_sum(array_map(static fn (array $p): int => (int) ($p['pageCount'] ?? 1), $parts)),
            'colorSpace' => \count($spaces) === 1 ? array_key_first($spaces) : 'mixed',
            'analysis' => $analysis,
            'quickCheck' => $quickCheck,
            'quickCheckStatus' => $quickCheck['status'],
            'parts' => $parts,
        ];
    }

    /**
     * @return array{0: float, 1: float}|null Breite, Höhe der ersten Seite
     */
    private static function trim(mixed $pageList): ?array
    {
        $first = \is_array($pageList) ? ($pageList[0] ?? null) : null;
        $trim = \is_array($first) ? ($first['trimMm'] ?? null) : null;
        if (!\is_array($trim) || !is_numeric($trim['width'] ?? null) || !is_numeric($trim['height'] ?? null)) {
            return null;
        }

        return [(float) $trim['width'], (float) $trim['height']];
    }

    /**
     * @param array{0: float, 1: float} $a
     * @param array{0: float, 1: float} $b
     */
    private static function same(array $a, array $b, float $tol): bool
    {
        return (abs($a[0] - $b[0]) <= $tol && abs($a[1] - $b[1]) <= $tol) || (abs($a[0] - $b[1]) <= $tol && abs($a[1] - $b[0]) <= $tol);
    }

    private static function n(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, ',', ''), '0'), ',');
    }
}
