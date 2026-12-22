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
    public function testOrdoDecides(): void
    {
        $t = HandoverRules::target(['supplierId' => 's-druck', 'supplierName' => 'Druckerei Beispiel', 'internal' => false, 'redirected' => true, 'locked' => true]);
        self::assertSame([true, 'supplier', 's-druck', 'ordo', true, true], [$t['available'], $t['target'], $t['supplierId'], $t['source'], $t['locked'], $t['redirected']]);

        $open = HandoverRules::target(null);
        self::assertFalse($open['available']);
        self::assertSame('ordo_open', $open['reason'], 'Ordo hat noch kein Ziel (oder fehlt): keine Übergabe, keine Wahl, kein Standard (U-2)');
        self::assertSame('ordo_open', HandoverRules::target(['internal' => true])['reason'], 'ohne Lieferanten-ID kein Ziel');
    }

    public function testDestinationForTheFile(): void
    {
        $iface = [['id' => 'i1', 'name' => 'Mail', 'transport' => 'email', 'artworkMode' => 'link', 'active' => true, 'isDefault' => true]];
        $d = HandoverRules::destination(HandoverRules::target(['supplierId' => 's-druck', 'internal' => false]), $iface);
        self::assertSame(['supplier', 's-druck', 'ordo', false, $iface], [$d['target'], $d['supplierId'], $d['source'], $d['chooseable'], $d['interfaces']]);
        self::assertArrayNotHasKey('suppliers', $d);
        self::assertNull($d['reason']);

        $intern = HandoverRules::destination(HandoverRules::target(['supplierId' => 's-intern', 'internal' => true]), $iface);
        self::assertSame(['opus', [], false], [$intern['target'], $intern['interfaces'], $intern['chooseable']]);

        self::assertNull(HandoverRules::destination(HandoverRules::target(null), []), 'Ordo offen = null');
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
        self::assertSame('merged', HandoverRules::fileMode(true, null, [$s1]), 'ohne Lieferanten-ID: zusammengeführt');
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
