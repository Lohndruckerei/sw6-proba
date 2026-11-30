<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Analysis\Pdf;

/**
 * Kleiner PDF-Leser für die Schnellprüfung: findet alle Objekte durch einmaliges Durchlaufen der Datei
 * (robust auch bei kaputter XRef-Tabelle), überspringt Bild- und Inhaltsströme anhand ihrer Länge und liest
 * Objektströme (PDF 1.5) nach. Ströme werden nur bei Bedarf gelesen und entpackt.
 *
 * Grenzen: kein LZW, keine Verschlüsselung (vorher abgefangen), Ströme über MAX_STREAM werden nicht entpackt.
 */
final class PdfDocument
{
    private const WINDOW = 8388608; // 8 MiB
    private const MARGIN = 262144; // so viel muss hinter einem Objektanfang im Fenster liegen
    private const MAX_STREAM = 67108864; // 64 MiB entpackt
    private const OBJ_PATTERN = '/(?<![0-9])(\d{1,10})[ \t\r\n\f\0]+(\d{1,5})[ \t\r\n\f\0]+obj(?![A-Za-z])|trailer(?![A-Za-z])/';

    /** @var array<int, array{v: mixed, s: int|null, l: int|null}> Objekt-Nr. → Wert, Stromanfang, Stromlänge */
    private array $objects = [];

    /** @var array<int, array<string, mixed>> Objekte aus Objektströmen (werden nur genutzt, wenn nicht direkt vorhanden) */
    private array $compressed = [];

    /** @var array<string, mixed> */
    private array $trailer = [];

    /** @var resource */
    private $handle;

    private int $size;

    public function __construct(private readonly string $path)
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('PDF nicht lesbar');
        }
        $this->handle = $handle;
        $this->size = (int) filesize($path);
        $this->index();
        $this->expandObjectStreams();
    }

    public function __destruct()
    {
        if (\is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    /**
     * Löst Verweise auf (auch verschachtelt bis zur Tiefe 32).
     */
    public function resolve(mixed $value, int $depth = 0): mixed
    {
        while ($value instanceof PdfRef && $depth++ < 32) {
            $value = $this->objects[$value->num]['v'] ?? $this->compressed[$value->num] ?? null;
        }

        return $value;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function dict(mixed $value): ?array
    {
        $value = $this->resolve($value);

        return \is_array($value) && !array_is_list($value) ? $value : (\is_array($value) && $value === [] ? [] : null);
    }

    public function name(mixed $value): ?string
    {
        $value = $this->resolve($value);

        return $value instanceof PdfName ? $value->name : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function catalog(): ?array
    {
        $root = $this->dict($this->trailer['Root'] ?? null);
        if ($root !== null) {
            return $root;
        }
        foreach ($this->objects as $object) {
            if (\is_array($object['v']) && ($object['v']['Type'] ?? null) instanceof PdfName && $object['v']['Type']->name === 'Catalog') {
                return $object['v'];
            }
        }

        return null;
    }

    /**
     * Seiten in Lesereihenfolge mit geerbten Angaben (MediaBox, CropBox, Resources, Rotate).
     *
     * @return list<array<string, mixed>>
     */
    public function pages(): array
    {
        $pages = [];
        $root = $this->dict($this->catalog()['Pages'] ?? null);
        if ($root !== null) {
            $this->collectPages($root, [], $pages, 0, []);
        }

        return $pages;
    }

    /**
     * Entpackter Inhalt eines Stroms (Objekt per Verweis) oder null, wenn nicht lesbar.
     */
    public function stream(mixed $ref): ?string
    {
        if (!$ref instanceof PdfRef) {
            return null;
        }
        $object = $this->objects[$ref->num] ?? null;
        if ($object === null || $object['s'] === null || !\is_array($object['v'])) {
            return null;
        }
        $length = $object['l'] ?? $this->resolve($object['v']['Length'] ?? null);
        if (!\is_int($length) || $length < 0 || $length > self::MAX_STREAM) {
            return null;
        }
        fseek($this->handle, $object['s']);
        $data = $length > 0 ? (string) fread($this->handle, $length) : '';

        return $this->decode($data, $object['v']);
    }

    /**
     * @param array<string, mixed> $dict
     */
    private function decode(string $data, array $dict): ?string
    {
        $filters = $this->resolve($dict['Filter'] ?? null);
        $params = $this->resolve($dict['DecodeParms'] ?? null);
        $filters = $filters === null ? [] : (\is_array($filters) ? $filters : [$filters]);
        $params = \is_array($params) && array_is_list($params) ? $params : [$params];

        foreach (array_values($filters) as $i => $filter) {
            $name = $this->name($filter);
            $param = $this->dict($params[$i] ?? null) ?? [];
            switch ($name) {
                case 'FlateDecode':
                case 'Fl':
                    $out = @gzuncompress($data, self::MAX_STREAM);
                    if ($out === false) {
                        $out = @gzinflate(substr($data, 2), self::MAX_STREAM);
                    }
                    if ($out === false) {
                        return null;
                    }
                    $data = $this->unpredict($out, $param);
                    break;
                case 'ASCIIHexDecode':
                case 'AHx':
                    $hex = preg_replace('/[^0-9A-Fa-f]/', '', explode('>', $data)[0]) ?? '';
                    $data = (string) hex2bin(\strlen($hex) % 2 ? $hex . '0' : $hex);
                    break;
                default:
                    return null; // DCT, JPX, LZW … werden für die Schnellprüfung nicht gebraucht
            }
        }

        return $data;
    }

    /**
     * PNG-Prädiktoren (Predictor ≥ 10), wie sie XRef- und Objektströme oft nutzen.
     *
     * @param array<string, mixed> $param
     */
    private function unpredict(string $data, array $param): string
    {
        $predictor = $this->resolve($param['Predictor'] ?? 1);
        if (!\is_int($predictor) || $predictor < 10) {
            return $data;
        }
        $columns = (int) ($this->resolve($param['Columns'] ?? 1) ?? 1);
        $colors = (int) ($this->resolve($param['Colors'] ?? 1) ?? 1);
        $bpc = (int) ($this->resolve($param['BitsPerComponent'] ?? 8) ?? 8);
        $bpp = max(1, intdiv($colors * $bpc, 8));
        $rowLength = intdiv($columns * $colors * $bpc + 7, 8);
        $out = '';
        $previous = str_repeat("\0", $rowLength);
        for ($offset = 0, $len = \strlen($data); $offset + $rowLength < $len + 1 && $offset < $len; $offset += $rowLength + 1) {
            $type = \ord($data[$offset]);
            $row = substr($data, $offset + 1, $rowLength);
            $row = str_pad($row, $rowLength, "\0");
            $decoded = '';
            for ($i = 0; $i < $rowLength; ++$i) {
                $left = $i >= $bpp ? \ord($decoded[$i - $bpp]) : 0;
                $up = \ord($previous[$i]);
                $upLeft = $i >= $bpp ? \ord($previous[$i - $bpp]) : 0;
                $x = \ord($row[$i]);
                $value = match ($type) {
                    1 => $x + $left,
                    2 => $x + $up,
                    3 => $x + intdiv($left + $up, 2),
                    4 => $x + self::paeth($left, $up, $upLeft),
                    default => $x,
                };
                $decoded .= \chr($value & 0xFF);
            }
            $out .= $decoded;
            $previous = $decoded;
        }

        return $out;
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);
        $pc = abs($p - $c);

        return $pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c);
    }

    /**
     * Läuft einmal durch die Datei und merkt sich jedes Objekt; spätere Definitionen (inkrementelle Updates)
     * ersetzen frühere.
     */
    private function index(): void
    {
        $windowStart = 0;
        $window = '';
        $pos = 0;
        $guard = 0;
        while ($pos < $this->size && $guard++ < 5000000) {
            $windowEnd = $windowStart + \strlen($window);
            if ($pos < $windowStart || $pos + self::MARGIN > $windowEnd && $windowEnd < $this->size || $window === '') {
                $windowStart = $pos;
                $window = $this->read($pos, self::WINDOW);
                $windowEnd = $windowStart + \strlen($window);
            }
            if (preg_match(self::OBJ_PATTERN, $window, $match, \PREG_OFFSET_CAPTURE, $pos - $windowStart) !== 1) {
                if ($windowEnd >= $this->size) {
                    break;
                }
                $pos = max($pos + 1, $windowEnd - 64);
                continue;
            }
            $start = $windowStart + $match[0][1];
            if ($start + self::MARGIN > $windowEnd && $windowEnd < $this->size) {
                $pos = $start; // Fenster ab Objektanfang neu laden
                $window = '';
                continue;
            }
            $local = $match[0][1] + \strlen($match[0][0]);
            try {
                $value = PdfParser::value($window, $local);
            } catch (\UnexpectedValueException) {
                $pos = $start + \strlen($match[0][0]);
                continue;
            }

            if (!isset($match[1]) || $match[1][1] < 0) {
                // trailer << … >>
                if (\is_array($value)) {
                    $this->trailer = $value + $this->trailer;
                }
                $pos = $windowStart + $local;
                continue;
            }

            $num = (int) $match[1][0];
            $streamStart = null;
            $streamLength = null;
            $after = $local;
            PdfParser::skip($window, $after);
            if (substr($window, $after, 6) === 'stream') {
                $after += 6;
                if (($window[$after] ?? '') === "\r") {
                    ++$after;
                }
                if (($window[$after] ?? '') === "\n") {
                    ++$after;
                }
                $streamStart = $windowStart + $after;
                $length = \is_array($value) ? ($value['Length'] ?? null) : null;
                if (\is_int($length) && $length >= 0 && $streamStart + $length <= $this->size) {
                    $streamLength = $length;
                    $pos = $streamStart + $length;
                } else {
                    $end = $this->find('endstream', $streamStart);
                    $streamLength = $end === null ? null : max(0, $end - $streamStart);
                    $pos = $end === null ? $this->size : $end + 9;
                }
            } else {
                $pos = $windowStart + $local;
            }

            $this->objects[$num] = ['v' => $value, 's' => $streamStart, 'l' => $streamLength];
            if (\is_array($value) && ($value['Type'] ?? null) instanceof PdfName && $value['Type']->name === 'XRef') {
                $this->trailer = array_intersect_key($value, ['Root' => 1, 'Encrypt' => 1, 'Info' => 1]) + $this->trailer;
            }
        }
    }

    /**
     * Objekte aus Objektströmen (/Type /ObjStm) ergänzen.
     */
    private function expandObjectStreams(): void
    {
        foreach ($this->objects as $num => $object) {
            $dict = $object['v'];
            if (!\is_array($dict) || !(($dict['Type'] ?? null) instanceof PdfName) || $dict['Type']->name !== 'ObjStm') {
                continue;
            }
            $data = $this->stream(new PdfRef($num));
            $count = $this->resolve($dict['N'] ?? null);
            $first = $this->resolve($dict['First'] ?? null);
            if ($data === null || !\is_int($count) || !\is_int($first)) {
                continue;
            }
            $header = preg_split('/\s+/', trim(substr($data, 0, $first))) ?: [];
            for ($i = 0; $i + 1 < \count($header) && $i < $count * 2; $i += 2) {
                $objNum = (int) $header[$i];
                $offset = $first + (int) $header[$i + 1];
                if (isset($this->objects[$objNum])) {
                    continue;
                }
                try {
                    $p = $offset;
                    $this->compressed[$objNum] = PdfParser::value($data, $p);
                } catch (\UnexpectedValueException) {
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $node
     * @param array<string, mixed> $inherited
     * @param list<array<string, mixed>> $pages
     * @param array<int, true> $seen
     */
    private function collectPages(array $node, array $inherited, array &$pages, int $depth, array $seen): void
    {
        if ($depth > 32 || \count($pages) > 10000) {
            return;
        }
        foreach (['Resources', 'MediaBox', 'CropBox', 'Rotate'] as $key) {
            if (\array_key_exists($key, $node)) {
                $inherited[$key] = $node[$key];
            }
        }
        $type = $this->name($node['Type'] ?? null);
        $kids = $this->resolve($node['Kids'] ?? null);
        if ($type === 'Pages' || ($type === null && \is_array($kids))) {
            foreach (\is_array($kids) ? $kids : [] as $kid) {
                if ($kid instanceof PdfRef) {
                    if (isset($seen[$kid->num])) {
                        continue;
                    }
                    $seen[$kid->num] = true;
                }
                $child = $this->dict($kid);
                if ($child !== null) {
                    $this->collectPages($child, $inherited, $pages, $depth + 1, $seen);
                }
            }

            return;
        }
        $pages[] = $node + $inherited;
    }

    private function read(int $offset, int $length): string
    {
        fseek($this->handle, $offset);

        return (string) fread($this->handle, $length);
    }

    private function find(string $needle, int $from): ?int
    {
        $offset = $from;
        while ($offset < $this->size) {
            $chunk = $this->read($offset, self::WINDOW);
            if ($chunk === '') {
                return null;
            }
            $found = strpos($chunk, $needle);
            if ($found !== false) {
                return $offset + $found;
            }
            $offset += max(1, \strlen($chunk) - \strlen($needle));
        }

        return null;
    }
}
