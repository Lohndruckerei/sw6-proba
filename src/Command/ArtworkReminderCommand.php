<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Command;

use Lohndruckerei\Proba\Service\Workflow\ApprovalReminderService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkReminderService;
use Shopware\Core\Framework\Context;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Fällige Erinnerungen sofort senden (sonst stündlich über proba.artwork_reminder). --at für Tests
 * (z. B. „2026-12-01 09:00“, Zeitzone Europe/Berlin).
 */
#[AsCommand(name: 'proba:reminder:run', description: 'Fällige Erinnerungen bei fehlenden Druckdaten senden')]
class ArtworkReminderCommand extends Command
{
    public function __construct(
        private readonly ArtworkReminderService $reminders,
        private readonly ?ApprovalReminderService $approvalReminders = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('at', null, InputOption::VALUE_REQUIRED, 'Zeitpunkt simulieren (Europe/Berlin), z. B. "2026-12-01 09:00"');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $at = $input->getOption('at');
        $now = \is_string($at) ? new \DateTimeImmutable($at, new \DateTimeZone(ArtworkReminderService::TIMEZONE)) : null;
        $result = $this->reminders->run(Context::createCLIContext(), $now);
        $output->writeln($result['skipped'] !== null
            ? 'Keine Erinnerungen: ' . $result['skipped'] . '.'
            : \sprintf('%d Erinnerungen gesendet, %d an den Kundenservice übergeben.', $result['sent'], $result['exhausted']));
        if ($this->approvalReminders !== null) {
            $approval = $this->approvalReminders->run(Context::createCLIContext(), $now);
            $output->writeln(\sprintf('Druckfreigaben: %d abgelaufene gemeldet. ', $approval['expired']) . ($approval['skipped'] !== null
                ? 'Keine Erinnerungen: ' . $approval['skipped'] . '.'
                : \sprintf('%d Erinnerungen gesendet, %d an den Kundenservice übergeben.', $approval['sent'], $approval['exhausted'])));
        }

        return self::SUCCESS;
    }
}
