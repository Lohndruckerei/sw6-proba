<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Service\Cancel\CancelRules;
use Lohndruckerei\Proba\Service\Workflow\ArtworkQueryService;
use PHPUnit\Framework\TestCase;

/** Storno (Testtag B19): Regeln ohne Shopware. */
final class CancelRulesTest extends TestCase
{
    private const ITEM = '0123456789abcdef0123456789ABCDEF';

    public function testOnlyCancelledPositionsCount(): void
    {
        self::assertSame(strtolower(self::ITEM), CancelRules::cancelledLineItem(['position' => ['to' => 'cancelled', 'lineItemId' => self::ITEM]]));
        self::assertNull(CancelRules::cancelledLineItem(['position' => ['to' => 'shipped', 'lineItemId' => self::ITEM]]));
        self::assertNull(CancelRules::cancelledLineItem(['position' => ['to' => 'cancelled']]));
        self::assertNull(CancelRules::cancelledLineItem(['position' => ['to' => 'cancelled', 'lineItemId' => 'x']]));
        self::assertNull(CancelRules::cancelledLineItem([]));
    }

    public function testEveryOpenStatusCanBeClosedButOnlyOnce(): void
    {
        foreach (ArtworkStatus::ALL as $status) {
            self::assertSame($status !== ArtworkStatus::CANCELLED, CancelRules::applies($status), $status);
        }
    }

    public function testCancelledLeavesAllWorkAreas(): void
    {
        foreach (ArtworkQueryService::AREAS as $statuses) {
            self::assertNotContains(ArtworkStatus::CANCELLED, $statuses);
        }
        self::assertSame('archiv', ArtworkQueryService::areaOf(ArtworkStatus::CANCELLED));
    }
}
