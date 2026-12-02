<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Preflight\TotalInk;
use PHPUnit\Framework\TestCase;

/**
 * Gesamtfarbauftrag (PRUEFREGELN 3.1): PAM von Ghostscript lesen, Auflösung, Grenzen, Einordnung.
 */
final class TotalInkTest extends TestCase
{
    /**
     * @param list<array{int, int, int, int}> $pixels CMYK je Pixel (0–255)
     */
    private static function pam(int $width, int $height, array $pixels): string
    {
        $data = '';
        foreach ($pixels as [$c, $m, $y, $k]) {
            $data .= \chr($c) . \chr($m) . \chr($y) . \chr($k);
        }

        return "P7\nWIDTH {$width}\nHEIGHT {$height}\nDEPTH 4\nMAXVAL 255\nTUPLTYPE CMYK\nENDHDR\n" . $data;
    }

    public function testMaxOfPam(): void
    {
        // Tiefschwarz 60/40/40/100 = 240 %, daneben Papierweiß und ein reines Cyan
        $tiefschwarz = [153, 102, 102, 255];
        $pam = self::pam(3, 2, [[0, 0, 0, 0], $tiefschwarz, [255, 0, 0, 0], [0, 0, 0, 0], [0, 0, 0, 0], [0, 0, 0, 0]]);
        self::assertSame(['width' => 3, 'height' => 2, 'maxPercent' => 240.0], TotalInk::maxOfPam($pam));

        $registrierschwarz = self::pam(1, 1, [[255, 255, 255, 255]]);
        self::assertSame(400.0, TotalInk::maxOfPam($registrierschwarz)['maxPercent']);
        self::assertSame(0.0, TotalInk::maxOfPam(self::pam(2, 1, [[0, 0, 0, 0], [0, 0, 0, 0]]))['maxPercent']);
    }

    public function testBrokenPam(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TotalInk::maxOfPam("P7\nWIDTH 2\nHEIGHT 2\nDEPTH 4\nMAXVAL 255\nENDHDR\n" . str_repeat("\0", 7));
    }

    public function testRgbPamRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TotalInk::maxOfPam("P7\nWIDTH 1\nHEIGHT 1\nDEPTH 3\nMAXVAL 255\nENDHDR\n\0\0\0");
    }

    public function testResolution(): void
    {
        self::assertSame(50, TotalInk::resolution(null));
        self::assertSame(50, TotalInk::resolution(210.0), 'A4: 50 dpi');
        self::assertSame(50, TotalInk::resolution(1000.0), '1000 mm: 1968 px bei 50 dpi');
        self::assertSame(16, TotalInk::resolution(3000.0), 'Banner 3 m: weniger dpi');
        self::assertSame(10, TotalInk::resolution(20000.0), 'Untergrenze');
        self::assertSame(1000.0, TotalInk::maxSideMm(['pageList' => [['widthMm' => 1000, 'heightMm' => 700], ['widthMm' => 210, 'heightMm' => 297]]]));
        self::assertNull(TotalInk::maxSideMm(null));
    }

    public function testLimits(): void
    {
        self::assertSame(['warning' => 300, 'error' => 340], TotalInk::limits([]));
        self::assertSame(['warning' => 280, 'error' => 320], TotalInk::limits(['threshold' => 280, 'errorThreshold' => 320]));
        self::assertSame(['warning' => 320, 'error' => 320], TotalInk::limits(['threshold' => 320, 'errorThreshold' => 300]), 'Fehler nie unter dem Hinweis');
        self::assertSame(['warning' => 400, 'error' => 400], TotalInk::limits(['threshold' => 900]));
    }

    public function testEvaluate(): void
    {
        $limits = ['warning' => 300, 'error' => 340];
        self::assertSame(['status' => CheckResult::OK, 'maxPercent' => 240.0, 'page' => 2, 'pages' => []], TotalInk::evaluate([1 => 120.0, 2 => 240.0], $limits));
        self::assertSame(['status' => CheckResult::OK, 'maxPercent' => 300.0, 'page' => 1, 'pages' => []], TotalInk::evaluate([1 => 300.0], $limits), 'genau die Grenze ist ok');
        self::assertSame(['status' => CheckResult::WARNING, 'maxPercent' => 320.0, 'page' => 3, 'pages' => [1, 3]], TotalInk::evaluate([1 => 310.0, 2 => 200.0, 3 => 320.0], $limits));
        self::assertSame(['status' => CheckResult::ERROR, 'maxPercent' => 400.0, 'page' => 1, 'pages' => [1]], TotalInk::evaluate([1 => 400.0], $limits), 'Registrierschwarz');
    }
}
