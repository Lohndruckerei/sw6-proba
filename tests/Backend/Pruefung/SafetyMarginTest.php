<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Preflight\SafetyMargin;
use PHPUnit\Framework\TestCase;

/**
 * Sicherheitsabstand (PT-4): Abstand der Textrahmen aus Ghostscript txtwrite zur Schnittkante.
 */
final class SafetyMarginTest extends TestCase
{
    /** 100 × 60 mm Endformat mit 2 mm Beschnitt = 104 × 64 mm (294,8 × 181,4 pt) */
    private const PAGES = [['trimMm' => ['width' => 100, 'height' => 60], 'bleedMm' => ['top' => 2, 'right' => 2, 'bottom' => 2, 'left' => 2]]];

    public function testTextNearTheEdgeIsFound(): void
    {
        // linke Kante 9 pt = 3,2 mm vom Rand der Datei = 1,2 mm vom Endformat
        $xml = '<page><span bbox="9 100 60 100" font="Arial" size="10.0"><char bbox="9 100 20 100" c="T"/></span></page>';
        $near = SafetyMargin::nearest($xml, self::PAGES, 4.0);
        self::assertSame(1.2, $near['minMm']);
        self::assertSame([1], $near['pages']);
        self::assertSame(1, $near['page']);
    }

    public function testTextInsideIsOk(): void
    {
        // 50 pt = 17,6 mm vom linken Rand, Grundlinie bei 90 pt (31,8 mm von oben): innen
        $xml = '<page><span bbox="50 90 120 90" font="Arial" size="10.0"/></page>';
        $near = SafetyMargin::nearest($xml, self::PAGES, 4.0);
        self::assertSame([], $near['pages']);
        self::assertGreaterThan(10, $near['minMm']);
    }

    public function testNoTextAndUnknownPages(): void
    {
        self::assertSame(['minMm' => null, 'page' => null, 'pages' => []], SafetyMargin::nearest('<page></page>', self::PAGES, 4.0));
        self::assertSame(['minMm' => null, 'page' => null, 'pages' => []], SafetyMargin::nearest('<page><span bbox="1 1 2 1" size="5"/></page>', [], 4.0));
    }
}
