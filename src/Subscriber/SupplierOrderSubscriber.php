<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Service\Handover\HandoverService;
use Lohndruckerei\Proba\Service\Handover\OrderAttachmentRules;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Druckdaten an der Lieferantenbestellung des LieferLotse (uebergabe.md 1.7). Lose gekoppelt: Ereignisse über ihren
 * Namen, Zugriff nur über method_exists; ohne LieferLotse kommen die Ereignisse nie.
 * - Bestellung gebildet (auch Vorschau): Links schon übergebener Positionen anhängen, sonst Hinweis „folgen separat“
 * - Bestellung gesendet: an den Übergaben `orderAttachment` vermerken
 * Fehler halten die Bestellung nie auf.
 */
class SupplierOrderSubscriber implements EventSubscriberInterface
{
    public const BUILT_EVENT = 'Lohndruckerei\LieferLotse\Event\SupplierOrderBuiltEvent';
    public const SENT_EVENT = 'lieferlotse.supplier_order.sent';

    public function __construct(
        private readonly HandoverService $handovers,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::BUILT_EVENT => 'onBuilt', self::SENT_EVENT => 'onSent'];
    }

    public function onBuilt(object $event): void
    {
        if (!method_exists($event, 'getSupplierOrder') || !method_exists($event, 'getContext')) {
            return;
        }
        try {
            $supplierOrder = $event->getSupplierOrder();
            $context = $event->getContext();
            $order = $supplierOrder->getOrder();
            if (!$order instanceof OrderEntity || !$context instanceof Context) {
                return;
            }
            $lineItemIds = [];
            foreach ($supplierOrder->getItems() as $item) {
                if (method_exists($item, 'getOrderLineItemId')) {
                    $lineItemIds[] = (string) $item->getOrderLineItemId();
                }
            }
            $plan = $this->handovers->orderArtwork((string) $supplierOrder->getSupplier()->getId(), $order, $lineItemIds, $context);

            $known = [];
            foreach ($supplierOrder->getArtworkFiles() as $file) {
                $known[(string) ($file['url'] ?? '') . '|' . (string) ($file['name'] ?? '')] = true;
            }
            foreach ($plan['files'] as $file) {
                if (!isset($known[$file['url'] . '|' . $file['name']])) {
                    $supplierOrder->addArtworkFile($file['name'], $file['url']);
                }
            }
            if ($plan['pending'] !== []) {
                $supplierOrder->setNotes(OrderAttachmentRules::mergeNotes($supplierOrder->getNotes(), $plan['pending']));
            }
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Druckdaten nicht an die Lieferantenbestellung gehängt', ['error' => $e->getMessage()]);
        }
    }

    public function onSent(object $event): void
    {
        if (!method_exists($event, 'getSupplierOrderData') || !method_exists($event, 'getContext')) {
            return;
        }
        try {
            $data = $event->getSupplierOrderData();
            $tokens = OrderAttachmentRules::tokens($data['artworkFiles'] ?? null);
            if ($tokens !== []) {
                $this->handovers->markOrderAttached($tokens, (string) ($data['number'] ?? ''), $event->getContext());
            }
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Lieferantenbestellung an den Übergaben nicht vermerkt', ['error' => $e->getMessage()]);
        }
    }
}
