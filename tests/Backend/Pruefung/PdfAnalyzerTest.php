<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Analysis\Pdf\PdfAnalyzer;
use Lohndruckerei\Proba\Tests\Backend\Pruefung\Support\TestFiles;
use PHPUnit\Framework\TestCase;

/**
 * PDF-Leser in reinem PHP: Boxen, Drehung, Farbräume, Volltonfarben, Objektströme.
 */
final class PdfAnalyzerTest extends TestCase
{
    protected function tearDown(): void
    {
        TestFiles::cleanup();
    }

    public function testBoxesAndBleed(): void
    {
        $r = (new PdfAnalyzer())->analyze(TestFiles::pdf(['pages' => 2, 'width' => 100, 'height' => 50, 'bleed' => 3]));
        self::assertSame(2, $r['pageCount']);
        self::assertEquals(['width' => 100.0, 'height' => 50.0], $r['pageList'][1]['trimMm']);
        self::assertEquals(['top' => 3.0, 'right' => 3.0, 'bottom' => 3.0, 'left' => 3.0], $r['pageList'][1]['bleedMm']);
        self::assertTrue($r['boxes'][0]['hasTrimBox']);
    }

    public function testWithoutTrimBoxUsesMediaBox(): void
    {
        $r = (new PdfAnalyzer())->analyze(TestFiles::pdf(['bleed' => 5, 'trimBox' => false]));
        self::assertFalse($r['boxes'][0]['hasTrimBox']);
        self::assertEquals(['width' => 1010.0, 'height' => 710.0], $r['boxes'][0]['mediaMm']);
    }

    public function testRotatedPageSwapsFormat(): void
    {
        $r = (new PdfAnalyzer())->analyze(TestFiles::pdf(['width' => 1000, 'height' => 700, 'rotate' => 90]));
        self::assertEquals(['width' => 700.0, 'height' => 1000.0], $r['pageList'][0]['trimMm']);
    }

    public function testColorSpaces(): void
    {
        $a = new PdfAnalyzer();
        self::assertSame('cmyk', $a->analyze(TestFiles::pdf(['content' => '0 0 0 1 k']))['colorSpace']);
        self::assertSame('rgb', $a->analyze(TestFiles::pdf(['content' => '1 0 0 rg']))['colorSpace']);
        self::assertSame('mixed', $a->analyze(TestFiles::pdf(['content' => '0 0 0 1 k 1 0 0 RG']))['colorSpace']);
        self::assertSame('gray', $a->analyze(TestFiles::pdf(['content' => 'BT /F1 12 Tf (Text) Tj ET']))['colorSpace'], 'ohne Farboperatoren: Schwarz in DeviceGray');
    }

    public function testSpotColorsPerPage(): void
    {
        $r = (new PdfAnalyzer())->analyze(TestFiles::pdf(['pages' => 2, 'spots' => ['CutContour', 'PANTONE 485 C']]));
        self::assertSame(['CutContour', 'PANTONE 485 C'], array_column($r['spotColors'], 'name'));
        self::assertSame([[1, 2], [1, 2]], array_column($r['spotColors'], 'pages'));
        self::assertSame(['space' => 'cmyk', 'values' => [0.0, 1.0, 0.0, 0.0]], $r['spotColors'][0]['alternate'], 'Ersatzfarbe aus der Tint-Funktion (Typ 2, C1)');
    }

    public function testObjectStreamsLikeModernPdfs(): void
    {
        $r = (new PdfAnalyzer())->analyze(TestFiles::pdf(['pages' => 3, 'width' => 210, 'height' => 297, 'bleed' => 2, 'objectStreams' => true, 'spots' => ['Kontur']]));
        self::assertSame(3, $r['pageCount']);
        self::assertEquals(['width' => 210.0, 'height' => 297.0], $r['pageList'][2]['trimMm']);
        self::assertSame('Kontur', $r['spotColors'][0]['name']);
    }
}
