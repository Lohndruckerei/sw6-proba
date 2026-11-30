<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\ArtworkFile;

/**
 * Status einer Version. Nur CURRENT lässt sich prüfen, freigeben oder übergeben (KONZEPT 3.3).
 */
final class ArtworkFileStatus
{
    public const CURRENT = 'current';
    public const SUPERSEDED = 'superseded';
    public const REJECTED = 'rejected';

    /** angefragter Datentausch nach der Übergabe (uebergabe.md 5.1); wird bei Annahme current, bei Ablehnung rejected */
    public const REQUESTED = 'requested';
    public const ALL = [self::CURRENT, self::SUPERSEDED, self::REJECTED, self::REQUESTED];

    private function __construct()
    {
    }
}
