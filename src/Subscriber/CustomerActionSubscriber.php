<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Core\Event\CustomerActedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\AbstractArtworkFlowEvent;
use Lohndruckerei\Proba\Service\Move\CustomerActionRules;
use Lohndruckerei\Proba\Service\Move\MoveService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Meldet Ordo, dass der Kunde selbst gehandelt hat (Freigabe, Ablehnung, Upload, Datentausch; 5.34.14). Läuft vor der
 * automatischen Übergabe nach Kundenfreigabe, damit diese nicht mehr als eingefroren gilt.
 */
class CustomerActionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly EventDispatcherInterface $dispatcher,
        private readonly MoveService $moves,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return array_fill_keys([
            'proba.artwork.approved', 'proba.artwork.approval_declined', 'proba.artwork.received', 'proba.artwork.exchange_requested',
        ], ['onArtworkEvent', -100]) + array_fill_keys([
            'proba.artwork.released', 'proba.artwork.approval_requested', 'proba.artwork.question', 'proba.artwork.rejected',
        ], ['onClosingEvent', -100]);
    }

    public function onClosingEvent(object $event): void
    {
        if (!$event instanceof AbstractArtworkFlowEvent) {
            return;
        }
        try {
            $id = $event->getArtwork()['id'] ?? null;
            if (\is_string($id)) {
                $this->moves->close($id, $event->getContext());
            }
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Verschiebung nicht abgeschlossen', ['exception' => $e->getMessage()]);
        }
    }

    public function onArtworkEvent(object $event): void
    {
        if (!$event instanceof AbstractArtworkFlowEvent) {
            return;
        }
        try {
            $artwork = $event->getArtwork();
            $lineItemId = $artwork['lineItemId'] ?? null;
            if (\is_string($lineItemId) && CustomerActionRules::isCustomerAction($event->getName(), $artwork, $event->actorType())) {
                $this->dispatcher->dispatch(new CustomerActedEvent($lineItemId, $event->getContext()), CustomerActionRules::EVENT);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Kundenaktion nicht an Ordo gemeldet', ['exception' => $e->getMessage()]);
        }
    }
}
