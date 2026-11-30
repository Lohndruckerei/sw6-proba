<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Core\Event\Flow\ArtworkAwaitingEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkReceivedEvent;
use Shopware\Core\Framework\Event\BusinessEventCollector;
use Shopware\Core\Framework\Event\BusinessEventCollectorEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Macht die Proba-Ereignisse im Flow Builder auswählbar (Mails, Tags, Status ohne Code, KONZEPT K4).
 */
class FlowEventCollectorSubscriber implements EventSubscriberInterface
{
    public const EVENTS = [
        ArtworkAwaitingEvent::class,
        ArtworkReceivedEvent::class,
    ];

    public function __construct(private readonly BusinessEventCollector $collector)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [BusinessEventCollectorEvent::NAME => 'onCollect'];
    }

    public function onCollect(BusinessEventCollectorEvent $event): void
    {
        $collection = $event->getCollection();
        foreach (self::EVENTS as $class) {
            $definition = $this->collector->define($class);
            if ($definition !== null) {
                $collection->set($definition->getName(), $definition);
            }
        }
    }
}
