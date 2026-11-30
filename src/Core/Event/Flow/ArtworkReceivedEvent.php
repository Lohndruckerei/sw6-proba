<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Druckdaten sind eingegangen (Upload, Link, Portal oder vom Mitarbeiter zugeordnet). Ab receivedAt wird der Liefertermin neu berechnet (KONZEPT 3.9).
 */
class ArtworkReceivedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.received';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
