<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Analysis\FileAnalyzer;
use Lohndruckerei\Proba\Service\Analysis\ImageAnalyzer;
use Lohndruckerei\Proba\Tests\Backend\Pruefung\Support\TestFiles;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Auflösung der Bilder in einem PDF (PT-3): Pixel durch gesetzte Größe, kleinster Wert je Seite.
 */
final class ImageDpiTest extends TestCase
{
    protected function tearDown(): void
    {
        TestFiles::cleanup();
    }

    public function testPlacedImageResolution(): void
    {
        // 100 px auf 100 mm = 25,4 dpi; 400 px auf 100 mm = 101,6 dpi; das kleinere zählt
        $raw = $this->analyze([['px' => 100, 'mm' => 100], ['px' => 400, 'mm' => 100]]);
        self::assertEqualsWithDelta(25.4, $raw['pages'][0]['effectiveDpi'], 0.2);
    }

    public function testTinyAndMaskedImagesAreIgnored(): void
    {
        // 1 px breite Verlaufsstreifen und winzige Bilder sind keine Auflösungsfrage
        $raw = $this->analyze([['px' => 8, 'mm' => 100], ['px' => 400, 'mm' => 2]]);
        self::assertNull($raw['pages'][0]['effectiveDpi']);
    }

    public function testNoImageNoDpi(): void
    {
        $raw = (new FileAnalyzer(new ImageAnalyzer(), new NullLogger()))->analyze(TestFiles::pdf(['width' => 100, 'height' => 100]), 'pdf');
        self::assertNull($raw['pages'][0]['effectiveDpi']);
    }

    /**
     * @param list<array{px: int, mm: float}> $images quadratische Graustufenbilder, nebeneinander gesetzt
     *
     * @return array<string, mixed>
     */
    private function analyze(array $images): array
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        ];
        $xobjects = '';
        $content = '';
        $x = 0.0;
        foreach ($images as $i => $image) {
            $id = 10 + $i;
            $data = str_repeat("\x80", $image['px'] * $image['px']);
            $objects[$id] = '<< /Type /XObject /Subtype /Image /Width ' . $image['px'] . ' /Height ' . $image['px'] . ' /ColorSpace /DeviceGray /BitsPerComponent 8 /Length ' . \strlen($data) . " >>\nstream\n" . $data . "\nendstream";
            $xobjects .= '/Im' . $i . ' ' . $id . ' 0 R ';
            $size = $image['mm'] * 72 / 25.4;
            $content .= sprintf("q %.3f 0 0 %.3f %.3f 0 cm /Im%d Do Q\n", $size, $size, $x, $i);
            $x += $size;
        }
        $objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 600 300] /Resources << /XObject << ' . $xobjects . '>> >> /Contents 4 0 R >>';
        $objects[4] = "<< /Length " . \strlen($content) . " >>\nstream\n" . $content . 'endstream';
        ksort($objects);
        $out = "%PDF-1.5\n";
        foreach ($objects as $id => $body) {
            $out .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $out .= "trailer\n<< /Root 1 0 R >>\n%%EOF\n";

        return (new FileAnalyzer(new ImageAnalyzer(), new NullLogger()))->analyze(TestFiles::write($out, '.pdf'), 'pdf');
    }
}
