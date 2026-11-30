<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Service\Order\OrderArtworkService;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Nach der Bestellung: Druckdaten je Position in Proba übernehmen (KONZEPT 3.1).
 */
class OrderPlacedSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly OrderArtworkService $orderArtwork)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [CheckoutOrderPlacedEvent::class => 'onOrderPlaced'];
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        $this->orderArtwork->createForOrder($event->getOrder(), $event->getSalesChannelContext());
    }
}
