<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Druckdaten sind druckfertig freigegeben (Status approved). artwork.automatic = true bei automatischer Freigabe
 * („Kein Datencheck“, Format und Beschnitt in Ordnung, K3); die Übergabe an Produktion bzw. Lieferant folgt per Klick.
 */
class ArtworkApprovedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.approved';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
