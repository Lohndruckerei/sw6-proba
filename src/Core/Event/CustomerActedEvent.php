<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event;

use Lohndruckerei\Proba\Service\Move\CustomerActionRules;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\ShopwareEvent;
use Symfony\Contracts\EventDispatcher\Event;

/** `proba.artwork.customer_acted`: nur für Ordo (Einfrieren beenden), nicht im Flow Builder */
class CustomerActedEvent extends Event implements ShopwareEvent
{
    public function __construct(private readonly string $lineItemId, private readonly Context $context)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        return ['proba' => ['lineItemId' => $this->lineItemId, 'actor' => ['type' => 'customer']]];
    }

    public function getName(): string
    {
        return CustomerActionRules::EVENT;
    }

    public function getContext(): Context
    {
        return $this->context;
    }
}
