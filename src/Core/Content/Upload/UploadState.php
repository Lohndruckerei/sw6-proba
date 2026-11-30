<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Upload;

/**
 * Stand eines Uploads (Vertrag upload.schema.json, Feld state).
 */
final class UploadState
{
    /** angemeldet, Teilstücke kommen */
    public const UPLOADING = 'uploading';
    /** zusammengesetzt, Schnellprüfung läuft */
    public const CHECKING = 'checking';
    /** Schnellprüfung fertig */
    public const CHECKED = 'checked';
    /** unlesbar oder abgebrochen */
    public const FAILED = 'failed';

    public const ALL = [self::UPLOADING, self::CHECKING, self::CHECKED, self::FAILED];

    private function __construct()
    {
    }
}
