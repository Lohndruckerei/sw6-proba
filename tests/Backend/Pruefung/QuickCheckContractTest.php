<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Analysis\FileAnalyzer;
use Lohndruckerei\Proba\Service\Analysis\ImageAnalyzer;
use Lohndruckerei\Proba\Service\QuickCheck\ContourNames;
use Lohndruckerei\Proba\Service\QuickCheck\PagesCheck;
use Lohndruckerei\Proba\Service\QuickCheck\QuickCheckService;
use Lohndruckerei\Proba\Service\QuickCheck\TargetResolver;
use Lohndruckerei\Proba\Service\Upload\FileTypeDetector;
use Lohndruckerei\Proba\Tests\Backend\Pruefung\Support\TestFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Schnellprüfung gegen die Beispielfälle des Vertrags (docs/contract/fixtures/upload: „Sollergebnis“).
 * Je Fall wird eine passende Datei erzeugt, gelesen und gegen die Sollwerte bewertet; verglichen werden
 * Gesamtstatus, Status je Regel, Kundenfreigaben, Seiten-Modus und Kontur.
 */
final class QuickCheckContractTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../../docs/contract/fixtures/upload/';

    private QuickCheckService $quickCheck;

    protected function setUp(): void
    {
        $this->quickCheck = new QuickCheckService(new FileTypeDetector(), new FileAnalyzer(new ImageAnalyzer(), new NullLogger()), new PagesCheck());
    }

    protected function tearDown(): void
    {
        TestFiles::cleanup();
    }

    /**
     * @return iterable<string, array{0: string, 1: callable(): string, 2: string, 3: array<string, mixed>, 4: float}>
     */
    public static function cases(): iterable
    {
        $alu = static fn (array $over = []): array => array_replace_recursive([
            'schema' => 1, 'productId' => str_repeat('a', 32), 'materialId' => str_repeat('b', 32),
            'format' => ['width' => 1000, 'height' => 700], 'motifs' => 1, 'perMotif' => 5,
            'options' => ['schnitt' => 'recht', 'farbigkeit' => '4-0', 'datencheck' => 'kein'],
        ], $over);

        yield 'pdf-ok' => ['pdf-ok', static fn () => TestFiles::pdf(['bleed' => 5]), 'schild.pdf', $alu(), 5.0];
        yield 'pdf-ohne-beschnitt-rgb' => ['pdf-ohne-beschnitt-rgb', static fn () => TestFiles::pdf(['trimBox' => false, 'content' => '1 0 0 rg 0 0 100 100 re f']), 'schild.pdf', $alu(), 5.0];
        yield 'pdf-3-seiten-30-stueck' => ['pdf-3-seiten-30-stueck', static fn () => TestFiles::pdf(['pages' => 3, 'width' => 100, 'height' => 100, 'bleed' => 2]), 'aufkleber.pdf',
            $alu(['format' => ['width' => 100, 'height' => 100], 'perMotif' => 30]), 2.0];
        yield 'pdf-freiform-konturfarbe-unklar' => ['pdf-freiform-konturfarbe-unklar', static fn () => TestFiles::pdf(['bleed' => 2, 'spots' => ['PANTONE 485 C', 'Linie']]), 'folie.pdf',
            $alu(['options' => ['schnitt' => 'kontur']]), 2.0];
        yield 'pdf-freiform-ohne-kontur' => ['pdf-freiform-ohne-kontur', static fn () => TestFiles::pdf(['bleed' => 2]), 'folie.pdf', $alu(['options' => ['schnitt' => 'kontur']]), 2.0];
        yield 'jpg-aufloesung-gering' => ['jpg-aufloesung-gering', static fn () => TestFiles::jpg(2400, 1200), 'banner-foto.jpg',
            $alu(['format' => ['width' => 2000, 'height' => 1000], 'perMotif' => 1]), 10.0];
        yield 'pdf-4-4-nur-vorderseite' => ['pdf-4-4-nur-vorderseite', static fn () => TestFiles::pdf(['width' => 148, 'height' => 210, 'bleed' => 2]), 'flyer.pdf',
            $alu(['format' => ['width' => 148, 'height' => 210], 'perMotif' => 500, 'options' => ['farbigkeit' => '4-4']]), 2.0];
        yield 'pdf-bohrungen-4' => ['pdf-bohrungen-4', static function (): string {
            $content = "q /CS0 CS 1 SCN 0.5 w\n";
            foreach ([[25, 25, 5], [985, 25, 5], [25, 685, 5], [985, 685, 5.2]] as [$x, $y, $d]) {
                $content .= TestFiles::circle($x, $y, $d);
            }

            return TestFiles::pdf(['bleed' => 5, 'spots' => ['Bohrung'], 'content' => $content . "S Q\n0 0 0 1 k 0 0 100 100 re f\n"]);
        }, 'schild-bohrungen-4.pdf', $alu(), 5.0];
        yield 'eps-ohne-vorschau' => ['eps-ohne-vorschau', static fn () => TestFiles::eps(1000, 700), 'logo.eps', $alu(['perMotif' => 1]), 2.0];
        yield 'zip-uebernahme-offener-daten' => ['zip-uebernahme-offener-daten', static fn () => TestFiles::zip(), 'offene-daten.zip',
            $alu(['perMotif' => 100, 'options' => ['datencheck' => 'offen']]), 2.0];
    }

    /**
     * @param callable(): string   $file
     * @param array<string, mixed> $configuration
     */
    #[DataProvider('cases')]
    public function testMatchesContractFixture(string $fixture, callable $file, string $fileName, array $configuration, float $bleed): void
    {
        $expected = json_decode((string) file_get_contents(self::FIXTURES . $fixture . '.json'), true, 512, \JSON_THROW_ON_ERROR);
        $target = TargetResolver::fromConfiguration($configuration, null);
        $profile = ['bleedMm' => $bleed, 'alwaysManual' => false, 'minDpi' => 72, 'warnDpi' => 150, 'contourNames' => ContourNames::DEFAULT, 'rules' => [], 'profileIds' => []];

        $read = $this->quickCheck->read($file(), $fileName);
        $check = $this->quickCheck->evaluate($read['type'], $read['raw'], $target, $profile, 'de-DE', str_repeat('c', 32));

        self::assertSame($expected['type'], $read['type'], 'Dateityp');
        self::assertSame($expected['quickCheck']['status'], $check['quickCheck']['status'], 'Gesamtstatus');

        $actual = [];
        foreach ($check['quickCheck']['results'] as $result) {
            $actual[$result['key']] = $result;
        }
        foreach ($expected['quickCheck']['results'] as $result) {
            self::assertArrayHasKey($result['key'], $actual, 'Regel fehlt: ' . $result['key']);
            self::assertSame($result['status'], $actual[$result['key']]['status'], 'Status ' . $result['key']);
            self::assertSame($result['customerApproval'] ?? false, $actual[$result['key']]['customerApproval'] ?? false, 'Kundenfreigabe ' . $result['key']);
        }
        // Zusätzliche Regeln (im Beispiel weggelassen) dürfen nur „ok“ sein
        $expectedKeys = array_column($expected['quickCheck']['results'], 'key');
        foreach ($actual as $key => $result) {
            if (!\in_array($key, $expectedKeys, true)) {
                self::assertSame('ok', $result['status'], 'zusätzliche Regel ' . $key);
            }
        }

        if (isset($expected['pages'])) {
            self::assertSame($expected['pages']['mode'], $check['analysis']['pages']['mode'] ?? null, 'Seiten-Modus');
            self::assertSame($expected['pages']['expected'], $check['analysis']['pages']['expected'] ?? null, 'erwartete Seiten');
            self::assertSame(array_column($expected['pages']['suggestion'], 'quantity'), array_column($check['analysis']['pages']['suggestion'] ?? [], 'quantity'), 'Aufteilung');
        }
        if (($expected['cutContour'] ?? null) !== null) {
            self::assertSame($expected['cutContour']['status'], $check['analysis']['cutContour']['status'] ?? null, 'Kontur');
            self::assertSame($expected['cutContour']['candidates'], $check['analysis']['cutContour']['candidates'] ?? null, 'Kontur-Kandidaten');
        }
        if (($expected['contours'] ?? null) !== null) {
            foreach (['hole', 'cut'] as $kind) {
                $want = $expected['contours'][$kind];
                $got = $check['analysis']['contours'][$kind] ?? null;
                self::assertSame($want === null ? null : [$want['count'], $want['closed'], $want['open']],
                    $got === null ? null : [$got['count'], $got['closed'], $got['open']], 'Konturen ' . $kind);
            }
        }
        if (($expected['pageList'][0]['effectiveDpi'] ?? null) !== null) {
            self::assertSame($expected['pageList'][0]['effectiveDpi'], $check['analysis']['pageList'][0]['effectiveDpi'] ?? null, 'effektive Auflösung');
        }
        if (isset($expected['pageList'][0]['safetyMm'])) {
            self::assertEquals($expected['pageList'][0]['safetyMm'], $check['analysis']['pageList'][0]['safetyMm'] ?? null, 'Sicherheitsabstand');
        }
        if (isset($expected['pageList'][0]['bleedMm']) && $read['type'] === 'pdf') {
            self::assertEquals($expected['pageList'][0]['trimMm'], $check['analysis']['pageList'][0]['trimMm'], 'Endformat');
            self::assertEquals($expected['pageList'][0]['bleedMm'], $check['analysis']['pageList'][0]['bleedMm'], 'Beschnitt');
        }
    }
}
