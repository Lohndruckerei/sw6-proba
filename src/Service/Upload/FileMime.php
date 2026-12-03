<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Upload;

/**
 * MIME-Typ einer Datei aus der am Inhalt erkannten Dateiart (FileTypeDetector, KONZEPT Q42).
 *
 * Die erkannte Art geht vor der Angabe des Browsers (die ist ungeprüft und fehlt oft); nur bei unbekannter Art
 * ('other', z. B. IDML) zählt die Angabe des Browsers, sonst `application/octet-stream`.
 * `ai` gilt als PDF, weil Illustrator-Dateien heute PDF-kompatibel gespeichert werden.
 */
final class FileMime
{
    public const FALLBACK = 'application/octet-stream';

    public const BY_TYPE = [
        'pdf' => 'application/pdf',
        'ai' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'tiff' => 'image/tiff',
        'eps' => 'application/postscript',
        'psd' => 'image/vnd.adobe.photoshop',
        'zip' => 'application/zip',
    ];

    public static function resolve(?string $type, ?string $given = null): string
    {
        if ($type !== null && isset(self::BY_TYPE[$type])) {
            return self::BY_TYPE[$type];
        }
        $given = $given !== null ? trim($given) : '';

        return preg_match('~^[a-z0-9][a-z0-9!#$&^_.+-]*/[a-z0-9][a-z0-9!#$&^_.+-]*\z~i', $given) === 1
            ? strtolower($given)
            : self::FALLBACK;
    }
}
