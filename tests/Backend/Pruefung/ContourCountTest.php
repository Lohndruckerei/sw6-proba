<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;
use Lohndruckerei\Proba\Service\Analysis\FileAnalyzer;
use Lohndruckerei\Proba\Service\Analysis\ImageAnalyzer;
use Lohndruckerei\Proba\Service\Analysis\Pdf\ContourScanner;
use Lohndruckerei\Proba\Service\Cart\CartArtworkService;
use Lohndruckerei\Proba\Service\Order\OrderArtworkService;
use Lohndruckerei\Proba\Service\QuickCheck\ContourCheck;
use Lohndruckerei\Proba\Service\QuickCheck\ContourNames;
use Lohndruckerei\Proba\Service\QuickCheck\TargetResolver;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Service\Workflow\ArtworkTriage;
use Lohndruckerei\Proba\Tests\Backend\Pruefung\Support\JsonSchema;
use Lohndruckerei\Proba\Tests\Backend\Pruefung\Support\TestFiles;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Konturen zählen (Vertrag 0.8/0.8.1, PRUEFREGELN „Konturen zählen“): Pfadanalyse im PDF und Bewertung `hole.*`,
 * `cut.count` mit selbst erzeugten PDFs; dazu Warenkorb-Payload und Einordnung nach der Bestellung.
 */
final class ContourCountTest extends TestCase
{
    private const SCHEMA = __DIR__ . '/../../../docs/contract/schema/upload.schema.json';
    private const FIXTURE = __DIR__ . '/../../../docs/contract/fixtures/upload/pdf-bohrungen-4.json';

    /** Strichfarbe Bohrung (Separation /CS0) */
    private const HOLE = "q /CS0 CS 1 SCN 0.5 w\n";

    protected function tearDown(): void
    {
        TestFiles::cleanup();
    }

    public function testFourCirclesOfFourBeziersEach(): void
    {
        $content = self::HOLE;
        foreach ([[20, 20, 5], [980, 20, 5], [20, 680, 5], [980, 680, 5.2]] as [$x, $y, $d]) {
            $content .= TestFiles::circle($x, $y, $d) . "S\n";
        }
        $content .= "Q\n0 0 0 1 k 0 0 100 100 re f\n";
        $raw = $this->raw(['spots' => ['Bohrung'], 'content' => $content, 'bleed' => 5]);

        $entry = $raw['contours']['pages'][0]['colors'][0];
        self::assertSame(['Bohrung', 4, 0, 0], [$entry['color'], $entry['closed'], $entry['open'], $entry['filled']]);

        $check = $this->check($raw);
        $hole = $check['contours']['hole'];
        self::assertSame(4, $hole['count']);
        self::assertSame('Bohrung', $hole['color']);
        self::assertSame([5.0, 5.0, 5.0, 5.2], array_column($hole['diameters'], 'diameterMm'), 'Kreise aus Béziers: Box der Kurve, nicht der Kontrollpunkte');
        self::assertSame([true, true, true, true], array_column($hole['diameters'], 'round'));
        self::assertSame([['page' => 1, 'motif' => 1, 'count' => 4]], $hole['pages']);
        self::assertSame([], $hole['warnings']);
        self::assertSame('ok', $this->results($check)['hole.contour']['status']);
        self::assertNull($check['contours']['cut']);
        self::assertSame([], JsonSchema::validate(self::SCHEMA, $hole, ['$ref' => '#/$defs/contourCount']), 'Ausgabe passt zum Schema');
    }

    public function testCircleFromTwoOpenHalvesIsOneContour(): void
    {
        $raw = $this->raw(['spots' => ['Bohrung'], 'content' => self::HOLE . TestFiles::halfCircles(50, 50, 6) . "Q\n"]);
        $hole = $this->check($raw)['contours']['hole'];
        self::assertSame([1, 1, 0], [$hole['count'], $hole['closed'], $hole['open']]);
        self::assertSame(6.0, $hole['diameters'][0]['diameterMm']);
    }

    public function testOpenPieceMakesCountNull(): void
    {
        $open = '28.346 141.732 m 28.346 170.079 l 56.693 170.079 l S' . "\n";
        $raw = $this->raw(['spots' => ['Bohrung'], 'content' => self::HOLE . TestFiles::circle(50, 50, 6) . "S\n" . $open . "Q\n"]);
        $check = $this->check($raw, ['holes' => ['count' => 1, 'source' => 'manual']]);
        $hole = $check['contours']['hole'];
        self::assertNull($hole['count']);
        self::assertSame([1, 1], [$hole['closed'], $hole['open']]);
        self::assertContains('hole.open', $hole['warnings']);
        $results = $this->results($check);
        self::assertSame('not_checked', $results['hole.contour']['status']);
        self::assertSame('warning', $results['hole.open']['status']);
        self::assertArrayNotHasKey('hole.count_mismatch', $results, 'ohne sichere Zahl kein Anzahlvergleich');
    }

    public function testFilledAreaIsNoContour(): void
    {
        $raw = $this->raw(['spots' => ['Bohrung'], 'content' => "/CS0 cs 1 scn\n" . TestFiles::circle(50, 50, 6) . "f\n"]);
        $check = $this->check($raw);
        self::assertSame(0, $check['contours']['hole']['count']);
        self::assertSame(['hole.filled'], $check['contours']['hole']['warnings']);
        self::assertSame('warning', $this->results($check)['hole.filled']['status']);
    }

    public function testCyanWithoutNameIsOnlyAHint(): void
    {
        $content = "1 0 0 0 K\n";
        for ($i = 0; $i < 4; ++$i) {
            $content .= TestFiles::circle(20 + 30 * $i, 20, 5) . "S\n";
        }
        $raw = $this->raw(['content' => $content]);
        self::assertSame(ContourScanner::CYAN, $raw['contours']['pages'][0]['colors'][0]['color']);

        $check = $this->check($raw, ['holes' => ['count' => 4, 'source' => 'manual']]);
        self::assertNull($check['contours']['hole'], 'Cyan zählt nicht automatisch');
        $results = $this->results($check);
        self::assertSame('ok', $results['hole.cyan_unnamed']['status']);
        self::assertSame(4, $results['hole.cyan_unnamed']['value']);
        self::assertArrayNotHasKey('hole.cyan_unnamed', $this->results($this->check($raw)), 'ohne Bohrungen in der Konfiguration kein Hinweis');

        $auto = $this->results($this->check($raw, ['holes' => ['source' => 'auto']]));
        self::assertSame('error', $auto['hole.contour']['status'], 'frei nach Bohrkontur ohne Bohrfarbe');
    }

    public function testFourFourCountsFrontPagesOnly(): void
    {
        $front = self::HOLE . TestFiles::circle(20, 20, 5) . TestFiles::circle(80, 20, 5) . "S Q\n";
        $back = self::HOLE . TestFiles::circle(20, 20, 5) . "S Q\n";
        $raw = $this->raw(['spots' => ['Bohrung'], 'pages' => 2, 'pageContents' => [$front, $back]]);

        $twoSided = $this->check($raw, ['options' => ['farbigkeit' => '4-4']])['contours']['hole'];
        self::assertSame(2, $twoSided['count'], 'bei 4/4 nur Vorderseiten');
        self::assertSame([['page' => 1, 'motif' => 1, 'count' => 2], ['page' => 2, 'motif' => null, 'count' => 1]], $twoSided['pages'], 'Rückseite ohne Motiv');
        self::assertSame(3, $twoSided['closed']);

        $oneSided = $this->check($raw, ['motifs' => 2]);
        self::assertSame(2, $oneSided['contours']['hole']['count'], 'verschiedene Motive: höchste Zahl (nur Anzeige)');
        self::assertSame([['page' => 1, 'motif' => 1, 'count' => 2], ['page' => 2, 'motif' => 2, 'count' => 1]], $oneSided['contours']['hole']['pages']);
        $differs = $this->results($oneSided)['hole.count_differs'];
        self::assertSame(['ok', [2, 1]], [$differs['status'], $differs['value']], 'ab 0.8.2 Info');
        self::assertNotContains('hole.count_differs', $oneSided['contours']['hole']['warnings']);
    }

    public function testHolesPerMotifWithFourFour(): void
    {
        // 3 Motive bei 4/4: Vorderseiten 4, 2, 0 Bohrungen, Rückseiten zählen nicht; Seite 6 ohne Bohrfarbe
        $front4 = self::HOLE . TestFiles::circle(20, 20, 5) . TestFiles::circle(80, 20, 5) . TestFiles::circle(20, 80, 5) . TestFiles::circle(80, 80, 5) . "S Q\n";
        $front2 = self::HOLE . TestFiles::circle(20, 20, 5) . TestFiles::circle(80, 20, 5) . "S Q\n";
        $back = self::HOLE . TestFiles::circle(20, 20, 5) . "S Q\n";
        $empty = "0 0 0 1 k 0 0 10 10 re f\n";
        $raw = $this->raw(['spots' => ['Bohrung'], 'pages' => 6, 'pageContents' => [$front4, $back, $front2, $back, $empty, $empty]]);

        $check = $this->check($raw, ['motifs' => 3, 'options' => ['farbigkeit' => '4-4']], ['pattern' => 'corners', 'perPiece' => 4, 'countSource' => 'fixed']);
        $hole = $check['contours']['hole'];
        self::assertSame([
            ['page' => 1, 'motif' => 1, 'count' => 4], ['page' => 2, 'motif' => null, 'count' => 1],
            ['page' => 3, 'motif' => 2, 'count' => 2], ['page' => 4, 'motif' => null, 'count' => 1],
            ['page' => 5, 'motif' => 3, 'count' => 0], ['page' => 6, 'motif' => null, 'count' => 0],
        ], $hole['pages'], 'jede Seite, auch mit 0');
        self::assertSame(4, $hole['count']);
        $results = $this->results($check);
        self::assertSame('warning', $results['hole.count_mismatch']['status'], 'Motive 2 und 3 weichen vom Bohrbild ab');
        self::assertSame([2, 4], [$results['hole.count_mismatch']['value'], $results['hole.count_mismatch']['expected']]);
        self::assertStringContainsString('Motiv 2, 3', $results['hole.count_mismatch']['message']);
        self::assertSame([4, 2, 0], $results['hole.count_differs']['value']);
        self::assertSame(['hole.count_mismatch'], $hole['warnings']);
        $fixture = json_decode((string) file_get_contents(self::FIXTURE), true, 512, \JSON_THROW_ON_ERROR);
        $fixture['contours']['hole'] = $hole;
        self::assertSame([], JsonSchema::validate(self::SCHEMA, $fixture), 'pages mit motif null passt zum Schema');

        // alle Motive wie das Bohrbild → kein Hinweis, auch wenn die Rückseiten anders sind
        $same = $this->raw(['spots' => ['Bohrung'], 'pages' => 4, 'pageContents' => [$front2, $back, $front2, $empty]]);
        $ok = $this->results($this->check($same, ['motifs' => 2, 'options' => ['farbigkeit' => '4-4']], ['pattern' => 'top', 'perPiece' => 2, 'countSource' => 'fixed']));
        self::assertArrayNotHasKey('hole.count_mismatch', $ok);
        self::assertArrayNotHasKey('hole.count_differs', $ok);

        // nach der Bestellung: je Motiv aus dem Payload, auch wenn count (höchste Zahl) passt
        self::assertSame(['hole.count_mismatch'], ContourCheck::deviations($hole, ['holes' => ['pattern' => 'corners', 'perPiece' => 4, 'countSource' => 'fixed']]));
        self::assertSame([1 => 4, 2 => 2, 3 => 0], ContourCheck::motifCounts($hole));
        self::assertSame([1 => 4, 2 => 2], ContourCheck::motifCounts(['count' => 4, 'pages' => [['page' => 1, 'count' => 4], ['page' => 2, 'count' => 2]]]), 'ohne motif: Reihenfolge');
        self::assertSame([1 => 6], ContourCheck::motifCounts(['count' => 6]), 'ohne pages: count');
    }

    public function testFormXObjectWithMatrixAndCm(): void
    {
        $forms = ['Fm0' => ['content' => self::HOLE . TestFiles::circle(0, 0, 4) . "S Q\n", 'matrix' => '1.5 0 0 1.5 0 0']];
        $content = "q 1 0 0 1 100 100 cm /Fm0 Do Q\nq 1 0 0 1 300 100 cm /Fm0 Do Q\n";
        $raw = $this->raw(['spots' => ['Bohrung'], 'content' => $content, 'forms' => $forms]);
        $hole = $this->check($raw)['contours']['hole'];
        self::assertSame(2, $hole['count'], 'zweimal verwendete Form zählt zweimal');
        self::assertSame(6.0, $hole['diameters'][0]['diameterMm'], 'Matrix der Form skaliert 4 mm auf 6 mm');
    }

    public function testInlineImageDataIsSkipped(): void
    {
        $content = "q 10 0 0 10 0 0 cm BI /W 2 /H 1 /BPC 8 /CS /G ID \x01S\x02 h f EI Q\n" . self::HOLE . TestFiles::circle(50, 50, 5) . "S Q\n";
        $hole = $this->check($this->raw(['spots' => ['Bohrung'], 'content' => $content]))['contours']['hole'];
        self::assertSame(1, $hole['count']);
    }

    public function testDiameterRulesAgainstConfiguration(): void
    {
        $content = self::HOLE . TestFiles::circle(20, 20, 3) . TestFiles::circle(60, 20, 5) . TestFiles::circle(100, 20, 6, true, 5) . "S Q\n";
        $raw = $this->raw(['spots' => ['Bohrung'], 'content' => $content]);

        $check = $this->check($raw, ['holes' => ['count' => 2, 'source' => 'manual', 'diameterMm' => 5]]);
        $results = $this->results($check);
        self::assertSame('error', $results['hole.min_diameter']['status'], 'Mindestdurchmesser 4 mm');
        self::assertSame('warning', $results['hole.diameter_mismatch']['status'], 'Ø 3 weicht mehr als 0,5 mm von 5 ab');
        self::assertSame('warning', $results['hole.not_round']['status'], '6 × 5 mm');
        self::assertSame('warning', $results['hole.count_mismatch']['status'], 'Datei 3, gewählt 2');
        self::assertSame(['hole.not_round', 'hole.min_diameter', 'hole.diameter_mismatch', 'hole.count_mismatch'], $check['contours']['hole']['warnings']);
        self::assertSame(['diameter' => 5.5, 'round' => false], ['diameter' => $check['contours']['hole']['diameters'][2]['diameterMm'], 'round' => $check['contours']['hole']['diameters'][2]['round']]);

        // Warenkorb: Mensura hat die Zahl aus der Datei übernommen → kein Anzahlvergleich
        $cart = $this->results($this->check($raw, [], ['pattern' => 'contour', 'perPiece' => 3, 'countSource' => 'file', 'diameterMm' => 5]));
        self::assertArrayNotHasKey('hole.count_mismatch', $cart);
        $pending = $this->results($this->check($raw, [], ['pattern' => 'contour', 'perPiece' => 0, 'countSource' => 'pending']));
        self::assertArrayNotHasKey('hole.count_mismatch', $pending);
        $fixed = $this->results($this->check($raw, [], ['pattern' => 'corners', 'perPiece' => 4, 'countSource' => 'fixed', 'diameterMm' => 5]));
        self::assertSame(['count' => 3, 'e' => 4], ['count' => $fixed['hole.count_mismatch']['value'], 'e' => $fixed['hole.count_mismatch']['expected']]);

        // Prüfprofil: Grenzwerte und Abschalten
        $profile = ['rules' => ['hole.min_diameter' => ['threshold' => 2.5], 'hole.not_round' => ['enabled' => false], 'hole.diameter_mismatch' => ['threshold' => 2.5]]];
        $relaxed = $this->results($this->check($raw, ['holes' => ['diameterMm' => 5]], null, $profile));
        self::assertArrayNotHasKey('hole.min_diameter', $relaxed);
        self::assertArrayNotHasKey('hole.not_round', $relaxed);
        self::assertArrayNotHasKey('hole.diameter_mismatch', $relaxed);
    }

    public function testHoleNamesAndCutCount(): void
    {
        self::assertTrue(ContourCheck::isHoleName(' BOHR loch', []));
        self::assertTrue(ContourCheck::isHoleName('Stanzloch', ['rules' => ['hole.contour' => ['names' => ['Stanzloch']]]]), 'im Prüfprofil erweiterbar');
        self::assertFalse(ContourCheck::isHoleName('CutContour', []));

        $content = "q /CS1 CS 1 SCN 10 10 50 50 re 100 10 50 50 re 200 10 50 50 re S Q\n" . self::HOLE . TestFiles::circle(30, 30, 5) . "S Q\n";
        $raw = $this->raw(['spots' => ['Drill', 'CutContour'], 'content' => $content]);
        $check = $this->check($raw, ['options' => ['schnitt' => 'kontur']]);
        self::assertSame(3, $check['contours']['cut']['count']);
        self::assertSame('CutContour', $check['contours']['cut']['color']);
        self::assertArrayNotHasKey('diameters', $check['contours']['cut']);
        self::assertSame('ok', $this->results($check)['cut.count']['status']);
        self::assertSame(1, $check['contours']['hole']['count'], 'Drill ist die Bohrfarbe');

        // gewählte Schneidlinie (cutContourColor) gewinnt
        $chosen = ContourCheck::evaluate($raw, null, $this->profile(), 'Drill', $this->t());
        self::assertSame('Drill', $chosen['contours']['cut']['color']);
    }

    public function testQuickCheckMarksHoleColorNotAsCutLine(): void
    {
        $raw = $this->raw(['spots' => ['Bohrung'], 'content' => self::HOLE . TestFiles::circle(30, 30, 5) . "S Q\n"]);
        $quickCheck = new \Lohndruckerei\Proba\Service\QuickCheck\QuickCheckService(new \Lohndruckerei\Proba\Service\Upload\FileTypeDetector(), new FileAnalyzer(new ImageAnalyzer(), new NullLogger()), new \Lohndruckerei\Proba\Service\QuickCheck\PagesCheck());
        $target = TargetResolver::fromConfiguration(['format' => ['width' => 1000, 'height' => 700], 'options' => ['schnitt' => 'kontur']], 1);
        $raw['detected'] = ['type' => 'pdf', 'issue' => null, 'takeoverName' => null];
        $check = $quickCheck->evaluate('pdf', $raw, $target, $this->profile() + ['bleedMm' => 2.0, 'alwaysManual' => false, 'minDpi' => 72, 'warnDpi' => 150], 'de-DE', str_repeat('c', 32));
        self::assertSame('missing', $check['analysis']['cutContour']['status'], 'die Bohrfarbe ist keine Schneidlinie');
        self::assertSame(1, $check['analysis']['contours']['hole']['count']);
    }

    public function testContractFixtureMatchesSchemaAndCount(): void
    {
        $fixture = json_decode((string) file_get_contents(self::FIXTURE), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame([], JsonSchema::validate(self::SCHEMA, $fixture));

        $content = self::HOLE;
        foreach ([[20, 20, 5], [980, 20, 5], [20, 680, 5], [980, 680, 5.2]] as [$x, $y, $d]) {
            $content .= TestFiles::circle($x + 5, $y + 5, $d);
        }
        $content .= "S Q\n0 0 0 1 k 0 0 100 100 re f\n";
        $raw = $this->raw(['spots' => ['Bohrung'], 'content' => $content, 'bleed' => 5]);
        $hole = $this->check($raw, ['perMotif' => 5])['contours']['hole'];
        foreach (['count', 'color', 'closed', 'open', 'pages', 'warnings'] as $key) {
            self::assertSame($fixture['contours']['hole'][$key], $hole[$key], $key);
        }
        self::assertSame(array_column($fixture['contours']['hole']['diameters'], 'diameterMm'), array_column($hole['diameters'], 'diameterMm'));
    }

    public function testTargetReadsHolesTolerantly(): void
    {
        $t = TargetResolver::fromConfiguration(['holes' => ['count' => 4, 'source' => 'manual', 'diameterMm' => 5, 'edgeMm' => 'x']], 1,
            ['pattern' => 'corners', 'perPiece' => 4, 'total' => 40, 'countSource' => 'fixed', 'diameterMm' => 6, 'edgeMm' => 12]);
        self::assertSame(['count' => 4, 'source' => 'manual', 'diameterMm' => 6.0, 'edgeMm' => 12.0, 'pattern' => 'corners', 'perPiece' => 4, 'total' => 40, 'countSource' => 'fixed'], $t['holes']);
        self::assertNull(TargetResolver::fromConfiguration([], 1)['holes'], 'ohne Bohrungen');
        self::assertSame(['holes' => true, 'auto' => false, 'count' => 4, 'diameterMm' => 6.0], ContourCheck::expectations($t));
        self::assertSame(['holes' => false, 'auto' => false, 'count' => null, 'diameterMm' => null], ContourCheck::expectations(['holes' => 'kaputt']));
    }

    public function testConfiguratorTargetTakesHolesFromMensura(): void
    {
        $holes = ['pattern' => 'corners', 'perPiece' => 4, 'total' => 24, 'countSource' => 'fixed', 'diameterMm' => 5.5, 'edgeMm' => 11];
        $t = TargetResolver::fromConfigurationTarget(['productId' => 'p', 'configuration' => ['format' => ['width' => 1000, 'height' => 700]], 'holes' => $holes]);
        self::assertSame(['holes' => true, 'auto' => false, 'count' => 4, 'diameterMm' => 5.5], ContourCheck::expectations($t), 'festes Bohrbild aus Mensura (0.8.3)');
        self::assertNull(TargetResolver::fromConfigurationTarget(['productId' => 'p', 'configuration' => [], 'holes' => null])['holes'], 'ohne Bohrung');
        self::assertNull(TargetResolver::fromConfigurationTarget(['productId' => 'p', 'configuration' => []])['holes'], 'ältere Mensura ohne holes');
    }

    public function testCartPayloadKeepsContours(): void
    {
        $contours = ['hole' => ['count' => 4], 'cut' => null];
        $artwork = CartArtworkService::artworkOf(['delivery' => 'upload', 'uploadIds' => ['a'], 'contours' => $contours, 'fremd' => 1]);
        self::assertSame($contours, $artwork['contours'], 'contours überlebt den Filter (sonst verschwindet es beim nächsten PATCH)');
        self::assertArrayNotHasKey('fremd', $artwork);
        self::assertNull(CartArtworkService::artworkOf([])['contours']);
    }

    public function testDeviationsSendPositionToApproval(): void
    {
        $target = ['holes' => ['pattern' => 'corners', 'perPiece' => 4, 'countSource' => 'fixed', 'diameterMm' => 5.0]];
        $hole = ['count' => 6, 'diameters' => [['diameterMm' => 5.0, 'round' => true], ['diameterMm' => 8.0, 'round' => true]]];
        self::assertSame(['hole.count_mismatch', 'hole.diameter_mismatch'], ContourCheck::deviations($hole, $target));
        self::assertSame([], ContourCheck::deviations(['count' => 4, 'diameters' => [['diameterMm' => 5.4]]], $target), 'Toleranz ± 0,5 mm');
        self::assertSame([], ContourCheck::deviations(['count' => 6], ['holes' => ['pattern' => 'contour', 'perPiece' => 6, 'countSource' => 'file']]));
        self::assertSame([], ContourCheck::deviations(null, $target));

        $okCheck = ['status' => 'ok', 'results' => [['key' => 'format.size', 'status' => 'ok'], ['key' => 'bleed.present', 'status' => 'ok']]];
        self::assertSame(ArtworkStatus::APPROVED, ArtworkTriage::decide(CheckOption::NONE, $okCheck)['status']);
        $triage = ArtworkTriage::decide(CheckOption::NONE, $okCheck, ['hole.count_mismatch']);
        self::assertSame(ArtworkStatus::MANUAL_REVIEW, $triage['status'], 'Abweichung → Freigabe statt automatisch');
        self::assertStringContainsString('hole.count_mismatch', $triage['reason']);

        $items = OrderArtworkService::checkItems($okCheck, [], ['hole.count_mismatch']);
        $proof = array_values(array_filter($items, static fn (array $i): bool => $i['ruleKey'] === 'hole.proof'))[0];
        self::assertFalse($proof['done']);
        self::assertStringContainsString('Korrekturabzug', (string) $proof['message']);
    }

    /**
     * @param array<string, mixed> $o
     *
     * @return array<string, mixed>
     */
    private function raw(array $o): array
    {
        return (new FileAnalyzer(new ImageAnalyzer(), new NullLogger()))->analyze(TestFiles::pdf($o + ['width' => 1000, 'height' => 700]), 'pdf');
    }

    /**
     * @param array<string, mixed>      $configuration Teil der Mensura-Konfiguration
     * @param array<string, mixed>|null $mensuraHoles  ldMensura.holes
     * @param array<string, mixed>      $profile
     *
     * @return array{contours: array<string, mixed>|null, results: list<array<string, mixed>>}
     */
    private function check(array $raw, array $configuration = [], ?array $mensuraHoles = null, array $profile = []): array
    {
        $target = TargetResolver::fromConfiguration($configuration + ['format' => ['width' => 1000, 'height' => 700]], null, $mensuraHoles);

        return ContourCheck::evaluate($raw, $target, $profile + $this->profile(), null, $this->t());
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(): array
    {
        return ['contourNames' => ContourNames::DEFAULT, 'rules' => []];
    }

    private function t(): callable
    {
        return static fn (string $key, array $params = []): string => ProbaTexts::get($key, 'de-DE', array_map('strval', $params));
    }

    /**
     * @param array{results: list<array<string, mixed>>} $check
     *
     * @return array<string, array<string, mixed>>
     */
    private function results(array $check): array
    {
        $map = [];
        foreach ($check['results'] as $result) {
            $map[$result['key']] = $result;
        }

        return $map;
    }
}
