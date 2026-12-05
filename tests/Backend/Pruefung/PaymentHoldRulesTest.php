<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Service\Payment\PaymentHoldRules as R;
use PHPUnit\Framework\TestCase;

/**
 * Zahlungstor bei Vorkasse (Q51, Admin-API 0.12, Ordo 1.1 5.3): Lesedienst, Ereignisse, Sperren, Bereich.
 */
final class PaymentHoldRulesTest extends TestCase
{
    private const ORDER = '0190b1c2d3e4f5061728394a5b6c7f01';
    private const EVENT = '0196000000007000800000000000e301';
    private const USER = '0196000000007000800000000000E001';

    /** @return array<string, mixed> */
    private static function values(array $override = []): array
    {
        return $override + [
            'orderId' => self::ORDER, 'eventId' => self::EVENT, 'occurredAt' => '2026-12-05T10:15:00+01:00',
            'cleared' => true, 'reason' => 'marked_paid', 'actor' => ['type' => 'user', 'userId' => self::USER, 'name' => 'Erika Muster'],
        ];
    }

    public function testClearanceOnlyHoldsOnExplicitFalse(): void
    {
        self::assertSame(['cleared' => false, 'reason' => 'prepayment_open', 'at' => null], R::clearance(['cleared' => false, 'reason' => 'prepayment_open', 'at' => null]));
        self::assertTrue(R::clearance(['cleared' => true, 'reason' => 'paid', 'at' => '2026-12-05T10:00:00+01:00'])['cleared']);
        // ohne Ordo, Fehler, unklare Antwort: geklärt
        self::assertTrue(R::clearance(null)['cleared']);
        self::assertTrue(R::clearance('nein')['cleared']);
        self::assertTrue(R::clearance([])['cleared']);
        self::assertTrue(R::clearance(['cleared' => 0])['cleared']);
        self::assertTrue(R::clearance(['cleared' => 'false'])['cleared']);
    }

    public function testOnCreate(): void
    {
        self::assertNull(R::onCreate(R::clearance(null), '2026-12-05T09:12:00+01:00'));
        $hold = R::onCreate(R::clearance(['cleared' => false, 'reason' => null]), '2026-12-05T09:12:00+01:00');
        self::assertNotNull($hold);
        self::assertTrue(R::active($hold));
        self::assertSame(['since' => '2026-12-05T09:12:00+01:00', 'reason' => null], R::view($hold));
    }

    public function testParse(): void
    {
        $p = R::parse(self::values(), R::EVENT_CLEARED);
        self::assertNotNull($p);
        self::assertSame(self::ORDER, $p['orderId']);
        self::assertSame(self::EVENT, $p['eventId']);
        self::assertTrue($p['cleared']);
        self::assertSame('marked_paid', $p['reason']);
        self::assertSame('user', $p['actorType']);
        self::assertSame(strtolower(self::USER), $p['actorUserId']);
        self::assertSame('Erika Muster', $p['actorName']);

        // maßgeblich ist der Name, nicht das Feld cleared
        $w = R::parse(self::values(['cleared' => true, 'reason' => null, 'actor' => ['type' => 'system', 'userId' => null, 'name' => 'Ordo']]), R::EVENT_WITHDRAWN);
        self::assertNotNull($w);
        self::assertFalse($w['cleared']);
        self::assertNull($w['actorUserId']);
        self::assertSame('system', $w['actorType']);

        self::assertNull(R::parse(self::values(['orderId' => 'kaputt']), R::EVENT_CLEARED));
        self::assertNull(R::parse(self::values(), 'ordo.order.completed'));
        $noEvent = R::parse(self::values(['eventId' => null]), R::EVENT_CLEARED);
        self::assertNotNull($noEvent);
        self::assertNull($noEvent['eventId']);
        $dt = R::parse(self::values(['occurredAt' => new \DateTimeImmutable('2026-12-05T10:15:00+01:00')]), R::EVENT_CLEARED);
        self::assertSame('2026-12-05T10:15:00+01:00', $dt['occurredAt'] ?? null);
    }

    public function testActiveViewAndArea(): void
    {
        self::assertFalse(R::active(null));
        self::assertFalse(R::active(['eventIds' => [self::EVENT]]));
        self::assertFalse(R::active(['since' => '', 'reason' => null]));
        self::assertTrue(R::active(['since' => '2026-12-05T09:12:00+01:00', 'reason' => null, 'eventIds' => []]));
        self::assertNull(R::view(['eventIds' => [self::EVENT]]));
        self::assertSame(['since' => 'x', 'reason' => 'r'], R::view(['since' => 'x', 'reason' => 'r', 'eventIds' => ['a']]));

        $hold = ['since' => '2026-12-05T09:12:00+01:00', 'reason' => null];
        self::assertSame('eingang', R::area('pruefung', $hold));
        self::assertSame('freigabe', R::area('freigabe', ['eventIds' => []]));
    }

    public function testActions(): void
    {
        $hold = ['since' => '2026-12-05T09:12:00+01:00', 'reason' => null];
        foreach (['check_item', 'reject', 'question', 'resume', 'approve', 'release', 'approval_request'] as $action) {
            self::assertFalse(R::allows($hold, $action), $action);
            self::assertTrue(R::allows(null, $action), $action);
        }
        self::assertTrue(R::allows($hold, 'note'));
        self::assertTrue(R::allows($hold, 'upload'));
        self::assertTrue(R::allows($hold, R::VERSION_ACTION));

        $all = ['check_item', 'reject', 'question', 'note', 'approval_request', 'upload', 'approve'];
        self::assertSame(['note', 'upload'], R::filterActions($all, $hold));
        self::assertSame($all, R::filterActions($all, ['eventIds' => []]));
        self::assertSame(['note'], R::filterActions(['note', 'approve'], $hold));
    }

    public function testStarted(): void
    {
        self::assertFalse(R::started(ArtworkStatus::MISSING, [], false));
        self::assertFalse(R::started(ArtworkStatus::MANUAL_REVIEW, [null, 'queued'], false));
        self::assertTrue(R::started(ArtworkStatus::MANUAL_REVIEW, ['done'], false));
        self::assertTrue(R::started(ArtworkStatus::CHECKING, ['failed'], false));
        self::assertTrue(R::started(ArtworkStatus::MANUAL_REVIEW, [], true));
        foreach ([ArtworkStatus::CUSTOMER_ACTION, ArtworkStatus::QUESTION, ArtworkStatus::AWAITING_APPROVAL, ArtworkStatus::APPROVED,
            ArtworkStatus::RELEASED, ArtworkStatus::EXCHANGE_REQUESTED] as $status) {
            self::assertTrue(R::started($status, [], false), $status);
        }
    }

    public function testDecide(): void
    {
        $hold = R::record(null, 'e1', true, '2026-12-05T09:12:00+01:00', null);
        $free = R::record($hold, 'e2', false);

        self::assertSame(R::DECIDE_RELEASE, R::decide(true, $hold, 'e2', false));
        self::assertSame(R::DECIDE_NOT_HELD, R::decide(true, null, 'e2', false));
        self::assertSame(R::DECIDE_HOLD, R::decide(false, $free, 'e3', false));
        self::assertSame(R::DECIDE_STARTED, R::decide(false, $free, 'e3', true));
        self::assertSame(R::DECIDE_ALREADY_HELD, R::decide(false, $hold, 'e3', true));
        // je eventId einmal
        self::assertSame(R::DECIDE_DUPLICATE, R::decide(true, $free, 'e2', false));
        self::assertSame(R::DECIDE_DUPLICATE, R::decide(false, $hold, 'e1', false));
        // ohne eventId keine Erkennung von Doppelten
        self::assertSame(R::DECIDE_RELEASE, R::decide(true, $hold, null, false));

        self::assertSame('artwork.payment_hold_released', R::logAction(R::DECIDE_RELEASE));
        self::assertSame('artwork.payment_hold_set', R::logAction(R::DECIDE_HOLD));
        self::assertSame('artwork.payment_hold_ignored', R::logAction(R::DECIDE_STARTED));
        self::assertNull(R::logAction(R::DECIDE_DUPLICATE));
        self::assertNull(R::logAction(R::DECIDE_NOT_HELD));
    }

    public function testRecord(): void
    {
        $hold = R::record(null, 'e1', true, '2026-12-05T09:12:00+01:00', 'prepayment_open');
        self::assertSame(['since' => '2026-12-05T09:12:00+01:00', 'reason' => 'prepayment_open', 'eventIds' => ['e1']], $hold);
        $free = R::record($hold, 'e2', false);
        self::assertSame(['eventIds' => ['e1', 'e2']], $free);
        self::assertFalse(R::active($free));
        $again = R::record($free, 'e2', true, '2026-12-06T08:00:00+01:00', null);
        self::assertSame(['e1', 'e2'], $again['eventIds']);

        $many = null;
        for ($i = 0; $i < R::MAX_EVENT_IDS + 5; ++$i) {
            $many = R::record($many, 'e' . $i, false);
        }
        self::assertCount(R::MAX_EVENT_IDS, $many['eventIds']);
        self::assertSame('e' . (R::MAX_EVENT_IDS + 4), end($many['eventIds']));
    }
}
