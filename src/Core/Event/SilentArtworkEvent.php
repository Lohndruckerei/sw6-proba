<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event;

use Lohndruckerei\Proba\Core\Event\Flow\AbstractArtworkFlowEvent;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\ShopwareEvent;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Ein Proba-Ereignis ohne Flow-Builder-Schnittstelle (Ordo-Vertrag 1.52, 5.34.14): derselbe Name und dieselben Werte,
 * aber Shopware startet keinen Flow, also auch keine eigene Mail-Regel des Händlers.
 */
class SilentArtworkEvent extends Event implements ShopwareEvent
{
    public function __construct(private readonly AbstractArtworkFlowEvent $inner)
    {
    }

    public function getName(): string
    {
        return $this->inner->getName();
    }

    /**
     * @return array<string, mixed>
     */
    public function getArtwork(): array
    {
        return $this->inner->getArtwork();
    }

    /**
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        return $this->inner->getValues();
    }

    public function getContext(): Context
    {
        return $this->inner->getContext();
    }

    public function getOrderId(): string
    {
        return $this->inner->getOrderId();
    }
}
