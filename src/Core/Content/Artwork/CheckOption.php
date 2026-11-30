<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Artwork;

/**
 * Mensura-Option „Daten“ (KONZEPT 3.8).
 */
final class CheckOption
{
    /** Kein Datencheck: Schnellprüfung, Freigabe automatisch bei ok */
    public const NONE = 'none';
    /** Mit Datencheck: Tiefenprüfung, Mitarbeiter sichtet immer */
    public const CHECK = 'check';
    /** Übernahme offener Daten: keine Vorprüfung, Mitarbeiter bearbeitet */
    public const TAKEOVER = 'takeover';

    public const ALL = [self::NONE, self::CHECK, self::TAKEOVER];

    private function __construct()
    {
    }
}
