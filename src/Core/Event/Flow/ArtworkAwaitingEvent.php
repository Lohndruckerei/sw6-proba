<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Druckdaten fehlen nach der Bestellung (Lieferweg „später“ oder „anderer Weg“). Ordo setzt die Position auf „Warten auf Druckdaten“ (KONZEPT 3.9).
 */
class ArtworkAwaitingEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.awaiting';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
