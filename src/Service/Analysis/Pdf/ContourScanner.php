<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Analysis\Pdf;

/**
 * Zählt Konturen in den Inhaltsströmen einer Seite (PRUEFREGELN 2, „Konturen zählen“, Vertrag 0.8):
 * verfolgt Grafikzustand (q/Q/cm), Strich- und Füllfarbe (CS/cs, SC/SCN/sc/scn, K/k …) und Pfade (m l c v y h re)
 * bis zum Malbefehl, auch in Form-XObjects (Do, rekursiv mit Grenze).
 *
 * Je Farbe (Name der Volltonfarbe bzw. CYAN für 100 % Cyan in CMYK):
 * - geschlossene Unterpfade, die nur gezogen werden (S, s), mit Breite und Höhe in mm (Gerätekoordinaten der Seite);
 *   ein Kreis aus mehreren Bézier-Segmenten ist ein Unterpfad und damit eine Kontur
 * - offene Stücke werden am Seitenende über ihre Endpunkte (0,1 mm) zusammengesetzt; was offen bleibt, zählt als `open`
 * - Flächen (f, F, f*, B, B*, b, b*) zählen als `filled`
 *
 * Schnell genug für die Atom-CPU: Ein Regex-Vorlauf entfernt Inline-Bilder, Text- und Hex-Zeichenketten und Kommentare
 * und findet nur die Operatoren, die den Zustand ändern oder malen. Pfade werden nur dann Token für Token gelesen,
 * wenn beim Malbefehl eine zählende Farbe aktiv ist (Farbwechsel sind innerhalb eines Pfads nicht erlaubt).
 *
 * Grenzen: Operatoren, Laufzeit, Tiefe und Anzahl der Form-Aufrufe; danach truncated() = true.
 */
final class ContourScanner
{
    public const CYAN = '#cyan';

    private const PT_TO_MM = 25.4 / 72;
    private const JOIN_TOLERANCE = 0.1 / self::PT_TO_MM; // 0,1 mm in pt
    private const MAX_OPS = 3000000;
    private const MAX_SECONDS = 6.0;
    private const CYAN_SECONDS = 2.0; // Cyan ist nur ein Hinweis: danach nicht mehr verfolgen
    private const MAX_DEPTH = 8;
    private const MAX_FORM_CALLS = 20000;
    private const MAX_BYTES = 67108864; // 64 MiB Inhalt je Datei
    private const MAX_PIECES = 4000; // offene Stücke je Farbe und Seite
    private const MAX_SIZES = 500; // Maße je Farbe und Seite
    private const DELIMITERS = " \t\r\n\f\0()<>[]{}/%";
    private const MAX_LINE_POINTS = 20000; // Stützpunkte der Linien je Farbe und Seite (Vorschau, nicht für die Zählung)
    private const CURVE_STEPS = 8;
    private const CHUNK = 1048576; // Regex-Vorlauf in Stücken von 1 MiB (Speicher)

    /** Operatoren, die Zustand oder Farbe ändern, Formen aufrufen oder malen */
    private const OPERATORS = '/(?<![^\s\]>)}])(?:q|Q|cm|CS|cs|SCN|SC|scn|sc|K|k|G|g|RG|rg|Do|S|s|f\*|f|F|B\*|B|b\*|b|n)(?=[\s\[<(\/%]|$)/';
    private const PAINT = ['S' => true, 's' => true, 'f' => true, 'F' => true, 'f*' => true, 'B' => true, 'B*' => true, 'b' => true, 'b*' => true, 'n' => true];
    private const PROCESS = ['Cyan', 'Magenta', 'Yellow', 'Black'];

    private int $ops = 0;
    private int $bytes = 0;
    private int $formCalls = 0;
    private bool $truncated = false;
    private bool $cyanOff = false;
    private ?float $minImageDpi = null;
    private bool $keepLines = true;
    private float $started;

    /** @var array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float} */
    private array $ctm = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];

    /** @var array{space: array<string, mixed>, key: string|null} */
    private array $stroke = ['space' => ['kind' => 'gray'], 'key' => null];

    /** @var array{space: array<string, mixed>, key: string|null} */
    private array $fill = ['space' => ['kind' => 'gray'], 'key' => null];

    /** @var list<array<string, mixed>> */
    private array $stack = [];

    /** @var list<array{start: array{0: float, 1: float}, end: array{0: float, 1: float}, box: array{0: float, 1: float, 2: float, 3: float}, closed: bool, segments: int, pts: list<array{0: float, 1: float}>|null}> */
    private array $path = [];

    /** @var array<string, array{points: int, lines: list<array{closed: bool, points: list<array{0: float, 1: float}>}>}> */
    private array $lines = [];

    /** @var array<string, array{closed: int, sizes: list<array{0: float, 1: float}>, pieces: list<array{start: array{0: float, 1: float}, end: array{0: float, 1: float}, box: array{0: float, 1: float, 2: float, 3: float}}>, open: int, filled: int}> */
    private array $result = [];

    public function __construct(private readonly PdfDocument $doc)
    {
        $this->started = microtime(true);
    }

    /**
     * Kleinste effektive Auflösung der Bilder der zuletzt gelesenen Seite (dpi im Endformat, aus Pixeln und gesetzter
     * Größe); null ohne Bild. Eingebettete Bilder mit Maske, unter 16 px oder unter 3 mm Kantenlänge zählen nicht
     * (Verläufe, Linien).
     */
    public function minImageDpi(): ?float
    {
        return $this->minImageDpi;
    }

    /** Stützpunkte der Linien für die Vorschau sammeln (nur die ersten Seiten, Größe der Analyse). */
    public function keepLines(bool $keep): void
    {
        $this->keepLines = $keep;
    }

    public function truncated(): bool
    {
        return $this->truncated;
    }

    /**
     * @param array<string, mixed> $page      Seite aus PdfDocument::pages()
     * @param array<string, mixed> $resources Ressourcen der Seite
     *
     * @return list<array{color: string, closed: int, open: int, filled: int, sizes: list<array{0: float, 1: float}>, lines: list<array{closed: bool, points: list<array{0: float, 1: float}>}>}> `lines`: Stützpunkte der gezogenen Pfade in pt (Benutzerraum der Seite), nur Volltonfarben
     */
    public function page(array $page, array $resources): array
    {
        $this->result = [];
        $this->minImageDpi = null;
        $this->lines = [];
        $this->reset();
        $contents = $page['Contents'] ?? null;
        $refs = $contents instanceof PdfRef ? [$contents] : (\is_array($this->doc->resolve($contents)) ? $this->doc->resolve($contents) : []);
        $data = '';
        foreach ($refs as $ref) {
            $stream = $ref instanceof PdfRef ? $this->doc->stream($ref) : null;
            if ($stream !== null) {
                // mehrere Ströme einer Seite bilden einen Inhalt (Operatoren dürfen über die Grenze gehen)
                $data .= $stream . "\n";
            }
        }
        if ($data !== '' && $this->budget(\strlen($data))) {
            $this->run($data, $resources, 0);
        }

        $out = [];
        foreach ($this->result as $color => $entry) {
            [$closed, $open] = $this->join($entry['pieces']);
            $sizes = $entry['sizes'];
            foreach ($closed as $box) {
                if (\count($sizes) < self::MAX_SIZES) {
                    $sizes[] = self::size($box);
                }
            }
            $out[] = [
                'color' => (string) $color,
                'closed' => $entry['closed'] + \count($closed),
                'open' => $entry['open'] + $open,
                'filled' => $entry['filled'],
                'sizes' => $sizes,
                'lines' => $this->lines[$color]['lines'] ?? [],
            ];
        }

        return $out;
    }

    private function reset(): void
    {
        $this->ctm = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
        $this->stroke = ['space' => ['kind' => 'gray'], 'key' => null];
        $this->fill = ['space' => ['kind' => 'gray'], 'key' => null];
        $this->stack = [];
        $this->path = [];
    }

    private function budget(int $bytes): bool
    {
        $this->bytes += $bytes;
        if ($this->bytes > self::MAX_BYTES) {
            $this->truncated = true;

            return false;
        }

        return !$this->truncated;
    }

    /**
     * Inhaltsstrom auswerten: Vorlauf per Regex, dann je relevantem Operator das Stück seit dem letzten ausführen.
     * Malbefehle ohne zählende Farbe werden übersprungen, ohne ihren Pfad zu lesen.
     *
     * @param array<string, mixed> $resources
     */
    private function run(string $s, array $resources, int $depth): void
    {
        $clean = self::clean($s);
        if ($clean === null) {
            $this->truncated = true;

            return;
        }
        unset($s);
        $len = \strlen($clean);
        $prev = 0;
        $pos = 0;
        while ($pos < $len && !$this->truncated) {
            $cut = min($len, $pos + self::CHUNK);
            if ($cut < $len) {
                // an einem Leerraum teilen (Zeichenketten sind entfernt, ein Leerraum trennt sicher)
                $space = max(strrpos(substr($clean, $pos, $cut - $pos), "\n") ?: 0, strrpos(substr($clean, $pos, $cut - $pos), ' ') ?: 0);
                $cut = $space > 0 ? $pos + $space + 1 : $cut;
            }
            if (preg_match_all(self::OPERATORS, substr($clean, $pos, $cut - $pos), $matches, \PREG_OFFSET_CAPTURE) === false) {
                $this->truncated = true;

                return;
            }
            foreach ($matches[0] as [$op, $offset]) {
                $end = $pos + $offset + \strlen($op);
                if (isset(self::PAINT[$op]) && $this->stroke['key'] === null && $this->fill['key'] === null) {
                    $prev = $end; // Pfad ohne zählende Farbe: nicht lesen
                    if (++$this->ops > self::MAX_OPS || ($this->ops % 8192 === 0 && $this->slow())) {
                        $this->truncated = true;

                        return;
                    }
                    continue;
                }
                $this->execute(substr($clean, $prev, $end - $prev), $resources, $depth);
                $prev = $end;
                if ($this->truncated) {
                    return;
                }
            }
            $pos = $cut;
        }
    }

    /**
     * Vorlauf: Inline-Bilder, Text- und Hex-Zeichenketten und Kommentare entfernen, damit darin keine scheinbaren
     * Operatoren gefunden werden. null, wenn der Regex an eine Grenze stößt.
     */
    private static function clean(string $s): ?string
    {
        if (str_contains($s, 'BI')) {
            $out = '';
            $p = 0;
            while (preg_match('/(?<![^\s\]>)}])BI(?=[\s\/])/', $s, $m, \PREG_OFFSET_CAPTURE, $p) === 1) {
                $at = (int) $m[0][1];
                $out .= substr($s, $p, $at - $p) . ' ';
                $p = self::skipInlineImage($s, $at + 2);
            }
            $s = $out . substr($s, $p);
        }
        if (str_contains($s, '(')) {
            $s = preg_replace('/\((?:[^()\\\\]++|\\\\.|(?R))*+\)/s', '()', $s);
            if ($s === null) {
                return null;
            }
        }
        if (str_contains($s, '<')) {
            $s = preg_replace('/<(?!<)[0-9A-Fa-f\s]*>/', '<>', $s);
            if ($s === null) {
                return null;
            }
        }
        if (str_contains($s, '%')) {
            $s = preg_replace('/%[^\r\n]*/', ' ', $s);
        }

        return $s;
    }

    /**
     * Liest ein Stück Inhalt Token für Token und führt die Operatoren aus.
     *
     * @param array<string, mixed> $resources
     */
    private function execute(string $s, array $resources, int $depth): void
    {
        $len = \strlen($s);
        $p = 0;
        $operands = [];
        while ($p < $len) {
            $p += strspn($s, " \t\r\n\f\0", $p);
            if ($p >= $len) {
                break;
            }
            $c = $s[$p];
            if ($c === '%') {
                $p += strcspn($s, "\r\n", $p);
                continue;
            }
            if (($c >= '0' && $c <= '9') || $c === '-' || $c === '+' || $c === '.') {
                $n = strspn($s, '0123456789.+-', $p);
                $operands[] = substr($s, $p, $n); // Zahl als Text, erst bei Bedarf umgewandelt
                $p += $n;
                continue;
            }
            if ($c === '/') {
                $n = strcspn($s, self::DELIMITERS, $p + 1);
                $raw = substr($s, $p + 1, $n);
                $operands[] = new PdfName(str_contains($raw, '#') ? (preg_replace_callback('/#([0-9A-Fa-f]{2})/', static fn (array $m): string => \chr((int) hexdec($m[1])), $raw) ?? $raw) : $raw);
                $p += $n + 1;
                continue;
            }
            if ($c === '(' || $c === '<' || $c === '[') {
                try {
                    $value = PdfParser::value($s, $p);
                    // Text-Zeichenketten sind nie Zahlen (Zahlen stehen hier als Text, siehe oben)
                    $operands[] = \is_string($value) ? null : $value;
                } catch (\UnexpectedValueException) {
                    return; // kaputter Strom: Rest nicht auswerten
                }
                continue;
            }
            if ($c === ')' || $c === '>' || $c === ']' || $c === '{' || $c === '}') {
                ++$p;
                continue;
            }
            $n = strcspn($s, self::DELIMITERS, $p);
            if ($n === 0) {
                ++$p;
                continue;
            }
            $op = substr($s, $p, $n);
            $p += $n;

            if (++$this->ops > self::MAX_OPS || ($this->ops % 8192 === 0 && $this->slow())) {
                $this->truncated = true;

                return;
            }
            if ($op === 'BI') {
                $p = self::skipInlineImage($s, $p);
                $operands = [];
                continue;
            }
            $this->op($op, $operands, $resources, $depth);
            $operands = [];
        }
    }

    /**
     * Laufzeitgrenze: nach CYAN_SECONDS wird Cyan (nur Hinweis) nicht mehr verfolgt, nach MAX_SECONDS ist Schluss.
     */
    private function slow(): bool
    {
        $elapsed = microtime(true) - $this->started;
        if (!$this->cyanOff && $elapsed > self::CYAN_SECONDS) {
            $this->cyanOff = true;
            unset($this->result[self::CYAN]);
            foreach (['stroke', 'fill'] as $kind) {
                if ($this->{$kind}['key'] === self::CYAN) {
                    $this->{$kind}['key'] = null;
                }
            }
            if ($this->stroke['key'] === null && $this->fill['key'] === null) {
                $this->path = []; // nur ein Cyan-Pfad, sonst zählt der Pfad weiter
            }
        }

        return $elapsed > self::MAX_SECONDS;
    }

    public function cyanSkipped(): bool
    {
        return $this->cyanOff;
    }

    /**
     * Farbe nach dem Abschalten von Cyan.
     */
    private function key(?string $key): ?string
    {
        return $key === self::CYAN && $this->cyanOff ? null : $key;
    }

    /**
     * Inline-Bild (BI … ID <Daten> EI) überspringen.
     */
    private static function skipInlineImage(string $s, int $p): int
    {
        $id = preg_match('/(?<![A-Za-z])ID[ \t\r\n\f\0]/', $s, $m, \PREG_OFFSET_CAPTURE, $p) === 1 ? (int) $m[0][1] + 3 : null;
        if ($id === null) {
            return \strlen($s);
        }
        $from = $id;
        while (($at = strpos($s, 'EI', $from)) !== false) {
            $before = $s[$at - 1] ?? ' ';
            $after = $s[$at + 2] ?? ' ';
            if (str_contains(" \t\r\n\f\0", $before) && str_contains(" \t\r\n\f\0", $after)) {
                return $at + 2;
            }
            $from = $at + 2;
        }

        return \strlen($s);
    }

    /**
     * @param list<mixed>          $o
     * @param array<string, mixed> $resources
     */
    private function op(string $op, array $o, array $resources, int $depth): void
    {
        switch ($op) {
            // Grafikzustand
            case 'q':
                if (\count($this->stack) < 64) {
                    $this->stack[] = ['ctm' => $this->ctm, 'stroke' => $this->stroke, 'fill' => $this->fill];
                }
                break;
            case 'Q':
                $state = array_pop($this->stack);
                if ($state !== null) {
                    $this->ctm = $state['ctm'];
                    $this->stroke = $state['stroke'];
                    $this->fill = $state['fill'];
                }
                break;
            case 'cm':
                $m = self::numbers($o, 6);
                if ($m !== null) {
                    $this->ctm = self::multiply($m, $this->ctm);
                }
                break;

            // Farbe
            case 'CS':
            case 'cs':
                $space = $this->space($o[0] ?? null, $resources);
                $state = ['space' => $space, 'key' => $this->key(self::initialKey($space))];
                $op === 'CS' ? $this->stroke = $state : $this->fill = $state;
                break;
            case 'SC':
            case 'SCN':
                $this->stroke['key'] = $this->key(self::colorKey($this->stroke['space'], $o));
                break;
            case 'sc':
            case 'scn':
                $this->fill['key'] = $this->key(self::colorKey($this->fill['space'], $o));
                break;
            case 'K':
                $this->stroke = ['space' => ['kind' => 'cmyk'], 'key' => $this->key(self::colorKey(['kind' => 'cmyk'], $o))];
                break;
            case 'k':
                $this->fill = ['space' => ['kind' => 'cmyk'], 'key' => $this->key(self::colorKey(['kind' => 'cmyk'], $o))];
                break;
            case 'G':
            case 'RG':
                $this->stroke = ['space' => ['kind' => 'gray'], 'key' => null];
                break;
            case 'g':
            case 'rg':
                $this->fill = ['space' => ['kind' => 'gray'], 'key' => null];
                break;

            // Pfade: nur aufbauen, wenn Strich- oder Füllfarbe zählt (Farbwechsel sind im Pfad nicht erlaubt)
            case 'm':
            case 'l':
            case 'c':
            case 'v':
            case 'y':
            case 'h':
            case 're':
                if ($this->stroke['key'] !== null || $this->fill['key'] !== null) {
                    $this->pathOp($op, $o);
                }
                break;

            // Malbefehle
            case 'S':
                $this->strokePath();
                break;
            case 's':
                $this->pathOp('h', []);
                $this->strokePath();
                break;
            case 'f':
            case 'F':
            case 'f*':
                $this->filled($this->fill['key']);
                $this->path = [];
                break;
            case 'B':
            case 'B*':
            case 'b':
            case 'b*':
                $this->filled($this->fill['key']);
                if ($this->stroke['key'] !== $this->fill['key']) {
                    $this->filled($this->stroke['key']);
                }
                $this->path = [];
                break;
            case 'n':
                $this->path = [];
                break;

            // Form-XObjects
            case 'Do':
                $this->form($o[0] ?? null, $resources, $depth);
                break;
        }
    }

    /**
     * @param list<mixed> $o
     */
    private function pathOp(string $op, array $o): void
    {
        switch ($op) {
            case 'm':
                $pt = self::numbers($o, 2);
                if ($pt !== null) {
                    $xy = $this->apply($pt[0], $pt[1]);
                    $this->path[] = ['start' => $xy, 'end' => $xy, 'box' => [$xy[0], $xy[1], $xy[0], $xy[1]], 'closed' => false, 'segments' => 0, 'pts' => $this->collecting() ? [$xy] : null];
                }
                break;
            case 'l':
                $pt = self::numbers($o, 2);
                if ($pt !== null && $this->path !== []) {
                    $this->lineTo($this->apply($pt[0], $pt[1]));
                }
                break;
            case 'c':
            case 'v':
            case 'y':
                $this->curve($op, $o);
                break;
            case 'h':
                if ($this->path !== []) {
                    $last = \count($this->path) - 1;
                    $this->path[$last]['closed'] = true;
                    $this->path[$last]['end'] = $this->path[$last]['start'];
                }
                break;
            case 're':
                $r = self::numbers($o, 4);
                if ($r !== null) {
                    $a = $this->apply($r[0], $r[1]);
                    $this->path[] = ['start' => $a, 'end' => $a, 'box' => [$a[0], $a[1], $a[0], $a[1]], 'closed' => false, 'segments' => 0, 'pts' => $this->collecting() ? [$a] : null];
                    $this->lineTo($this->apply($r[0] + $r[2], $r[1]));
                    $this->lineTo($this->apply($r[0] + $r[2], $r[1] + $r[3]));
                    $this->lineTo($this->apply($r[0], $r[1] + $r[3]));
                    $last = \count($this->path) - 1;
                    $this->path[$last]['closed'] = true;
                    $this->path[$last]['end'] = $a;
                }
                break;
        }
    }

    /**
     * @param array{0: float, 1: float} $xy
     */
    private function lineTo(array $xy): void
    {
        $last = \count($this->path) - 1;
        $this->path[$last]['end'] = $xy;
        $this->path[$last]['segments']++;
        if ($this->path[$last]['pts'] !== null && \count($this->path[$last]['pts']) < self::MAX_LINE_POINTS) {
            $this->path[$last]['pts'][] = $xy;
        }
        $box = &$this->path[$last]['box'];
        $box = [min($box[0], $xy[0]), min($box[1], $xy[1]), max($box[2], $xy[0]), max($box[3], $xy[1])];
    }

    /**
     * Bézierkurve: Endpunkt plus die echten Extremstellen der Kurve (nicht die Kontrollpunkte) in die Box.
     *
     * @param list<mixed> $o
     */
    private function curve(string $op, array $o): void
    {
        if ($this->path === []) {
            return;
        }
        $n = self::numbers($o, $op === 'c' ? 6 : 4);
        if ($n === null) {
            return;
        }
        $last = \count($this->path) - 1;
        $p0 = $this->path[$last]['end'];
        if ($op === 'c') {
            [$p1, $p2, $p3] = [$this->apply($n[0], $n[1]), $this->apply($n[2], $n[3]), $this->apply($n[4], $n[5])];
        } elseif ($op === 'v') {
            [$p1, $p2, $p3] = [$p0, $this->apply($n[0], $n[1]), $this->apply($n[2], $n[3])];
        } else {
            $p3 = $this->apply($n[2], $n[3]);
            [$p1, $p2] = [$this->apply($n[0], $n[1]), $p3];
        }
        $box = &$this->path[$last]['box'];
        foreach ([0, 1] as $axis) {
            foreach (self::extrema($p0[$axis], $p1[$axis], $p2[$axis], $p3[$axis]) as $t) {
                $u = 1 - $t;
                $x = $u * $u * $u * $p0[0] + 3 * $u * $u * $t * $p1[0] + 3 * $u * $t * $t * $p2[0] + $t * $t * $t * $p3[0];
                $y = $u * $u * $u * $p0[1] + 3 * $u * $u * $t * $p1[1] + 3 * $u * $t * $t * $p2[1] + $t * $t * $t * $p3[1];
                $box = [min($box[0], $x), min($box[1], $y), max($box[2], $x), max($box[3], $y)];
            }
        }
        unset($box);
        if ($this->path[$last]['pts'] !== null) {
            // Kurve für die Vorschau in kurze Strecken zerlegen
            for ($i = 1; $i < self::CURVE_STEPS; ++$i) {
                $t = $i / self::CURVE_STEPS;
                $u = 1 - $t;
                $this->path[$last]['pts'][] = [
                    $u * $u * $u * $p0[0] + 3 * $u * $u * $t * $p1[0] + 3 * $u * $t * $t * $p2[0] + $t * $t * $t * $p3[0],
                    $u * $u * $u * $p0[1] + 3 * $u * $u * $t * $p1[1] + 3 * $u * $t * $t * $p2[1] + $t * $t * $t * $p3[1],
                ];
            }
        }
        $this->lineTo($p3);
    }

    /**
     * Parameter t in (0, 1), an denen die Ableitung einer Bézierkoordinate null wird.
     *
     * @return list<float>
     */
    private static function extrema(float $a, float $b, float $c, float $d): array
    {
        // B'(t)/3 = (b-a)(1-t)² + 2(c-b)(1-t)t + (d-c)t² = A t² + B t + C
        $qa = ($b - $a) - 2 * ($c - $b) + ($d - $c);
        $qb = 2 * (($c - $b) - ($b - $a));
        $qc = $b - $a;
        $roots = [];
        if (abs($qa) < 1e-12) {
            if (abs($qb) > 1e-12) {
                $roots[] = -$qc / $qb;
            }
        } else {
            $disc = $qb * $qb - 4 * $qa * $qc;
            if ($disc >= 0) {
                $sq = sqrt($disc);
                $roots[] = (-$qb + $sq) / (2 * $qa);
                $roots[] = (-$qb - $sq) / (2 * $qa);
            }
        }

        return array_values(array_filter($roots, static fn (float $t): bool => $t > 0 && $t < 1));
    }

    private function strokePath(): void
    {
        $key = $this->stroke['key'];
        if ($key !== null) {
            foreach ($this->path as $sub) {
                if ($sub['segments'] === 0) {
                    continue;
                }
                $box = $sub['box'];
                if ($box[2] - $box[0] < self::JOIN_TOLERANCE && $box[3] - $box[1] < self::JOIN_TOLERANCE) {
                    continue; // Punkt, keine Kontur
                }
                $this->keepLine($key, $sub);
                $entry = &$this->entry($key);
                if ($sub['closed'] || self::near($sub['start'], $sub['end'])) {
                    ++$entry['closed'];
                    if (\count($entry['sizes']) < self::MAX_SIZES) {
                        $entry['sizes'][] = self::size($box);
                    }
                } elseif (\count($entry['pieces']) < self::MAX_PIECES) {
                    $entry['pieces'][] = ['start' => $sub['start'], 'end' => $sub['end'], 'box' => $box];
                } else {
                    ++$entry['open'];
                }
                unset($entry);
            }
        }
        $this->path = [];
    }

    /** Sammelt die Stützpunkte nur für Pfade in einer Volltonfarbe (nicht Cyan): sie brauchen nur Schnitt- und Bohrlinien. */
    private function collecting(): bool
    {
        $key = $this->stroke['key'];

        return $this->keepLines && $key !== null && $key !== self::CYAN && $this->lineBudget() > 0;
    }

    private function lineBudget(): int
    {
        $used = 0;
        foreach ($this->lines as $entry) {
            $used += $entry['points'];
        }

        return self::MAX_LINE_POINTS - $used;
    }

    /**
     * @param array{pts: list<array{0: float, 1: float}>|null, closed: bool} $sub
     */
    private function keepLine(string $key, array $sub): void
    {
        if ($key === self::CYAN || $sub['pts'] === null || \count($sub['pts']) < 2) {
            return;
        }
        $this->lines[$key] ??= ['points' => 0, 'lines' => []];
        $this->lines[$key]['points'] += \count($sub['pts']);
        $this->lines[$key]['lines'][] = ['closed' => $sub['closed'], 'points' => $sub['pts']];
    }

    private function filled(?string $key): void
    {
        if ($key !== null) {
            $entry = &$this->entry($key);
            ++$entry['filled'];
            unset($entry);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function &entry(string $key): array
    {
        if (!isset($this->result[$key])) {
            $this->result[$key] = ['closed' => 0, 'sizes' => [], 'pieces' => [], 'open' => 0, 'filled' => 0];
        }

        return $this->result[$key];
    }

    /**
     * @param array<string, mixed> $resources
     */
    private function form(mixed $name, array $resources, int $depth): void
    {
        if (!$name instanceof PdfName || $depth >= self::MAX_DEPTH || ++$this->formCalls > self::MAX_FORM_CALLS) {
            if ($name instanceof PdfName && $depth < self::MAX_DEPTH) {
                $this->truncated = true;
            }

            return;
        }
        $ref = ($this->doc->dict($resources['XObject'] ?? null) ?? [])[$name->name] ?? null;
        $dict = $this->doc->dict($ref);
        $subtype = $dict === null ? null : $this->doc->name($dict['Subtype'] ?? null);
        if ($dict !== null && $subtype === 'Image') {
            $this->image($dict);

            return;
        }
        if ($dict === null || $subtype !== 'Form') {
            return;
        }
        $data = $this->doc->stream($ref);
        if ($data === null || !$this->budget(\strlen($data))) {
            return;
        }
        $saved = ['ctm' => $this->ctm, 'stroke' => $this->stroke, 'fill' => $this->fill, 'stack' => $this->stack, 'path' => $this->path];
        $matrix = $this->doc->resolve($dict['Matrix'] ?? null);
        $m = \is_array($matrix) ? self::numbers(array_map(fn ($v) => $this->doc->resolve($v), array_values($matrix)), 6) : null;
        if ($m !== null) {
            $this->ctm = self::multiply($m, $this->ctm);
        }
        $this->stack = [];
        $this->path = [];
        $this->run($data, $this->doc->dict($dict['Resources'] ?? null) ?? $resources, $depth + 1);
        $this->ctm = $saved['ctm'];
        $this->stroke = $saved['stroke'];
        $this->fill = $saved['fill'];
        $this->stack = $saved['stack'];
        $this->path = $saved['path'];
    }

    /**
     * Auflösung eines gesetzten Bildes: Pixel durch Größe auf der Seite (Einheitsquadrat × aktuelle Matrix).
     *
     * @param array<string, mixed> $dict
     */
    private function image(array $dict): void
    {
        if ($this->doc->resolve($dict['ImageMask'] ?? false) === true) {
            return;
        }
        $px = $this->doc->resolve($dict['Width'] ?? null);
        $py = $this->doc->resolve($dict['Height'] ?? null);
        if (!\is_int($px) && !\is_float($px) || !\is_int($py) && !\is_float($py) || $px < 16 || $py < 16) {
            return;
        }
        $m = $this->ctm;
        $w = hypot($m[0], $m[1]) / 72; // Zoll
        $h = hypot($m[2], $m[3]) / 72;
        if ($w * 25.4 < 3 || $h * 25.4 < 3) {
            return;
        }
        $dpi = min($px / $w, $py / $h);
        $this->minImageDpi = $this->minImageDpi === null ? $dpi : min($this->minImageDpi, $dpi);
    }

    /**
     * Farbraum zu einem Namen (CS/cs): Device-Räume direkt, sonst aus den Ressourcen.
     *
     * @param array<string, mixed> $resources
     *
     * @return array<string, mixed>
     */
    private function space(mixed $name, array $resources): array
    {
        if (!$name instanceof PdfName) {
            return ['kind' => 'other'];
        }
        if (\in_array($name->name, ['DeviceCMYK', 'CMYK'], true)) {
            return ['kind' => 'cmyk'];
        }
        if (\in_array($name->name, ['DeviceRGB', 'DeviceGray', 'RGB', 'G', 'Pattern'], true)) {
            return ['kind' => 'other'];
        }
        $value = $this->doc->resolve(($this->doc->dict($resources['ColorSpace'] ?? null) ?? [])[$name->name] ?? null);
        if (!\is_array($value) || !array_is_list($value) || $value === []) {
            return ['kind' => 'other'];
        }
        $family = $this->doc->name($value[0]);
        if ($family === 'Separation') {
            $spot = $this->doc->name($value[1] ?? null);

            return $spot === null || $spot === 'All' || $spot === 'None' ? ['kind' => 'other'] : ['kind' => 'sep', 'name' => $spot];
        }
        if ($family === 'DeviceN') {
            $names = [];
            foreach ((array) ($this->doc->resolve($value[1] ?? null) ?? []) as $colorant) {
                $names[] = (string) $this->doc->name($colorant);
            }

            return ['kind' => 'devn', 'names' => $names];
        }
        if ($family === 'ICCBased') {
            $n = $this->doc->resolve(($this->doc->dict($value[1] ?? null) ?? [])['N'] ?? null);

            return $n === 4 ? ['kind' => 'cmyk'] : ['kind' => 'other'];
        }

        return ['kind' => 'other'];
    }

    /**
     * Anfangsfarbe nach CS/cs: Separation mit Tint 1, DeviceN mit 1 je Farbe, CMYK Schwarz.
     *
     * @param array<string, mixed> $space
     */
    private static function initialKey(array $space): ?string
    {
        return match ($space['kind']) {
            'sep' => $space['name'],
            'devn' => self::colorKey($space, array_fill(0, \count($space['names']), 1.0)),
            default => null,
        };
    }

    /**
     * Farbe aus den Operanden: Volltonfarbe mit Tint > 0, 100 % Cyan (CMYK 1 0 0 0) als CYAN, sonst null.
     *
     * @param array<string, mixed> $space
     * @param list<mixed>          $o
     */
    private static function colorKey(array $space, array $o): ?string
    {
        $values = [];
        foreach ($o as $v) {
            if (\is_string($v) || \is_float($v) || \is_int($v)) {
                $values[] = (float) $v;
            }
        }
        switch ($space['kind']) {
            case 'sep':
                return ($values[0] ?? 1.0) > 0.0 ? $space['name'] : null;
            case 'devn':
                $process = [];
                foreach ($space['names'] as $i => $colorant) {
                    $value = (float) ($values[$i] ?? 0.0);
                    if (\in_array($colorant, self::PROCESS, true)) {
                        $process[$colorant] = $value;
                    } elseif ($value > 0.0 && $colorant !== '' && $colorant !== 'None' && $colorant !== 'All') {
                        return $colorant;
                    }
                }

                return self::cyan([$process['Cyan'] ?? 0.0, $process['Magenta'] ?? 0.0, $process['Yellow'] ?? 0.0, $process['Black'] ?? 0.0]) ? self::CYAN : null;
            case 'cmyk':
                return \count($values) >= 4 && self::cyan(array_slice($values, -4)) ? self::CYAN : null;
            default:
                return null;
        }
    }

    /**
     * @param list<float|int> $cmyk
     */
    private static function cyan(array $cmyk): bool
    {
        return (float) $cmyk[0] >= 0.99 && (float) $cmyk[1] <= 0.01 && (float) $cmyk[2] <= 0.01 && (float) $cmyk[3] <= 0.01;
    }

    /**
     * Offene Stücke über ihre Endpunkte zu Konturen zusammensetzen (Toleranz 0,1 mm; Raster für die Suche).
     *
     * @param list<array{start: array{0: float, 1: float}, end: array{0: float, 1: float}, box: array{0: float, 1: float, 2: float, 3: float}}> $pieces
     *
     * @return array{0: list<array{0: float, 1: float, 2: float, 3: float}>, 1: int} geschlossene Boxen, offene Ketten
     */
    private function join(array $pieces): array
    {
        if ($pieces === []) {
            return [[], 0];
        }
        $grid = [];
        foreach ($pieces as $i => $piece) {
            foreach (['start', 'end'] as $side) {
                $grid[self::cell($piece[$side])][] = [$i, $side];
            }
        }
        $used = [];
        $closed = [];
        $open = 0;
        foreach ($pieces as $i => $piece) {
            if (isset($used[$i])) {
                continue;
            }
            $used[$i] = true;
            $start = $piece['start'];
            $end = $piece['end'];
            $box = $piece['box'];
            $isClosed = false;
            // erst am Ende, dann am Anfang verlängern
            foreach (['end', 'start'] as $grow) {
                while (!$isClosed) {
                    $point = $grow === 'end' ? $end : $start;
                    $next = $this->neighbour($grid, $pieces, $used, $point);
                    if ($next === null) {
                        break;
                    }
                    [$j, $side] = $next;
                    $used[$j] = true;
                    $other = $side === 'start' ? $pieces[$j]['end'] : $pieces[$j]['start'];
                    $grow === 'end' ? $end = $other : $start = $other;
                    $b = $pieces[$j]['box'];
                    $box = [min($box[0], $b[0]), min($box[1], $b[1]), max($box[2], $b[2]), max($box[3], $b[3])];
                    $isClosed = self::near($start, $end);
                }
            }
            if ($isClosed) {
                $closed[] = $box;
            } else {
                ++$open;
            }
        }

        return [$closed, $open];
    }

    /**
     * @param array<string, list<array{0: int, 1: string}>> $grid
     * @param list<array<string, mixed>>                    $pieces
     * @param array<int, true>                              $used
     * @param array{0: float, 1: float}                     $point
     *
     * @return array{0: int, 1: string}|null
     */
    private function neighbour(array $grid, array $pieces, array $used, array $point): ?array
    {
        $cx = (int) floor($point[0] / self::JOIN_TOLERANCE);
        $cy = (int) floor($point[1] / self::JOIN_TOLERANCE);
        for ($dx = -1; $dx <= 1; ++$dx) {
            for ($dy = -1; $dy <= 1; ++$dy) {
                foreach ($grid[($cx + $dx) . ':' . ($cy + $dy)] ?? [] as [$j, $side]) {
                    if (!isset($used[$j]) && self::near($pieces[$j][$side], $point)) {
                        return [$j, $side];
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param array{0: float, 1: float} $p
     */
    private static function cell(array $p): string
    {
        return (int) floor($p[0] / self::JOIN_TOLERANCE) . ':' . (int) floor($p[1] / self::JOIN_TOLERANCE);
    }

    /**
     * @param array{0: float, 1: float} $a
     * @param array{0: float, 1: float} $b
     */
    private static function near(array $a, array $b): bool
    {
        return abs($a[0] - $b[0]) <= self::JOIN_TOLERANCE && abs($a[1] - $b[1]) <= self::JOIN_TOLERANCE;
    }

    /**
     * Breite und Höhe der Kontur in mm (auf 0,01 mm).
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $box
     *
     * @return array{0: float, 1: float}
     */
    private static function size(array $box): array
    {
        return [round(($box[2] - $box[0]) * self::PT_TO_MM, 2), round(($box[3] - $box[1]) * self::PT_TO_MM, 2)];
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function apply(float $x, float $y): array
    {
        $m = $this->ctm;

        return [$x * $m[0] + $y * $m[2] + $m[4], $x * $m[1] + $y * $m[3] + $m[5]];
    }

    /**
     * @param array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float} $a
     * @param array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float} $b
     *
     * @return array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}
     */
    private static function multiply(array $a, array $b): array
    {
        return [
            $a[0] * $b[0] + $a[1] * $b[2],
            $a[0] * $b[1] + $a[1] * $b[3],
            $a[2] * $b[0] + $a[3] * $b[2],
            $a[2] * $b[1] + $a[3] * $b[3],
            $a[4] * $b[0] + $a[5] * $b[2] + $b[4],
            $a[4] * $b[1] + $a[5] * $b[3] + $b[5],
        ];
    }

    /**
     * Die letzten $count Operanden als Zahlen (null, wenn es zu wenige sind).
     *
     * @param list<mixed> $o
     *
     * @return list<float>|null
     */
    private static function numbers(array $o, int $count): ?array
    {
        if (\count($o) < $count) {
            return null;
        }
        $values = [];
        foreach (\array_slice($o, -$count) as $v) {
            if (!\is_string($v) && !\is_float($v) && !\is_int($v)) {
                return null;
            }
            $values[] = (float) $v;
        }

        return $values;
    }
}
