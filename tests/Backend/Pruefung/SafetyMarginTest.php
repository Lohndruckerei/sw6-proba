<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Preflight\SafetyMargin;
use PHPUnit\Framework\TestCase;

/**
 * Sicherheitsabstand (PT-4): Textrahmen aus Ghostscript txtwrite nahe der Schnittkante.
 */
final class SafetyMarginTest extends TestCase
{
    /** 100 × 60 mm Endformat mit 2 mm Beschnitt = 104 × 64 mm */
    private const PAGES = [['trimMm' => ['width' => 100, 'height' => 60], 'bleedMm' => ['top' => 2, 'right' => 2, 'bottom' => 2, 'left' => 2]]];

    public function testTextNearTheEdgeIsFoundWithItsBox(): void
    {
        // linke Kante 9 pt = 3,2 mm vom Rand der Datei = 1,2 mm vom Endformat
        $xml = '<page><span bbox="9 100 60 100" font="Arial" size="10.0"><char bbox="9 100 20 100" c="T"/></span></page>';
        $spans = SafetyMargin::nearSpans($xml, self::PAGES);
        self::assertCount(1, $spans);
        self::assertSame(1, $spans[0]['page']);
        self::assertSame(1.2, $spans[0]['distanceMm']);
        self::assertSame(1.2, $spans[0]['x'], 'Rahmen relativ zum Endformat');
    }

    public function testTextInsideTheMarginIsNotKept(): void
    {
        // 50 pt = 17,6 mm vom linken Rand, Grundlinie 90 pt: weit innen, über 15 mm
        self::assertSame([], SafetyMargin::nearSpans('<page><span bbox="90 90 120 90" font="Arial" size="10.0"/></page>', self::PAGES));
    }

    public function testNoTextAndUnknownPages(): void
    {
        self::assertSame([], SafetyMargin::nearSpans('<page></page>', self::PAGES));
        self::assertSame([], SafetyMargin::nearSpans('<page><span bbox="1 1 2 1" size="5"/></page>', []));
    }
}
