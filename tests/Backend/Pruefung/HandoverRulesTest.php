<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Handover\HandoverRules;
use PHPUnit\Framework\TestCase;

/**
 * Übergabe 1.4: Ziel aus Ordo/LieferLotse mit Rückfällen, Dateinamen, Link.
 */
final class HandoverRulesTest extends TestCase
{
    private const SUPPLIERS = [
        'materialId' => 'm1',
        'defaultSupplierId' => 's-intern',
        'suppliers' => [
            ['id' => 's-intern', 'supplierNumber' => 'INTERN', 'name' => 'INTERN', 'internal' => true, 'isDefault' => true, 'priority' => 0, 'code' => null],
            ['id' => 's-druck', 'supplierNumber' => 'L-1', 'name' => 'Druckerei Beispiel', 'internal' => false, 'isDefault' => false, 'priority' => 1, 'code' => 'DB'],
        ],
    ];

    public function testOrdoDecidesWhenPresent(): void
    {
        $t = HandoverRules::target(true, ['supplierId' => 's-druck', 'supplierName' => 'Druckerei Beispiel', 'internal' => false, 'redirected' => true, 'locked' => true], true, self::SUPPLIERS);
        self::assertSame([true, 'supplier', 's-druck', 'ordo', true, true], [$t['available'], $t['target'], $t['supplierId'], $t['source'], $t['locked'], $t['redirected']]);

        $open = HandoverRules::target(true, null, true, self::SUPPLIERS);
        self::assertFalse($open['available']);
        self::assertSame('ordo_open', $open['reason'], 'Ordo hat noch kein Ziel: keine Übergabe');
    }

    public function testWithoutOrdoDefaultSupplierOfMaterial(): void
    {
        $t = HandoverRules::target(false, null, true, self::SUPPLIERS);
        self::assertSame([true, 'opus', 's-intern', true, 'lieferlotse'], [$t['available'], $t['target'], $t['supplierId'], $t['internal'], $t['source']]);
        self::assertCount(2, $t['choices']);

        $noDefault = HandoverRules::target(false, null, true, ['defaultSupplierId' => null] + self::SUPPLIERS);
        self::assertSame([false, 'no_default'], [$noDefault['available'], $noDefault['reason']], 'kein stilles Ausweichen');

        $unknown = HandoverRules::target(false, null, true, ['materialId' => 'x', 'defaultSupplierId' => null, 'suppliers' => []]);
        self::assertSame('no_supplier', $unknown['reason']);
    }

    public function testStaffChoiceWithoutOrdo(): void
    {
        $t = HandoverRules::target(false, null, true, self::SUPPLIERS, ['supplierId' => 'S-DRUCK']);
        self::assertSame(['supplier', 's-druck', 'manual'], [$t['target'], $t['supplierId'], $t['source']]);
        self::assertSame('supplier_unknown', HandoverRules::target(false, null, true, self::SUPPLIERS, ['supplierId' => 'fremd'])['reason']);
        self::assertSame(['opus', 'manual'], [HandoverRules::target(false, null, false, null, ['target' => 'opus'])['target'], HandoverRules::target(false, null, false, null, ['target' => 'opus'])['source']]);
    }

    public function testDestinationForTheFile(): void
    {
        $iface = [['id' => 'i1', 'name' => 'Mail', 'transport' => 'email', 'artworkMode' => 'link', 'active' => true, 'isDefault' => true]];
        $d = HandoverRules::destination(HandoverRules::target(false, null, true, self::SUPPLIERS, ['supplierId' => 's-druck']), true, $iface);
        self::assertSame(['supplier', 's-druck', 'manual', true, $iface], [$d['target'], $d['supplierId'], $d['source'], $d['chooseable'], $d['interfaces']]);
        self::assertCount(2, $d['suppliers']);

        $ordo = HandoverRules::destination(HandoverRules::target(true, ['supplierId' => 's-intern', 'internal' => true], true, self::SUPPLIERS), false, $iface);
        self::assertSame(['opus', [], false], [$ordo['target'], $ordo['interfaces'], $ordo['chooseable']]);
        self::assertArrayNotHasKey('suppliers', $ordo);

        self::assertNull(HandoverRules::destination(HandoverRules::target(true, null, true, self::SUPPLIERS), false, []), 'Ordo offen = null');

        $noDefault = HandoverRules::destination(HandoverRules::target(false, null, true, ['defaultSupplierId' => null] + self::SUPPLIERS), true, $iface);
        self::assertSame([null, 'no_default', false, 'lieferlotse', [], true], [$noDefault['target'], $noDefault['reason'], $noDefault['internal'], $noDefault['source'], $noDefault['interfaces'], $noDefault['chooseable']]);
        self::assertCount(2, $noDefault['suppliers'], 'Wahl aus den Lieferanten des Materials');

        $noSupplier = HandoverRules::destination(HandoverRules::target(false, null, true, ['materialId' => 'x', 'defaultSupplierId' => null, 'suppliers' => []]), true, []);
        self::assertSame([null, 'no_supplier', []], [$noSupplier['target'], $noSupplier['reason'], $noSupplier['suppliers']], 'Q33: auch INTERN nicht');
        self::assertNull($d['reason']);
    }

    public function testChannelNames(): void
    {
        self::assertSame(['mail', 'sftp', 'ftp', 'portal', 'event', 'manual', 'manual'], array_map(
            HandoverRules::channel(...), ['email', 'sftp', 'ftp', 'portal_manual', 'event', 'webhook', null],
        ));
    }

    public function testTokenVault(): void
    {
        $vault = new \Lohndruckerei\Proba\Service\Handover\TokenVault('geheim');
        $stored = $vault->encrypt('abc_DEF-123');
        self::assertNotNull($stored);
        self::assertStringNotContainsString('abc_DEF', (string) $stored);
        self::assertSame('abc_DEF-123', $vault->decrypt($stored));
        self::assertNull((new \Lohndruckerei\Proba\Service\Handover\TokenVault('anderes'))->decrypt($stored), 'anderer Schlüssel');
        self::assertNull($vault->decrypt('kaputt'));
        self::assertNull((new \Lohndruckerei\Proba\Service\Handover\TokenVault(''))->encrypt('x'), 'ohne Schlüssel nichts speichern');
    }

    public function testFallbackInternalWithoutLieferLotseOrMaterial(): void
    {
        foreach ([[false, self::SUPPLIERS], [true, null]] as [$has, $suppliers]) {
            $t = HandoverRules::target(false, null, $has, $suppliers);
            self::assertSame([true, 'opus', null, 'fallback'], [$t['available'], $t['target'], $t['supplierId'], $t['source']]);
        }
    }

    public function testFileName(): void
    {
        self::assertSame('10064_2_1_10x_1000x700.pdf', HandoverRules::fileName('10064', 2, 1, 10, 1000, 700, 'PDF'));
        self::assertSame('10064_1_3_30x.tif', HandoverRules::fileName('10064', 0, 3, 30, null, 700, 'tif'));
        self::assertSame('A-1-2_1_1_1x_10x10.jpg', HandoverRules::fileName('A/1 2', 1, 0, 0, 10, 10, '.jpg'));
    }

    public function testLinkAndSendStatus(): void
    {
        self::assertTrue(HandoverRules::linkUsable('sent', new \DateTimeImmutable('+1 day')));
        self::assertFalse(HandoverRules::linkUsable('sent', new \DateTimeImmutable('-1 minute')));
        self::assertFalse(HandoverRules::linkUsable('superseded', new \DateTimeImmutable('+1 day')));
        self::assertFalse(HandoverRules::linkUsable('prepared', null));
        self::assertSame('sent', HandoverRules::statusAfterSend(['success' => true]));
        self::assertSame('failed', HandoverRules::statusAfterSend(['success' => false]));
    }
}
