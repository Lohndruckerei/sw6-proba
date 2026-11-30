<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileSource;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileStatus;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileEntity;
use Lohndruckerei\Proba\Core\Content\CheckItem\ProbaCheckItemEntity;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Core\Content\Upload\ProbaUploadEntity;
use Lohndruckerei\Proba\Core\Content\Upload\UploadState;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkReceivedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkSupersededEvent;
use Lohndruckerei\Proba\Service\Order\OrderArtworkService;
use Lohndruckerei\Proba\Service\Handover\HandoverService;
use Lohndruckerei\Proba\Service\Preflight\DeepCheckService;
use Lohndruckerei\Proba\Service\Upload\UploadException;
use Lohndruckerei\Proba\Service\Upload\UploadService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Neue Version einer Position (U8, Vertrag admin-api „upload/complete“, Store-API „artwork-link/attach“):
 * Die neue Datei wird `current`, die bisherige `superseded`; die neue Checkliste kommt aus der Schnellprüfung,
 * erledigte manuelle Punkte werden auf Wunsch übernommen (PRUEFREGELN 4). Status zurück in die Prüfung.
 * Ereignisse: proba.artwork.superseded (es gab eine Version), proba.artwork.received (Daten fehlten bis jetzt).
 * Läuft im System-Scope (Rechte prüft der Aufrufer), der Benutzer kommt aus der Quelle des Context.
 */
class ArtworkVersionService
{
    private const DIR = 'ld-proba/artwork/';

    /** Status, in denen eine neue Version direkt angenommen wird (danach: Datentausch, Stufe 5) */
    public const ACCEPTS_VERSION = [
        ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING, ArtworkStatus::IN_WORK, ArtworkStatus::CHECKING,
        ArtworkStatus::MANUAL_REVIEW, ArtworkStatus::CUSTOMER_ACTION, ArtworkStatus::QUESTION,
        ArtworkStatus::AWAITING_APPROVAL, ArtworkStatus::APPROVED,
    ];

    /** Grund der Mitarbeiter-Zuordnung (Vertrag admin-action uploadComplete.reason) */
    public const STAFF_REASONS = [
        'external_received' => 'Externer Eingang zugeordnet',
        'staff_correction' => 'Korrektur durch Mitarbeiter',
        'customer_by_mail' => 'Kunde hat per Mail geschickt',
    ];

    public function __construct(
        private readonly ArtworkWorkflowService $workflow,
        private readonly UploadService $uploads,
        private readonly EntityRepository $artworkRepository,
        private readonly EntityRepository $artworkFileRepository,
        private readonly EntityRepository $uploadRepository,
        private readonly EntityRepository $acknowledgementRepository,
        private readonly EntityRepository $logRepository,
        private readonly FilesystemOperator $privateFilesystem,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        private readonly DeepCheckService $deepCheck,
        private readonly HandoverService $handovers,
    ) {
    }

    /**
     * Mitarbeiter-Upload abschließen (Schnellprüfung gegen die Sollwerte der Position) und als neue Version anhängen.
     *
     * @return string ID der neuen Version
     */
    public function completeStaffUpload(string $uploadId, string $artworkId, ?string $versionId, string $reason, ?string $note, bool $keepDoneManualItems, Context $context): string
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $scoped): string => $this->completeStaffUploadScoped($uploadId, $artworkId, $versionId, $reason, $note, $keepDoneManualItems, $scoped));
    }

    private function completeStaffUploadScoped(string $uploadId, string $artworkId, ?string $versionId, string $reason, ?string $note, bool $keepDoneManualItems, Context $context): string
    {
        if (!isset(self::STAFF_REASONS[$reason])) {
            throw new WorkflowException(422, 'PROBA__REASON_INVALID', 'workflow.reason_invalid');
        }
        $artwork = $this->guard($artworkId, $versionId, $context);
        $upload = $this->uploads->completeStaff($uploadId, $artwork->getTarget(), 'de-DE', $context);

        return $this->addVersion($artwork, $upload, ArtworkFileSource::STAFF, self::STAFF_REASONS[$reason] . ($note !== null && trim($note) !== '' ? ': ' . trim($note) : ''), $note, $keepDoneManualItems, null, $context);
    }

    /**
     * Version (W5) und Status prüfen, ob eine neue Version angenommen werden kann.
     */
    public function guard(string $artworkId, ?string $versionId, Context $context): ProbaArtworkEntity
    {
        $artwork = $this->workflow->guard($artworkId, $versionId, 'version', $context);
        if (!\in_array($artwork->getStatus(), self::ACCEPTS_VERSION, true)) {
            throw WorkflowException::statusNotAllowed($artworkId, $artwork->getStatus(), 'version');
        }

        return $artwork;
    }

    /**
     * @return string ID der neuen Version
     */
    /**
     * @param list<array{uploadId: string, page: int, quantity: int}>|null $distribution vom Kunden (Link), sonst aus der Vorversion
     * @param list<array{uploadId: string, key: string, answer: string}>|null $answers Antworten zu den Seiten (Link)
     */
    public function addVersion(ProbaArtworkEntity $artwork, ProbaUploadEntity $upload, string $source, string $reason, ?string $note, bool $keepDoneManualItems, ?string $customerId, Context $context, ?array $distribution = null, ?array $answers = null): string
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $scoped): string => $this->addVersionScoped($artwork, $upload, $source, $reason, $note, $keepDoneManualItems, $customerId, $scoped, $distribution, $answers));
    }

    /**
     * @param list<array{uploadId: string, page: int, quantity: int}>|null $distribution
     * @param list<array{uploadId: string, key: string, answer: string}>|null $answers
     */
    private function addVersionScoped(ProbaArtworkEntity $artwork, ProbaUploadEntity $upload, string $source, string $reason, ?string $note, bool $keepDoneManualItems, ?string $customerId, Context $context, ?array $distribution = null, ?array $answers = null): string
    {
        if ($upload->getState() !== UploadState::CHECKED || $upload->getStoragePath() === null) {
            throw new UploadException(422, 'PROBA__UPLOAD_STATE', 'error.upload_state', ['state' => $upload->getState()]);
        }
        if ($upload->getArtworkFileId() !== null) {
            throw new UploadException(409, 'PROBA__UPLOAD_LOCKED', 'error.upload_locked');
        }

        $previous = $artwork->getCurrentFileId() !== null
            ? $this->artworkFileRepository->search((new Criteria([$artwork->getCurrentFileId()]))->addAssociation('checkItems'), $context)->getEntities()->first()
            : null;
        $versionNumber = $this->nextVersionNumber($artwork->getId(), $context);
        $fileId = Uuid::randomHex();
        $path = self::DIR . $artwork->getId() . '/' . $fileId;
        $quickCheck = $upload->getQuickCheck() ?? [];
        $userId = self::userId($context);

        $checkItems = OrderArtworkService::checkItems($quickCheck);
        if ($keepDoneManualItems && $previous instanceof ProbaArtworkFileEntity) {
            foreach ($previous->getCheckItems() ?? [] as $item) {
                /** @var ProbaCheckItemEntity $item */
                if ($item->getManual() && $item->getDone()) {
                    $checkItems[] = [
                        'ruleKey' => $item->getRuleKey(), 'result' => $item->getResult(), 'origin' => $item->getOrigin(), 'manual' => true,
                        'message' => $item->getMessage(), 'done' => true, 'doneByUserId' => $item->getDoneByUserId(),
                        'doneAt' => $item->getDoneAt()?->format(\DATE_ATOM), 'note' => trim(($item->getNote() ?? '') . ' (aus Version ' . $previous->getVersionNumber() . ' übernommen)'),
                        'position' => 1000 + $item->getPosition(),
                    ];
                }
            }
        }

        $file = [
            'id' => $fileId,
            'artworkId' => $artwork->getId(),
            'versionNumber' => $versionNumber,
            'status' => ArtworkFileStatus::CURRENT,
            'source' => $source,
            'uploadId' => $upload->getId(),
            'customerId' => $customerId,
            'userId' => $userId,
            'fileName' => $upload->getFileName(),
            'size' => $upload->getSize(),
            'mimeType' => $upload->getMimeType(),
            'sha256' => $upload->getSha256(),
            'type' => $upload->getType(),
            'storagePath' => $path,
            'pageCount' => $upload->getPageCount(),
            'colorSpace' => $upload->getColorSpace(),
            'analysis' => $upload->getAnalysis(),
            'quickCheck' => $quickCheck,
            'quickCheckStatus' => $upload->getQuickCheckStatus(),
            'distribution' => $distribution ?? $this->distribution($previous, $upload),
            'answers' => $answers ?? [],
            'note' => $note !== null ? mb_substr(trim($note), 0, 500) : null,
            'checkItems' => $checkItems,
        ];
        $this->artworkFileRepository->create([$file], $context);
        if ($previous instanceof ProbaArtworkFileEntity && $previous->getStatus() !== ArtworkFileStatus::REJECTED) {
            $this->artworkFileRepository->update([['id' => $previous->getId(), 'status' => ArtworkFileStatus::SUPERSEDED, 'supersededAt' => (new \DateTimeImmutable())->format(\DATE_ATOM)]], $context);
        } elseif ($previous instanceof ProbaArtworkFileEntity) {
            $this->artworkFileRepository->update([['id' => $previous->getId(), 'supersededAt' => (new \DateTimeImmutable())->format(\DATE_ATOM)]], $context);
        }

        $previousStatus = $artwork->getStatus();
        $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $this->artworkRepository->update([[
            'id' => $artwork->getId(),
            'currentFileId' => $fileId,
            'receivedAt' => $artwork->getReceivedAt()?->format(\DATE_ATOM) ?? $now,
        ]], $context);

        $this->adopt($upload, $path, $fileId, $artwork->getId(), $context);

        $actor = $userId !== null ? LogActor::USER : ($customerId !== null ? LogActor::CUSTOMER : LogActor::SYSTEM);
        $this->logRepository->create([[
            'artworkId' => $artwork->getId(), 'artworkFileId' => $fileId, 'action' => 'file.added',
            'newValue' => ['versionNumber' => $versionNumber, 'source' => $source, 'fileName' => $upload->getFileName(), 'quickCheck' => $upload->getQuickCheckStatus()],
            'reason' => mb_substr($reason, 0, 1000), 'actorType' => $actor, 'userId' => $userId, 'customerId' => $customerId,
        ]], $context);
        if ($previous instanceof ProbaArtworkFileEntity) {
            $this->logRepository->create([[
                'artworkId' => $artwork->getId(), 'artworkFileId' => $previous->getId(), 'action' => 'file.superseded',
                'oldValue' => ['versionNumber' => $previous->getVersionNumber(), 'status' => $previous->getStatus()],
                'newValue' => ['status' => $previous->getStatus() === ArtworkFileStatus::REJECTED ? ArtworkFileStatus::REJECTED : ArtworkFileStatus::SUPERSEDED, 'replacedBy' => $versionNumber],
                'actorType' => $actor, 'userId' => $userId, 'customerId' => $customerId,
            ]], $context);
        }

        $artwork->setCurrentFileId($fileId);
        // Version vom Kunden (Link, Portal, Shop): Einordnung wie beim Bestellabschluss (K3); Mitarbeiter-Korrektur: Sichtung
        if ($source === ArtworkFileSource::STAFF) {
            $newStatus = $artwork->getCheckOption() === CheckOption::TAKEOVER ? ArtworkStatus::IN_WORK : ArtworkStatus::MANUAL_REVIEW;
            $statusReason = 'Neue Version ' . $versionNumber . ' (Mitarbeiter)';
        } else {
            $triage = ArtworkTriage::decide($artwork->getCheckOption(), $quickCheck);
            $newStatus = $triage['status'];
            $statusReason = 'Neue Version ' . $versionNumber . ': ' . $triage['reason'];
        }
        $this->workflow->setStatus($artwork, $newStatus, $statusReason, $context, $userId === null ? $customerId : null);

        $this->events($artwork, $previous, $previousStatus, $newStatus, $versionNumber, $upload, $context);
        // Tiefenprüfung bei „Mit Datencheck“ bzw. für das Druck-PDF des Mitarbeiters bei „Übernahme“ (asynchron)
        $this->deepCheck->scheduleFile($fileId, $context);
        // Übergaben der alten Version gelten nicht mehr, ihre Links sind gesperrt (L6)
        $this->handovers->supersedeForArtwork($artwork->getId(), $context);

        return $fileId;
    }

    private function events(ProbaArtworkEntity $artwork, ?ProbaArtworkFileEntity $previous, string $previousStatus, string $newStatus, int $versionNumber, ProbaUploadEntity $upload, Context $context): void
    {
        $order = $artwork->getOrder();
        if ($order === null) {
            return;
        }
        $values = [
            'id' => $artwork->getId(), 'status' => $newStatus, 'delivery' => $artwork->getDelivery(),
            'lineItemId' => $artwork->getOrderLineItemId(), 'lineItemLabel' => $artwork->getOrderLineItem()?->getLabel(),
            'versionNumber' => $versionNumber, 'fileName' => $upload->getFileName(),
            'receivedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
        ];
        try {
            if ($previous instanceof ProbaArtworkFileEntity) {
                $event = new ArtworkSupersededEvent($order, $values + ['previousVersionNumber' => $previous->getVersionNumber()], $context);
                $this->dispatcher->dispatch($event, $event->getName());
            }
            if (\in_array($previousStatus, [ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING], true)) {
                $event = new ArtworkReceivedEvent($order, $values, $context);
                $this->dispatcher->dispatch($event, $event->getName());
            }
            if ($newStatus === ArtworkStatus::APPROVED) {
                $event = new ArtworkApprovedEvent($order, $values + ['automatic' => true], $context);
                $this->dispatcher->dispatch($event, $event->getName());
            }
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Ereignis zur neuen Version fehlgeschlagen', ['artworkId' => $artwork->getId(), 'error' => $e->getMessage()]);
        }
    }

    /**
     * Aufteilung der Vorversion übernehmen, wenn die Seitenzahl gleich ist; sonst neu verteilen lassen.
     *
     * @return list<array{uploadId: string, page: int, quantity: int}>
     */
    private function distribution(?ProbaArtworkFileEntity $previous, ProbaUploadEntity $upload): array
    {
        if (!$previous instanceof ProbaArtworkFileEntity || $previous->getPageCount() !== $upload->getPageCount()) {
            return [];
        }
        $rows = [];
        foreach ($previous->getDistribution() ?? [] as $row) {
            if (\is_array($row) && isset($row['page'], $row['quantity'])) {
                $rows[] = ['uploadId' => $upload->getId(), 'page' => (int) $row['page'], 'quantity' => (int) $row['quantity']];
            }
        }

        return $rows;
    }

    private function adopt(ProbaUploadEntity $upload, string $path, string $fileId, string $artworkId, Context $context): void
    {
        $storagePath = (string) $upload->getStoragePath();
        try {
            $this->privateFilesystem->move($storagePath, $path);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Datei der Version nicht verschoben', ['uploadId' => $upload->getId(), 'error' => $e->getMessage()]);
            $path = $storagePath;
            $this->artworkFileRepository->update([['id' => $fileId, 'storagePath' => $path]], $context);
        }
        $this->uploadRepository->update([['id' => $upload->getId(), 'artworkFileId' => $fileId, 'storagePath' => $path, 'expiresAt' => null]], $context);

        $criteria = (new Criteria())->addFilter(new EqualsFilter('uploadId', $upload->getId()));
        $updates = array_map(static fn (string $id): array => ['id' => $id, 'artworkFileId' => $fileId], array_values($this->acknowledgementRepository->searchIds($criteria, $context)->getIds()));
        if ($updates !== []) {
            $this->acknowledgementRepository->update($updates, $context);
        }
    }

    /**
     * Alle Versionen einer Position, Schlüssel = ID.
     *
     * @return array<string, ProbaArtworkFileEntity>
     */
    public function files(string $artworkId, Context $context): array
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('artworkId', $artworkId));

        return $this->artworkFileRepository->search($criteria, $context)->getEntities()->getElements();
    }

    private function nextVersionNumber(string $artworkId, Context $context): int
    {
        $max = 0;
        foreach ($this->files($artworkId, $context) as $file) {
            $max = max($max, $file->getVersionNumber());
        }

        return $max + 1;
    }

    private static function userId(Context $context): ?string
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource ? $source->getUserId() : null;
    }
}
