<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Der Status einer Position hat gewechselt (jeder echte Wechsel, auch der erste Status nach dem Anlegen mit
 * previousStatus null). Ausgelöst, nachdem der Wechsel gespeichert ist; zusätzlich zu den fachlichen Ereignissen.
 * Ordo liest daraufhin ArtworkStatusProvider::forLineItem() neu (Freigabe-Tor). Inhalt: StatusChange::values().
 */
class ArtworkStatusChangedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.status_changed';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
