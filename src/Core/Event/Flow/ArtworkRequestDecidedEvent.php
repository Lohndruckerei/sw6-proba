<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Antwort auf eine Anfrage an die Datenprüfung (Ordo-Vertrag 1.22, admin-api.md 5.13.5, `ordo.artwork.request`).
 * `artwork`: id, status, orderId, lineItemId, lineItemLabel, requestId, positionId, decision (accepted|declined), note (bei declined
 * Pflicht), actor {type, userId, name}, eventId, occurredAt. Ordo liest die Werte lose nach dem Namen.
 */
class ArtworkRequestDecidedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.request_decided';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
