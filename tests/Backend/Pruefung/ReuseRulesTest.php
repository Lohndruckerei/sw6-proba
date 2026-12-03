<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Reorder\ReuseRules;
use PHPUnit\Framework\TestCase;

/**
 * Nachbestellung mit übernommenen Druckdaten (Q49): Quelle, Sollwerte, Status, Zuordnung aus dem Portal-Ereignis.
 */
final class ReuseRulesTest extends TestCase
{
    private const A = '0190d4e5f60718293a4b5c6d7e8f9001';
    private const B = '0190d4e5f60718293a4b5c6d7e8f9002';
    private const C = '0190d4e5f60718293a4b5c6d7e8f9003';
    private const D = '0190d4e5f60718293a4b5c6d7e8f9004';

    public function testSourceAndTarget(): void
    {
        self::assertTrue(ReuseRules::sourceUsable('approved', self::A));
        self::assertTrue(ReuseRules::sourceUsable('released', self::A));
        self::assertTrue(ReuseRules::sourceUsable('exchange_requested', self::A));
        self::assertFalse(ReuseRules::sourceUsable('manual_review', self::A), 'nicht freigegeben');
        self::assertFalse(ReuseRules::sourceUsable('approved', null), 'ohne Datei');
        self::assertTrue(ReuseRules::targetOpen('missing'));
        self::assertFalse(ReuseRules::targetOpen('checking'), 'neue Position hat schon Daten');
    }

    public function testChangedAndStatus(): void
    {
        $source = ['widthMm' => 1000, 'heightMm' => 700, 'sides' => 1, 'cutType' => 'rectangular', 'materialId' => 'm1', 'calculationId' => 'c1', 'motifs' => 1, 'quantity' => 5];
        self::assertSame([], ReuseRules::changed($source, ['quantity' => 50, 'widthMm' => '1000.0'] + $source), 'Menge zählt nicht, 1000 = "1000.0"');
        self::assertSame('approved', ReuseRules::status([]));
        $changed = ReuseRules::changed($source, ['heightMm' => 500, 'materialId' => 'm2'] + $source);
        self::assertSame(['heightMm', 'materialId'], $changed);
        self::assertSame('manual_review', ReuseRules::status($changed));
        self::assertSame(ReuseRules::TARGET_KEYS, ReuseRules::changed(null, $source), 'ohne Sollwerte der Quelle: alles geändert');
    }

    public function testReuseMapping(): void
    {
        self::assertSame(
            [self::A => self::B],
            ReuseRules::reuseMapping([self::A => self::B, self::C => self::D, 'x' => self::B], [self::A => 'reuse', self::C => 'new', 'x' => 'reuse'])
        );
        self::assertSame([], ReuseRules::reuseMapping([self::A => self::B], null), 'ohne Wahl: normale Bestellung');
        self::assertSame([], ReuseRules::reuseMapping('kaputt', []));
    }

    public function testView(): void
    {
        self::assertNull(ReuseRules::view(null));
        self::assertNull(ReuseRules::view(['withoutData' => true, 'sourceOrderNumber' => '10288']));
        $view = ReuseRules::view(['sourceOrderId' => self::A, 'sourceOrderNumber' => '10288', 'sourceLineItemId' => self::B, 'sourcePosition' => 2,
            'sourceVersionNumber' => 3, 'fileName' => 'plakat.pdf', 'sameTarget' => false, 'changed' => ['heightMm'], 'reusedAt' => '2026-12-03T20:00:00+00:00', 'portalEventId' => 'e1']);
        self::assertSame(['sourceOrderId', 'sourceOrderNumber', 'sourceLineItemId', 'sourcePosition', 'sourceVersionNumber', 'fileName', 'sameTarget', 'changed', 'reusedAt'], array_keys((array) $view));
        self::assertSame(3, $view['sourceVersionNumber']);
    }
}
