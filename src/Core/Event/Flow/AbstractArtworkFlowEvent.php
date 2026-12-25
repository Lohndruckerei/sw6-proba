<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

use Lohndruckerei\Proba\Service\Move\CustomerActionRules;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Api\Context\SalesChannelApiSource;
use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EntityType;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Event\EventData\ObjectType;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\MailAware;
use Shopware\Core\Framework\Event\OrderAware;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Gemeinsame Basis der Proba-Ereignisse `proba.artwork.*` (INTEGRATION.md 1, KONZEPT K4).
 *
 * Im Flow Builder verfügbar: `order` (Bestellung) und `artwork` (Druckdaten der Position: id, status, delivery,
 * lineItemId, lineItemLabel, externalChannel, externalNote, receivedAt). Standard-Empfänger der Aktion
 * „E-Mail versenden“ ist der Kunde der Bestellung.
 *
 * Andere Plugins hören lose auf den Namen (z. B. `proba.artwork.awaiting`) und lesen `getValues()['artwork']`,
 * ohne Proba-Klassen zu brauchen.
 */
abstract class AbstractArtworkFlowEvent extends Event implements FlowEventAware, OrderAware, MailAware, ScalarValuesAware
{
    /**
     * @param array<string, mixed> $artwork
     */
    public function __construct(
        protected readonly OrderEntity $order,
        protected array $artwork,
        protected readonly Context $context,
    ) {
    }

    /**
     * Fehlende Werte ergänzen (z. B. `baseNumber`, Nummernschema ab 0.9, ArtworkNumberSubscriber); vorhandene bleiben.
     *
     * @param array<string, mixed> $values
     */
    public function addArtworkValues(array $values): void
    {
        $this->artwork += $values;
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add('order', new EntityType(OrderDefinition::class))
            ->add('artwork', new ObjectType());
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getOrder(): OrderEntity
    {
        return $this->order;
    }

    public function getOrderId(): string
    {
        return $this->order->getId();
    }

    /**
     * @return array<string, mixed>
     */
    public function getArtwork(): array
    {
        return $this->artwork;
    }

    public function getSalesChannelId(): ?string
    {
        return $this->order->getSalesChannelId();
    }

    public function getMailStruct(): MailRecipientStruct
    {
        $customer = $this->order->getOrderCustomer();
        if ($customer === null || $customer->getEmail() === '') {
            return new MailRecipientStruct([]);
        }

        return new MailRecipientStruct([$customer->getEmail() => trim($customer->getFirstName() . ' ' . $customer->getLastName())]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        // `proba`: Position und Auslöser für Ordo (Vertrag 1.52, 5.34.10)
        return ['artwork' => $this->artwork, 'proba' => ['lineItemId' => $this->artwork['lineItemId'] ?? null, 'actor' => ['type' => $this->actorType()]]];
    }

    /**
     * @return 'user'|'customer'|'system'
     */
    public function actorType(): string
    {
        $source = $this->context->getSource();

        return CustomerActionRules::actorType($this->artwork, $source instanceof AdminApiSource ? $source->getUserId() : null, $source instanceof SalesChannelApiSource);
    }
}
