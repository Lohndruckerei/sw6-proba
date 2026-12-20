<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Analysis;

use Lohndruckerei\Proba\Service\Analysis\Pdf\PdfAnalyzer;
use Lohndruckerei\Proba\Service\Preflight\ProcessRunner;
use Lohndruckerei\Proba\Service\Preflight\SafetyMargin;
use Lohndruckerei\Proba\Service\Preflight\ToolLocator;
use Psr\Log\LoggerInterface;

/**
 * Liest die Kopfdaten einer Datei je nach Typ. Ergebnis („Rohdaten“, unabhängig von Sollwerten) wird am
 * Upload gespeichert, damit die Schnellprüfung mit neuen Sollwerten ohne erneutes Lesen wiederholt werden kann.
 *
 * Aufbau: kind (vector, raster, eps, none), pageCount, pages (je Seite trimMm, bleedMm, hasTrimBox, mediaMm),
 * colorSpace, spotColors, image (widthPx, heightPx, dpiX, dpiY), failed (Lesen nicht möglich).
 */
class FileAnalyzer
{
    public function __construct(
        private readonly ImageAnalyzer $images,
        private readonly LoggerInterface $logger,
        private readonly ?ToolLocator $tools = null,
        private readonly ?ProcessRunner $runner = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function analyze(string $path, string $type): array
    {
        try {
            return match ($type) {
                'pdf', 'ai' => $this->vector($path),
                'eps' => $this->eps($path),
                'jpg', 'png', 'tiff', 'psd' => $this->raster($path, $type),
                default => ['kind' => 'none', 'pageCount' => 0, 'pages' => [], 'colorSpace' => 'unknown', 'spotColors' => []],
            };
        } catch (\Throwable $e) {
            $this->logger->warning('Proba: Kopfdaten nicht lesbar', ['type' => $type, 'error' => $e->getMessage()]);

            return ['kind' => $type === 'eps' ? 'eps' : ($type === 'pdf' || $type === 'ai' ? 'vector' : 'raster'),
                'pageCount' => 0, 'pages' => [], 'colorSpace' => 'unknown', 'spotColors' => [], 'failed' => true];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function vector(string $path): array
    {
        $result = (new PdfAnalyzer())->analyze($path);
        $pages = [];
        foreach ($result['pageList'] as $i => $page) {
            $pages[] = [
                'page' => $page['page'],
                'trimMm' => $page['trimMm'],
                'bleedMm' => $page['bleedMm'],
                'effectiveDpi' => $page['effectiveDpi'] ?? null,
                'hasTrimBox' => $result['boxes'][$i]['hasTrimBox'],
                'mediaMm' => $result['boxes'][$i]['mediaMm'],
            ];
        }

        return [
            'kind' => 'vector',
            'textNearEdge' => $this->textNearEdge($path, $pages),
            'pageCount' => $result['pageCount'],
            'pages' => $pages,
            'colorSpace' => $result['colorSpace'],
            'spotColors' => $result['spotColors'],
            'contours' => $result['contours'],
            'failed' => $result['pageCount'] === 0,
        ];
    }

    /**
     * Textzeilen nahe der Schnittkante für den Sicherheitsabstand (PT-4): Ghostscript txtwrite, nur die ersten Seiten.
     * Ohne Ghostscript, bei Fehler oder Zeitüberschreitung null (dann wird der Sicherheitsabstand nicht geprüft).
     *
     * @param list<array<string, mixed>> $pages
     *
     * @return list<array<string, mixed>>|null
     */
    private function textNearEdge(string $path, array $pages): ?array
    {
        if ($this->tools === null || $this->runner === null || $pages === []) {
            return null;
        }
        try {
            $gs = $this->tools->find(ToolLocator::GHOSTSCRIPT);
            if ($gs === null) {
                return null;
            }
            $run = $this->runner->run([$gs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=txtwrite', '-dTextFormat=0', '-dFirstPage=1', '-dLastPage=8', '-sOutputFile=-', '--', $path], 25);
            if ($run['timedOut'] || $run['stdout'] === '') {
                return null;
            }

            return SafetyMargin::nearSpans($run['stdout'], $pages);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function eps(string $path): array
    {
        $box = $this->images->epsBox($path);
        $pages = $box === null ? [] : [[
            'page' => 1,
            'trimMm' => ['width' => $box['widthMm'], 'height' => $box['heightMm']],
            'bleedMm' => ['top' => 0.0, 'right' => 0.0, 'bottom' => 0.0, 'left' => 0.0],
            'hasTrimBox' => false,
            'mediaMm' => ['width' => $box['widthMm'], 'height' => $box['heightMm']],
        ]];

        return ['kind' => 'eps', 'pageCount' => 1, 'pages' => $pages, 'colorSpace' => 'unknown', 'spotColors' => [], 'failed' => $box === null];
    }

    /**
     * @return array<string, mixed>
     */
    private function raster(string $path, string $type): array
    {
        $image = $this->images->image($path, $type);

        return [
            'kind' => 'raster',
            'pageCount' => 1,
            'pages' => [],
            'colorSpace' => $image['colorSpace'],
            'spotColors' => [],
            'image' => [
                'widthPx' => $image['widthPx'],
                'heightPx' => $image['heightPx'],
                'dpiX' => $image['dpiX'],
                'dpiY' => $image['dpiY'],
            ],
            'failed' => $image['widthPx'] === null,
        ];
    }
}
