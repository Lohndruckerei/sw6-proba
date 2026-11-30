<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

/**
 * Inhalt des Ereignisses `proba.artwork.status_changed` (Wunsch Ordo, Freigabe-Tor 6a): `artwork` mit id, lineItemId,
 * orderId, status, previousStatus (null beim ersten Status nach dem Anlegen), reason, actor (Benutzer-ID oder
 * `system`) und actorType (`user`, `customer`, `system`).
 *
 * Reines PHP, damit die Regeln ohne Shopware testbar sind.
 */
final class StatusChange
{
    public const SYSTEM = 'system';

    private function __construct()
    {
    }

    /**
     * Ein echter Wechsel? (gleicher Status → kein Ereignis; erster Status nach dem Anlegen zählt immer)
     */
    public static function isChange(?string $previousStatus, string $status): bool
    {
        return $previousStatus !== $status;
    }

    /**
     * @return array<string, mixed>
     */
    public static function values(
        string $artworkId,
        string $lineItemId,
        string $orderId,
        string $status,
        ?string $previousStatus,
        ?string $reason,
        ?string $userId,
        ?string $customerId = null,
        ?string $lineItemLabel = null,
    ): array {
        return [
            'id' => $artworkId,
            'lineItemId' => $lineItemId,
            'lineItemLabel' => $lineItemLabel,
            'orderId' => $orderId,
            'status' => $status,
            'previousStatus' => $previousStatus,
            'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : null,
            'actor' => $userId ?? self::SYSTEM,
            'actorType' => $userId !== null ? 'user' : ($customerId !== null ? 'customer' : self::SYSTEM),
        ];
    }
}
