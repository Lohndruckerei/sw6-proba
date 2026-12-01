<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Handover\OrderAttachmentRules;
use PHPUnit\Framework\TestCase;

/**
 * Druckdaten an der Lieferantenbestellung (uebergabe.md 1.7).
 */
final class OrderAttachmentRulesTest extends TestCase
{
    private const SUPPLIER = '0191aaaaaaaa7000a000000000000001';
    private const OTHER = '0191aaaaaaaa7000a000000000000002';

    public function testAttachable(): void
    {
        $now = new \DateTimeImmutable('2026-12-01 10:00');
        $future = new \DateTimeImmutable('2026-12-20');
        self::assertTrue(OrderAttachmentRules::attachable(self::SUPPLIER, self::SUPPLIER, 'sent', $future, $now));
        self::assertTrue(OrderAttachmentRules::attachable(self::SUPPLIER, strtoupper(self::SUPPLIER), 'prepared', $future, $now));
        self::assertFalse(OrderAttachmentRules::attachable(self::OTHER, self::SUPPLIER, 'sent', $future, $now), 'anderer Lieferant');
        self::assertFalse(OrderAttachmentRules::attachable(null, self::SUPPLIER, 'sent', $future, $now), 'intern');
        self::assertFalse(OrderAttachmentRules::attachable(self::SUPPLIER, self::SUPPLIER, 'superseded', $future, $now), 'ersetzt');
        self::assertFalse(OrderAttachmentRules::attachable(self::SUPPLIER, self::SUPPLIER, 'sent', new \DateTimeImmutable('2026-11-30'), $now), 'Link abgelaufen');
        self::assertFalse(OrderAttachmentRules::attachable(self::SUPPLIER, self::SUPPLIER, 'sent', null, $now), 'kein Link');
    }

    public function testFilesUseTheHandoverLink(): void
    {
        $files = OrderAttachmentRules::files([
            ['name' => '10023_pos1_1x500_90x50mm.pdf', 'kind' => 'artwork'],
            ['name' => 'Auftragsblatt 10023-1.pdf', 'kind' => 'job_sheet'],
            ['name' => ''],
        ], 'http://localhost/ld-proba/supplier-download/abc/');
        self::assertSame([
            ['name' => '10023_pos1_1x500_90x50mm.pdf', 'url' => 'http://localhost/ld-proba/supplier-download/abc/10023_pos1_1x500_90x50mm.pdf'],
            ['name' => 'Auftragsblatt 10023-1.pdf', 'url' => 'http://localhost/ld-proba/supplier-download/abc/Auftragsblatt%2010023-1.pdf'],
        ], $files);
    }

    public function testPendingNote(): void
    {
        self::assertSame('Druckdaten für Position 2 (Visitenkarten) folgen separat.', OrderAttachmentRules::pendingLine(2, ' Visitenkarten '));
        self::assertSame('Druckdaten für Position ? (?) folgen separat.', OrderAttachmentRules::pendingLine(0, ''));
    }

    public function testMergeNotes(): void
    {
        $line = 'Druckdaten für Position 2 (Flyer) folgen separat.';
        self::assertSame($line, OrderAttachmentRules::mergeNotes(null, [$line]));
        self::assertSame("Bitte bis 12 Uhr liefern\n" . $line, OrderAttachmentRules::mergeNotes("Bitte bis 12 Uhr liefern\n", [$line]));
        self::assertSame("Alt\n" . $line, OrderAttachmentRules::mergeNotes("Alt\n" . $line, [$line]), 'nichts doppelt (Vorschau, dann Senden)');
        self::assertNull(OrderAttachmentRules::mergeNotes(null, []));
        self::assertSame('Alt', OrderAttachmentRules::mergeNotes('Alt', []));
    }

    public function testTokens(): void
    {
        $token = str_repeat('aB3_-', 8);
        self::assertSame($token, OrderAttachmentRules::tokenFromUrl('https://shop.test/ld-proba/supplier-download/' . $token . '/datei.pdf'));
        self::assertSame($token, OrderAttachmentRules::tokenFromUrl('https://shop.test/ld-proba/supplier-download/' . $token));
        self::assertNull(OrderAttachmentRules::tokenFromUrl('https://shop.test/ld-proba/supplier-download/kurz/datei.pdf'));
        self::assertNull(OrderAttachmentRules::tokenFromUrl('https://example.com/datei.pdf'));
        self::assertNull(OrderAttachmentRules::tokenFromUrl(null));

        self::assertSame([$token], OrderAttachmentRules::tokens([
            ['name' => 'a.pdf', 'url' => 'https://shop.test/ld-proba/supplier-download/' . $token . '/a.pdf'],
            ['name' => 'b.pdf', 'url' => 'https://shop.test/ld-proba/supplier-download/' . $token . '/b.pdf'],
            ['name' => 'fremd.pdf', 'url' => 'https://example.com/fremd.pdf'],
            ['name' => 'ohne'],
            'kaputt',
        ]));
        self::assertSame([], OrderAttachmentRules::tokens(null));
    }

    public function testReplacesPrevious(): void
    {
        $earlier = [['supplierId' => self::SUPPLIER, 'artworkFileId' => 'v1']];
        self::assertTrue(OrderAttachmentRules::replacesPrevious($earlier, self::SUPPLIER, 'v2'), 'neue Version an denselben Lieferanten');
        self::assertFalse(OrderAttachmentRules::replacesPrevious($earlier, self::SUPPLIER, 'v1'), 'gleiche Version erneut');
        self::assertFalse(OrderAttachmentRules::replacesPrevious($earlier, self::OTHER, 'v2'), 'anderer Lieferant');
        self::assertFalse(OrderAttachmentRules::replacesPrevious([], self::SUPPLIER, 'v2'), 'erste Übergabe');
        self::assertFalse(OrderAttachmentRules::replacesPrevious([['supplierId' => null, 'artworkFileId' => 'v1']], self::SUPPLIER, 'v2'), 'vorher intern');
    }

    public function testAttachment(): void
    {
        self::assertSame(['supplierOrderNumber' => 'LB-10023-1', 'sentAt' => '2026-12-01T10:00:00+00:00'],
            OrderAttachmentRules::attachment('LB-10023-1', new \DateTimeImmutable('2026-12-01T10:00:00+00:00')));
    }
}
