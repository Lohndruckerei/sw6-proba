<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung\Support;

/**
 * Erzeugt kleine Testdateien für die Leser und die Schnellprüfung: PDFs mit TrimBox/BleedBox, Farboperatoren,
 * Volltonfarben, mehreren Seiten und (wahlweise) Objektströmen wie moderne PDFs; dazu JPG, EPS und ZIP.
 */
final class TestFiles
{
    private const PT = 72 / 25.4;

    /** @var list<string> */
    private static array $created = [];

    /**
     * @param array{
     *     pages?: int, width?: float, height?: float, bleed?: float, trimBox?: bool, content?: string,
     *     pageContents?: list<string>, forms?: array<string, array{content: string, matrix?: string}>,
     *     spots?: list<string>, rotate?: int, objectStreams?: bool, encrypt?: bool, truncate?: bool
     * } $o pageContents: Inhalt je Seite (statt content); forms: Form-XObjects (Name → Inhalt, Matrix) mit den
     *      Farbräumen der Seite
     */
    public static function pdf(array $o = []): string
    {
        $pages = $o['pages'] ?? 1;
        $w = $o['width'] ?? 1000.0;
        $h = $o['height'] ?? 700.0;
        $b = $o['bleed'] ?? 0.0;
        $content = $o['content'] ?? '0 0 0 1 k 0 0 100 100 re f';
        $r = static fn (float $mm): string => rtrim(rtrim(number_format($mm * self::PT, 3, '.', ''), '0'), '.');

        $colorSpaces = '';
        if (($o['spots'] ?? []) !== []) {
            $colorSpaces .= '/ColorSpace << ';
            foreach ($o['spots'] as $i => $name) {
                $colorSpaces .= '/CS' . $i . ' [/Separation /' . str_replace(' ', '#20', $name)
                    . ' /DeviceCMYK << /FunctionType 2 /Domain [0 1] /C0 [0 0 0 0] /C1 [0 1 0 0] /N 1 >>] ';
            }
            $colorSpaces .= '>> ';
        }

        // Objekte: 1 Katalog, 2 Seitenbaum, dann Form-XObjects, dann je Seite Inhalt + Seite
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
        $kids = [];
        $streams = [];
        $streamDicts = [];
        $next = 3;
        $xobjects = '';
        foreach ($o['forms'] ?? [] as $formName => $form) {
            $formId = $next++;
            $streams[$formId] = $form['content'];
            $streamDicts[$formId] = '/Type /XObject /Subtype /Form /BBox [0 0 10000 10000] /Matrix [' . ($form['matrix'] ?? '1 0 0 1 0 0') . '] /Resources << ' . $colorSpaces . '>> ';
            $xobjects .= '/' . $formName . ' ' . $formId . ' 0 R ';
        }
        $resources = '<< ' . $colorSpaces . ($xobjects !== '' ? '/XObject << ' . $xobjects . '>> ' : '') . '>>';
        for ($p = 0; $p < $pages; ++$p) {
            $contentId = $next++;
            $pageId = $next++;
            $streams[$contentId] = $o['pageContents'][$p] ?? $content;
            $media = '[0 0 ' . $r($w + 2 * $b) . ' ' . $r($h + 2 * $b) . ']';
            $boxes = ($o['trimBox'] ?? true)
                ? '/TrimBox [' . $r($b) . ' ' . $r($b) . ' ' . $r($w + $b) . ' ' . $r($h + $b) . '] /BleedBox ' . $media . ' '
                : '';
            $rotate = isset($o['rotate']) ? '/Rotate ' . $o['rotate'] . ' ' : '';
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox ' . $media . ' ' . $boxes . $rotate
                . '/Resources ' . $resources . ' /Contents ' . $contentId . ' 0 R >>';
            $kids[] = $pageId . ' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $pages . ' >>';
        ksort($objects);

        $out = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
        foreach ($streams as $id => $data) {
            $z = (string) gzcompress($data);
            $out .= $id . " 0 obj\n<< " . ($streamDicts[$id] ?? '') . '/Length ' . \strlen($z) . " /Filter /FlateDecode >>\nstream\n" . $z . "\nendstream\nendobj\n";
        }
        if ($o['objectStreams'] ?? false) {
            // Wörterbücher im Objektstrom (wie Acrobat/InDesign), Inhalt direkt
            $header = '';
            $body = '';
            foreach ($objects as $id => $dict) {
                $header .= $id . ' ' . \strlen($body) . ' ';
                $body .= $dict . "\n";
            }
            $data = $header . $body;
            $z = (string) gzcompress($data);
            $out .= $next . " 0 obj\n<< /Type /ObjStm /N " . \count($objects) . ' /First ' . \strlen($header)
                . ' /Length ' . \strlen($z) . " /Filter /FlateDecode >>\nstream\n" . $z . "\nendstream\nendobj\n";
            $out .= ($next + 1) . " 0 obj\n<< /Type /XRef /Root 1 0 R /Size " . ($next + 2) . " /W [1 4 2] /Length 0 >>\nstream\n\nendstream\nendobj\n";
        } else {
            foreach ($objects as $id => $dict) {
                $out .= $id . " 0 obj\n" . $dict . "\nendobj\n";
            }
        }
        $trailer = ($o['encrypt'] ?? false) ? '/Root 1 0 R /Encrypt 99 0 R' : '/Root 1 0 R';
        $out .= "trailer\n<< " . $trailer . " >>\nstartxref\n0\n%%EOF\n";
        if ($o['truncate'] ?? false) {
            $out = substr($out, 0, (int) (\strlen($out) * 0.6));
        }

        return self::write($out, '.pdf');
    }

    /**
     * Kreis als Pfad aus vier Bézier-Segmenten (Mittelpunkt und Durchmesser in mm), ohne Malbefehl.
     * $close: mit h schließen (sonst endet der Pfad nur am Startpunkt).
     */
    public static function circle(float $cxMm, float $cyMm, float $diameterMm, bool $close = true, ?float $heightMm = null): string
    {
        $rx = $diameterMm / 2 * self::PT;
        $ry = ($heightMm ?? $diameterMm) / 2 * self::PT;
        $x = $cxMm * self::PT;
        $y = $cyMm * self::PT;
        $k = 0.5523;
        $f = static fn (float ...$v): string => implode(' ', array_map(static fn (float $n): string => number_format($n, 3, '.', ''), $v));

        return $f($x + $rx, $y) . " m\n"
            . $f($x + $rx, $y + $k * $ry, $x + $k * $rx, $y + $ry, $x, $y + $ry) . " c\n"
            . $f($x - $k * $rx, $y + $ry, $x - $rx, $y + $k * $ry, $x - $rx, $y) . " c\n"
            . $f($x - $rx, $y - $k * $ry, $x - $k * $rx, $y - $ry, $x, $y - $ry) . " c\n"
            . $f($x + $k * $rx, $y - $ry, $x + $rx, $y - $k * $ry, $x + $rx, $y) . " c\n"
            . ($close ? "h\n" : '');
    }

    /**
     * Kreis aus zwei getrennt gezogenen, offenen Hälften (je zwei Bézier-Segmente, eigener Malbefehl S).
     */
    public static function halfCircles(float $cxMm, float $cyMm, float $diameterMm): string
    {
        $r = $diameterMm / 2 * self::PT;
        $x = $cxMm * self::PT;
        $y = $cyMm * self::PT;
        $k = 0.5523;
        $f = static fn (float ...$v): string => implode(' ', array_map(static fn (float $n): string => number_format($n, 3, '.', ''), $v));

        return $f($x + $r, $y) . " m\n"
            . $f($x + $r, $y + $k * $r, $x + $k * $r, $y + $r, $x, $y + $r) . " c\n"
            . $f($x - $k * $r, $y + $r, $x - $r, $y + $k * $r, $x - $r, $y) . " c S\n"
            // zweite Hälfte rückwärts gezeichnet (Start am rechten Punkt)
            . $f($x + $r, $y) . " m\n"
            . $f($x + $r, $y - $k * $r, $x + $k * $r, $y - $r, $x, $y - $r) . " c\n"
            . $f($x - $k * $r, $y - $r, $x - $r, $y - $k * $r, $x - $r, $y) . " c S\n";
    }

    public static function jpg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 30));
        $path = self::path('.jpg');
        imagejpeg($image, $path, 80);

        return $path;
    }

    public static function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $path = self::path('.png');
        imagepng($image, $path);

        return $path;
    }

    public static function eps(float $widthMm, float $heightMm): string
    {
        $w = $widthMm * self::PT;
        $h = $heightMm * self::PT;

        return self::write(\sprintf("%%!PS-Adobe-3.0 EPSF-3.0\n%%%%BoundingBox: 0 0 %d %d\n%%%%HiResBoundingBox: 0 0 %.3f %.3f\n%%%%EndComments\nshowpage\n%%%%EOF\n", (int) ceil($w), (int) ceil($h), $w, $h), '.eps');
    }

    public static function zip(): string
    {
        return self::write("PK\x03\x04" . str_repeat("\0", 200), '.zip');
    }

    public static function write(string $data, string $suffix): string
    {
        $path = self::path($suffix);
        file_put_contents($path, $data);

        return $path;
    }

    public static function cleanup(): void
    {
        foreach (self::$created as $file) {
            @unlink($file);
        }
        self::$created = [];
    }

    private static function path(string $suffix): string
    {
        $path = sys_get_temp_dir() . '/ld-proba-test-' . bin2hex(random_bytes(6)) . $suffix;
        self::$created[] = $path;

        return $path;
    }
}
