<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Preflight\DeepCheckView;
use Lohndruckerei\Proba\Service\Preflight\PreflightReport;
use PHPUnit\Framework\TestCase;

/**
 * Prüfbericht der Tiefenprüfung in der Akte (Admin-API 0.8 files[].deepCheck), Beispielfall fixtures/admin/artwork-deep-check.json.
 */
final class DeepCheckViewTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../../../docs/contract/fixtures/admin/artwork-deep-check.json';

    public function testNullWithoutReport(): void
    {
        self::assertNull(DeepCheckView::fromReport(null));
        self::assertNull(DeepCheckView::fromReport(['status' => 'unbekannt']));
    }

    public function testDoneReportLikeFixture(): void
    {
        $expected = json_decode((string) file_get_contents(self::FIXTURE), true, 512, \JSON_THROW_ON_ERROR)['files'][0]['deepCheck'];
        $report = (new PreflightReport(
            engine: 'open-tools',
            results: $expected['results'],
            tools: [
                'gs' => ['available' => true, 'path' => '/usr/bin/gs', 'version' => '10.05.1'],
                'qpdf' => ['available' => true, 'path' => '/usr/bin/qpdf', 'version' => '12.2.0'],
                'pdfcpu' => ['available' => false, 'path' => null, 'version' => null],
            ],
            startedAt: new \DateTimeImmutable('2026-11-30T10:16:02.000+01:00'),
            finishedAt: new \DateTimeImmutable('2026-11-30T10:16:03.840+01:00'),
        ))->toArray();
        $view = DeepCheckView::fromReport($report);

        self::assertSame($expected, $view, 'wie der Beispielfall des Vertrags');
        self::assertStringNotContainsString('/usr/bin', (string) json_encode($view), 'keine Serverpfade');
    }

    public function testSkippedAndFailed(): void
    {
        self::assertSame(['status' => 'skipped', 'engine' => 'open-tools', 'reason' => 'type', 'type' => 'jpg'],
            DeepCheckView::fromReport(['status' => 'skipped', 'reason' => 'type', 'type' => 'jpg', 'engine' => 'open-tools']));
        self::assertSame(['status' => 'skipped', 'engine' => 'open-tools', 'reason' => 'superseded'],
            DeepCheckView::fromReport(['status' => 'skipped', 'reason' => 'superseded', 'engine' => 'open-tools']));
        $failed = DeepCheckView::fromReport(['status' => 'failed', 'engine' => 'open-tools', 'error' => str_repeat('x', 800), 'tools' => []]);
        self::assertSame('failed', $failed['status']);
        self::assertSame(500, mb_strlen($failed['error']));
        self::assertArrayNotHasKey('summary', $failed);
        self::assertSame(['status' => 'queued'], DeepCheckView::fromReport(['status' => 'queued', 'queuedAt' => '2026-12-01T10:00:00+01:00']));
    }
}
