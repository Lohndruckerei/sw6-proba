<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Service\Production\ProductionReturnRules as R;
use PHPUnit\Framework\TestCase;

/**
 * Zurück aus der Produktion (Q50, Opus 0.8): Beispiel aus sw6-opus fixtures/events/v08/step-rerouted-data-check.json.
 */
final class ProductionReturnRulesTest extends TestCase
{
    private const LINE = '0196000000007000800000000000d061';
    private const VERSION = '0196000000007000800000000000aa61';
    private const EVENT = '01960000000070008000000000009802';

    /** @return array<string, mixed> */
    private static function values(array $reroute = []): array
    {
        return [
            'name' => 'opus.step.rerouted', 'eventId' => self::EVENT, 'occurredAt' => '2026-11-30T11:20:00+01:00',
            'actor' => ['type' => 'user', 'name' => 'Max Muster', 'userId' => '0196000000007000800000000000E001'],
            'jobId' => '0196000000007000800000000000a001', 'jobNumber' => '10061-1', 'lineItemId' => self::LINE,
            'stationName' => 'Laminieren', 'note' => 'Schnittkontur fehlt, Kunde liefert neu',
            'reroute' => $reroute + ['toStationName' => 'Datenprüfung', 'reasonCode' => 'data_error',
                'reason' => 'Daten fehlerhaft: Schnittkontur fehlt, Kunde liefert neu', 'toDataCheck' => true, 'versionId' => self::VERSION],
        ];
    }

    public function testParse(): void
    {
        $p = R::parse(self::values());
        self::assertNotNull($p);
        self::assertSame(self::LINE, $p['lineItemId']);
        self::assertSame('Laminieren', $p['stationName']);
        self::assertSame('data_error', $p['reasonCode']);
        self::assertSame('Daten fehlerhaft: Schnittkontur fehlt, Kunde liefert neu', $p['reason']);
        self::assertSame('Max Muster', $p['actorName']);
        self::assertSame('0196000000007000800000000000e001', $p['actorUserId']);
        self::assertSame(self::VERSION, $p['versionId']);
        self::assertSame(self::EVENT, $p['eventId']);
    }

    public function testParseIgnoresOtherReroutes(): void
    {
        self::assertNull(R::parse(self::values(['toDataCheck' => false])));
        self::assertNull(R::parse(['reroute' => ['toDataCheck' => true]]), 'ohne Position');
        $p = R::parse(self::values(['reason' => '', 'versionId' => null]));
        self::assertSame('Schnittkontur fehlt, Kunde liefert neu', $p['reason'], 'ohne Grund der Hinweis');
        self::assertNull($p['versionId']);
    }

    public function testDecide(): void
    {
        self::assertSame(R::DECIDE_RETURN, R::decide(ArtworkStatus::RELEASED, self::VERSION, self::VERSION, self::EVENT, null));
        self::assertSame(R::DECIDE_RETURN, R::decide(ArtworkStatus::RELEASED, self::VERSION, null, null, null), 'Version unbekannt');
        self::assertSame(R::DECIDE_VERSION_OUTDATED, R::decide(ArtworkStatus::RELEASED, 'ffff0000000070008000000000000000', self::VERSION, self::EVENT, null));
        self::assertSame(R::DECIDE_NOT_RELEASED, R::decide(ArtworkStatus::EXCHANGE_REQUESTED, self::VERSION, self::VERSION, self::EVENT, null));
        self::assertSame(R::DECIDE_NOT_RELEASED, R::decide(ArtworkStatus::MANUAL_REVIEW, self::VERSION, self::VERSION, self::EVENT, null));
        self::assertSame(R::DECIDE_DUPLICATE, R::decide(ArtworkStatus::RELEASED, self::VERSION, self::VERSION, self::EVENT, ['eventIds' => [self::EVENT]]));
    }

    public function testRecordAndViews(): void
    {
        $p = R::parse(self::values());
        $first = R::record(null, $p, 1, '2026-12-04T10:00:00+01:00', true);
        self::assertSame(1, $first['count']);
        self::assertSame([self::EVENT], $first['eventIds']);
        self::assertSame('2026-11-30T11:20:00+01:00', $first['returnedAt']);

        $second = R::record($first, ['eventId' => 'abc'] + $p, 2, 'now', true);
        self::assertSame(2, $second['count']);
        self::assertSame([self::EVENT, 'abc'], $second['eventIds']);

        $ignored = R::record($second, ['eventId' => 'def'] + $p, 2, 'now', false);
        self::assertSame(2, $ignored['count'], 'ignoriert zählt nicht');
        self::assertContains('def', $ignored['eventIds']);
        self::assertNull(R::view(R::record(null, $p, 1, 'now', false)), 'nur ignoriert: kein Hinweis');

        $view = R::view($first);
        self::assertArrayNotHasKey('eventIds', $view);
        self::assertSame(['returnedAt', 'stationName', 'jobNumber', 'reasonCode', 'reason', 'actorName', 'versionId', 'versionNumber', 'count'], array_keys($view));

        self::assertSame('Laminieren', R::queueView($first, ArtworkStatus::MANUAL_REVIEW)['stationName']);
        self::assertNull(R::queueView($first, ArtworkStatus::RELEASED), 'wieder übergeben: kein Chip');
        self::assertNull(R::queueView(null, ArtworkStatus::MANUAL_REVIEW));
    }

    public function testEventIdsAreCapped(): void
    {
        $stored = ['eventIds' => array_map(static fn (int $i): string => 'e' . $i, range(1, 25))];
        self::assertCount(R::MAX_EVENT_IDS, R::record($stored, ['eventId' => 'neu'], null, 'now', false)['eventIds']);
    }
}
