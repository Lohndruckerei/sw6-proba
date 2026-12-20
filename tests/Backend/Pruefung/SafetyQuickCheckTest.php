<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Analysis\FileAnalyzer;
use Lohndruckerei\Proba\Service\Analysis\ImageAnalyzer;
use Lohndruckerei\Proba\Service\Upload\FileTypeDetector;
use Lohndruckerei\Proba\Service\QuickCheck\ContourNames;
use Lohndruckerei\Proba\Service\QuickCheck\PagesCheck;
use Lohndruckerei\Proba\Service\QuickCheck\QuickCheckService;
use Lohndruckerei\Proba\Service\QuickCheck\TargetResolver;
use Lohndruckerei\Proba\Tests\Backend\Pruefung\Support\TestFiles;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Sicherheitsabstand in der Schnellprüfung (PT-4, Benutzer 20.12.): Warnung mit Kundenbestätigung und markierten Stellen.
 */
final class SafetyQuickCheckTest extends TestCase
{
    protected function tearDown(): void
    {
        TestFiles::cleanup();
    }

    public function testNearTextWarnsWithApprovalAndRegions(): void
    {
        $result = $this->safetyResult([['page' => 1, 'distanceMm' => 1.2, 'x' => 1.2, 'y' => 5.0, 'width' => 20.0, 'height' => 3.0]], 4.0);
        self::assertNotNull($result);
        self::assertSame('warning', $result['status']);
        self::assertTrue($result['customerApproval']);
        self::assertSame([['page' => 1, 'x' => 1.2, 'y' => 5.0, 'width' => 20.0, 'height' => 3.0]], $result['regions']);
        self::assertStringContainsString('1,2', $result['message']);
    }

    public function testTextInsideTheMarginAndUnknownDataGiveNoResult(): void
    {
        self::assertNull($this->safetyResult([['page' => 1, 'distanceMm' => 4.1, 'x' => 4, 'y' => 4, 'width' => 5, 'height' => 3]], 4.0));
        self::assertNull($this->safetyResult(null, 4.0), 'ohne Ghostscript keine Aussage');
    }

    /**
     * @param list<array<string, mixed>>|null $spans
     *
     * @return array<string, mixed>|null
     */
    private function safetyResult(?array $spans, float $safety): ?array
    {
        $service = new QuickCheckService(new FileTypeDetector(), new FileAnalyzer(new ImageAnalyzer(), new NullLogger()), new PagesCheck());
        $read = $service->read(TestFiles::pdf(['width' => 100, 'height' => 60, 'bleed' => 2]), 'a.pdf');
        $read['raw']['textNearEdge'] = $spans;
        $target = TargetResolver::fromConfiguration(['format' => ['width' => 100, 'height' => 60]], null);
        $profile = ['bleedMm' => 2.0, 'safetyMm' => $safety, 'alwaysManual' => false, 'minDpi' => 72, 'warnDpi' => 72, 'contourNames' => ContourNames::DEFAULT, 'rules' => [], 'profileIds' => []];
        $check = $service->evaluate($read['type'], $read['raw'], $target, $profile, 'de-DE', str_repeat('c', 32));
        foreach ($check['quickCheck']['results'] as $r) {
            if ($r['key'] === 'safety.margin') {
                return $r;
            }
        }

        return null;
    }
}
