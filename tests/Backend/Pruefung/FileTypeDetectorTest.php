<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Upload\FileTypeDetector;
use Lohndruckerei\Proba\Tests\Backend\Pruefung\Support\TestFiles;
use PHPUnit\Framework\TestCase;

/**
 * Typ am Inhalt, nicht an der Endung (U2), und Lesbarkeit (file.readable).
 */
final class FileTypeDetectorTest extends TestCase
{
    protected function tearDown(): void
    {
        TestFiles::cleanup();
    }

    public function testDetectsTypesByContent(): void
    {
        $d = new FileTypeDetector();
        self::assertSame('pdf', $d->detect(TestFiles::pdf(), 'x.jpg')['type'], 'PDF trotz falscher Endung');
        self::assertSame('ai', $d->detect(TestFiles::pdf(), 'logo.ai')['type'], 'PDF-kompatibles AI');
        self::assertSame('jpg', $d->detect(TestFiles::jpg(10, 10), 'x.pdf')['type']);
        self::assertSame('png', $d->detect(TestFiles::png(10, 10), 'x')['type']);
        self::assertSame('eps', $d->detect(TestFiles::eps(10, 10), 'x.eps')['type']);
        self::assertSame('tiff', $d->detect(TestFiles::write("II*\0" . str_repeat("\0", 100), '.tif'), 'x.tif')['type']);
        self::assertSame('psd', $d->detect(TestFiles::write('8BPS' . str_repeat("\0", 100), '.psd'), 'x.psd')['type']);
        $zip = $d->detect(TestFiles::zip(), 'daten.zip');
        self::assertSame(['other', 'ZIP'], [$zip['type'], $zip['takeoverName']]);
        self::assertNull($d->detect(TestFiles::write(random_bytes(500), '.pdf'), 'x.pdf')['type'], 'unbekannt');
    }

    public function testReadability(): void
    {
        $d = new FileTypeDetector();
        self::assertNull($d->detect(TestFiles::pdf(), 'x.pdf')['issue']);
        self::assertSame(FileTypeDetector::ISSUE_EMPTY, $d->detect(TestFiles::write('', '.pdf'), 'x.pdf')['issue']);
        self::assertSame(FileTypeDetector::ISSUE_ENCRYPTED, $d->detect(TestFiles::pdf(['encrypt' => true]), 'x.pdf')['issue']);
        self::assertSame(FileTypeDetector::ISSUE_DAMAGED, $d->detect(TestFiles::pdf(['truncate' => true]), 'x.pdf')['issue']);
    }
}
