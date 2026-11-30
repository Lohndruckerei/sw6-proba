<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Command;

use Lohndruckerei\Proba\Service\Upload\OrphanCleaner;
use Lohndruckerei\Proba\Service\Upload\UploadService;
use Shopware\Core\Framework\Context;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Abgelaufene, nicht bestellte Uploads und Reste gelöschter Bestellungen sofort löschen (sonst täglich über die
 * geplante Aufgabe proba.upload_cleanup).
 */
#[AsCommand(name: 'proba:upload:cleanup', description: 'Abgelaufene, nicht bestellte Druckdaten-Uploads löschen')]
class UploadCleanupCommand extends Command
{
    public function __construct(
        private readonly UploadService $uploads,
        private readonly OrphanCleaner $orphans,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $context = Context::createCLIContext();
        $total = 0;
        do {
            $deleted = $this->uploads->deleteExpired($context);
            $total += $deleted;
        } while ($deleted > 0);
        $output->writeln(\sprintf('%d abgelaufene Uploads gelöscht.', $total));
        $orphans = $this->orphans->run();
        $output->writeln(\sprintf('Reste gelöschter Bestellungen: %d Uploads, %d Ordner, %d Kundenfreigaben entfernt.', $orphans['uploads'], $orphans['artworkDirs'], $orphans['acknowledgements']));

        return self::SUCCESS;
    }
}
