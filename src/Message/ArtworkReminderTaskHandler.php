<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Message;

use Lohndruckerei\Proba\Service\Workflow\ApprovalReminderService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkReminderService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: ArtworkReminderTask::class)]
class ArtworkReminderTaskHandler extends ScheduledTaskHandler
{
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $exceptionLogger,
        private readonly ArtworkReminderService $reminders,
        private readonly ?ApprovalReminderService $approvalReminders = null,
    ) {
        parent::__construct($scheduledTaskRepository, $exceptionLogger);
    }

    public function run(): void
    {
        $this->reminders->run(Context::createCLIContext());
        // offene Druckfreigaben (Q24): Erinnerung und Meldung „Link abgelaufen“
        $this->approvalReminders?->run(Context::createCLIContext());
    }
}
