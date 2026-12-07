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
        self::assertSame('10064 - 2.pdf', HandoverRules::fileName('10064 - 2', null, 'PDF'), 'Übergabe 1.8: ohne Version und Präfix');
        self::assertSame('10064 - 2_b.pdf', HandoverRules::fileName('10064 - 2', 'b', 'pdf'));
        self::assertSame('A1 2 - 1.jpg', HandoverRules::fileName('A/1 2 - 1', null, '.jpg'));
    }

    public function testFileModeOnlyWithPartsAndListedSupplier(): void
    {
        $s1 = '0190d4e5f60718293a4b5c6d7e8f00a1';
        self::assertNull(HandoverRules::fileMode(false, $s1, [$s1]), 'eine Datei: kein fileMode');
        self::assertSame('merged', HandoverRules::fileMode(true, $s1, []), 'Vorgabe zusammengeführt');
        self::assertSame('merged', HandoverRules::fileMode(true, null, [$s1]), 'Opus bekommt immer die zusammengeführte Datei');
        self::assertSame('parts', HandoverRules::fileMode(true, $s1, [$s1]));
        self::assertSame('parts', HandoverRules::fileMode(true, $s1, "andere,\n" . strtoupper($s1)), 'Text mit IDs');
        self::assertSame('merged', HandoverRules::fileMode(true, $s1, null));
    }

    public function testEventFilesWithPartsAndJobSheet(): void
    {
        $a = '0190d4e5f60718293a4b5c6d7e8f0001';
        $b = '0190d4e5f60718293a4b5c6d7e8f0002';
        $files = [
            ['name' => '270001 - 1_a.pdf', 'path' => 'p/a', 'sha256' => 'x', 'kind' => 'artwork', 'part' => 'a', 'internalName' => '270001 - 1-2_a', 'pageCount' => 2, 'uploadId' => $a],
            ['name' => '270001 - 1_b.pdf', 'path' => 'p/b', 'sha256' => 'y', 'kind' => 'artwork', 'part' => 'b', 'internalName' => '270001 - 1-2_b', 'pageCount' => 1, 'uploadId' => $b],
            ['name' => '270001 - 1_Auftragsblatt.pdf', 'path' => 'p/j', 'sha256' => 'z', 'kind' => 'job_sheet', 'documentId' => 'd'],
        ];
        $distribution = [['uploadId' => $a, 'quantity' => 5], ['uploadId' => $b, 'quantity' => 3]];
        $event = HandoverRules::eventFiles($files, 2, 3, $distribution, [], '270001 - 1');

        self::assertSame(['artwork', 'artwork', 'job_sheet'], array_column($event, 'kind'));
        self::assertSame(['a', 'b', null], array_column($event, 'part'));
        self::assertSame(['270001 - 1-2_a', '270001 - 1-2_b', '270001 - 1_Auftragsblatt'], array_column($event, 'internalName'));
        self::assertSame([2, 1], [$event[0]['pageCount'], $event[1]['pageCount']], 'Seiten je Teil');
        self::assertSame([[5], [3]], [array_column($event[0]['distribution'], 'quantity'), array_column($event[1]['distribution'], 'quantity')], 'Aufteilung je Teil');
        self::assertSame(['270001 - 1', 2], [$event[2]['baseNumber'], $event[2]['version']]);

        $merged = HandoverRules::eventFiles([['name' => '270001 - 1.pdf', 'path' => 'p', 'sha256' => 'x', 'kind' => 'artwork', 'part' => null]], 2, 3, $distribution, [], '270001 - 1');
        self::assertSame([null, '270001 - 1-2', 3], [$merged[0]['part'], $merged[0]['internalName'], $merged[0]['pageCount']]);
        self::assertCount(2, $merged[0]['distribution'], 'zusammengeführt: ganze Aufteilung');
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
