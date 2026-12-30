<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Preflight\CheckItemMerger;
use Lohndruckerei\Proba\Service\Preflight\KeptFormat;
use PHPUnit\Framework\TestCase;

/** W-15: Behält der Kunde das Format bewusst, sind die Format-Punkte erledigt – auch nach der Tiefenprüfung. */
final class KeptFormatTest extends TestCase
{
    public function testOnlyFormatPointsWithDeviation(): void
    {
        self::assertTrue(KeptFormat::covers('format.size', 'error', ['format.size']));
        self::assertTrue(KeptFormat::covers('format.ratio', 'warning', ['format.size']));
        self::assertFalse(KeptFormat::covers('format.size', 'error', []));
        self::assertFalse(KeptFormat::covers('image.resolution', 'warning', ['format.size']));
        self::assertFalse(KeptFormat::covers('format.size', 'not_checked', ['format.size']));
    }

    public function testCustomerSeesHintInsteadOfError(): void
    {
        $check = ['status' => 'error', 'results' => [['key' => 'format.size', 'status' => 'error'], ['key' => 'format.ratio', 'status' => 'warning']]];
        self::assertSame('warning', KeptFormat::customerStatus($check, ['format.size']));
        self::assertSame('error', KeptFormat::customerStatus($check, []));
        $check['results'][] = ['key' => 'fonts.embedded', 'status' => 'error'];
        self::assertSame('error', KeptFormat::customerStatus($check, ['format.size']));
    }

    public function testDeepCheckKeepsThemDone(): void
    {
        $merge = CheckItemMerger::merge(
            [['id' => 'a', 'ruleKey' => 'format.size', 'manual' => false, 'doneByUserId' => null, 'position' => 1]],
            [['key' => 'format.size', 'status' => 'error'], ['key' => 'format.ratio', 'status' => 'warning'], ['key' => 'fonts.embedded', 'status' => 'error']],
            ['format.size'],
        );
        self::assertTrue($merge['update'][0]['done']);
        self::assertSame(['format.ratio' => true, 'fonts.embedded' => false], array_column($merge['create'], 'done', 'ruleKey'));
    }
}
