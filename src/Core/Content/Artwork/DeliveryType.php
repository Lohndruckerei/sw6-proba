<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Artwork;

/**
 * Lieferweg je Position, bewusste Wahl des Kunden (KONZEPT U4). null = noch nicht gewählt.
 */
final class DeliveryType
{
    public const UPLOAD = 'upload';
    public const LATER = 'later';
    public const EXTERNAL = 'external';

    public const ALL = [self::UPLOAD, self::LATER, self::EXTERNAL];

    public const EXTERNAL_CHANNELS = ['wetransfer', 'mail', 'link', 'other'];

    private function __construct()
    {
    }
}
