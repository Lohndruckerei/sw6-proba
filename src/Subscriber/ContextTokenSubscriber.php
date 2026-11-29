<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Event\SalesChannelContextTokenChangeEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Beim Anmelden (und anderen Token-Wechseln) gibt Shopware dem Kontext einen neuen Token. Noch nicht bestellte
 * Uploads ziehen mit, damit der Kunde sie nach dem Login im Warenkorb behält; angemeldet gehören sie dem Kunden.
 */
class ContextTokenSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [SalesChannelContextTokenChangeEvent::class => 'onTokenChange'];
    }

    public function onTokenChange(SalesChannelContextTokenChangeEvent $event): void
    {
        $customerId = $event->getSalesChannelContext()->getCustomer()?->getId();

        $this->connection->executeStatement(
            'UPDATE `ld_proba_upload`
                SET `context_token` = :current,
                    `customer_id` = COALESCE(:customer, `customer_id`),
                    `updated_at` = NOW(3)
              WHERE `context_token` = :previous AND `artwork_file_id` IS NULL',
            [
                'current' => $event->getCurrentToken(),
                'previous' => $event->getPreviousToken(),
                'customer' => $customerId !== null ? Uuid::fromHexToBytes($customerId) : null,
            ]
        );
    }
}
