<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Analysis\Pdf;

/**
 * Liest einzelne PDF-Werte aus einem Puffer (ISO 32000 Abschnitt 7.3): Dictionary (assoziatives Array ohne „/“),
 * Array (Liste), Name (PdfName), Verweis (PdfRef), Zeichenkette (string), Zahl, true/false/null.
 * Inhaltsströme werden nicht hiermit gelesen, sondern nur nach Operatoren durchsucht.
 */
final class PdfParser
{
    private const WHITESPACE = " \t\r\n\f\0";
    private const DELIMITERS = "()<>[]{}/%";

    private function __construct()
    {
    }

    /**
     * @throws \UnexpectedValueException bei unvollständigen oder ungültigen Daten
     */
    public static function value(string $s, int &$p, int $depth = 0): mixed
    {
        if ($depth > 64) {
            throw new \UnexpectedValueException('zu tief verschachtelt');
        }
        self::skip($s, $p);
        $len = \strlen($s);
        if ($p >= $len) {
            throw new \UnexpectedValueException('Ende der Daten');
        }
        $c = $s[$p];

        if ($c === '<' && ($s[$p + 1] ?? '') === '<') {
            $p += 2;
            $dict = [];
            while (true) {
                self::skip($s, $p);
                if ($p >= $len) {
                    throw new \UnexpectedValueException('Dictionary nicht geschlossen');
                }
                if ($s[$p] === '>' && ($s[$p + 1] ?? '') === '>') {
                    $p += 2;

                    return $dict;
                }
                $key = self::value($s, $p, $depth + 1);
                if (!$key instanceof PdfName) {
                    throw new \UnexpectedValueException('Schlüssel ist kein Name');
                }
                $dict[$key->name] = self::value($s, $p, $depth + 1);
            }
        }
        if ($c === '<') {
            $end = strpos($s, '>', $p);
            if ($end === false) {
                throw new \UnexpectedValueException('Hex-Zeichenkette nicht geschlossen');
            }
            $hex = preg_replace('/[^0-9A-Fa-f]/', '', substr($s, $p + 1, $end - $p - 1)) ?? '';
            $p = $end + 1;

            return (string) hex2bin(\strlen($hex) % 2 === 1 ? $hex . '0' : $hex);
        }
        if ($c === '[') {
            ++$p;
            $array = [];
            while (true) {
                self::skip($s, $p);
                if ($p >= $len) {
                    throw new \UnexpectedValueException('Array nicht geschlossen');
                }
                if ($s[$p] === ']') {
                    ++$p;

                    return $array;
                }
                $array[] = self::value($s, $p, $depth + 1);
            }
        }
        if ($c === '(') {
            return self::literal($s, $p);
        }
        if ($c === '/') {
            ++$p;
            $start = $p;
            while ($p < $len && !str_contains(self::WHITESPACE . self::DELIMITERS, $s[$p])) {
                ++$p;
            }
            $raw = substr($s, $start, $p - $start);

            return new PdfName(preg_replace_callback('/#([0-9A-Fa-f]{2})/', static fn (array $m): string => \chr((int) hexdec($m[1])), $raw) ?? $raw);
        }
        if ($c === '+' || $c === '-' || $c === '.' || ctype_digit($c)) {
            if (preg_match('/\G[+-]?(?:\d+\.?\d*|\.\d+)/', $s, $m, 0, $p) !== 1) {
                throw new \UnexpectedValueException('ungültige Zahl');
            }
            $p += \strlen($m[0]);
            // „12 0 R“?
            if (ctype_digit($m[0]) && preg_match('/\G\s+(\d+)\s+R(?![A-Za-z])/', $s, $r, 0, $p) === 1) {
                $p += \strlen($r[0]);

                return new PdfRef((int) $m[0]);
            }

            return str_contains($m[0], '.') ? (float) $m[0] : (int) $m[0];
        }
        if (preg_match('/\G[A-Za-z]+/', $s, $m, 0, $p) === 1) {
            $p += \strlen($m[0]);

            return match ($m[0]) {
                'true' => true,
                'false' => false,
                'null' => null,
                default => throw new \UnexpectedValueException('unerwartetes Schlüsselwort ' . $m[0]),
            };
        }

        throw new \UnexpectedValueException('unerwartetes Zeichen');
    }

    public static function skip(string $s, int &$p): void
    {
        $len = \strlen($s);
        while ($p < $len) {
            $p += strspn($s, self::WHITESPACE, $p);
            if ($p < $len && $s[$p] === '%') {
                $eol = strcspn($s, "\r\n", $p);
                $p += $eol;
                continue;
            }
            break;
        }
    }

    private static function literal(string $s, int &$p): string
    {
        $len = \strlen($s);
        ++$p;
        $depth = 1;
        $out = '';
        while ($p < $len) {
            $c = $s[$p++];
            if ($c === '\\') {
                $n = $s[$p++] ?? '';
                $map = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", '(' => '(', ')' => ')', '\\' => '\\'];
                if (isset($map[$n])) {
                    $out .= $map[$n];
                } elseif ($n >= '0' && $n <= '7') {
                    $oct = $n;
                    while (\strlen($oct) < 3 && ($s[$p] ?? '') >= '0' && ($s[$p] ?? '') <= '7') {
                        $oct .= $s[$p++];
                    }
                    $out .= \chr(octdec($oct) & 0xFF);
                }
                continue;
            }
            if ($c === '(') {
                ++$depth;
            } elseif ($c === ')' && --$depth === 0) {
                return $out;
            }
            $out .= $c;
        }

        throw new \UnexpectedValueException('Zeichenkette nicht geschlossen');
    }
}
