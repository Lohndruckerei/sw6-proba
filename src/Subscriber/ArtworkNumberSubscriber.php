<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Core\Event\Flow\AbstractArtworkFlowEvent;
use Lohndruckerei\Proba\Service\Naming\ArtworkNaming;
use Lohndruckerei\Proba\Service\Naming\BaseNumberService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Nummernschema in allen Ereignissen `proba.artwork.*` (Übergabe 1.8 Abschnitt 7, Store-API 0.9 (2)): Vor allen anderen
 * Zuhörern und vor dem Flow Builder kommt `artwork.baseNumber` dazu; trägt das Ereignis eine Version (`versionNumber`),
 * auch `internalName`, `kind` (null), `version` und `part` (null). Was der Dienst schon gesetzt hat, bleibt. Wirft nie.
 */
class ArtworkNumberSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly BaseNumberService $numbers)
    {
    }

    public static function getSubscribedEvents(): array
    {
        $events = [];
        foreach (FlowEventCollectorSubscriber::EVENTS as $class) {
            $events[$class::EVENT_NAME] = ['onArtworkEvent', 100000];
        }

        return $events;
    }

    public function onArtworkEvent(object $event): void
    {
        if (!$event instanceof AbstractArtworkFlowEvent) {
            return;
        }
        try {
            $artwork = $event->getArtwork();
            $base = $artwork['baseNumber'] ?? null;
            if (!\is_string($base) || $base === '') {
                $id = $artwork['id'] ?? ($artwork['artworkId'] ?? null);
                $base = \is_string($id) ? ($this->numbers->forArtworkIds([$id])[strtolower($id)] ?? null) : null;
            }
            $event->addArtworkValues(ArtworkNaming::eventValues($artwork, $base));
        } catch (\Throwable) {
            // Ereignis geht ohne Nummer weiter
        }
    }
}
