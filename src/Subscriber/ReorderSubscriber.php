<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Service\Reorder\ReorderService;
use Lohndruckerei\Proba\Service\Reorder\ReuseRules;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Nachbestellung aus dem Partnerportal (KONZEPT Q49): Proba hört lose auf den Namen `ld_partnerportal.reorder.placed`
 * (ohne Partnerportal-Klassen) und übernimmt bei Wahl `reuse` die freigegebenen Druckdaten der Quellposition.
 * `getPayload()`: eventId, orderId, actor (customerId), data {sourceOrderId, mapping {neu: alt}, artwork {neu: reuse|new}}.
 */
class ReorderSubscriber implements EventSubscriberInterface
{
    public const EVENT_NAME = 'ld_partnerportal.reorder.placed';

    public function __construct(private readonly ReorderService $reorder)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT_NAME => 'onReorderPlaced'];
    }

    public function onReorderPlaced(object $event): void
    {
        if (!method_exists($event, 'getPayload') || !method_exists($event, 'getContext')) {
            return;
        }
        $payload = $event->getPayload();
        $context = $event->getContext();
        if (!\is_array($payload) || !$context instanceof Context) {
            return;
        }
        $data = \is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $mapping = ReuseRules::reuseMapping($data['mapping'] ?? null, $data['artwork'] ?? null);
        if ($mapping === []) {
            return;
        }
        $this->reorder->reuse($mapping, [
            'eventId' => $payload['eventId'] ?? null,
            'actor' => $payload['actor'] ?? null,
            'occurredAt' => $payload['occurredAt'] ?? null,
        ], $context);
    }
}
