<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Analysis\FileAnalyzer;
use Lohndruckerei\Proba\Service\Analysis\ImageAnalyzer;
use Lohndruckerei\Proba\Service\QuickCheck\ContourCheck;
use Lohndruckerei\Proba\Service\QuickCheck\ContourNames;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Tests\Backend\Pruefung\Support\TestFiles;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Schneidlinie für die Vorschau (Vertrag 0.9.6): Stützpunkte der gezogenen Pfade in der Schneidlinienfarbe, in mm mit
 * Ursprung links oben am Endformat, auch bei gedrehter Seite.
 */
final class CutLinesTest extends TestCase
{
    protected function tearDown(): void
    {
        TestFiles::cleanup();
    }

    public function testCircleInTrimCoordinates(): void
    {
        // Seite 100 × 60 mm plus 3 mm Beschnitt; Kreis Ø 40 mm um (50, 30) vom Endformat aus
        $lines = $this->lines(['rotate' => null]);
        self::assertSame(['CutContour'], array_keys($lines['colors']));
        self::assertFalse($lines['truncated']);
        [$min, $max] = $this->extent($lines['colors']['CutContour']);
        self::assertEqualsWithDelta([30.0, 10.0, 70.0, 50.0], [$min[0], $min[1], $max[0], $max[1]], 0.3);
        self::assertTrue($lines['colors']['CutContour'][0]['closed'] || count($lines['colors']['CutContour'][0]['points']) > 8);
        self::assertSame(1, $lines['colors']['CutContour'][0]['page']);
    }

    public function testRotatedPage(): void
    {
        [$min, $max] = $this->extent($this->lines(['rotate' => 90])['colors']['CutContour']);
        // Anzeige 60 × 100 mm: x aus der Höhe, y aus der Breite
        self::assertEqualsWithDelta([10.0, 30.0, 50.0, 70.0], [$min[0], $min[1], $max[0], $max[1]], 0.3);
    }

    public function testNoSpotNoLines(): void
    {
        $raw = (new FileAnalyzer(new ImageAnalyzer(), new NullLogger()))->analyze(TestFiles::pdf(['width' => 100, 'height' => 60, 'content' => '0 0 0 1 k 0 0 10 10 re f']), 'pdf');
        self::assertNull($this->evaluate($raw)['cutLines']);
    }

    /**
     * @param array{rotate: int|null} $o
     *
     * @return array{truncated: bool, colors: array<string, list<array{page: int, closed: bool, points: list<array{0: float, 1: float}>}>>}
     */
    private function lines(array $o): array
    {
        $content = "q /CS0 CS 1 SCN 0.25 w\n" . TestFiles::circle(53, 33, 40) . "S\nQ\n";
        $pdf = ['width' => 100, 'height' => 60, 'bleed' => 3, 'spots' => ['CutContour'], 'content' => $content];
        if ($o['rotate'] !== null) {
            $pdf['rotate'] = $o['rotate'];
        }
        $raw = (new FileAnalyzer(new ImageAnalyzer(), new NullLogger()))->analyze(TestFiles::pdf($pdf), 'pdf');
        $lines = $this->evaluate($raw)['cutLines'];
        self::assertNotNull($lines);

        return $lines;
    }

    /**
     * @param array<string, mixed> $raw
     *
     * @return array<string, mixed>
     */
    private function evaluate(array $raw): array
    {
        $t = static fn (string $key, array $params = []): string => ProbaTexts::get($key, 'de-DE', array_map('strval', $params));

        return ContourCheck::evaluate($raw, ['widthMm' => 100, 'heightMm' => 60, 'cutType' => 'freeform', 'sides' => 1], ['contourNames' => ContourNames::DEFAULT, 'rules' => []], null, $t);
    }

    /**
     * @param list<array{points: list<array{0: float, 1: float}>}> $lines
     *
     * @return array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}}
     */
    private function extent(array $lines): array
    {
        $x = $y = [];
        foreach ($lines as $line) {
            foreach ($line['points'] as [$px, $py]) {
                $x[] = $px;
                $y[] = $py;
            }
        }

        return [[min($x), min($y)], [max($x), max($y)]];
    }
}
