<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Service\Account\AccountRules;
use PHPUnit\Framework\TestCase;

/**
 * Druckdaten im Kundenkonto (Store-API 0.7): nächste Aktion, feste Tabelle canUpload, Übersicht, Datentausch.
 */
final class AccountRulesTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../../../docs/contract/fixtures/account/bestellung-gemischt.json';

    public function testNextAction(): void
    {
        $expected = [
            'missing' => 'upload', 'external_pending' => 'upload', 'customer_action' => 'upload', 'awaiting_approval' => 'approve',
            'question' => 'answer', 'in_work' => null, 'checking' => null, 'manual_review' => null, 'approved' => null,
            'released' => null, 'exchange_requested' => null, 'cancelled' => null,
        ];
        foreach (ArtworkStatus::ALL as $status) {
            self::assertArrayHasKey($status, $expected, 'jeder Status ist in der Tabelle');
            self::assertSame($expected[$status], AccountRules::nextAction($status), $status);
        }
    }

    public function testUploadTable(): void
    {
        foreach (ArtworkStatus::ALL as $status) {
            $result = AccountRules::upload($status, false);
            $blocked = match ($status) {
                ArtworkStatus::IN_WORK => 'in_work',
                ArtworkStatus::AWAITING_APPROVAL => 'awaiting_approval',
                ArtworkStatus::CANCELLED => 'order_closed',
                default => null,
            };
            self::assertSame(['canUpload' => $blocked === null, 'uploadBlockedReason' => $blocked], $result, $status);
            self::assertSame(['canUpload' => false, 'uploadBlockedReason' => 'order_closed'], AccountRules::upload($status, true), 'abgeschlossen: ' . $status);
        }
        self::assertTrue(AccountRules::orderClosed('cancelled'));
        self::assertTrue(AccountRules::orderClosed('completed'));
        self::assertFalse(AccountRules::orderClosed('open'));
        self::assertFalse(AccountRules::orderClosed(null));
        self::assertTrue(AccountRules::exchange('released'));
        self::assertTrue(AccountRules::exchange('exchange_requested'));
        self::assertFalse(AccountRules::exchange('approved'));
    }

    public function testFixtureFollowsTheRules(): void
    {
        $order = json_decode((string) file_get_contents(self::FIXTURE), true, 512, \JSON_THROW_ON_ERROR);
        foreach ($order['items'] as $item) {
            self::assertSame(AccountRules::nextAction($item['status']), $item['nextAction'], 'nextAction ' . $item['status']);
            self::assertSame(AccountRules::upload($item['status'], false)['canUpload'], $item['canUpload'], 'canUpload ' . $item['status']);
            self::assertSame(AccountRules::exchange($item['status']), $item['exchange'], 'exchange ' . $item['status']);
        }
    }

    public function testSummary(): void
    {
        self::assertSame(['open' => 4, 'nextAction' => 'approve', 'status' => null], AccountRules::summary(['upload', 'upload', 'approve', null, null, 'answer']));
        self::assertSame(['open' => 2, 'nextAction' => 'upload', 'status' => null], AccountRules::summary(['answer', 'upload']), 'Daten vor Rückfrage (Q39)');
        self::assertSame(['open' => 0, 'nextAction' => null, 'status' => null], AccountRules::summary([null, null]));
    }

    public function testSummaryStatusWithoutAction(): void
    {
        // F5/Q45 (Store-API 0.7.1): ohne Handlungsbedarf der früheste Stand der Positionen
        self::assertSame('checking', AccountRules::summary([null, null], ['released', 'checking'])['status']);
        self::assertSame('manual_review', AccountRules::summary([null], ['manual_review'])['status']);
        self::assertSame('in_work', AccountRules::summary([null, null], ['approved', 'in_work'])['status']);
        self::assertSame('approved', AccountRules::summary([null, null], ['released', 'approved'])['status']);
        self::assertSame('exchange_requested', AccountRules::summary([null, null], ['released', 'exchange_requested'])['status']);
        self::assertSame('released', AccountRules::summary([null, null], ['released', 'released'])['status']);
        self::assertNull(AccountRules::summary(['approve', null], ['awaiting_approval', 'checking'])['status'], 'Aktion geht vor');
    }

    public function testExchangeRequest(): void
    {
        $files = [
            ['id' => 'v2', 'status' => 'rejected', 'fileName' => 'neu.pdf', 'createdAt' => '2026-11-30T10:00:00+01:00'],
            ['id' => 'v3', 'status' => 'requested', 'fileName' => 'neu2.pdf', 'createdAt' => '2026-11-30T12:00:00+01:00'],
        ];
        self::assertNull(AccountRules::exchangeRequest($files, []));

        $declined = [
            ['action' => 'exchange.declined', 'fileId' => 'v2', 'createdAt' => '2026-11-30T11:15:00+01:00', 'text' => 'Schon gedruckt.'],
            ['action' => 'exchange.requested', 'fileId' => 'v2', 'createdAt' => '2026-11-30T10:00:00+01:00', 'text' => null],
        ];
        self::assertSame(['status' => 'declined', 'requestedAt' => '2026-11-30T10:00:00+01:00', 'fileName' => 'neu.pdf', 'decidedAt' => '2026-11-30T11:15:00+01:00', 'text' => 'Schon gedruckt.'],
            AccountRules::exchangeRequest($files, $declined));

        $open = array_merge([['action' => 'exchange.requested', 'fileId' => 'v3', 'createdAt' => '2026-11-30T12:00:00+01:00', 'text' => null]], $declined);
        self::assertSame('open', AccountRules::exchangeRequest($files, $open)['status'], 'die neueste Anfrage zählt');
        self::assertSame('neu2.pdf', AccountRules::exchangeRequest($files, $open)['fileName']);

        $accepted = array_merge([['action' => 'exchange.accepted', 'fileId' => 'v3', 'createdAt' => '2026-11-30T13:00:00+01:00', 'text' => null]], $open);
        self::assertSame(['status' => 'accepted', 'requestedAt' => '2026-11-30T12:00:00+01:00', 'fileName' => 'neu2.pdf', 'decidedAt' => '2026-11-30T13:00:00+01:00', 'text' => null],
            AccountRules::exchangeRequest($files, $accepted));
    }
}
