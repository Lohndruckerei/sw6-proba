<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Artwork;

/**
 * Status der Druckdaten einer Position (KONZEPT 3.3). Schlüssel werden nie umbenannt.
 */
final class ArtworkStatus
{
    /** noch keine Daten, Lieferweg „später“ */
    public const MISSING = 'missing';
    /** Daten kommen auf anderem Weg (WeTransfer, Mail …) */
    public const EXTERNAL_PENDING = 'external_pending';
    /** „Übernahme offener Daten“: Mitarbeiter bearbeitet */
    public const IN_WORK = 'in_work';
    /** Upload da, Prüfung läuft */
    public const CHECKING = 'checking';
    /** Warnung oder nicht prüfbar, liegt im Arbeitsplatz */
    public const MANUAL_REVIEW = 'manual_review';
    /** Fehlermeldung gesendet, neue Daten nötig */
    public const CUSTOMER_ACTION = 'customer_action';
    /** Rückfrage an den Kunden (ohne neue Daten) */
    public const QUESTION = 'question';
    /** Korrekturabzug gesendet */
    public const AWAITING_APPROVAL = 'awaiting_approval';
    /** druckfertig freigegeben */
    public const APPROVED = 'approved';
    /** an Produktion (Opus) bzw. Lieferant übergeben */
    public const RELEASED = 'released';
    /** Datentausch während der Produktion angefragt */
    public const EXCHANGE_REQUESTED = 'exchange_requested';

    /** Position storniert (Bestellung oder Position in Shopware/Ordo storniert, Testtag B19): Akte geschlossen, nur noch im Archiv */
    public const CANCELLED = 'cancelled';

    public const ALL = [
        self::MISSING, self::EXTERNAL_PENDING, self::IN_WORK, self::CHECKING, self::MANUAL_REVIEW,
        self::CUSTOMER_ACTION, self::QUESTION, self::AWAITING_APPROVAL, self::APPROVED, self::RELEASED,
        self::EXCHANGE_REQUESTED, self::CANCELLED,
    ];

    /** Neue Daten nimmt der Shop nur noch als Anfrage an (KONZEPT 3.4). */
    public const LOCKED = [self::RELEASED, self::EXCHANGE_REQUESTED];

    private function __construct()
    {
    }
}
