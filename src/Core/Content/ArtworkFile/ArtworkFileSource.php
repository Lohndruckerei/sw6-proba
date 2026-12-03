<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\ArtworkFile;

/**
 * Herkunft einer Version.
 */
final class ArtworkFileSource
{
    /** Kunde im Shop (Konfigurator, Warenkorb, Kundenkonto) */
    public const CUSTOMER = 'customer';
    /** Kunde über den signierten Link aus einer Proba-Mail */
    public const LINK = 'link';
    /** Kunde im Partnerportal */
    public const PORTAL = 'portal';
    /** Mitarbeiter (Eingang zugeordnet oder Korrektur, z. B. in PitStop) */
    public const STAFF = 'staff';
    /** bei einer Nachbestellung aus der Quellbestellung übernommen (Q49) */
    public const REORDER = 'reorder';

    public const ALL = [self::CUSTOMER, self::LINK, self::PORTAL, self::STAFF, self::REORDER];

    private function __construct()
    {
    }
}
