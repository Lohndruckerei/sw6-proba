<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Proba\Service\Order\OrderArtworkService;
use Lohndruckerei\Proba\Service\Reorder\CartReuseRules;
use Lohndruckerei\Proba\Service\Reorder\ReorderService;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Nach der Bestellung: Druckdaten je Position in Proba übernehmen (KONZEPT 3.1). Dazu die Druckdaten der früheren Position
 * übernehmen, wenn Mensura `repeatOf.filesReused: true` gesetzt hat (Wiederholauftrag übernimmt alles, F-5): gleiche Regeln
 * wie beim Nachbestellen (`ReorderService`), nur für den eigenen Kunden (Quelle und neue Bestellung, kein Gast).
 */
class OrderPlacedSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly OrderArtworkService $orderArtwork,
        private readonly ReorderService $reorder,
        private readonly Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [CheckoutOrderPlacedEvent::class => 'onOrderPlaced'];
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        $order = $event->getOrder();
        $context = $event->getSalesChannelContext();
        $this->orderArtwork->createForOrder($order, $context);

        // Wiederholauftrag aus dem Konfigurator: nur Mensura-`repeatOf` (das Partnerportal meldet sich selbst, ReorderSubscriber)
        $customerId = $order->getOrderCustomer()?->getCustomerId();
        $candidates = [];
        foreach ($order->getLineItems()?->getElements() ?? [] as $lineItem) {
            $origin = CartReuseRules::originOf($lineItem->getPayload() ?? []);
            if ($origin !== null && $origin['sourceOrderId'] === null && $origin['sourceLineItemId'] !== $lineItem->getId()) {
                $candidates[$lineItem->getId()] = $origin['sourceLineItemId'];
            }
        }
        if ($candidates === [] || $customerId === null) {
            return;
        }
        $mapping = $this->ownSources($candidates, $customerId);
        if ($mapping !== []) {
            $this->reorder->reuse($mapping, ['eventId' => null, 'actor' => $customerId, 'occurredAt' => null], $context->getContext());
        }
    }

    /**
     * Nur Quellpositionen, die demselben Kunden gehören (Gäste und fremde Positionen fallen weg).
     *
     * @param array<string, string> $candidates neue → alte Bestellposition (hex)
     *
     * @return array<string, string>
     */
    private function ownSources(array $candidates, string $customerId): array
    {
        $rows = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(li.`id`)) FROM `order_line_item` li
               JOIN `order_customer` oc ON oc.`order_id` = li.`order_id` AND oc.`order_version_id` = li.`order_version_id`
              WHERE li.`id` IN (:ids) AND oc.`customer_id` = :customer',
            ['ids' => array_map(static fn (string $id): string => (string) hex2bin($id), array_values($candidates)), 'customer' => hex2bin($customerId)],
            ['ids' => ArrayParameterType::BINARY]
        );

        return array_filter($candidates, static fn (string $old): bool => \in_array($old, array_map('strval', $rows), true));
    }
}
