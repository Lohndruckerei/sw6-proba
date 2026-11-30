<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Upload;

/**
 * Erkennt den Dateityp am Inhalt, nicht an der Endung (KONZEPT U2, Regel file.type), und offensichtliche
 * Lesefehler (Regel file.readable: leer, beschädigt, passwortgeschützt). Liest nur Anfang und Ende der Datei,
 * damit auch 2 GB schnell gehen.
 */
class FileTypeDetector
{
    public const ISSUE_EMPTY = 'empty';
    public const ISSUE_DAMAGED = 'damaged';
    public const ISSUE_ENCRYPTED = 'encrypted';

    private const HEAD_BYTES = 262144; // 256 KiB
    private const TAIL_BYTES = 65536; // 64 KiB

    /**
     * @return array{type: string|null, takeoverName: string|null, issue: string|null}
     *               type: pdf, ai, eps, jpg, png, tiff, psd, other (offene Daten) oder null (unbekannt)
     */
    public function detect(string $path, string $fileName): array
    {
        $size = (int) filesize($path);
        if ($size === 0) {
            return ['type' => null, 'takeoverName' => null, 'issue' => self::ISSUE_EMPTY];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return ['type' => null, 'takeoverName' => null, 'issue' => self::ISSUE_DAMAGED];
        }
        $head = (string) fread($handle, self::HEAD_BYTES);
        $tail = $head;
        if ($size > self::HEAD_BYTES) {
            fseek($handle, -min(self::TAIL_BYTES, $size), \SEEK_END);
            $tail = (string) fread($handle, self::TAIL_BYTES);
        }
        fclose($handle);

        $extension = strtolower(pathinfo($fileName, \PATHINFO_EXTENSION));
        $type = $this->type($head, $extension);
        $takeoverName = null;
        if ($type === null && UploadOptions::isTakeoverExtension($extension)) {
            // offene Daten: ZIP/IDML am Inhalt erkennen, sonst Endung vertrauen (CDR, SVG, DOCX …)
            $type = 'other';
            $takeoverName = strtoupper($extension);
        } elseif ($type === 'other') {
            $takeoverName = strtoupper($extension === '' ? 'zip' : $extension);
        }

        return ['type' => $type, 'takeoverName' => $takeoverName, 'issue' => $this->issue($type, $head, $tail)];
    }

    private function type(string $head, string $extension): ?string
    {
        $pdfAt = strpos(substr($head, 0, 1024), '%PDF-');
        if ($pdfAt !== false) {
            // Illustrator speichert PDF-kompatibel; erkennbar an der Endung oder den Illustrator-Daten
            if ($extension === 'ai' || str_contains($head, 'Adobe Illustrator') || str_contains($head, 'AIPrivateData')) {
                return 'ai';
            }

            return 'pdf';
        }
        if (str_starts_with($head, "\xC5\xD0\xD3\xC6")) {
            return 'eps'; // EPS mit DOS-Vorschau-Kopf
        }
        if (str_starts_with($head, '%!PS-Adobe')) {
            $firstLine = strtok($head, "\r\n");
            if (str_contains(substr($head, 0, 4096), '%%Creator: Adobe Illustrator') && !str_contains((string) $firstLine, 'EPSF')) {
                return 'ai'; // altes Illustrator-Format (PostScript)
            }

            return 'eps';
        }
        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return 'jpg';
        }
        if (str_starts_with($head, "\x89PNG\r\n\x1A\n")) {
            return 'png';
        }
        if (str_starts_with($head, "II*\x00") || str_starts_with($head, "MM\x00*")) {
            return 'tiff';
        }
        if (str_starts_with($head, '8BPS')) {
            return 'psd';
        }
        if (str_starts_with($head, "PK\x03\x04")) {
            return 'other'; // ZIP, IDML, DOCX …
        }
        if (str_starts_with($head, "\x06\x06\xED\xF5\xD8\x1D\x46\xE5\xBD\x31\xEF\xE7\xFE\x74\xB7\x1D")) {
            return 'other'; // InDesign
        }

        return null;
    }

    private function issue(?string $type, string $head, string $tail): ?string
    {
        switch ($type) {
            case 'pdf':
            case 'ai':
                if (str_contains($head, '%PDF-')) {
                    if (!str_contains($tail, '%%EOF')) {
                        return self::ISSUE_DAMAGED;
                    }
                    // Verschlüsselung steht im Trailer (bzw. im XRef-Stream, oft am Anfang bei linearisierten PDFs)
                    if (preg_match('#/Encrypt\s+\d+\s+\d+\s+R#', $tail . $head) === 1) {
                        return self::ISSUE_ENCRYPTED;
                    }
                }

                return null;
            case 'png':
                return str_contains($tail, 'IEND') ? null : self::ISSUE_DAMAGED;
            case 'jpg':
                return str_contains(substr($tail, -1024), "\xFF\xD9") ? null : self::ISSUE_DAMAGED;
            default:
                return null;
        }
    }
}
