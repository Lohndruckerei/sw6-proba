<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Acknowledgement;

/**
 * Wo der Kunde einen Hinweis bestätigt hat (KONZEPT S9).
 */
final class AcknowledgementSource
{
    public const SHOP = 'shop';
    public const LINK = 'link';
    public const PORTAL = 'portal';

    public const ALL = [self::SHOP, self::LINK, self::PORTAL];

    private function __construct()
    {
    }
}
