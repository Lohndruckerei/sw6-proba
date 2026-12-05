<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Service\Payment\PaymentHoldRules;
use Lohndruckerei\Proba\Service\Payment\PaymentHoldService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Zahlungstor (KONZEPT Q51, Admin-API 0.12, Ordo E30): Proba hört lose auf die Namen `ordo.order.payment_cleared` und
 * `ordo.order.payment_withdrawn` (ohne Ordo-Klassen) und liest `getValues()['payment']`. Fehler halten Ordo nie auf.
 */
class PaymentHoldSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly PaymentHoldService $service,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PaymentHoldRules::EVENT_CLEARED => 'onCleared',
            PaymentHoldRules::EVENT_WITHDRAWN => 'onWithdrawn',
        ];
    }

    public function onCleared(object $event): void
    {
        $this->handle($event, PaymentHoldRules::EVENT_CLEARED);
    }

    public function onWithdrawn(object $event): void
    {
        $this->handle($event, PaymentHoldRules::EVENT_WITHDRAWN);
    }

    private function handle(object $event, string $name): void
    {
        try {
            if (!method_exists($event, 'getValues') || !method_exists($event, 'getContext')) {
                return;
            }
            $values = $event->getValues();
            $context = $event->getContext();
            $payment = \is_array($values['payment'] ?? null) ? $values['payment'] : (\is_array($values) ? $values : []);
            $parsed = PaymentHoldRules::parse($payment, $name);
            if ($parsed === null || !$context instanceof Context) {
                return;
            }
            $this->service->handle($parsed, $context);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Zahlungsereignis aus Ordo nicht auswertbar', ['event' => $name, 'exception' => $e->getMessage()]);
        }
    }
}
