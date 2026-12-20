<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Analysis;

use Lohndruckerei\Proba\Service\Analysis\Pdf\PdfAnalyzer;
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
            'pageCount' => $result['pageCount'],
            'pages' => $pages,
            'colorSpace' => $result['colorSpace'],
            'spotColors' => $result['spotColors'],
            'contours' => $result['contours'],
            'failed' => $result['pageCount'] === 0,
        ];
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
