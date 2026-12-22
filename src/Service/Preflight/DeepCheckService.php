<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkCollection;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileSource;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileStatus;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileCollection;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileEntity;
use Lohndruckerei\Proba\Core\Content\CheckItem\ProbaCheckItemEntity;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Message\DeepCheckMessage;
use Lohndruckerei\Proba\Service\Payment\PaymentHoldRules;
use Lohndruckerei\Proba\Service\LogWriter;
use Lohndruckerei\Proba\Service\QuickCheck\CheckProfileResolver;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Tiefenprüfung einer Version (KONZEPT T1–T5, PRUEFREGELN 3): asynchron über die Message Queue.
 *
 * Wann: Daten-Option „Mit Datencheck“ (jede Version) und „Übernahme offener Daten“ (nur das vom Mitarbeiter
 * erzeugte Druck-PDF, PRUEFREGELN 3). Der Status der Position ändert sich nicht – bei diesen Optionen sichtet
 * ohnehin immer ein Mitarbeiter; die Ergebnisse stehen als Prüfbericht an der Version und in ihrer Checkliste.
 */
class DeepCheckService
{
    public const ACTION = 'file.deep_check';

    /**
     * @param EntityRepository<ProbaArtworkCollection>     $artworkRepository
     * @param EntityRepository<ProbaArtworkFileCollection> $artworkFileRepository
     */
    public function __construct(
        private readonly EntityRepository $artworkRepository,
        private readonly EntityRepository $artworkFileRepository,
        private readonly EntityRepository $checkItemRepository,
        private readonly FilesystemOperator $privateFilesystem,
        private readonly PreflightEngineInterface $engine,
        private readonly CheckProfileResolver $profiles,
        private readonly LogWriter $log,
        private readonly MessageBusInterface $bus,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Alle aktuellen Versionen der Position einplanen (nach dem Bestellabschluss). Darf nie werfen.
     *
     * @return list<string> eingeplante Versionen
     */
    public function scheduleArtwork(string $artworkId, Context $context): array
    {
        try {
            $artwork = $this->loadArtwork($artworkId, $context);
            if ($artwork === null) {
                return [];
            }
            $scheduled = [];
            foreach ($artwork->getFiles() ?? [] as $file) {
                if ($file->getStatus() === ArtworkFileStatus::CURRENT && $this->schedule($artwork, $file, $context)) {
                    $scheduled[] = $file->getId();
                }
            }

            return $scheduled;
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Tiefenprüfung nicht eingeplant', ['artworkId' => $artworkId, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Eine neue Version einplanen (Link, Mitarbeiter-Upload). Darf nie werfen.
     */
    public function scheduleFile(string $fileId, Context $context): bool
    {
        try {
            $file = $this->loadFile($fileId, $context);
            $artwork = $file?->getArtwork();

            return $file !== null && $artwork !== null && $this->schedule($artwork, $file, $context);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Tiefenprüfung nicht eingeplant', ['fileId' => $fileId, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Läuft die Tiefenprüfung für diese Version? (Daten-Option und Herkunft, unabhängig vom Dateityp)
     */
    public static function applies(?string $checkOption, string $source): bool
    {
        return $checkOption === CheckOption::CHECK
            || ($checkOption === CheckOption::TAKEOVER && $source === ArtworkFileSource::STAFF);
    }

    /**
     * Prüfung ausführen (Message-Handler, Befehl). Ergebnis: Prüfbericht als Array.
     *
     * @return array<string, mixed>
     */
    public function run(string $fileId, Context $context, bool $force = false): array
    {
        $file = $this->loadFile($fileId, $context);
        $artwork = $file?->getArtwork();
        if ($file === null || $artwork === null) {
            return ['status' => PreflightReport::SKIPPED, 'reason' => 'not_found'];
        }
        if (!$force && $file->getStatus() !== ArtworkFileStatus::CURRENT) {
            // inzwischen ersetzt: keine Arbeit an veralteten Daten (W5)
            $report = ['status' => PreflightReport::SKIPPED, 'reason' => 'superseded', 'engine' => $this->engine->name()];
            $this->saveReport($file, $report, $context);

            return $report;
        }
        if (!$force && PaymentHoldRules::active($artwork->getPaymentHold())) {
            // vor dem Anhalten eingeplant (payment_withdrawn): nicht prüfen, Stand zurücksetzen; nach der Klärung neu
            $this->artworkFileRepository->update([['id' => $file->getId(), 'report' => null]], $context);

            return ['status' => PreflightReport::SKIPPED, 'reason' => 'payment_hold'];
        }
        if (!$this->engine->supports((string) $file->getType())) {
            $report = ['status' => PreflightReport::SKIPPED, 'reason' => 'type', 'type' => $file->getType(), 'engine' => $this->engine->name()];
            $this->saveReport($file, $report, $context);

            return $report;
        }

        $local = null;
        try {
            $local = $this->localCopy((string) $file->getStoragePath());
            $profile = $this->profiles->resolve($artwork->getTarget(), $context);
            $report = $this->engine->check(new PreflightRequest(
                path: $local,
                type: (string) $file->getType(),
                checkOption: $artwork->getCheckOption(),
                profile: $profile,
                analysis: $file->getAnalysis(),
                cutContourColor: $artwork->getCutContourColor(),
            ))->toArray();
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Tiefenprüfung fehlgeschlagen', ['fileId' => $fileId, 'error' => $e->getMessage()]);
            $report = (new PreflightReport(engine: $this->engine->name(), status: PreflightReport::FAILED, error: mb_substr($e->getMessage(), 0, 500)))->toArray();
        } finally {
            if ($local !== null && is_file($local)) {
                @unlink($local);
            }
        }

        $this->saveReport($file, $report, $context);
        $merge = ['create' => [], 'update' => [], 'kept' => []];
        if ($report['status'] === PreflightReport::DONE) {
            $merge = $this->applyCheckItems($file, $report['results'] ?? [], $context);
        }
        $this->log->write($context, [
            'artworkId' => $artwork->getId(),
            'artworkFileId' => $file->getId(),
            'action' => self::ACTION,
            'newValue' => array_filter([
                'status' => $report['status'],
                'summary' => $report['summary'] ?? null,
                'engine' => $report['engine'] ?? null,
                'versionNumber' => $file->getVersionNumber(),
                'added' => \count($merge['create']),
                'updated' => \count($merge['update']),
                'kept' => $merge['kept'] === [] ? null : $merge['kept'],
            ], static fn ($v): bool => $v !== null),
            'reason' => $report['status'] === PreflightReport::FAILED ? 'Tiefenprüfung fehlgeschlagen: ' . ($report['error'] ?? '') : 'Tiefenprüfung',
            'actorType' => LogActor::SYSTEM,
        ]);

        return $report;
    }

    private function schedule(ProbaArtworkEntity $artwork, ProbaArtworkFileEntity $file, Context $context): bool
    {
        // Zahlungstor (Q51): solange die Bestellung auf die Zahlung wartet, keine Tiefenprüfung; sie wird bei
        // ordo.order.payment_cleared für die vorhandenen Dateien nachgeholt (PaymentHoldService)
        if (!self::applies($artwork->getCheckOption(), $file->getSource()) || PaymentHoldRules::active($artwork->getPaymentHold())) {
            return false;
        }
        $this->saveReport($file, [
            'status' => PreflightReport::QUEUED,
            'engine' => $this->engine->name(),
            'queuedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
        ], $context);
        $this->bus->dispatch(new DeepCheckMessage($file->getId()));

        return true;
    }

    /**
     * @param array<string, mixed> $report
     */
    private function saveReport(ProbaArtworkFileEntity $file, array $report, Context $context): void
    {
        // Admin-API 0.13: Prüfung dieser Version abgeschlossen (erste fertige Tiefenprüfung)
        $this->artworkFileRepository->update([['id' => $file->getId(), 'report' => $report]
            + ($file->getCheckedAt() === null ? ['checkedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM)] : [])], $context);
    }

    /**
     * @param list<array<string, mixed>> $results
     *
     * @return array{create: list<array<string, mixed>>, update: list<array<string, mixed>>, kept: list<string>}
     */
    private function applyCheckItems(ProbaArtworkFileEntity $file, array $results, Context $context): array
    {
        $existing = [];
        foreach ($file->getCheckItems() ?? [] as $item) {
            /** @var ProbaCheckItemEntity $item */
            $existing[] = [
                'id' => $item->getId(), 'ruleKey' => $item->getRuleKey(), 'manual' => $item->getManual(),
                'doneByUserId' => $item->getDoneByUserId(), 'position' => $item->getPosition(),
            ];
        }
        $acknowledged = [];
        foreach ($file->getAcknowledgements() ?? [] as $ack) {
            $acknowledged[] = $ack->getRuleKey();
        }
        $merge = CheckItemMerger::merge($existing, $results, $acknowledged);
        $create = array_map(static fn (array $row): array => $row + ['artworkFileId' => $file->getId()], $merge['create']);
        if ($create !== []) {
            $this->checkItemRepository->create($create, $context);
        }
        if ($merge['update'] !== []) {
            $this->checkItemRepository->update($merge['update'], $context);
        }

        return $merge;
    }

    /**
     * Datei aus dem privaten Dateisystem in eine lokale Temp-Datei (die Werkzeuge brauchen einen Pfad).
     */
    private function localCopy(string $storagePath): string
    {
        if ($storagePath === '' || !$this->privateFilesystem->fileExists($storagePath)) {
            throw new \RuntimeException('Datei der Version fehlt: ' . $storagePath);
        }
        $local = tempnam(sys_get_temp_dir(), 'ld-proba-deep-');
        if ($local === false) {
            throw new \RuntimeException('Keine Temp-Datei');
        }
        $in = $this->privateFilesystem->readStream($storagePath);
        $out = fopen($local, 'wb');
        if ($out === false) {
            throw new \RuntimeException('Temp-Datei nicht beschreibbar');
        }
        stream_copy_to_stream($in, $out);
        fclose($out);
        if (\is_resource($in)) {
            fclose($in);
        }

        return $local;
    }

    private function loadArtwork(string $artworkId, Context $context): ?ProbaArtworkEntity
    {
        $criteria = (new Criteria([$artworkId]))->addAssociation('files');

        return $this->artworkRepository->search($criteria, $context)->getEntities()->first();
    }

    private function loadFile(string $fileId, Context $context): ?ProbaArtworkFileEntity
    {
        $criteria = (new Criteria([$fileId]))->addAssociation('artwork')->addAssociation('checkItems')->addAssociation('acknowledgements');

        return $this->artworkFileRepository->search($criteria, $context)->getEntities()->first();
    }

    /**
     * Versionen, deren Prüfung noch aussteht (für den Befehl `proba:deep-check --pending`).
     *
     * @return list<string>
     */
    public function queuedFileIds(Context $context, int $limit = 100): array
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('status', ArtworkFileStatus::CURRENT))
            ->addFilter(new EqualsFilter('report.status', PreflightReport::QUEUED))
            ->setLimit($limit);

        return array_values(array_map('strval', $this->artworkFileRepository->searchIds($criteria, $context)->getIds()));
    }
}
