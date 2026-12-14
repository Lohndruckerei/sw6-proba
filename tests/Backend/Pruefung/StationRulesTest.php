<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Service\Station\StationRules as R;
use PHPUnit\Framework\TestCase;

/**
 * Stationen Stufe 2 (Ordo-Vertrag 1.22, admin-api.md 5.13): Schritte, Knöpfe, Ausführen, Prüfstationen (P3), Anfragen von außen.
 */
final class StationRulesTest extends TestCase
{
    private const PROFILE_A = '0196000000007000800000000000c0a1';
    private const PROFILE_B = '0196000000007000800000000000c0b1';
    private const REQUEST = '0196000000007000800000000000e301';
    private const LINE = '0196000000007000800000000000d061';

    /** @return array<string, array<string, mixed>> Schlüssel => Schritt */
    private static function byKey(array $steps): array
    {
        return array_column($steps, null, 'key');
    }

    /** @return list<string> */
    private static function keys(array $actions): array
    {
        return array_map(static fn ($a): string => \is_array($a) ? $a['key'] : $a, $actions);
    }

    public function testFourStepsInRuleOrderNeverSkippable(): void
    {
        $steps = R::steps(['status' => ArtworkStatus::MANUAL_REVIEW]);
        self::assertSame([R::STEP_INBOX, R::STEP_CHECK, R::STEP_CUSTOMER, R::STEP_RELEASE], array_column($steps, 'key'));
        self::assertSame(['done', 'current', 'planned', 'planned'], array_column($steps, 'state'));
        foreach ($steps as $step) {
            self::assertFalse($step['skippable']);
            self::assertStringStartsWith('proba.', $step['stationTypeKey']);
        }
    }

    public function testStatusMapsToCurrentStep(): void
    {
        $map = [
            ArtworkStatus::MISSING => R::STEP_INBOX, ArtworkStatus::EXTERNAL_PENDING => R::STEP_INBOX,
            ArtworkStatus::CHECKING => R::STEP_CHECK, ArtworkStatus::IN_WORK => R::STEP_CHECK,
            ArtworkStatus::AWAITING_APPROVAL => R::STEP_CUSTOMER, ArtworkStatus::QUESTION => R::STEP_CUSTOMER,
            ArtworkStatus::APPROVED => R::STEP_RELEASE, ArtworkStatus::EXCHANGE_REQUESTED => R::STEP_RELEASE,
        ];
        foreach ($map as $status => $step) {
            self::assertSame($step, R::currentStep($status), $status);
            self::assertSame('current', self::byKey(R::steps(['status' => $status]))[$step]['state'], $status);
        }
        self::assertNull(R::currentStep(ArtworkStatus::RELEASED));
    }

    public function testReleasedAllDoneWithTarget(): void
    {
        $steps = self::byKey(R::steps(['status' => ArtworkStatus::RELEASED, 'releasedAt' => '2026-12-13T10:00:00+00:00', 'targetName' => 'Comdatek']));
        self::assertSame(['done'], array_values(array_unique(array_column($steps, 'state'))));
        self::assertSame('Comdatek', $steps[R::STEP_RELEASE]['hint']);
        self::assertSame(['specific:download'], self::keys($steps[R::STEP_RELEASE]['actions']));
    }

    public function testForwardOnCheckIsApproveNotWhileChecking(): void
    {
        [$actions, $privileges] = R::actions(R::STEP_CHECK, ArtworkStatus::MANUAL_REVIEW);
        self::assertSame(['forward', 'specific:upload', 'specific:download'], self::keys($actions));
        self::assertSame(['ld_proba.editor'], $privileges['forward']);
        self::assertTrue($actions[1]['primary']);
        [$actions] = R::actions(R::STEP_CHECK, ArtworkStatus::CHECKING);
        self::assertNotContains('forward', self::keys($actions));
    }

    public function testReleaseNeedsReleasePrivilege(): void
    {
        [$actions, $privileges] = R::actions(R::STEP_RELEASE, ArtworkStatus::APPROVED);
        self::assertSame(['forward', 'back', 'move', 'specific:download'], self::keys($actions));
        self::assertSame(['ld_proba.release'], $privileges['forward']);
        self::assertSame(['ld_proba.editor'], $privileges['back']);
        // Datentausch angefragt: nur in der Proba-Akte entscheiden
        [$actions] = R::actions(R::STEP_RELEASE, ArtworkStatus::EXCHANGE_REQUESTED);
        self::assertSame(['specific:download'], self::keys($actions));
    }

    public function testCustomerStepHasNoForward(): void
    {
        [$actions] = R::actions(R::STEP_CUSTOMER, ArtworkStatus::AWAITING_APPROVAL);
        self::assertSame(['specific:download'], self::keys($actions));
        [$actions] = R::actions(R::STEP_CUSTOMER, ArtworkStatus::QUESTION);
        self::assertSame(['back', 'move', 'specific:download'], self::keys($actions));
    }

    public function testPaymentHoldBlocksAndOnlySpecific(): void
    {
        $hold = ['since' => '2026-12-13T08:00:00+00:00', 'reason' => 'prepayment'];
        $step = self::byKey(R::steps(['status' => ArtworkStatus::MANUAL_REVIEW, 'paymentHold' => $hold]))[R::STEP_CHECK];
        self::assertSame('blocked', $step['state']);
        self::assertStringContainsString('Zahlung', $step['hint']);
        self::assertSame(['specific:upload', 'specific:download'], self::keys($step['actions']));
        self::assertNotNull(R::plan('forward', R::STEP_CHECK, null, ArtworkStatus::MANUAL_REVIEW, true)['error']);
    }

    public function testPlan(): void
    {
        self::assertSame('approve', R::plan('forward', R::STEP_CHECK, null, ArtworkStatus::MANUAL_REVIEW)['do']);
        self::assertSame('release', R::plan('forward', R::STEP_RELEASE, null, ArtworkStatus::APPROVED)['do']);
        self::assertSame('review', R::plan('back', R::STEP_RELEASE, R::STEP_CHECK, ArtworkStatus::APPROVED)['do']);
        self::assertSame('review', R::plan('move', R::STEP_CUSTOMER, 'step:' . R::STEP_CHECK, ArtworkStatus::QUESTION)['do']);
        // nie überspringen, nie vorwärts verschieben, nicht in den Eingang zurück, Stand veraltet
        self::assertStringContainsString('überspringen', (string) R::plan('skip', R::STEP_CHECK, null, ArtworkStatus::MANUAL_REVIEW)['error']);
        self::assertNotNull(R::plan('back', R::STEP_RELEASE, R::STEP_INBOX, ArtworkStatus::APPROVED)['error']);
        self::assertNotNull(R::plan('move', R::STEP_CHECK, R::STEP_RELEASE, ArtworkStatus::MANUAL_REVIEW)['error']);
        self::assertNotNull(R::plan('forward', R::STEP_CHECK, null, ArtworkStatus::APPROVED)['error']);
        self::assertNotNull(R::plan('forward', R::STEP_CUSTOMER, null, ArtworkStatus::AWAITING_APPROVAL)['error']);
    }

    public function testCheckStationsByProfileWithCatchAll(): void
    {
        $stations = [
            ['id' => 's-folie', 'config' => ['checkProfileIds' => [strtoupper(self::PROFILE_A)]]],
            ['id' => 's-rest', 'config' => ['catchAll' => true]],
        ];
        self::assertSame(['s-folie'], R::checkStations(self::PROFILE_A, $stations));
        self::assertSame(['s-rest'], R::checkStations(self::PROFILE_B, $stations));
        self::assertSame(['s-rest'], R::checkStations(null, $stations));
        self::assertSame([], R::checkStations(self::PROFILE_B, [$stations[0]]));
    }

    public function testStationsForIncludesListStations(): void
    {
        $all = [
            'proba.check' => [['id' => 'c1', 'config' => ['catchAll' => true]]],
            'list:ld.proba.workspace/pruefung' => [['id' => 'l-pr', 'config' => []]],
            'list:ld.proba.workspace/ausgang' => [['id' => 'l-aus', 'config' => []]],
        ];
        $ids = R::stationsFor(null, static fn (string $type): array => $all[$type] ?? []);
        self::assertSame(['c1', 'l-pr'], $ids[R::STEP_CHECK]);
        self::assertSame(['l-aus'], $ids[R::STEP_CUSTOMER]);
        self::assertSame([], $ids[R::STEP_RELEASE]);
    }

    public function testRequestLifecycle(): void
    {
        $values = ['requestId' => strtoupper(self::REQUEST), 'lineItemId' => self::LINE, 'reason' => ' Kunde hat neue Datei geschickt ',
            'actor' => ['userId' => null, 'name' => 'Max'], 'eventId' => 'e1', 'fromStep' => 'opus:step:1'];
        $request = R::parseRequest($values, '2026-12-13T10:00:00+00:00');
        self::assertNotNull($request);
        self::assertSame(self::REQUEST, $request['requestId']);
        self::assertSame('Kunde hat neue Datei geschickt', $request['reason']);
        self::assertSame('Max', $request['actor']);
        self::assertNull(R::parseRequest(['requestId' => 'x', 'lineItemId' => self::LINE], 'now'));

        self::assertTrue(R::accepts(null, $request));
        self::assertFalse(R::accepts($request, $request), 'dieselbe Anfrage zweimal');
        $other = ['requestId' => '0196000000007000800000000000e302', 'eventId' => 'e2'] + $request;
        self::assertFalse(R::accepts($request, $other), 'offene Anfrage bleibt');

        self::assertSame('request.note_required', R::decisionError($request, R::REQUEST_DECLINED, ' '));
        self::assertSame('request.decision_invalid', R::decisionError($request, 'maybe', null));
        self::assertNull(R::decisionError($request, R::REQUEST_ACCEPTED, null));
        $done = R::decided($request, R::REQUEST_DECLINED, 'Daten sind korrekt', 'Erika', 'now', 'e9');
        self::assertSame(R::REQUEST_DECLINED, $done['state']);
        self::assertNull(R::openRequest($done));
        self::assertSame('request.not_open', R::decisionError($done, R::REQUEST_ACCEPTED, null));
        self::assertTrue(R::accepts($done, $other), 'nach der Entscheidung neue Anfrage möglich');
        self::assertSame(R::REQUEST_DECLINED, R::view($done)['state']);
    }

    public function testStatusAfterAccept(): void
    {
        self::assertSame(ArtworkStatus::MANUAL_REVIEW, R::statusAfterAccept(ArtworkStatus::RELEASED));
        self::assertSame(ArtworkStatus::MANUAL_REVIEW, R::statusAfterAccept(ArtworkStatus::AWAITING_APPROVAL));
        self::assertNull(R::statusAfterAccept(ArtworkStatus::MANUAL_REVIEW));
        self::assertNull(R::statusAfterAccept(ArtworkStatus::MISSING));
        self::assertNull(R::statusAfterAccept(ArtworkStatus::EXCHANGE_REQUESTED));
    }

    public function testOpenRequestHint(): void
    {
        $step = self::byKey(R::steps(['status' => ArtworkStatus::APPROVED, 'externalRequest' => ['requestId' => self::REQUEST, 'state' => 'open']]))[R::STEP_RELEASE];
        self::assertStringContainsString('Anfrage von außen', $step['hint']);
    }

    /** Datenservice vorschlagen (Ordo 1.26, 5.17.4, E20): Notiz Pflicht, Minuten optional 1–1440 */
    public function testDataServiceInput(): void
    {
        self::assertSame('data_service.note_required', R::dataServiceError(null, null));
        self::assertSame('data_service.note_required', R::dataServiceError(20, '   '));
        self::assertSame('data_service.minutes_invalid', R::dataServiceError(0, 'Beschnitt ergänzt'));
        self::assertSame('data_service.minutes_invalid', R::dataServiceError(1441, 'Beschnitt ergänzt'));
        self::assertSame('data_service.minutes_invalid', R::dataServiceError('12,5', 'Beschnitt ergänzt'));
        self::assertSame('data_service.minutes_invalid', R::dataServiceError(true, 'Beschnitt ergänzt'));
        self::assertNull(R::dataServiceError(null, 'Beschnitt ergänzt'));
        self::assertNull(R::dataServiceError('', 'Beschnitt ergänzt'));
        self::assertNull(R::dataServiceError('20', 'Beschnitt ergänzt'));
        self::assertNull(R::dataServiceError(1440, 'Beschnitt ergänzt'));
    }

    public function testDataServiceValuesFollowContract(): void
    {
        $actor = ['type' => 'user', 'userId' => self::REQUEST, 'name' => 'Petra Prüfer'];
        $values = R::dataServiceValues('a1', ArtworkStatus::MANUAL_REVIEW, 'o1', 'l1', 'Flyer A5', '20', "  Beschnitt ergänzt \n", $actor, 'e1', '2026-12-14T10:00:00+01:00');
        foreach (['lineItemId', 'orderId', 'minutes', 'note', 'actor', 'eventId'] as $key) {
            self::assertArrayHasKey($key, $values, $key);
        }
        self::assertSame(20, $values['minutes']);
        self::assertSame('Beschnitt ergänzt', $values['note']);
        self::assertSame('l1', $values['lineItemId']);
        self::assertSame($actor, $values['actor']);
        self::assertNull(R::dataServiceValues('a1', 'x', 'o1', 'l1', null, null, 'n', $actor, 'e', 'now')['minutes']);
        self::assertSame(1000, mb_strlen(R::dataServiceValues('a1', 'x', 'o1', 'l1', null, null, str_repeat('ä', 1200), $actor, 'e', 'now')['note']));
        self::assertSame('proba.artwork.data_service_suggested', R::EVENT_DATA_SERVICE);
        // nie in Kundenmails: nicht im Flow Builder auswählbar
        self::assertStringNotContainsString('ArtworkDataServiceSuggestedEvent', (string) file_get_contents(__DIR__ . '/../../../src/Subscriber/FlowEventCollectorSubscriber.php'));
    }
}
