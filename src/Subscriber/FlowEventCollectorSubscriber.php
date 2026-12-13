<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovalDeclinedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovalExpiredEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovalRemindedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovalRemindersExhaustedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovalRequestedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkAwaitingEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkExchangeDecidedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkExchangeRequestedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkHandoverDownloadedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkHandoverFailedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkHandoverSentEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkQuestionEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkReleasedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkReceivedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkRejectedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkRemindedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkRemindersExhaustedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkRequestDecidedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkReusedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkStatusChangedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkSupersededEvent;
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
        ArtworkRejectedEvent::class,
        ArtworkQuestionEvent::class,
        ArtworkSupersededEvent::class,
        ArtworkApprovedEvent::class,
        ArtworkRemindedEvent::class,
        ArtworkRemindersExhaustedEvent::class,
        ArtworkStatusChangedEvent::class,
        ArtworkApprovalRequestedEvent::class,
        ArtworkApprovalDeclinedEvent::class,
        ArtworkReleasedEvent::class,
        ArtworkHandoverSentEvent::class,
        ArtworkHandoverFailedEvent::class,
        ArtworkHandoverDownloadedEvent::class,
        ArtworkApprovalRemindedEvent::class,
        ArtworkApprovalRemindersExhaustedEvent::class,
        ArtworkApprovalExpiredEvent::class,
        ArtworkExchangeRequestedEvent::class,
        ArtworkExchangeDecidedEvent::class,
        ArtworkReusedEvent::class,
        ArtworkRequestDecidedEvent::class,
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
