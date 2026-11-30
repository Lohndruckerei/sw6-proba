<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Analysis;

/**
 * Kopfdaten von Bilddateien (JPG, PNG, TIFF, PSD) und EPS in reinem PHP: Pixelmaße, Farbmodus, eingebettete
 * Auflösung bzw. Bounding Box. Liest nur die Dateiköpfe.
 */
final class ImageAnalyzer
{
    private const PT_TO_MM = 25.4 / 72;

    /**
     * @return array{widthPx: int|null, heightPx: int|null, dpiX: float|null, dpiY: float|null, colorSpace: string}
     */
    public function image(string $path, string $type): array
    {
        $result = ['widthPx' => null, 'heightPx' => null, 'dpiX' => null, 'dpiY' => null, 'colorSpace' => 'unknown'];

        return match ($type) {
            'jpg' => $this->jpeg($path) + $result,
            'png' => $this->png($path) + $result,
            'tiff' => $this->tiff($path) + $result,
            'psd' => $this->psd($path) + $result,
            default => $result,
        };
    }

    /**
     * Bounding Box eines EPS (bzw. PostScript-AI) in mm; %%HiResBoundingBox vor %%BoundingBox.
     *
     * @return array{widthMm: float, heightMm: float}|null
     */
    public function epsBox(string $path): ?array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        $head = (string) fread($handle, 30);
        $offset = 0;
        if (str_starts_with($head, "\xC5\xD0\xD3\xC6")) {
            $offset = (int) unpack('V', substr($head, 4, 4))[1]; // PostScript-Teil hinter dem DOS-Kopf
        }
        fseek($handle, $offset);
        $ps = (string) fread($handle, 262144);
        fclose($handle);

        foreach (['%%HiResBoundingBox:', '%%BoundingBox:'] as $comment) {
            $number = '([+-]?\d+(?:\.\d+)?)';
            if (preg_match('/' . preg_quote($comment, '/') . '\s*' . $number . '\s+' . $number . '\s+' . $number . '\s+' . $number . '/', $ps, $m) === 1) {
                $width = abs((float) $m[3] - (float) $m[1]);
                $height = abs((float) $m[4] - (float) $m[2]);
                if ($width > 0 && $height > 0) {
                    return ['widthMm' => round($width * self::PT_TO_MM, 1), 'heightMm' => round($height * self::PT_TO_MM, 1)];
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function jpeg(string $path): array
    {
        $info = @getimagesize($path);
        $result = [];
        if ($info !== false) {
            $result['widthPx'] = $info[0];
            $result['heightPx'] = $info[1];
            $result['colorSpace'] = match ($info['channels'] ?? 3) {
                1 => 'gray',
                4 => 'cmyk',
                default => 'rgb',
            };
        }

        // Auflösung: JFIF-Kopf (APP0), sonst EXIF
        $head = (string) file_get_contents($path, false, null, 0, 65536);
        $app0 = strpos($head, "JFIF\0");
        if ($app0 !== false && \strlen($head) >= $app0 + 12) {
            $unit = \ord($head[$app0 + 7]);
            $x = unpack('n', substr($head, $app0 + 8, 2))[1];
            $y = unpack('n', substr($head, $app0 + 10, 2))[1];
            if ($unit === 1 && $x > 1) {
                $result += ['dpiX' => (float) $x, 'dpiY' => (float) $y];
            } elseif ($unit === 2 && $x > 1) {
                $result += ['dpiX' => round($x * 2.54, 1), 'dpiY' => round($y * 2.54, 1)];
            }
        }
        if (!isset($result['dpiX'])) {
            $result += $this->exifDpi($path);
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function png(string $path): array
    {
        $data = (string) file_get_contents($path, false, null, 0, 1048576);
        if (\strlen($data) < 33 || !str_starts_with($data, "\x89PNG\r\n\x1A\n")) {
            return [];
        }
        $ihdr = unpack('Nwidth/Nheight/Cdepth/Ctype', substr($data, 16, 10));
        $result = [
            'widthPx' => $ihdr['width'],
            'heightPx' => $ihdr['height'],
            'colorSpace' => \in_array($ihdr['type'], [0, 4], true) ? 'gray' : 'rgb',
        ];
        $phys = strpos($data, 'pHYs');
        if ($phys !== false && \strlen($data) >= $phys + 13) {
            $p = unpack('Nx/Ny/Cunit', substr($data, $phys + 4, 9));
            if ($p['unit'] === 1 && $p['x'] > 0) {
                $result['dpiX'] = round($p['x'] * 0.0254, 1);
                $result['dpiY'] = round($p['y'] * 0.0254, 1);
            }
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function tiff(string $path): array
    {
        $result = [];
        $info = @getimagesize($path);
        if ($info !== false) {
            $result['widthPx'] = $info[0];
            $result['heightPx'] = $info[1];
        }
        $exif = \function_exists('exif_read_data') ? @exif_read_data($path, 'IFD0') : false;
        if (\is_array($exif)) {
            $result['widthPx'] ??= isset($exif['ImageWidth']) ? (int) $exif['ImageWidth'] : null;
            $result['heightPx'] ??= isset($exif['ImageLength']) ? (int) $exif['ImageLength'] : null;
            $photometric = (int) ($exif['PhotometricInterpretation'] ?? -1);
            $result['colorSpace'] = match ($photometric) {
                0, 1 => 'gray',
                2, 3, 6 => 'rgb',
                5 => 'cmyk',
                8 => 'rgb', // CIE Lab
                default => 'unknown',
            };
        }

        return $result + $this->exifDpi($path);
    }

    /**
     * Photoshop: Kopf (Kanäle, Höhe, Breite, Modus) und Bildressource 0x03ED (Auflösung).
     *
     * @return array<string, mixed>
     */
    private function psd(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }
        $head = (string) fread($handle, 26);
        if (\strlen($head) < 26 || !str_starts_with($head, '8BPS')) {
            fclose($handle);

            return [];
        }
        $h = unpack('nversion/x6/nchannels/Nheight/Nwidth/ndepth/nmode', substr($head, 4));
        $result = [
            'widthPx' => $h['width'],
            'heightPx' => $h['height'],
            'colorSpace' => match ($h['mode']) {
                1, 8 => 'gray',
                3, 2, 9 => 'rgb', // RGB, Indiziert, Lab
                4 => 'cmyk',
                default => 'unknown',
            },
        ];

        // Farbmodusdaten überspringen, dann Bildressourcen lesen
        $len = unpack('N', (string) fread($handle, 4))[1] ?? 0;
        fseek($handle, $len, \SEEK_CUR);
        $resLen = unpack('N', (string) fread($handle, 4))[1] ?? 0;
        $resources = (string) fread($handle, min($resLen, 4194304));
        fclose($handle);

        $p = 0;
        $total = \strlen($resources);
        while ($p + 12 <= $total && substr($resources, $p, 4) === '8BIM') {
            $id = unpack('n', substr($resources, $p + 4, 2))[1];
            $nameLen = \ord($resources[$p + 6]);
            $nameBlock = $nameLen + 1 + (($nameLen + 1) % 2); // Pascal-String, auf gerade Länge
            $sizeAt = $p + 6 + $nameBlock;
            if ($sizeAt + 4 > $total) {
                break;
            }
            $size = unpack('N', substr($resources, $sizeAt, 4))[1];
            $dataAt = $sizeAt + 4;
            if ($id === 0x03ED && $size >= 16) {
                $r = unpack('Nh/nhunit/nwunit/Nv', substr($resources, $dataAt, 12));
                $dpiX = $r['h'] / 65536;
                $dpiY = $r['v'] / 65536;
                if ($r['hunit'] === 2) { // Pixel je cm
                    $dpiX *= 2.54;
                    $dpiY *= 2.54;
                }
                $result['dpiX'] = round($dpiX, 1);
                $result['dpiY'] = round($dpiY, 1);
                break;
            }
            $p = $dataAt + $size + ($size % 2);
        }

        return $result;
    }

    /**
     * @return array{dpiX?: float, dpiY?: float}
     */
    private function exifDpi(string $path): array
    {
        if (!\function_exists('exif_read_data')) {
            return [];
        }
        $exif = @exif_read_data($path);
        if (!\is_array($exif) || !isset($exif['XResolution'])) {
            return [];
        }
        $x = self::rational($exif['XResolution']);
        $y = self::rational($exif['YResolution'] ?? $exif['XResolution']);
        if ($x <= 1) {
            return [];
        }
        if ((int) ($exif['ResolutionUnit'] ?? 2) === 3) { // Zentimeter
            $x *= 2.54;
            $y *= 2.54;
        }

        return ['dpiX' => round($x, 1), 'dpiY' => round($y, 1)];
    }

    private static function rational(mixed $value): float
    {
        if (\is_string($value) && str_contains($value, '/')) {
            [$a, $b] = explode('/', $value, 2);

            return (float) $b !== 0.0 ? (float) $a / (float) $b : 0.0;
        }

        return (float) $value;
    }
}
