<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Template\PrintTemplatePdf;
use PHPUnit\Framework\TestCase;

/** Druckvorlage als PDF (Vorschlag F2): Seitenmaße, Beschnitt, Sicherheitsrand, CutContour nur bei Kontur. */
class PrintTemplatePdfTest extends TestCase
{
    public function testSeitenMasseUndBoxen(): void
    {
        $pdf = PrintTemplatePdf::build(100, 50, 2, 4, false, 'Test');
        self::assertStringStartsWith('%PDF-1.5', $pdf);
        // 104 x 54 mm = 294.803 x 153.071 pt, TrimBox beginnt bei 2 mm = 5.669 pt
        self::assertStringContainsString('/MediaBox [0 0 294.803 153.071]', $pdf);
        self::assertStringContainsString('/TrimBox [5.669 5.669 289.134 147.402]', $pdf);
        self::assertStringContainsString('/BleedBox [0 0 294.803 153.071]', $pdf);
        self::assertStringContainsString('(Hilfslinien)', $pdf);
        self::assertStringNotContainsString('/GS0 gs', $pdf);
    }

    public function testCutContourNurBeiKontur(): void
    {
        $ohne = PrintTemplatePdf::build(100, 50, 2, 4, false);
        $mit = PrintTemplatePdf::build(100, 50, 2, 4, true);
        self::assertStringContainsString('/Separation /CutContour', $ohne); // Farbraum liegt immer in den Ressourcen
        self::assertStringNotContainsString('/CS0 CS', $ohne);
        self::assertStringContainsString('/CS0 CS 1 SCN', $mit);
        self::assertStringContainsString('/GS0 gs', $mit);
    }

    public function testXrefStimmt(): void
    {
        $pdf = PrintTemplatePdf::build(210, 297, 3, 5, true, 'Größe (A4) \\ Test');
        preg_match('/startxref\n(\d+)\n/', $pdf, $m);
        self::assertSame('xref', substr($pdf, (int) $m[1], 4));
        preg_match_all('/^(\d{10}) 00000 n $/m', $pdf, $offsets);
        foreach ($offsets[1] as $i => $offset) {
            self::assertSame(($i + 1) . ' 0 obj', substr($pdf, (int) $offset, \strlen(($i + 1) . ' 0 obj')));
        }
    }

    public function testKleinesFormatOhneSicherheitsrandUndOhneBeschnitt(): void
    {
        $pdf = PrintTemplatePdf::build(6, 6, 0, 4, false);
        self::assertStringContainsString('/MediaBox [0 0 17.008 17.008]', $pdf);
        self::assertStringNotContainsString('[3 2] 0 d 0 0', $pdf);
    }
}
