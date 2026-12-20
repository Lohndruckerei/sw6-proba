<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Template;

/**
 * Druckvorlage als PDF (Benutzer 20.12., Vorschlag F2): Seite = Endformat + 2 × Beschnitt (MediaBox = BleedBox), TrimBox = Endformat.
 * Hilfslinien auf einer ausblendbaren Ebene „Hilfslinien“: Beschnittkante (rot, gestrichelt), Endformat (schwarz) und Sicherheitsrand
 * (grün, gestrichelt). Bei Konturschnitt zusätzlich die Schneidlinie als Volltonfarbe „CutContour“ (Separation, Magenta, 0,25 pt,
 * Überdrucken) auf dem Endformat; sie bleibt außerhalb der Ebene, damit sie in der Druckdatei erhalten bleibt.
 * Reines PHP ohne Bibliothek (Standardschrift Helvetica), deshalb ohne Datenbank testbar.
 */
final class PrintTemplatePdf
{
    private const PT_PER_MM = 72 / 25.4;

    private function __construct()
    {
    }

    /**
     * @param string $note Kurzer Hinweistext im Endformat (nur Latin-1)
     */
    public static function build(float $widthMm, float $heightMm, float $bleedMm, float $safetyMm, bool $contour, string $note = ''): string
    {
        $bleedMm = max(0.0, $bleedMm);
        $safetyMm = max(0.0, $safetyMm);
        $w = self::pt($widthMm);
        $h = self::pt($heightMm);
        $b = self::pt($bleedMm);
        $s = self::pt($safetyMm);
        $mw = $w + 2 * $b;
        $mh = $h + 2 * $b;

        $guides = "/OC /Hilfslinien BDC\nq\n";
        if ($b > 0) {
            // Beschnittkante = Rand der Seite, leicht nach innen gesetzt, damit die Linie sichtbar bleibt
            $guides .= sprintf("1 0 0 RG 0.5 w [3 2] 0 d %s %s %s %s re S\n", self::n(0.25), self::n(0.25), self::n($mw - 0.5), self::n($mh - 0.5));
        }
        $guides .= sprintf("0 G 0.5 w [] 0 d %s %s %s %s re S\n", self::n($b), self::n($b), self::n($w), self::n($h));
        if ($w > 2 * $s && $h > 2 * $s && $s > 0) {
            $guides .= sprintf("0 0.6 0 RG 0.5 w [3 2] 0 d %s %s %s %s re S\n", self::n($b + $s), self::n($b + $s), self::n($w - 2 * $s), self::n($h - 2 * $s));
        }
        if ($note !== '') {
            $text = self::text(self::latin1($note));
            $guides .= sprintf("BT /F1 8 Tf 0.4 g %s %s Td (%s) Tj ET\n", self::n($b + $s + 2), self::n($b + $h - $s - 10), $text);
        }
        $guides .= "Q\nEMC\n";

        $content = $guides;
        if ($contour) {
            $content .= sprintf("q /CS0 CS 1 SCN 0.25 w [] 0 d /GS0 gs %s %s %s %s re S Q\n", self::n($b), self::n($b), self::n($w), self::n($h));
        }

        $page = sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %1$s %2$s] /BleedBox [0 0 %1$s %2$s] /TrimBox [%3$s %3$s %4$s %5$s] /Contents 4 0 R '
            . '/Resources << /Font << /F1 5 0 R >> /Properties << /Hilfslinien 6 0 R >> '
            . '/ColorSpace << /CS0 [/Separation /CutContour /DeviceCMYK << /FunctionType 2 /Domain [0 1] /C0 [0 0 0 0] /C1 [0 1 0 0] /N 1 >>] >> '
            . '/ExtGState << /GS0 << /OP true /op true /OPM 1 >> >> >> >>',
            self::n($mw), self::n($mh), self::n($b), self::n($b + $w), self::n($b + $h)
        );
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R /OCProperties << /OCGs [6 0 R] /D << /Order [6 0 R] /ON [6 0 R] >> >> >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => $page,
            4 => "<< /Length " . \strlen($content) . " >>\nstream\n" . $content . 'endstream',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            6 => '<< /Type /OCG /Name (Hilfslinien) >>',
        ];

        $pdf = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = \strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = \strlen($pdf);
        $pdf .= 'xref' . "\n" . '0 ' . (\count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= 'trailer' . "\n" . '<< /Size ' . (\count($objects) + 1) . ' /Root 1 0 R >>' . "\nstartxref\n" . $xref . "\n%%EOF\n";

        return $pdf;
    }

    private static function pt(float $mm): float
    {
        return $mm * self::PT_PER_MM;
    }

    private static function n(float $value): string
    {
        return rtrim(rtrim(sprintf('%.3f', $value), '0'), '.');
    }

    private static function latin1(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);

        return $converted === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '' : $converted;
    }

    private static function text(string $text): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $text);
    }
}
