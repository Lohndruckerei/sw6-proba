<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckOrigin;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Order\OrderArtworkService;
use Lohndruckerei\Proba\Service\QuickCheck\ManualItems;
use PHPUnit\Framework\TestCase;

/**
 * Feste Checklisten-Punkte aus dem Prüfprofil (Q48): Profil-Texte werden Punkte, die der Mitarbeiter abhakt.
 */
final class ManualItemsTest extends TestCase
{
    public function testNormalize(): void
    {
        self::assertSame(
            ['Roll-up: Kassette prüfen', 'Motiv entspricht Bestellung'],
            ManualItems::normalize(['  Roll-up:   Kassette prüfen ', '', null, 7, ['label' => 'Motiv entspricht Bestellung'], 'roll-up: kassette prüfen'])
        );
        self::assertSame([], ManualItems::normalize(null));
        self::assertSame([], ManualItems::normalize('kein Array'));
        self::assertCount(ManualItems::MAX_ITEMS, ManualItems::normalize(array_map(static fn (int $i): string => 'Punkt ' . $i, range(1, 30))));
        self::assertSame(ManualItems::MAX_LENGTH, mb_strlen(ManualItems::normalize([str_repeat('ä', 500)])[0]));
    }

    public function testMergeAcrossProfiles(): void
    {
        self::assertSame(['A', 'B', 'C'], ManualItems::merge(['A', 'B'], ['b', 'C']));
    }

    public function testKeyIsStableAndCaseInsensitive(): void
    {
        $key = ManualItems::key('Roll-up: Kassette prüfen');
        self::assertMatchesRegularExpression('/^manual\.[0-9a-f]{12}$/', $key);
        self::assertSame($key, ManualItems::key('roll-up: KASSETTE prüfen'));
        self::assertTrue(ManualItems::isManualKey($key));
        self::assertFalse(ManualItems::isManualKey('review.required'));
    }

    public function testCheckItemsAppendManualItems(): void
    {
        $quickCheck = ['results' => [
            ['key' => 'file.type', 'status' => CheckResult::OK, 'message' => 'PDF'],
            ['key' => 'review.required', 'status' => CheckResult::NOT_CHECKED, 'message' => 'Immer manuell prüfen'],
        ]];
        $items = OrderArtworkService::checkItems($quickCheck, ['Roll-up: Kassette prüfen', 'Roll-up: Kassette prüfen ', 'Motiv entspricht Bestellung']);

        self::assertCount(4, $items);
        self::assertSame(['file.type', 'review.required'], array_column(\array_slice($items, 0, 2), 'ruleKey'));
        $manual = \array_slice($items, 2);
        self::assertSame(['Roll-up: Kassette prüfen', 'Motiv entspricht Bestellung'], array_column($manual, 'message'));
        foreach ($manual as $item) {
            self::assertTrue($item['manual']);
            self::assertFalse($item['done']);
            self::assertSame(CheckResult::NOT_CHECKED, $item['result']);
            self::assertSame(CheckOrigin::USER, $item['origin']);
            self::assertTrue(ManualItems::isManualKey($item['ruleKey']));
            self::assertGreaterThan(500, $item['position'] + 1);
        }
        self::assertFalse($items[0]['manual']);
    }

    public function testCheckItemsWithoutManualItems(): void
    {
        self::assertCount(1, OrderArtworkService::checkItems(['results' => [['key' => 'file.type', 'status' => 'ok']]]));
        self::assertCount(1, OrderArtworkService::checkItems(['results' => [['key' => 'file.type', 'status' => 'ok']]], null));
    }
}
