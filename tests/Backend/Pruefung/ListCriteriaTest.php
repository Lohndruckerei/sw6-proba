<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Workflow\ArtworkQueryService;
use PHPUnit\Framework\TestCase;

/**
 * Tempo der Arbeitsplatz-Listen: nur die Zuordnungen, die der Listeneintrag braucht; vom Protokoll nur die
 * Statuswechsel (waitingSince), keine Nachrichten; im Archiv die neuesten Positionen.
 */
final class ListCriteriaTest extends TestCase
{
    public function testListLoadsOnlyWhatTheQueueItemNeeds(): void
    {
        $plan = ArtworkQueryService::listPlan('pruefung');

        self::assertSame(['order.orderCustomer', 'orderLineItem', 'currentFile.checkItems', 'approvals'], $plan['associations']);
        self::assertNotContains('messages', $plan['associations']);
        self::assertNotContains('logs', $plan['associations']);
        self::assertSame(['status', 'artwork.created'], $plan['logActions']);
        self::assertSame(500, $plan['limit']);
    }

    public function testArchiveLoadsNewestFirstWorkAreasOldestFirst(): void
    {
        self::assertTrue(ArtworkQueryService::listPlan('archiv')['newestFirst']);
        foreach (array_keys(ArtworkQueryService::AREAS) as $area) {
            self::assertFalse(ArtworkQueryService::listPlan($area)['newestFirst'], $area);
        }
    }
}
