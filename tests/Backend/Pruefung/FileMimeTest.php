<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Upload\FileMime;
use PHPUnit\Framework\TestCase;

/**
 * MIME-Typ aus der erkannten Dateiart (Q42): fehlt die Angabe des Browsers, wird er trotzdem richtig.
 */
final class FileMimeTest extends TestCase
{
    public function testDetectedTypeWins(): void
    {
        self::assertSame('application/pdf', FileMime::resolve('pdf', null), 'ohne Angabe des Browsers');
        self::assertSame('application/pdf', FileMime::resolve('pdf', 'application/octet-stream'), 'erkannte Art vor ungenauer Angabe');
        self::assertSame('application/pdf', FileMime::resolve('ai', 'application/postscript'));
        self::assertSame('image/jpeg', FileMime::resolve('jpg', 'image/png'), 'Inhalt zählt, nicht die Angabe');
        self::assertSame('image/tiff', FileMime::resolve('tiff'));
        self::assertSame('application/postscript', FileMime::resolve('eps'));
        self::assertSame('image/vnd.adobe.photoshop', FileMime::resolve('psd'));
        self::assertSame('application/zip', FileMime::resolve('zip'));
    }

    public function testUnknownTypeUsesValidBrowserValue(): void
    {
        self::assertSame('application/vnd.adobe.indesign-idml-package', FileMime::resolve('other', 'application/vnd.adobe.indesign-idml-package'));
        self::assertSame('application/x-indesign', FileMime::resolve(null, ' Application/X-InDesign '));
    }

    public function testFallback(): void
    {
        self::assertSame(FileMime::FALLBACK, FileMime::resolve(null, null));
        self::assertSame(FileMime::FALLBACK, FileMime::resolve('other', ''));
        self::assertSame(FileMime::FALLBACK, FileMime::resolve('other', 'text/html; charset=utf-8'), 'keine Parameter');
        self::assertSame(FileMime::FALLBACK, FileMime::resolve('other', "image/png\r\nX-Evil: 1"), 'kein Header-Umbruch');
        self::assertSame(FileMime::FALLBACK, FileMime::resolve('other', 'kaputt'));
        self::assertSame('image/png', FileMime::resolve('other', "image/png\n"), 'Zeilenende wird abgeschnitten');
    }
}
