<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Analysis\Pdf;

/**
 * Wertet ein PDF (oder PDF-kompatibles AI) für die Schnellprüfung aus: Seiten mit Endformat und Beschnitt aus
 * TrimBox/BleedBox, Farbräume und Volltonfarben aus den Seitenressourcen und Inhaltsströmen, dazu die Konturen
 * je Volltonfarbe (bzw. 100 % Cyan) für das Zählen von Bohrungen und Schneidlinien (ContourScanner, Vertrag 0.8).
 */
final class PdfAnalyzer
{
    /** Linien der Schneidlinie für die Vorschau nur von den ersten Seiten */
    private const LINE_PAGES = 8;

    private const PT_TO_MM = 25.4 / 72;
    private const MAX_CONTENT = 33554432; // 32 MiB Inhalt je Seite

    /** Prozessfarben in DeviceN, keine Volltonfarben */
    private const PROCESS = ['Cyan', 'Magenta', 'Yellow', 'Black'];

    private PdfDocument $doc;

    /** @var array<string, true> */
    private array $spaces = [];

    /** @var array<string, array<int, true>> Volltonfarbe → Seiten */
    private array $spots = [];

    /** @var array<string, array{space: string, values: list<float>}|null> Volltonfarbe → Ersatzfarbe */
    private array $alternates = [];

    private int $page = 0;

    /** mindestens ein Inhaltsstrom gelesen (ohne Farboperatoren gilt dann die Standardfarbe Schwarz in DeviceGray) */
    private bool $decoded = false;

    /** @var array<int, true> bereits ausgewertete Form-XObjects */
    private array $forms = [];

    /** Inhalt der aktuellen Seite enthält eine Strichfarbe 100 % Cyan (Kandidat für Konturen ohne Volltonfarbe) */
    private bool $cyan = false;
    private bool $images = false;

    /**
     * `contours`: je Seite mit Volltonfarbe (oder Cyan) die Konturen je Farbe (ContourScanner::page()); `truncated`,
     * wenn eine Grenze (Laufzeit, Größe) erreicht wurde – dann ist die Zählung nicht sicher.
     *
     * @return array{pageCount: int, pageList: list<array<string, mixed>>, boxes: list<array<string, mixed>>, colorSpace: string, spotColors: list<array{name: string, pages: list<int>}>, contours: array{pages: list<array{page: int, colors: list<array<string, mixed>>}>, truncated: bool}}
     */
    public function analyze(string $path): array
    {
        $this->doc = new PdfDocument($path);
        $this->spaces = [];
        $this->spots = [];
        $this->alternates = [];
        $this->decoded = false;
        $pageList = [];
        $boxes = [];
        $scanner = new ContourScanner($this->doc);
        $contours = [];

        foreach ($this->doc->pages() as $index => $page) {
            $this->page = $index + 1;
            $this->forms = [];
            $this->cyan = false;
            $this->images = false;
            [$entry, $box] = $this->boxes($page);
            $pageList[] = ['page' => $this->page] + $entry + ['effectiveDpi' => null];
            $boxes[] = ['page' => $this->page] + $box;

            $resources = $this->doc->dict($page['Resources'] ?? null) ?? [];
            $this->resources($resources, 0);
            $this->contents($page['Contents'] ?? null, $resources);

            if ($this->cyan || $this->images || $this->pageHasSpot()) {
                $scanner->keepLines($this->page <= self::LINE_PAGES);
                $colors = $scanner->page($page, $resources);
                // PT-3: Auflösung der Bilder im Endformat (kleinster Wert der Seite), Vorgabe laut Prüfprofil
                $dpi = $scanner->minImageDpi();
                if ($dpi !== null) {
                    $pageList[\count($pageList) - 1]['effectiveDpi'] = round($dpi, 1);
                }
                $frame = $this->trimFrame($page);
                foreach ($colors as $i => $color) {
                    $colors[$i]['lines'] = self::linesMm($color['lines'], $frame);
                }
                if ($colors !== []) {
                    $contours[] = ['page' => $this->page, 'colors' => $colors];
                }
            }
        }

        $spotColors = [];
        foreach ($this->spots as $name => $pages) {
            $spotColors[] = ['name' => (string) $name, 'pages' => array_map('intval', array_keys($pages)), 'alternate' => $this->alternates[$name] ?? null];
        }

        return [
            'pageCount' => \count($pageList),
            'pageList' => $pageList,
            'boxes' => $boxes,
            'colorSpace' => $this->spaces === [] && $this->decoded ? 'gray' : self::summary($this->spaces),
            'spotColors' => $spotColors,
            'contours' => ['pages' => $contours, 'truncated' => $scanner->truncated()],
        ];
    }

    private function pageHasSpot(): bool
    {
        foreach ($this->spots as $pages) {
            if (isset($pages[$this->page])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, true> $spaces
     */
    public static function summary(array $spaces): string
    {
        $rgb = isset($spaces['rgb']);
        $cmyk = isset($spaces['cmyk']);
        if ($rgb && $cmyk) {
            return 'mixed';
        }
        if ($rgb) {
            return 'rgb';
        }
        if ($cmyk) {
            return 'cmyk';
        }

        return isset($spaces['gray']) ? 'gray' : 'unknown';
    }

    /**
     * Rahmen der Seite für die Linien der Vorschau: Ursprung (links oben des Endformats nach der Drehung) und Drehung.
     *
     * @param array<string, mixed> $page
     *
     * @return array{trim: array{0: float, 1: float, 2: float, 3: float}, rotate: int}
     */
    private function trimFrame(array $page): array
    {
        $media = $this->rect($page['MediaBox'] ?? null) ?? [0.0, 0.0, 595.276, 841.89];
        $crop = $this->intersect($this->rect($page['CropBox'] ?? null), $media) ?? $media;
        $trim = $this->intersect($this->rect($page['TrimBox'] ?? null), $crop) ?? $crop;
        $rotate = ((int) ($this->doc->resolve($page['Rotate'] ?? 0) ?? 0) % 360 + 360) % 360;

        return ['trim' => $trim, 'rotate' => $rotate];
    }

    /**
     * Linien in mm, Ursprung links oben am Endformat (negativ = im Beschnitt), y nach unten, mit der Drehung der Seite.
     * Stützpunkte näher als 0,15 mm am Vorgänger entfallen (Größe), Werte auf 0,1 mm.
     *
     * @param list<array{closed: bool, points: list<array{0: float, 1: float}>}> $lines Benutzerraum in pt
     * @param array{trim: array{0: float, 1: float, 2: float, 3: float}, rotate: int}  $frame
     *
     * @return list<array{closed: bool, points: list<array{0: float, 1: float}>}>
     */
    private static function linesMm(array $lines, array $frame): array
    {
        [$x0, $y0, $x1, $y1] = $frame['trim'];
        $out = [];
        foreach ($lines as $line) {
            $points = [];
            $last = null;
            foreach ($line['points'] as [$x, $y]) {
                [$u, $v] = match ($frame['rotate']) {
                    90 => [$y - $y0, $x - $x0],
                    180 => [$x1 - $x, $y - $y0],
                    270 => [$y1 - $y, $x1 - $x],
                    default => [$x - $x0, $y1 - $y],
                };
                $p = [round($u * 25.4 / 72, 1), round($v * 25.4 / 72, 1)];
                if ($last === null || abs($p[0] - $last[0]) + abs($p[1] - $last[1]) >= 0.15) {
                    $points[] = $p;
                    $last = $p;
                }
            }
            if (\count($points) >= 2) {
                $out[] = ['closed' => $line['closed'], 'points' => $points];
            }
        }

        return $out;
    }

    /**
     * Endformat = TrimBox (sonst CropBox bzw. MediaBox), Beschnitt = Abstand zur BleedBox (sonst MediaBox).
     *
     * @param array<string, mixed> $page
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function boxes(array $page): array
    {
        $media = $this->rect($page['MediaBox'] ?? null) ?? [0.0, 0.0, 595.276, 841.89];
        $crop = $this->intersect($this->rect($page['CropBox'] ?? null), $media) ?? $media;
        $trim = $this->intersect($this->rect($page['TrimBox'] ?? null), $crop);
        $bleed = $this->intersect($this->rect($page['BleedBox'] ?? null), $crop) ?? $crop;
        $hasTrim = $trim !== null;
        $trim ??= $crop;

        $sides = [
            'top' => max(0.0, $bleed[3] - $trim[3]),
            'right' => max(0.0, $bleed[2] - $trim[2]),
            'bottom' => max(0.0, $trim[1] - $bleed[1]),
            'left' => max(0.0, $trim[0] - $bleed[0]),
        ];
        $width = $trim[2] - $trim[0];
        $height = $trim[3] - $trim[1];
        $rotate = ((int) ($this->doc->resolve($page['Rotate'] ?? 0) ?? 0) % 360 + 360) % 360;
        if ($rotate === 90 || $rotate === 270) {
            [$width, $height] = [$height, $width];
            $sides = $rotate === 90
                ? ['top' => $sides['left'], 'right' => $sides['top'], 'bottom' => $sides['right'], 'left' => $sides['bottom']]
                : ['top' => $sides['right'], 'right' => $sides['bottom'], 'bottom' => $sides['left'], 'left' => $sides['top']];
        }
        $outer = $crop;
        $outerWidth = $outer[2] - $outer[0];
        $outerHeight = $outer[3] - $outer[1];
        if ($rotate === 90 || $rotate === 270) {
            [$outerWidth, $outerHeight] = [$outerHeight, $outerWidth];
        }

        $entry = [
            'trimMm' => ['width' => self::mm($width), 'height' => self::mm($height)],
            'bleedMm' => array_map(static fn (float $v): float => self::mm($v), $sides),
        ];
        $box = [
            'hasTrimBox' => $hasTrim,
            'mediaMm' => ['width' => self::mm($outerWidth), 'height' => self::mm($outerHeight)],
        ];

        return [$entry, $box];
    }

    /**
     * @param array<string, mixed> $resources
     */
    private function resources(array $resources, int $depth): void
    {
        if ($depth > 8) {
            return;
        }
        foreach ($this->doc->dict($resources['ColorSpace'] ?? null) ?? [] as $space) {
            $this->colorSpace($space, 0);
        }
        foreach ($this->doc->dict($resources['Shading'] ?? null) ?? [] as $shading) {
            $this->colorSpace(($this->doc->dict($shading) ?? $this->streamDict($shading) ?? [])['ColorSpace'] ?? null, 0);
        }
        foreach ($this->doc->dict($resources['Pattern'] ?? null) ?? [] as $pattern) {
            $dict = $this->streamDict($pattern) ?? $this->doc->dict($pattern) ?? [];
            if (isset($dict['Shading'])) {
                $shading = $this->doc->dict($dict['Shading']) ?? $this->streamDict($dict['Shading']) ?? [];
                $this->colorSpace($shading['ColorSpace'] ?? null, 0);
            }
            if (isset($dict['Resources'])) {
                $this->resources($this->doc->dict($dict['Resources']) ?? [], $depth + 1);
            }
        }
        foreach ($this->doc->dict($resources['XObject'] ?? null) ?? [] as $xobject) {
            $dict = $this->streamDict($xobject);
            if ($dict === null) {
                continue;
            }
            $subtype = $this->doc->name($dict['Subtype'] ?? null);
            if ($subtype === 'Image') {
                if (($this->doc->resolve($dict['ImageMask'] ?? false)) !== true) {
                    $this->images = true;
                    $this->colorSpace($dict['ColorSpace'] ?? null, 0);
                }
            } elseif ($subtype === 'Form' && $xobject instanceof PdfRef && !isset($this->forms[$xobject->num])) {
                $this->forms[$xobject->num] = true;
                $formResources = $this->doc->dict($dict['Resources'] ?? null) ?? [];
                $this->resources($formResources, $depth + 1);
                $this->contents($xobject, $formResources);
            }
        }
    }

    /**
     * Farboperatoren im Inhalt: rg/RG (RGB), k/K (CMYK), g/G (Grau), Inline-Bilder mit /CS.
     *
     * @param array<string, mixed> $resources
     */
    private function contents(mixed $contents, array $resources): void
    {
        $refs = $contents instanceof PdfRef ? [$contents] : (\is_array($this->doc->resolve($contents)) ? $this->doc->resolve($contents) : []);
        $total = 0;
        foreach ($refs as $ref) {
            if (!$ref instanceof PdfRef) {
                continue;
            }
            $data = $this->doc->stream($ref);
            if ($data === null || ($total += \strlen($data)) > self::MAX_CONTENT) {
                continue;
            }
            $this->decoded = true;
            $number = '[+-]?(?:\d+\.?\d*|\.\d+)';
            if (preg_match('/(?:^|[\s\]])' . $number . '\s+' . $number . '\s+' . $number . '\s+(?:rg|RG)(?![A-Za-z])/', $data) === 1) {
                $this->spaces['rgb'] = true;
            }
            if (preg_match('/(?:^|[\s\]])' . $number . '\s+' . $number . '\s+' . $number . '\s+' . $number . '\s+(?:k|K)(?![A-Za-z])/', $data) === 1) {
                $this->spaces['cmyk'] = true;
            }
            if (preg_match('/(?:^|[\s\]])' . $number . '\s+(?:g|G)(?![A-Za-z])/', $data) === 1) {
                $this->spaces['gray'] = true;
            }
            $zero = '(?:0+(?:\.0*)?|\.0+)';
            if (!$this->cyan && preg_match('/(?:^|[\s\]])1(?:\.0*)?\s+' . $zero . '\s+' . $zero . '\s+' . $zero . '\s+(?:K|SCN?)(?![A-Za-z])/', $data) === 1) {
                $this->cyan = true;
            }
            if (preg_match_all('#/(DeviceRGB|DeviceCMYK|DeviceGray)\s+(?:cs|CS)(?![A-Za-z])#', $data, $m) > 0) {
                foreach ($m[1] as $name) {
                    $this->colorSpace(new PdfName($name), 0);
                }
            }
            if (preg_match_all('#/(?:CS|ColorSpace)\s*/(RGB|CMYK|G|DeviceRGB|DeviceCMYK|DeviceGray)(?![A-Za-z])#', $data, $m) > 0) {
                foreach ($m[1] as $name) {
                    $this->colorSpace(new PdfName($name), 0);
                }
            }
        }
    }

    private function colorSpace(mixed $value, int $depth): void
    {
        if ($depth > 8) {
            return;
        }
        $value = $this->doc->resolve($value);
        if ($value instanceof PdfName) {
            match ($value->name) {
                'DeviceRGB', 'RGB', 'CalRGB', 'Lab' => $this->spaces['rgb'] = true,
                'DeviceCMYK', 'CMYK' => $this->spaces['cmyk'] = true,
                'DeviceGray', 'G', 'CalGray' => $this->spaces['gray'] = true,
                default => null,
            };

            return;
        }
        if (!\is_array($value) || !array_is_list($value) || $value === []) {
            return;
        }
        $family = $this->doc->name($value[0]);
        switch ($family) {
            case 'ICCBased':
                $dict = $this->streamDict($value[1] ?? null) ?? [];
                $n = $this->doc->resolve($dict['N'] ?? null);
                match ($n) {
                    1 => $this->spaces['gray'] = true,
                    3 => $this->spaces['rgb'] = true,
                    4 => $this->spaces['cmyk'] = true,
                    default => $this->colorSpace($dict['Alternate'] ?? null, $depth + 1),
                };
                break;
            case 'CalRGB':
            case 'Lab':
                $this->spaces['rgb'] = true;
                break;
            case 'CalGray':
                $this->spaces['gray'] = true;
                break;
            case 'Indexed':
            case 'I':
            case 'Pattern':
                $this->colorSpace($value[1] ?? null, $depth + 1);
                break;
            case 'Separation':
                $name = $this->doc->name($value[1] ?? null);
                $this->spot($name);
                if ($name !== null && !\array_key_exists($name, $this->alternates)) {
                    $this->alternates[$name] = $this->alternate($value[2] ?? null, $value[3] ?? null);
                }
                break;
            case 'DeviceN':
                foreach ((array) ($this->doc->resolve($value[1] ?? null) ?? []) as $colorant) {
                    $name = $this->doc->name($colorant);
                    if ($name !== null && \in_array($name, self::PROCESS, true)) {
                        $this->spaces['cmyk'] = true;
                    } else {
                        $this->spot($name);
                    }
                }
                break;
        }
    }

    /**
     * Ersatzfarbe einer Volltonfarbe bei voller Deckung (Tint 1): Ersatz-Farbraum und Tint-Funktion.
     * Sicher bestimmbar nur bei Exponential-Funktionen (Typ 2, C1); bei Typ 0/3/4 null statt einer Schätzung.
     *
     * @return array{space: string, values: list<float>}|null
     */
    private function alternate(mixed $space, mixed $function): ?array
    {
        $space = $this->doc->resolve($space);
        $family = $space instanceof PdfName ? $space->name : (\is_array($space) && array_is_list($space) ? $this->doc->name($space[0] ?? null) : null);
        $count = null;
        $kind = match ($family) {
            'DeviceCMYK' => 'cmyk', 'DeviceRGB', 'CalRGB' => 'rgb', 'DeviceGray', 'CalGray' => 'gray', 'Lab' => 'lab',
            'ICCBased' => (function () use ($space, &$count): ?string {
                $count = (int) ($this->doc->resolve(($this->doc->dict($space[1] ?? null) ?? [])['N'] ?? null) ?? 0);

                return [1 => 'gray', 3 => 'rgb', 4 => 'cmyk'][$count] ?? null;
            })(),
            default => null,
        };
        $dict = $this->doc->dict($function);
        if ($kind === null || $dict === null || (int) $this->doc->resolve($dict['FunctionType'] ?? -1) !== 2) {
            return null;
        }
        $c1 = $this->doc->resolve($dict['C1'] ?? null);
        $values = \is_array($c1) ? array_map(fn ($v): float => round((float) $this->doc->resolve($v), 4), array_values($c1)) : [1.0];
        $expected = ['cmyk' => 4, 'rgb' => 3, 'gray' => 1, 'lab' => 3][$kind];

        return \count($values) === $expected ? ['space' => $kind, 'values' => $values] : null;
    }

    private function spot(?string $name): void
    {
        if ($name === null || $name === '' || $name === 'All' || $name === 'None' || \in_array($name, self::PROCESS, true)) {
            return;
        }
        $this->spots[$name][$this->page] = true;
    }

    /**
     * Dictionary eines Stromobjekts (Bild, Form, ICC-Profil); Ströme sind im Index als Dictionary abgelegt.
     *
     * @return array<string, mixed>|null
     */
    private function streamDict(mixed $ref): ?array
    {
        return $this->doc->dict($ref);
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    private function rect(mixed $value): ?array
    {
        $value = $this->doc->resolve($value);
        if (!\is_array($value) || \count($value) !== 4) {
            return null;
        }
        $n = array_map(fn ($v): float => (float) $this->doc->resolve($v), array_values($value));

        return [min($n[0], $n[2]), min($n[1], $n[3]), max($n[0], $n[2]), max($n[1], $n[3])];
    }

    /**
     * @param array{0: float, 1: float, 2: float, 3: float}|null $box
     * @param array{0: float, 1: float, 2: float, 3: float}|null $outer
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    private function intersect(?array $box, ?array $outer): ?array
    {
        if ($box === null) {
            return null;
        }
        if ($outer === null) {
            return $box;
        }
        $r = [max($box[0], $outer[0]), max($box[1], $outer[1]), min($box[2], $outer[2]), min($box[3], $outer[3])];

        return $r[2] > $r[0] && $r[3] > $r[1] ? $r : $outer;
    }

    private static function mm(float $pt): float
    {
        return round($pt * self::PT_TO_MM, 1);
    }
}
