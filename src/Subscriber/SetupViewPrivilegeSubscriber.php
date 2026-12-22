<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Proba\Service\Rights\SetupViewPrivileges;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Rolle gespeichert (Administration, Ordo, API): Hat sie `ld_proba.setup_view`, bekommt sie die Leserechte dazu
 * (SetupViewPrivileges). Wirft nie.
 */
class SetupViewPrivilegeSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['acl_role.written' => 'onRoleWritten'];
    }

    public function onRoleWritten(EntityWrittenEvent $event): void
    {
        try {
            SetupViewPrivileges::complete($this->connection, array_values(array_filter($event->getIds(), 'is_string')), $this->logger);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Leserechte zu ld_proba.setup_view konnten nicht ergänzt werden: ' . $e->getMessage());
        }
    }
}
