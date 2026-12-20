<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileSource;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckOrigin;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Preflight\CheckItemMerger;
use Lohndruckerei\Proba\Service\Preflight\DeepCheckService;
use Lohndruckerei\Proba\Service\Preflight\OpenToolsEngine;
use Lohndruckerei\Proba\Service\Preflight\PreflightReport;
use Lohndruckerei\Proba\Service\Preflight\PreflightRequest;
use Lohndruckerei\Proba\Service\Preflight\ProcessRunner;
use Lohndruckerei\Proba\Service\Preflight\ToolLocator;
use PHPUnit\Framework\TestCase;

/**
 * Tiefenprüfung (Stufe 4, Gerüst): Werkzeugsuche, Regeln im PHP-Weg, qpdf über ein nachgebildetes Werkzeug,
 * Prüfprofil (aus, Schwere), Übernahme in die Checkliste.
 */
final class DeepCheckTest extends TestCase
{
    /** @var list<string> */
    private array $temp = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->temp) as $path) {
            is_dir($path) ? @rmdir($path) : @unlink($path);
        }
    }

    public function testWithoutToolsPhpRulesRunAndToolRulesStayOpen(): void
    {
        $report = $this->engine([])->check($this->request($this->pdf()));
        $results = self::byKey($report);

        self::assertSame(PreflightReport::DONE, $report->status);
        self::assertArrayNotHasKey('file.readable', $results, 'ohne qpdf bleibt die Schnellprüfung stehen');
        self::assertSame(CheckResult::OK, $results['color.profile']['status'], 'fehlendes Ausgabeprofil ist nur Info (F-5)');
        self::assertSame(CheckResult::OK, $results['fonts.embedded']['status']);
        self::assertSame(['fonts' => 0], $results['fonts.embedded']['value']);
        self::assertSame(CheckResult::OK, $results['transparency']['status']);
        self::assertSame(CheckResult::OK, $results['spot.unexpected']['status']);
        self::assertSame(CheckResult::NOT_CHECKED, $results['color.total_ink']['status']);
        self::assertSame(['tool' => 'gs', 'available' => false], $results['color.total_ink']['value']);
        self::assertStringContainsString('nicht installiert', $results['color.total_ink']['message']);
        self::assertSame(CheckResult::NOT_CHECKED, $report->summary());
        self::assertFalse($report->tools['qpdf']['available']);

        $array = $report->toArray();
        self::assertSame('open-tools', $array['engine']);
        self::assertSame(CheckResult::NOT_CHECKED, $array['summary']);
        self::assertIsInt($array['durationMs']);
    }

    public function testOutputIntentFontsAndTransparency(): void
    {
        $pdf = $this->pdf(outputIntent: true, fonts: [
            '/F1 << /Type /Font /Subtype /Type1 /BaseFont /ABCDEF+Frutiger /FontDescriptor << /FontFile3 9 0 R >> >>',
            '/F2 << /Type /Font /Subtype /TrueType /BaseFont /Arial >>',
            '/F3 << /Type /Font /Subtype /Type0 /BaseFont /Myriad /DescendantFonts [<< /Type /Font /Subtype /CIDFontType2 /FontDescriptor << /FontFile2 9 0 R >> >>] >>',
            '/F4 << /Type /Font /Subtype /Type3 /Name /T3 >>',
        ], extGState: '/GS1 << /ca 0.5 /OP true >> /GS2 << /BM /Multiply >>');
        $results = self::byKey($this->engine([])->check($this->request($pdf)));

        self::assertSame(CheckResult::OK, $results['color.profile']['status']);
        self::assertSame('FOGRA39', $results['color.profile']['value']['condition']);
        self::assertSame(CheckResult::ERROR, $results['fonts.embedded']['status']);
        self::assertSame([['name' => 'Arial', 'pages' => [1]]], $results['fonts.embedded']['value']['missing']);
        self::assertSame(4, $results['fonts.embedded']['value']['fonts']);
        self::assertStringContainsString('Arial', $results['fonts.embedded']['message']);
        self::assertSame(CheckResult::WARNING, $results['transparency']['status']);
        self::assertSame(['opacity' => [1], 'blend' => [1], 'overprint' => [1]], $results['transparency']['value']);
    }

    public function testDeclaredButUnusedFontIsIgnored(): void
    {
        $pdf = $this->pdf(fonts: ['/F2 << /Type /Font /Subtype /TrueType /BaseFont /Arial >>'], useFonts: false);
        $results = self::byKey($this->engine([])->check($this->request($pdf)));
        self::assertSame(CheckResult::OK, $results['fonts.embedded']['status'], 'nicht gesetzte Schrift (PT-7)');
    }

    public function testFontsInFormXObjectAreFound(): void
    {
        $pdf = $this->pdf(form: true);
        $results = self::byKey($this->engine([])->check($this->request($pdf)));

        self::assertSame(CheckResult::ERROR, $results['fonts.embedded']['status']);
        self::assertSame('Helvetica', $results['fonts.embedded']['value']['missing'][0]['name']);
    }

    public function testUnexpectedSpotColors(): void
    {
        $analysis = ['spotColors' => [
            ['name' => 'CutContour', 'pages' => [1]],
            ['name' => 'PANTONE 485 C', 'pages' => [1, 2]],
            ['name' => 'Weiss', 'pages' => [1]],
            ['name' => 'Stanze links', 'pages' => [2]],
        ]];
        $results = self::byKey($this->engine([])->check($this->request($this->pdf(), analysis: $analysis, cutContour: 'Stanze links')));

        self::assertSame(CheckResult::WARNING, $results['spot.unexpected']['status']);
        self::assertSame([['name' => 'PANTONE 485 C', 'pages' => [1, 2]]], $results['spot.unexpected']['value']['colors']);
    }

    public function testSpotColorsAreReadFromThePdfWithoutAnalysis(): void
    {
        $pdf = $this->pdf(spot: 'HKS 43 K');
        $results = self::byKey($this->engine([])->check($this->request($pdf)));

        self::assertSame(CheckResult::WARNING, $results['spot.unexpected']['status']);
        self::assertSame('HKS 43 K', $results['spot.unexpected']['value']['colors'][0]['name']);
    }

    public function testProfileSwitchesRulesOffAndChangesSeverity(): void
    {
        $profile = ['rules' => [
            'transparency' => ['enabled' => false],
            'color.profile' => ['severity' => 'error'],
            'fonts.embedded' => ['severity' => 'warning'],
        ]];
        $pdf = $this->pdf(fonts: ['/F2 << /Type /Font /Subtype /TrueType /BaseFont /Arial >>']);
        $results = self::byKey($this->engine([])->check($this->request($pdf, profile: $profile)));

        self::assertSame(CheckResult::SKIPPED, $results['transparency']['status']);
        self::assertSame(CheckResult::ERROR, $results['color.profile']['status']);
        self::assertSame(CheckResult::WARNING, $results['fonts.embedded']['status']);
    }

    public function testUnreadableFileIsNotChecked(): void
    {
        $path = $this->file("not a pdf\n");
        $results = self::byKey($this->engine([])->check($this->request($path)));

        self::assertSame(CheckResult::NOT_CHECKED, $results['color.profile']['status']);
        self::assertSame(CheckResult::NOT_CHECKED, $results['fonts.embedded']['status']);
    }

    public function testQpdfResultsAreMapped(): void
    {
        $pdf = $this->pdf();
        foreach ([0 => CheckResult::OK, 3 => CheckResult::WARNING, 2 => CheckResult::ERROR] as $exit => $expected) {
            $qpdf = $this->tool('qpdf', 'qpdf version 11.9.0', "echo \"WARNING: \$3: file is damaged\"\necho \"checking \$3\"\nexit $exit");
            $report = $this->engine(['qpdf' => $qpdf])->check($this->request($pdf));
            $result = self::byKey($report)['file.readable'];

            self::assertSame($expected, $result['status'], 'Exit ' . $exit);
            self::assertSame('qpdf', $result['value']['tool']);
            self::assertSame('11.9.0', $result['value']['version']);
            self::assertSame(['WARNING: file is damaged'], $result['value']['messages']);
            self::assertTrue($report->tools['qpdf']['available']);
        }
    }

    public function testToolLocatorFindsToolsAndVersions(): void
    {
        $dir = $this->dir();
        $this->tool('gs', '10.02.1', 'exit 0', $dir);
        $this->tool('pdfcpu', 'pdfcpu: v0.8.1 dev', 'exit 0', $dir);
        $locator = new ToolLocator(new ProcessRunner(), null, $dir);

        self::assertSame($dir . '/gs', $locator->find('gs'));
        self::assertSame('10.02.1', $locator->version('gs'));
        self::assertSame('0.8.1', $locator->version('pdfcpu'));
        self::assertNull($locator->find('qpdf'));
        self::assertNull($locator->find('rm'), 'nur bekannte Werkzeuge');
        self::assertSame(['available' => false], $locator->status()['qpdf']);

        $broken = $this->tool('qpdf', 'x', 'exit 0', $this->dir(), versionExit: 1);
        self::assertNull((new ToolLocator(new ProcessRunner(), ['qpdf' => $broken]))->find('qpdf'), 'nicht lauffähig zählt als fehlend');
    }

    public function testRunnerStopsAtTimeoutAndPassesArgumentsWithoutShell(): void
    {
        $run = (new ProcessRunner())->run(['/bin/sh', '-c', 'sleep 5'], 1);
        self::assertTrue($run['timedOut']);
        self::assertSame(124, $run['exit']);

        $run = (new ProcessRunner())->run(['/bin/echo', '$(id); a b'], 5);
        self::assertSame("\$(id); a b\n", $run['stdout']);
        self::assertSame(0, $run['exit']);
    }

    public function testEngineSupportsPdfAndAiOnly(): void
    {
        $engine = $this->engine([]);
        self::assertTrue($engine->supports('pdf'));
        self::assertTrue($engine->supports('ai'));
        self::assertFalse($engine->supports('jpg'));
        self::assertFalse($engine->supports('eps'));
    }

    public function testDeepCheckAppliesToCheckOptionAndStaffPdfOnTakeover(): void
    {
        self::assertTrue(DeepCheckService::applies(CheckOption::CHECK, ArtworkFileSource::CUSTOMER));
        self::assertTrue(DeepCheckService::applies(CheckOption::TAKEOVER, ArtworkFileSource::STAFF));
        self::assertFalse(DeepCheckService::applies(CheckOption::TAKEOVER, ArtworkFileSource::CUSTOMER));
        self::assertFalse(DeepCheckService::applies(CheckOption::NONE, ArtworkFileSource::CUSTOMER));
        self::assertFalse(DeepCheckService::applies(null, ArtworkFileSource::STAFF));
    }

    public function testMergeIntoChecklist(): void
    {
        $existing = [
            ['id' => 'a', 'ruleKey' => 'file.readable', 'position' => 0],
            ['id' => 'b', 'ruleKey' => 'color.profile', 'position' => 1, 'doneByUserId' => 'u1'],
            ['id' => 'c', 'ruleKey' => 'motif.matches', 'position' => 5, 'manual' => true],
        ];
        $results = [
            PreflightReport::result('file.readable', CheckResult::WARNING, 'qpdf', ['tool' => 'qpdf']),
            PreflightReport::result('color.profile', CheckResult::WARNING, 'kein Profil'),
            PreflightReport::result('fonts.embedded', CheckResult::OK, 'alle', ['fonts' => 2]),
            PreflightReport::result('color.total_ink', CheckResult::NOT_CHECKED, 'offen', 'x'),
            PreflightReport::result('fonts.embedded', CheckResult::OK, 'doppelt'),
            PreflightReport::result('motif.matches', CheckResult::OK, 'nie automatisch'),
        ];
        $merge = CheckItemMerger::merge($existing, $results);

        self::assertSame([[
            'id' => 'a', 'result' => CheckResult::WARNING, 'origin' => CheckOrigin::DEEP_CHECK, 'message' => 'qpdf',
            'value' => ['tool' => 'qpdf'], 'expected' => null, 'done' => false,
        ]], $merge['update']);
        self::assertSame(['color.profile', 'fonts.embedded', 'motif.matches'], $merge['kept']);
        self::assertCount(2, $merge['create']);
        self::assertSame(['fonts.embedded', 6, true], [$merge['create'][0]['ruleKey'], $merge['create'][0]['position'], $merge['create'][0]['done']]);
        self::assertSame(['color.total_ink', 7, false, ['value' => 'x']], [$merge['create'][1]['ruleKey'], $merge['create'][1]['position'], $merge['create'][1]['done'], $merge['create'][1]['value']]);
        self::assertSame(CheckOrigin::DEEP_CHECK, $merge['create'][1]['origin']);
    }

    /**
     * @param array<string, string|null> $paths
     */
    private function engine(array $paths): OpenToolsEngine
    {
        $runner = new ProcessRunner();

        return new OpenToolsEngine(new ToolLocator($runner, $paths + ['gs' => null, 'qpdf' => null, 'pdfcpu' => null]), $runner);
    }

    /**
     * @param array<string, mixed>      $profile
     * @param array<string, mixed>|null $analysis
     */
    private function request(string $path, array $profile = [], ?array $analysis = null, ?string $cutContour = null): PreflightRequest
    {
        return new PreflightRequest($path, 'pdf', CheckOption::CHECK, $profile, $analysis, $cutContour);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function byKey(PreflightReport $report): array
    {
        return array_column($report->results, null, 'key');
    }

    /**
     * Kleines PDF ohne Querverweistabelle (der Leser findet die Objekte selbst).
     *
     * @param list<string> $fonts
     */
    private function pdf(bool $outputIntent = false, array $fonts = [], string $extGState = '', bool $form = false, ?string $spot = null, bool $useFonts = true): string
    {
        $resources = '';
        if ($fonts !== []) {
            $resources .= '/Font << ' . implode(' ', $fonts) . ' >> ';
        }
        if ($extGState !== '') {
            $resources .= '/ExtGState << ' . $extGState . ' >> ';
        }
        if ($form) {
            $resources .= '/XObject << /Fm1 6 0 R >> ';
        }
        if ($spot !== null) {
            $resources .= '/ColorSpace << /CS0 [/Separation /' . str_replace(' ', '#20', $spot) . ' /DeviceCMYK << /FunctionType 2 /Domain [0 1] /C0 [0 0 0 0] /C1 [0 1 0 0] /N 1 >>] >> ';
        }
        $catalog = '<< /Type /Catalog /Pages 2 0 R'
            . ($outputIntent ? ' /OutputIntents [<< /Type /OutputIntent /S /GTS_PDFX /OutputConditionIdentifier (FOGRA39) /DestOutputProfile 9 0 R >>]' : '')
            . ' >>';
        $content = '0 0 0 1 k 0 0 100 100 re f';
        if ($useFonts) {
            foreach ($fonts as $font) {
                if (preg_match('~^/(\S+) <<~', $font, $m) === 1) {
                    $content .= ' BT /' . $m[1] . ' 12 Tf (x) Tj ET'; // nur gesetzte Schriften zählen (PT-7)
                }
            }
        }
        $objects = [
            1 => $catalog,
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 283.465 198.425] /Resources << ' . $resources . '>> /Contents 4 0 R >>',
            4 => "<< /Length " . \strlen($content) . " >>\nstream\n" . $content . "\nendstream",
            9 => "<< /Length 4 >>\nstream\nabcd\nendstream",
        ];
        if ($form) {
            $formContent = 'BT /F1 12 Tf (Hallo) Tj ET';
            $objects[6] = '<< /Type /XObject /Subtype /Form /BBox [0 0 100 100] /Resources << /Font << /F1 << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> >> >> /Length '
                . \strlen($formContent) . " >>\nstream\n" . $formContent . "\nendstream";
        }
        $out = "%PDF-1.6\n";
        foreach ($objects as $id => $body) {
            $out .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $out .= "trailer\n<< /Root 1 0 R >>\n%%EOF\n";

        return $this->file($out);
    }

    private function file(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'ld-proba-test-');
        file_put_contents($path, $content);
        $this->temp[] = $path;

        return $path;
    }

    private function dir(): string
    {
        $dir = sys_get_temp_dir() . '/ld-proba-tools-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $this->temp[] = $dir;

        return $dir;
    }

    /**
     * Nachgebildetes Werkzeug: gibt bei der Versionsabfrage $version aus, sonst führt es $body aus.
     */
    private function tool(string $name, string $version, string $body, ?string $dir = null, int $versionExit = 0): string
    {
        $path = ($dir ?? $this->dir()) . '/' . $name;
        file_put_contents($path, "#!/bin/sh\nif [ \"\$1\" = \"--version\" ] || [ \"\$1\" = \"version\" ]; then echo \"$version\"; exit $versionExit; fi\n$body\n");
        chmod($path, 0755);
        $this->temp[] = $path;

        return $path;
    }
}
