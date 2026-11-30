<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Command;

use Lohndruckerei\Proba\Service\Preflight\DeepCheckService;
use Lohndruckerei\Proba\Service\Preflight\ToolLocator;
use Shopware\Core\Framework\Context;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Tiefenprüfung von Hand: Werkzeuge anzeigen (`--tools`), eine Version sofort prüfen (`<fileId>`, auch ersetzte mit
 * `--force`) oder alle eingeplanten sofort abarbeiten (`--pending`, z. B. wenn die Warteschlange nicht läuft).
 */
#[AsCommand(name: 'proba:deep-check', description: 'Tiefenprüfung der Druckdaten: Werkzeuge anzeigen oder Versionen sofort prüfen')]
class DeepCheckCommand extends Command
{
    public function __construct(
        private readonly DeepCheckService $deepCheck,
        private readonly ToolLocator $tools,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('fileId', InputArgument::OPTIONAL, 'ID der Version (ld_proba_artwork_file)')
            ->addOption('tools', null, InputOption::VALUE_NONE, 'Gefundene Werkzeuge (Ghostscript, qpdf, pdfcpu) anzeigen')
            ->addOption('pending', null, InputOption::VALUE_NONE, 'Alle eingeplanten Prüfungen sofort ausführen')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Auch eine ersetzte Version prüfen')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Prüfbericht als JSON ausgeben');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $context = Context::createCLIContext();
        if ($input->getOption('tools')) {
            $status = $this->tools->status();
            if ($input->getOption('json')) {
                $output->writeln((string) json_encode($status, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES));

                return self::SUCCESS;
            }
            foreach ($status as $tool => $row) {
                $output->writeln(\sprintf('%-7s %s', $tool, $row['available'] ? ($row['version'] ?? '?') . '  ' . ($row['path'] ?? '') : 'fehlt'));
            }

            return self::SUCCESS;
        }

        $ids = [];
        $fileId = $input->getArgument('fileId');
        if (\is_string($fileId) && $fileId !== '') {
            $ids[] = strtolower($fileId);
        } elseif ($input->getOption('pending')) {
            $ids = $this->deepCheck->queuedFileIds($context);
        } else {
            $output->writeln('<error>Bitte eine Version angeben oder --tools bzw. --pending verwenden.</error>');

            return self::INVALID;
        }

        $reports = [];
        foreach ($ids as $id) {
            $report = $this->deepCheck->run($id, $context, (bool) $input->getOption('force'));
            $reports[$id] = $report;
            if (!$input->getOption('json')) {
                $output->writeln(\sprintf('%s  %s  %s', $id, $report['status'], $report['summary'] ?? ($report['reason'] ?? $report['error'] ?? '')));
                foreach ($report['results'] ?? [] as $result) {
                    $output->writeln(\sprintf('    %-18s %-12s %s', $result['key'], $result['status'], $result['message'] ?? ''));
                }
            }
        }
        if ($input->getOption('json')) {
            $output->writeln((string) json_encode(\count($reports) === 1 && \is_string($fileId) ? reset($reports) : $reports, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));
        } elseif ($ids === []) {
            $output->writeln('Keine eingeplanten Prüfungen.');
        }

        return self::SUCCESS;
    }
}
