<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Move;

/**
 * Wer ein Proba-Ereignis ausgelöst hat (Ordo-Vertrag 1.52, 5.34.4/5.34.10, ohne Datenbank). Ordo liest `actor.type`;
 * automatische Einträge (`system`) zählen nie als „begonnen“.
 */
final class CustomerActionRules
{
    /** Ordo-Ereignis: Kunde hat selbst gehandelt, das Einfrieren endet */
    public const EVENT = 'proba.artwork.customer_acted';

    /** Rückfrage, Datenanforderung und neue Freigabe-Aufforderung: der Kunde muss etwas tun (addCustomerEvents) */
    public const CUSTOMER_EVENTS = [
        'proba.artwork.question', 'proba.artwork.rejected', 'proba.artwork.approval_requested', self::EVENT,
    ];

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $artwork Werte des Ereignisses
     *
     * @return 'user'|'customer'|'system'
     */
    public static function actorType(array $artwork, ?string $adminUserId, bool $fromShop): string
    {
        if (($artwork['automatic'] ?? false) === true) {
            return 'system';
        }
        if (($artwork['source'] ?? null) === 'customer') {
            return 'customer';
        }
        if ($adminUserId !== null) {
            return 'user';
        }

        return $fromShop ? 'customer' : 'system';
    }

    /**
     * Hat der Kunde mit diesem Ereignis selbst gehandelt (Freigabe, Ablehnung, neuer Upload, Datentausch)?
     *
     * @param array<string, mixed> $artwork
     */
    public static function isCustomerAction(string $event, array $artwork, string $actorType): bool
    {
        return match ($event) {
            'proba.artwork.approval_declined' => true,
            'proba.artwork.approved', 'proba.artwork.received', 'proba.artwork.exchange_requested' => $actorType === 'customer',
            default => false,
        };
    }
}
