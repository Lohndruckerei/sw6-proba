<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus as S;
use Lohndruckerei\Proba\Service\Station\HomeTileRules as R;
use PHPUnit\Framework\TestCase;

/**
 * Stationen Stufe 5 (Ordo-Vertrag 1.25, admin-api.md 5.16.4): Probas Kacheln für die Startseiten.
 */
final class HomeTileRulesTest extends TestCase
{
    private const TODAY = '2026-12-14';
    private const PROFILE_A = '0196000000007000800000000000c0a1';
    private const PROFILE_B = '0196000000007000800000000000c0b1';

    private static function row(string $status, ?string $due = null, array $extra = []): array
    {
        return $extra + ['status' => $status, 'due' => $due, 'checkProfileId' => null, 'paymentHold' => null, 'externalRequest' => null];
    }

    /** @return array<string, array<string, mixed>> */
    private static function byKey(array $tiles): array
    {
        $result = [];
        foreach ($tiles as $entry) {
            $result[$entry['tile']['key']] = $entry;
        }

        return $result;
    }

    public function testOnlyOwnStationsWithOpenArea(): void
    {
        $own = R::ownStations([
            ['id' => 's1', 'plugin' => 'proba', 'typeKey' => 'proba.check'],
            ['id' => 's2', 'plugin' => 'proba', 'typeKey' => 'list:ld.proba.workspace/ausgang'],
            ['id' => 's3', 'plugin' => 'proba', 'typeKey' => 'list:ld.proba.workspace/archiv'],
            ['id' => 's4', 'plugin' => 'ordo', 'typeKey' => 'list:ld.ordo.workspace/artwork'],
            ['id' => 's5', 'plugin' => 'opus', 'typeKey' => 'opus.station'],
        ]);
        self::assertSame(['s1', 's2'], array_column($own, 'id'));
        self::assertSame(['pruefung', 'ausgang'], array_column($own, 'area'));
    }

    public function testStatusesForQueryWithoutReleased(): void
    {
        self::assertNotContains(S::RELEASED, R::activeStatuses());
        self::assertContains(S::MANUAL_REVIEW, R::activeStatuses());
        self::assertContains(S::AWAITING_APPROVAL, R::activeStatuses());
    }

    public function testTallyLikeWorkspaceAreas(): void
    {
        $rows = [
            self::row(S::MANUAL_REVIEW, '2026-12-10'),            // Prüfung, überfällig
            self::row(S::CHECKING, self::TODAY),                  // Prüfung, heute
            self::row(S::IN_WORK, '2026-12-20'),                  // Prüfung
            self::row(S::AWAITING_APPROVAL, '2026-12-01'),        // Ausgang, überfällig
            self::row(S::QUESTION),                               // Ausgang, ohne Termin
            self::row(S::MISSING, '2026-12-13'),                  // Eingang, überfällig
            self::row(S::RELEASED, '2026-12-01'),                 // übergeben: zählt nicht
            self::row(S::APPROVED, '2026-12-14T00:00:00'),        // Freigabe, heute
        ];
        $tally = R::tally($rows, self::TODAY);
        self::assertSame(['total' => 3, 'overdue' => 1, 'today' => 1], $tally['areas']['pruefung']);
        self::assertSame(['total' => 2, 'overdue' => 1, 'today' => 0], $tally['areas']['ausgang']);
        self::assertSame(['total' => 1, 'overdue' => 1, 'today' => 0], $tally['areas']['eingang']);
        self::assertSame(['total' => 1, 'overdue' => 0, 'today' => 1], $tally['areas']['freigabe']);
    }

    public function testHeldAndRequestedCountInInbox(): void
    {
        $request = ['requestId' => 'x', 'state' => 'open'];
        $rows = [
            self::row(S::MANUAL_REVIEW, null, ['externalRequest' => json_encode($request)]),
            self::row(S::RELEASED, null, ['externalRequest' => $request]),
            self::row(S::RELEASED, null, ['externalRequest' => ['requestId' => 'y', 'state' => 'accepted']]),
            self::row(S::APPROVED, null, ['paymentHold' => ['since' => '2026-12-01T10:00:00+00:00']]),
        ];
        $tally = R::tally($rows, self::TODAY);
        self::assertSame(3, $tally['areas']['eingang']['total']);
        self::assertSame(0, $tally['areas']['pruefung']['total']);
        self::assertSame(0, $tally['areas']['freigabe']['total']);
    }

    public function testThreeTilesWithStatesSectionsAndLinks(): void
    {
        $tally = R::tally([
            self::row(S::MANUAL_REVIEW, '2026-12-10'),
            self::row(S::MANUAL_REVIEW, '2026-12-11'),
            self::row(S::AWAITING_APPROVAL, '2026-12-01'),
            self::row(S::CUSTOMER_ACTION),
        ], self::TODAY);
        $tiles = self::byKey(R::tiles($tally));
        self::assertSame([R::TILE_TO_CHECK, R::TILE_WAITING, R::TILE_OVERDUE], array_keys($tiles));

        $check = $tiles[R::TILE_TO_CHECK];
        self::assertSame('metrics', $check['section']);
        self::assertSame(2, $check['tile']['value']);
        self::assertSame('warn', $check['tile']['state']);
        self::assertSame('proba', $check['tile']['plugin']);
        self::assertSame('ld_proba.viewer', $check['tile']['privilege']);
        self::assertSame(['name' => 'ld.proba.workspace', 'params' => ['area' => 'pruefung']], array_diff_key($check['tile']['to'], ['query' => 1]));

        self::assertSame(2, $tiles[R::TILE_WAITING]['tile']['value']);
        self::assertSame('ausgang', $tiles[R::TILE_WAITING]['tile']['to']['params']['area']);

        $late = $tiles[R::TILE_OVERDUE];
        self::assertSame('attention', $late['section']);
        self::assertSame(3, $late['tile']['value']);
        self::assertSame('err', $late['tile']['state']);
        self::assertSame(['area' => 'pruefung'], $late['tile']['to']['params']);
        self::assertSame(['urgency' => 'overdue'], $late['tile']['to']['query']);
        self::assertSame(['ld-proba.workspace.areas.pruefung.title', 'ld-proba.workspace.areas.ausgang.title'], array_column($late['tile']['rows'], 'label'));
        self::assertSame([2, 1], array_column($late['tile']['rows'], 'value'));
    }

    public function testOverdueTileCalmWhenNothingLate(): void
    {
        $tiles = self::byKey(R::tiles(R::tally([], self::TODAY)));
        self::assertSame('metrics', $tiles[R::TILE_OVERDUE]['section']);
        self::assertSame(0, $tiles[R::TILE_OVERDUE]['tile']['value']);
        self::assertSame('ok', $tiles[R::TILE_OVERDUE]['tile']['state']);
        self::assertArrayNotHasKey('to', $tiles[R::TILE_OVERDUE]['tile']);
        self::assertSame(0, $tiles[R::TILE_TO_CHECK]['tile']['value']);

        $today = self::byKey(R::tiles(R::tally([self::row(S::QUESTION, self::TODAY)], self::TODAY)));
        self::assertSame('warn', $today[R::TILE_OVERDUE]['tile']['state']);
        self::assertSame(['urgency' => 'today'], $today[R::TILE_OVERDUE]['tile']['to']['query']);
    }

    public function testStationTilesOnlyWhereSomethingIsDue(): void
    {
        $own = R::ownStations([
            ['id' => 'inbox', 'plugin' => 'proba', 'typeKey' => 'proba.inbox'],
            ['id' => 'out', 'plugin' => 'proba', 'typeKey' => 'list:ld.proba.workspace/ausgang'],
            ['id' => 'rel', 'plugin' => 'proba', 'typeKey' => 'proba.release'],
        ]);
        $tally = R::tally([
            self::row(S::MISSING, '2026-12-01'),
            self::row(S::QUESTION, self::TODAY),
            self::row(S::APPROVED, '2026-12-31'),
        ], self::TODAY, $own);
        $tiles = array_column(R::stationTiles($own, $tally), 'tile', 'stationId');
        self::assertSame(['inbox', 'out'], array_keys($tiles));
        self::assertSame('err', $tiles['inbox']['state']);
        self::assertSame('ld-proba.home.overdue', $tiles['inbox']['label']);
        self::assertSame(['urgency' => 'overdue'], $tiles['inbox']['to']['query']);
        self::assertSame('warn', $tiles['out']['state']);
        self::assertSame('ld-proba.home.dueToday', $tiles['out']['label']);
        self::assertSame(R::TILE_STATION, $tiles['out']['key']);
    }

    public function testCheckStationsSplitByProfileWithCatchAll(): void
    {
        $own = R::ownStations([
            ['id' => 'a', 'plugin' => 'proba', 'typeKey' => 'proba.check', 'config' => ['checkProfileIds' => [self::PROFILE_A]]],
            ['id' => 'rest', 'plugin' => 'proba', 'typeKey' => 'proba.check', 'config' => ['catchAll' => true]],
            ['id' => 'list', 'plugin' => 'proba', 'typeKey' => 'list:ld.proba.workspace/pruefung'],
        ]);
        $tally = R::tally([
            self::row(S::MANUAL_REVIEW, '2026-12-01', ['checkProfileId' => self::PROFILE_A]),
            self::row(S::MANUAL_REVIEW, '2026-12-02', ['checkProfileId' => self::PROFILE_B]),
            self::row(S::MANUAL_REVIEW, '2026-12-03'),
        ], self::TODAY, $own);
        self::assertSame(1, $tally['stations']['a']['overdue']);
        self::assertSame(2, $tally['stations']['rest']['overdue']);
        self::assertSame(3, $tally['stations']['list']['overdue']);
    }

    public function testUrgencyAgainstGivenDay(): void
    {
        self::assertSame('overdue', R::urgency('2026-12-13', self::TODAY));
        self::assertSame('today', R::urgency('2026-12-14T23:00:00+00:00', self::TODAY));
        self::assertSame('normal', R::urgency('2026-12-15', self::TODAY));
        self::assertSame('normal', R::urgency(null, self::TODAY));
        self::assertSame('normal', R::urgency('bald', self::TODAY));
    }

    public function testWidgetsStandardMitZielUndSprache(): void
    {
        $de = array_column(R::widgets('de-DE'), null, 'key');
        self::assertSame([R::TILE_TO_CHECK, R::TILE_WAITING], array_keys($de));
        foreach ($de as $widget) {
            self::assertTrue($widget['standard']);
            self::assertSame('artwork', $widget['area']);
            self::assertSame(R::PRIVILEGE, $widget['privilege']);
        }
        self::assertSame('pruefung', $de[R::TILE_TO_CHECK]['to']['params']['area']);
        self::assertSame('ausgang', $de[R::TILE_WAITING]['to']['params']['area']);
        self::assertSame('Wartet auf Kunden', $de[R::TILE_WAITING]['label']);
        self::assertSame('Waiting for customer', array_column(R::widgets('en-GB'), 'label')[1]);
    }
}
