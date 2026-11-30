<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Message;

use Lohndruckerei\Proba\Service\Upload\OrphanCleaner;
use Lohndruckerei\Proba\Service\Upload\UploadService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: UploadCleanupTask::class)]
class UploadCleanupTaskHandler extends ScheduledTaskHandler
{
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $exceptionLogger,
        private readonly UploadService $uploads,
        private readonly OrphanCleaner $orphans,
    ) {
        parent::__construct($scheduledTaskRepository, $exceptionLogger);
    }

    public function run(): void
    {
        $context = Context::createCLIContext();
        // in Paketen, damit auch viele abgelaufene Uploads nicht eine Nachricht blockieren
        for ($i = 0; $i < 20 && $this->uploads->deleteExpired($context) > 0; ++$i) {
        }
        // Reste gelöschter Bestellungen (Uploads, Dateien)
        $this->orphans->run();
    }
}
