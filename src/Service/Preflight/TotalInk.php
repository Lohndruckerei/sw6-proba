<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;

/**
 * Gesamtfarbauftrag ohne Werkzeug (PRUEFREGELN 3.1): CMYK-Bild im PAM-Format von Ghostscript (`pamcmyk32`) lesen,
 * höchste Summe C+M+Y+K finden, Auflösung wählen und Ergebnis gegen die Grenzen des Prüfprofils einordnen.
 */
final class TotalInk
{
    public const WARNING = 300;
    public const ERROR = 340;
    public const DPI = 50;
    public const MAX_PIXELS = 2000; // lange Kante einer Seite
    public const MIN_DPI = 10;

    private function __construct()
    {
    }

    /**
     * Höchster Farbauftrag eines PAM-Bilds (P7, DEPTH 4, MAXVAL 255, TUPLTYPE CMYK) in Prozent.
     *
     * @return array{width: int, height: int, maxPercent: float}
     */
    public static function maxOfPam(string $pam): array
    {
        $end = strpos($pam, "ENDHDR\n");
        if (!str_starts_with($pam, "P7\n") || $end === false) {
            throw new \InvalidArgumentException('kein PAM-Bild');
        }
        $header = [];
        foreach (explode("\n", substr($pam, 3, $end - 3)) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            [$name, $value] = array_pad(preg_split('/\s+/', $line, 2) ?: [], 2, '');
            $header[strtoupper($name)] = trim($value);
        }
        $width = (int) ($header['WIDTH'] ?? 0);
        $height = (int) ($header['HEIGHT'] ?? 0);
        if ($width < 1 || $height < 1 || (int) ($header['DEPTH'] ?? 0) !== 4 || (int) ($header['MAXVAL'] ?? 0) !== 255) {
            throw new \InvalidArgumentException('PAM nicht CMYK mit 8 Bit');
        }
        $offset = $end + 7;
        $rowBytes = $width * 4;
        if (\strlen($pam) - $offset < $rowBytes * $height) {
            throw new \InvalidArgumentException('PAM unvollständig');
        }
        $max = 0;
        for ($y = 0; $y < $height; ++$y) {
            $row = unpack('C*', substr($pam, $offset + $y * $rowBytes, $rowBytes));
            if ($row === false) {
                break;
            }
            // unpack liefert ab Index 1
            for ($i = 1; $i <= $rowBytes; $i += 4) {
                $sum = $row[$i] + $row[$i + 1] + $row[$i + 2] + $row[$i + 3];
                if ($sum > $max) {
                    $max = $sum;
                    if ($max === 1020) {
                        break 2; // mehr als 400 % geht nicht
                    }
                }
            }
        }

        return ['width' => $width, 'height' => $height, 'maxPercent' => round($max / 255 * 100, 1)];
    }

    /**
     * Auflösung für das Rendern: Vorgabe 50 dpi, bei großen Seiten weniger (lange Kante ≤ MAX_PIXELS).
     */
    public static function resolution(?float $maxSideMm): int
    {
        if ($maxSideMm === null || $maxSideMm <= 0) {
            return self::DPI;
        }
        $dpi = (int) floor(self::MAX_PIXELS / ($maxSideMm / 25.4));

        return max(self::MIN_DPI, min(self::DPI, $dpi));
    }

    /**
     * Lange Kante der größten Seite aus den Kopfdaten der Schnellprüfung (pageList bzw. widthMm/heightMm).
     *
     * @param array<string, mixed>|null $analysis
     */
    public static function maxSideMm(?array $analysis): ?float
    {
        $max = null;
        $pages = \is_array($analysis['pageList'] ?? null) ? $analysis['pageList'] : [$analysis ?? []];
        foreach ($pages as $page) {
            if (!\is_array($page)) {
                continue;
            }
            foreach (['widthMm', 'heightMm'] as $key) {
                if (is_numeric($page[$key] ?? null)) {
                    $max = max($max ?? 0.0, (float) $page[$key]);
                }
            }
        }

        return $max;
    }

    /**
     * Grenzen aus dem Prüfprofil (`rules["color.total_ink"]`): threshold = Hinweis, errorThreshold = Fehler.
     *
     * @param array<string, mixed> $setting
     *
     * @return array{warning: int, error: int}
     */
    public static function limits(array $setting): array
    {
        $warning = is_numeric($setting['threshold'] ?? null) ? (int) $setting['threshold'] : self::WARNING;
        $error = is_numeric($setting['errorThreshold'] ?? null) ? (int) $setting['errorThreshold'] : self::ERROR;
        $warning = max(100, min(400, $warning));
        $error = max($warning, min(400, $error));

        return ['warning' => $warning, 'error' => $error];
    }

    /**
     * Einordnung: Höchstwert je Seite (1-basiert) gegen die Grenzen.
     *
     * @param array<int, float> $pages Seite → höchster Farbauftrag in %
     * @param array{warning: int, error: int} $limits
     *
     * @return array{status: string, maxPercent: float, page: int, pages: list<int>}
     */
    public static function evaluate(array $pages, array $limits): array
    {
        $max = 0.0;
        $maxPage = 1;
        $over = [];
        foreach ($pages as $page => $percent) {
            if ($percent > $max) {
                $max = $percent;
                $maxPage = $page;
            }
            if ($percent > $limits['warning']) {
                $over[] = $page;
            }
        }
        sort($over);
        $status = match (true) {
            $max > $limits['error'] => CheckResult::ERROR,
            $max > $limits['warning'] => CheckResult::WARNING,
            default => CheckResult::OK,
        };

        return ['status' => $status, 'maxPercent' => $max, 'page' => $maxPage, 'pages' => $over];
    }
}
