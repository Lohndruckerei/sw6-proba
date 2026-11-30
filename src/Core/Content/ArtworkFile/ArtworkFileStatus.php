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

    public const ALL = [self::CURRENT, self::SUPERSEDED, self::REJECTED];

    private function __construct()
    {
    }
}
