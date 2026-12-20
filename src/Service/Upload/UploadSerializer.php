<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Upload;

use Lohndruckerei\Proba\Core\Content\Upload\ProbaUploadEntity;
use Lohndruckerei\Proba\Core\Content\Upload\UploadState;
use Lohndruckerei\Proba\Service\QuickCheck\QuickCheckService;

/**
 * Upload → Antwort laut Vertrag (upload.schema.json). Kopfdaten aus `analysis` (pageList, colorSpace, spotColors,
 * cutContour, pages) erscheinen, sobald die Schnellprüfung sie liefert.
 */
class UploadSerializer
{
    /** Felder aus analysis in der Reihenfolge des Vertrags */
    private const ANALYSIS_FIELDS = ['pageList', 'colorSpace', 'spotColors', 'cutContour', 'contours', 'cutLines'];

    /**
     * @param string $routePrefix `/ld-proba` (Storefront) oder `/store-api/ld-proba`
     *
     * @return array<string, mixed>
     */
    public function toArray(ProbaUploadEntity $upload, string $routePrefix): array
    {
        $analysis = $upload->getAnalysis() ?? [];
        $data = [
            'id' => $upload->getId(),
            'fileName' => $upload->getFileName(),
            'size' => $upload->getSize(),
            'type' => $upload->getType() ?? 'other',
            'state' => $upload->getState(),
        ];
        if ($upload->getPageCount() !== null) {
            $data['pageCount'] = $upload->getPageCount();
        }
        foreach (self::ANALYSIS_FIELDS as $field) {
            if (\array_key_exists($field, $analysis)) {
                $data[$field] = $analysis[$field];
            }
        }
        if ($upload->getColorSpace() !== null) {
            $data['colorSpace'] = $upload->getColorSpace();
        }

        $checked = $upload->getState() === UploadState::CHECKED;
        $preview = $analysis['preview'] ?? QuickCheckService::preview($upload->getType() ?? 'other');
        $preview['fileUrl'] = $checked && ($preview['browser'] ?? false)
            ? $routePrefix . '/upload/' . $upload->getId() . '/file'
            : null;
        $data['preview'] = $preview;

        $data['quickCheck'] = $upload->getQuickCheck() ?? ['status' => 'not_checked', 'results' => []];
        if (isset($analysis['pages'])) {
            $data['pages'] = $analysis['pages'];
        }
        $data['expiresAt'] = $upload->getExpiresAt()?->format(\DATE_ATOM);

        return $data;
    }
}
