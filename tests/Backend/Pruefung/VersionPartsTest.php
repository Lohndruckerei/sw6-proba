<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Naming\VersionParts;
use Lohndruckerei\Proba\Service\QuickCheck\PartsCheck;
use PHPUnit\Framework\TestCase;

/**
 * Mehrere Dateien je Position (Store-API 0.9 (1), p25-1 a): Teile a, b …, Seiten fortlaufend, Fehler beim Anhängen,
 * gleiches Endformat, eine Version aus den Teilen, Konturen über alle Teile.
 */
final class VersionPartsTest extends TestCase
{
    private const A = '0190d4e5f60718293a4b5c6d7e8f0001';
    private const B = '0190d4e5f60718293a4b5c6d7e8f0002';

    public function testPartsInOrderWithContinuousPages(): void
    {
        self::assertNull(VersionParts::build([['uploadId' => self::A, 'fileName' => 'a.pdf', 'pageCount' => 2]]), 'eine Datei: keine Teile');
        $parts = VersionParts::build([
            ['uploadId' => self::A, 'fileName' => 'vorderseite.pdf', 'pageCount' => 2, 'size' => 10],
            ['uploadId' => self::B, 'fileName' => 'rueckseite.pdf', 'pageCount' => 1, 'size' => 20],
        ]);
        self::assertSame(['a', 'b'], array_column($parts, 'key'));
        self::assertSame([0, 2], array_column($parts, 'pageOffset'));
        self::assertSame(['key' => 'b', 'page' => 1], VersionParts::partOfPage($parts, 3));
        self::assertSame(['key' => 'a', 'page' => 2], VersionParts::partOfPage($parts, 2));
        self::assertNull(VersionParts::partOfPage(null, 1));

        self::assertSame(
            [['key' => 'a', 'fileName' => 'vorderseite.pdf', 'internalName' => '270001 - 1-2_a', 'pageCount' => 2],
             ['key' => 'b', 'fileName' => 'rueckseite.pdf', 'internalName' => '270001 - 1-2_b', 'pageCount' => 1]],
            VersionParts::customerView($parts, '270001 - 1', 2),
        );
        $admin = VersionParts::adminView($parts, '270001 - 1', 1, '/api/_action/ld-proba/artwork-file/x/file');
        self::assertSame('270001 - 1_b', $admin[1]['internalName']);
        self::assertSame('/api/_action/ld-proba/artwork-file/x/file?part=b', $admin[1]['fileUrl']);
        self::assertSame(2, $admin[1]['pageOffset']);
        self::assertSame(
            [['uploadId' => self::A, 'key' => 'a', 'fileName' => 'vorderseite.pdf', 'pageCount' => 2, 'pageOffset' => 0],
             ['uploadId' => self::B, 'key' => 'b', 'fileName' => 'rueckseite.pdf', 'pageCount' => 1, 'pageOffset' => 2]],
            VersionParts::cartView([['uploadId' => self::A, 'fileName' => 'vorderseite.pdf', 'pageCount' => 2], ['uploadId' => self::B, 'fileName' => 'rueckseite.pdf', 'pageCount' => 1]]),
        );
        self::assertSame('b', VersionParts::find($parts, 'b')['key']);
        self::assertNull(VersionParts::find($parts, 'c'));
    }

    public function testMaxFilesAndUploadIdsFromBody(): void
    {
        self::assertSame(4, VersionParts::maxFiles(null), 'Vorgabe 4');
        self::assertSame(1, VersionParts::maxFiles(0));
        self::assertSame(2, VersionParts::maxFiles('2'));
        self::assertSame(26, VersionParts::maxFiles(99));

        self::assertNull(VersionParts::uploadIds([]));
        self::assertSame([self::A], VersionParts::uploadIds(['uploadId' => self::A]));
        self::assertSame([self::A, self::B], VersionParts::uploadIds(['uploadIds' => [self::A, self::B, self::A]]));
        self::assertSame([self::B], VersionParts::uploadIds(['uploadIds' => [self::B], 'uploadId' => self::A]), 'uploadIds geht vor');
        self::assertSame([], VersionParts::uploadIds(['uploadIds' => ['kaputt']]));
        self::assertSame([], VersionParts::uploadIds(['uploadId' => 'kaputt']));
    }

    public function testAttachErrors(): void
    {
        self::assertNull(PartsCheck::attachError(['pdf'], 1));
        self::assertNull(PartsCheck::attachError(['jpg'], 4), 'eine Datei: jedes Format');
        self::assertNull(PartsCheck::attachError(['pdf', 'pdf', 'pdf'], 4));
        self::assertSame('PROBA__ONE_FILE_ONLY', PartsCheck::attachError(['pdf', 'pdf'], 1)['code']);
        self::assertSame('PROBA__TOO_MANY_FILES', PartsCheck::attachError(['pdf', 'pdf', 'pdf'], 2)['code']);
        self::assertSame(['max' => 2], PartsCheck::attachError(['pdf', 'pdf', 'pdf'], 2)['params']);
        self::assertSame('PROBA__PARTS_PDF_ONLY', PartsCheck::attachError(['pdf', 'jpg'], 4)['code']);
    }

    public function testSizeMismatchAgainstPartAToleranceAndRotation(): void
    {
        $page = static fn (float $w, float $h): array => [['page' => 1, 'trimMm' => ['width' => $w, 'height' => $h]]];
        self::assertSame([], PartsCheck::sizeMismatches([['key' => 'a', 'pageList' => $page(1000, 700)], ['key' => 'b', 'pageList' => $page(700.5, 1000)]]), 'gedreht und in der Toleranz');
        $mismatch = PartsCheck::sizeMismatches([['key' => 'a', 'pageList' => $page(1000, 700)], ['key' => 'b', 'pageList' => $page(1000, 700)], ['key' => 'c', 'pageList' => $page(500, 700)]]);
        self::assertSame(['c'], array_column($mismatch, 'key'));
        self::assertSame(['widthMm' => 1000.0, 'heightMm' => 700.0], $mismatch[0]['expected']);

        $result = PartsCheck::sizeResult($mismatch[0], static fn (string $k, array $p = []): string => $k . ':' . ($p['part'] ?? ''));
        self::assertSame('files.size_mismatch', $result['key']);
        self::assertSame(CheckResult::ERROR, $result['status']);
        self::assertSame('files.size_mismatch:C', $result['message']);

        $quickCheck = PartsCheck::withResult(['status' => CheckResult::OK, 'results' => [['key' => 'file.type', 'status' => CheckResult::OK]]], $result);
        self::assertSame(CheckResult::ERROR, $quickCheck['status']);
        $quickCheck = PartsCheck::withResult($quickCheck, null);
        self::assertSame(CheckResult::OK, $quickCheck['status']);
        self::assertCount(1, $quickCheck['results']);
    }

    public function testCombineTwoPartsToOneVersion(): void
    {
        $t = static fn (string $k, array $p = []): string => $k;
        $part = static fn (string $id, string $name, int $pages, float $w, array $spot, array $results, string $space = 'cmyk'): array => [
            'uploadId' => $id, 'fileName' => $name, 'size' => 100 * $pages, 'mimeType' => 'application/pdf', 'sha256' => str_repeat('a', 64),
            'type' => 'pdf', 'pageCount' => $pages, 'colorSpace' => $space,
            'analysis' => ['pageList' => array_map(static fn (int $i): array => ['page' => $i, 'trimMm' => ['width' => $w, 'height' => 700]], range(1, $pages)),
                'spotColors' => array_map(static fn (string $n): array => ['name' => $n], $spot), 'manualItems' => ['Farbe prüfen']],
            'quickCheck' => ['status' => CheckResult::worst(array_column($results, 'status')), 'results' => $results],
            'quickCheckStatus' => CheckResult::worst(array_column($results, 'status')),
        ];
        $values = PartsCheck::combine([
            $part(self::A, 'vorderseite.pdf', 2, 1000, ['CutContour'], [['key' => 'file.type', 'status' => 'ok'], ['key' => 'white.missing', 'status' => 'error'], ['key' => 'color.space', 'status' => 'warning']]),
            $part(self::B, 'rueckseite.pdf', 1, 1000, ['Weiss', 'CutContour'], [['key' => 'file.type', 'status' => 'ok'], ['key' => 'color.space', 'status' => 'ok']], 'rgb'),
        ], $t);

        self::assertSame('vorderseite.pdf', $values['fileName'], 'Name von Teil a');
        self::assertSame(3, $values['pageCount']);
        self::assertSame('pdf', $values['type']);
        self::assertSame('mixed', $values['colorSpace']);
        self::assertSame(['a', 'b'], array_column($values['parts'], 'key'));
        self::assertSame([1, 2, 3], array_column($values['analysis']['pageList'], 'page'));
        self::assertSame(['CutContour', 'Weiss'], array_column($values['analysis']['spotColors'], 'name'));
        $keys = array_column($values['quickCheck']['results'], 'key');
        self::assertNotContains('white.missing', $keys, 'Teil b enthält Weiß');
        self::assertSame(CheckResult::WARNING, $values['quickCheck']['status']);
        $color = $values['quickCheck']['results'][array_search('color.space', $keys, true)];
        self::assertSame(['warning', 'a'], [$color['status'], $color['part']], 'je Regel das schlechteste Ergebnis mit Teil');

        $one = PartsCheck::combine([$part(self::A, 'a.pdf', 1, 1000, [], [['key' => 'file.type', 'status' => 'ok']])], $t);
        self::assertNull($one['parts']);
        self::assertSame('a.pdf', $one['fileName']);

        $mismatch = PartsCheck::combine([$part(self::A, 'a.pdf', 1, 1000, [], []), $part(self::B, 'b.pdf', 1, 500, [], [])], $t);
        self::assertSame(CheckResult::ERROR, $mismatch['quickCheck']['status']);
        self::assertContains('files.size_mismatch', array_column($mismatch['quickCheck']['results'], 'key'));
    }

    public function testRawMergedAndContourPagesTaggedWithPart(): void
    {
        $raw = static fn (int $pages, array $contourPages, array $spot): array => ['kind' => 'vector', 'failed' => false, 'pageCount' => $pages,
            'spotColors' => array_map(static fn (string $n): array => ['name' => $n], $spot), 'contours' => ['pages' => $contourPages, 'truncated' => false]];
        $merged = PartsCheck::mergeRaw([
            $raw(1, [['page' => 1, 'colors' => [['color' => 'Bohrung']]]], ['Bohrung']),
            $raw(2, [['page' => 2, 'colors' => [['color' => 'Bohrung']]]], ['Bohrung', 'CutContour']),
        ]);
        self::assertSame(3, $merged['pageCount']);
        self::assertSame([1, 3], array_column($merged['contours']['pages'], 'page'));
        self::assertSame(['Bohrung', 'CutContour'], array_column($merged['spotColors'], 'name'));
        self::assertNull(PartsCheck::mergeRaw([$raw(1, [], []), ['kind' => 'raster']]), 'ein Teil nicht als Vektor lesbar');

        $parts = VersionParts::cartView([['uploadId' => self::A, 'fileName' => 'a.pdf', 'pageCount' => 1], ['uploadId' => self::B, 'fileName' => 'b.pdf', 'pageCount' => 2]]);
        $contours = PartsCheck::tagParts(['hole' => ['count' => 4, 'pages' => [['page' => 1, 'motif' => 1, 'count' => 4], ['page' => 2, 'motif' => 2, 'count' => 4], ['page' => 3, 'motif' => 3, 'count' => 2]]], 'cut' => null], $parts);
        self::assertSame(['a', 'b', 'b'], array_column($contours['hole']['pages'], 'part'));
        self::assertSame([1, 2, 3], array_column($contours['hole']['pages'], 'page'), 'fortlaufend');
        self::assertNull($contours['cut']);
    }
}
