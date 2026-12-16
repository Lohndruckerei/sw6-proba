<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Service\Cancel\ArtworkCancelService;
use Lohndruckerei\Proba\Service\Cancel\CancelRules;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Storno (Testtag B19): Proba hört lose auf `ordo.position.state_changed` (nur `to: cancelled`, ohne Ordo-Klassen) und auf den
 * Shopware-Bestellstatus „storniert“ (`state_enter.order.state.cancelled`, auch ohne Ordo). Fehler halten den Auslöser nie auf.
 */
class CancelSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ArtworkCancelService $service,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CancelRules::EVENT_POSITION => 'onPositionChanged',
            CancelRules::EVENT_ORDER => 'onOrderCancelled',
        ];
    }

    public function onPositionChanged(object $event): void
    {
        try {
            if (!method_exists($event, 'getValues') || !method_exists($event, 'getContext')) {
                return;
            }
            $values = $event->getValues();
            $context = $event->getContext();
            $lineItemId = \is_array($values) ? CancelRules::cancelledLineItem($values) : null;
            if ($lineItemId !== null && $context instanceof Context) {
                $this->service->cancelLineItem($lineItemId, $context);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Storno aus Ordo nicht auswertbar', ['exception' => $e->getMessage()]);
        }
    }

    public function onOrderCancelled(object $event): void
    {
        try {
            if (!method_exists($event, 'getTransition') || !method_exists($event, 'getContext')) {
                return;
            }
            $transition = $event->getTransition();
            $context = $event->getContext();
            if (!\is_object($transition) || !method_exists($transition, 'getEntityName') || !method_exists($transition, 'getEntityId')
                || $transition->getEntityName() !== 'order' || !$context instanceof Context) {
                return;
            }
            $this->service->cancelOrder((string) $transition->getEntityId(), $context);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Bestellstorno nicht ausgewertet', ['exception' => $e->getMessage()]);
        }
    }
}
