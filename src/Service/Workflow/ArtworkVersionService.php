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
use Lohndruckerei\Proba\Service\Order\ArtworkPartsService;
use Lohndruckerei\Proba\Service\Order\OrderArtworkService;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckOrigin;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Core\Event\Flow\AbstractArtworkFlowEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkExchangeDecidedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkExchangeRequestedEvent;
use Lohndruckerei\Proba\Service\Handover\ExchangeRules;
use Lohndruckerei\Proba\Service\Handover\HandoverService;
use Lohndruckerei\Proba\Service\Preflight\DeepCheckService;
use Lohndruckerei\Proba\Service\Upload\UploadException;
use Lohndruckerei\Proba\Service\Upload\UploadService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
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
        private readonly ArtworkPartsService $parts,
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
        // nach der Übergabe: Datentausch (uebergabe.md 5.1)
        if (!\in_array($artwork->getStatus(), self::ACCEPTS_VERSION, true) && !\in_array($artwork->getStatus(), ExchangeRules::STATUSES, true)) {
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
    public function addVersion(ProbaArtworkEntity $artwork, ProbaUploadEntity|array $upload, string $source, string $reason, ?string $note, bool $keepDoneManualItems, ?string $customerId, Context $context, ?array $distribution = null, ?array $answers = null, ?string $channel = null): string
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $scoped): string => $this->addVersionScoped($artwork, $upload, $source, $reason, $note, $keepDoneManualItems, $customerId, $scoped, $distribution, $answers, $channel));
    }

    /**
     * @param list<array{uploadId: string, page: int, quantity: int}>|null $distribution
     * @param list<array{uploadId: string, key: string, answer: string}>|null $answers
     */
    private function addVersionScoped(ProbaArtworkEntity $artwork, ProbaUploadEntity|array $upload, string $source, string $reason, ?string $note, bool $keepDoneManualItems, ?string $customerId, Context $context, ?array $distribution = null, ?array $answers = null, ?string $channel = null): string
    {
        $via = $channel !== null ? ['channel' => $channel] : [];
        // ab 0.9 (p25-1 a): mehrere Uploads = Teile a, b … einer Version (zusammengeführt, Originale bleiben)
        $uploads = $upload instanceof ProbaUploadEntity ? [$upload] : array_values($upload);
        if ($uploads === []) {
            throw UploadException::invalid('uploadIds');
        }
        $upload = $uploads[0];
        foreach ($uploads as $item) {
            if ($item->getState() !== UploadState::CHECKED || $item->getStoragePath() === null) {
                throw new UploadException(422, 'PROBA__UPLOAD_STATE', 'error.upload_state', ['state' => $item->getState()]);
            }
            if ($item->getArtworkFileId() !== null) {
                throw new UploadException(409, 'PROBA__UPLOAD_LOCKED', 'error.upload_locked');
            }
        }

        // Datentausch nach der Übergabe (uebergabe.md 5.1): intern vor Produktionsstart direkt ersetzen, sonst Anfrage
        $exchange = \in_array($artwork->getStatus(), ExchangeRules::STATUSES, true)
            ? $this->handovers->exchangeInfo($artwork->getId(), $artwork->getOrderLineItemId(), $context)
            : null;
        $request = $exchange !== null && $exchange['mode'] === ExchangeRules::REQUEST;

        $previous = $artwork->getCurrentFileId() !== null
            ? $this->artworkFileRepository->search((new Criteria([$artwork->getCurrentFileId()]))->addAssociation('checkItems'), $context)->getEntities()->first()
            : null;
        $versionNumber = $this->nextVersionNumber($artwork->getId(), $context);
        $fileId = Uuid::randomHex();
        $path = self::DIR . $artwork->getId() . '/' . $fileId;
        $combined = ArtworkPartsService::combine($uploads, $path);
        $quickCheck = $combined['quickCheck'] ?? [];
        $userId = self::userId($context);

        // W-15: Bestätigungen stehen schon am Upload (Link, Konto, Portal), bevor die Version entsteht
        $ackCriteria = (new Criteria())->addFilter(new EqualsAnyFilter('uploadId', array_values(array_map(static fn ($u): string => $u->getId(), $uploads))));
        $acknowledged = [];
        foreach ($this->acknowledgementRepository->search($ackCriteria, $context)->getEntities() as $ack) {
            $acknowledged[] = $ack->getRuleKey();
        }

        $checkItems = OrderArtworkService::checkItems($quickCheck, $combined['analysis']['manualItems'] ?? [], [], $acknowledged);
        if ($keepDoneManualItems && $previous instanceof ProbaArtworkFileEntity) {
            foreach ($previous->getCheckItems() ?? [] as $item) {
                /** @var ProbaCheckItemEntity $item */
                if ($item->getManual() && $item->getDone()) {
                    // derselbe feste Punkt des Profils kommt nur einmal, und zwar erledigt (Q48)
                    $checkItems = array_values(array_filter($checkItems, static fn (array $new): bool => $new['ruleKey'] !== $item->getRuleKey()));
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
            'status' => $request ? ArtworkFileStatus::REQUESTED : ArtworkFileStatus::CURRENT,
            'source' => $source,
            'uploadId' => $upload->getId(),
            'customerId' => $customerId,
            'userId' => $userId,
            'fileName' => $combined['fileName'],
            'size' => $combined['size'],
            'mimeType' => $combined['mimeType'],
            'sha256' => $combined['sha256'],
            'type' => $combined['type'],
            'storagePath' => $path,
            'pageCount' => $combined['pageCount'],
            'colorSpace' => $combined['colorSpace'],
            'analysis' => $combined['analysis'],
            'quickCheck' => $quickCheck,
            'quickCheckStatus' => $combined['quickCheckStatus'],
            'parts' => $combined['parts'],
            'distribution' => $distribution ?? ($combined['parts'] === null ? $this->distribution($previous, $upload) : []),
            'answers' => $answers ?? [],
            'note' => $note !== null ? mb_substr(trim($note), 0, 500) : null,
            'checkItems' => $checkItems,
        ];
        $this->artworkFileRepository->create([$file], $context);
        if ($combined['parts'] !== null) {
            $this->adoptParts($uploads, $combined, $path, $fileId, $artwork->getId(), $context);
        }
        if ($request) {
            return $this->requestExchange($artwork, $fileId, $versionNumber, $upload, $path, $source, $reason, $note, $userId, $customerId, $exchange, $context, $via, $combined['parts'] !== null);
        }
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

        if ($combined['parts'] === null) {
            $this->adopt($upload, $path, $fileId, $artwork->getId(), $context);
        }

        $actor = $userId !== null ? LogActor::USER : ($customerId !== null ? LogActor::CUSTOMER : LogActor::SYSTEM);
        $this->logRepository->create([[
            'artworkId' => $artwork->getId(), 'artworkFileId' => $fileId, 'action' => 'file.added',
            'newValue' => ['versionNumber' => $versionNumber, 'source' => $source, 'fileName' => $upload->getFileName(), 'quickCheck' => $combined['quickCheckStatus']]
                + ($combined['parts'] !== null ? ['parts' => array_column($combined['parts'], 'key')] : []) + $via,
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

        if ($exchange !== null) {
            $this->logRepository->create([[
                'artworkId' => $artwork->getId(), 'artworkFileId' => $fileId, 'action' => 'exchange.replaced',
                'newValue' => ['versionNumber' => $versionNumber, 'previousVersionNumber' => $previous?->getVersionNumber(), 'target' => $exchange['target'], 'started' => $exchange['started']],
                'reason' => 'Datentausch vor dem Produktionsstart: Datei direkt ersetzt (Q31)', 'actorType' => $actor, 'userId' => $userId, 'customerId' => $customerId,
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
        if ($newStatus === ArtworkStatus::APPROVED) {
            $this->workflow->stampApproved($artwork, 'automatic', $context); // „Kein Datencheck“ ohne Fehler
        }

        $this->events($artwork, $previous, $previousStatus, $newStatus, $versionNumber, $upload, $context);
        // Tiefenprüfung bei „Mit Datencheck“ bzw. für das Druck-PDF des Mitarbeiters bei „Übernahme“ (asynchron)
        $this->deepCheck->scheduleFile($fileId, $context);
        // Übergaben der alten Version gelten nicht mehr, ihre Links sind gesperrt (L6)
        $this->handovers->supersedeForArtwork($artwork->getId(), $context);

        return $fileId;
    }

    /**
     * Datentausch als Anfrage (uebergabe.md 5.1): die neue Version bleibt `requested`, die aktuelle gilt weiter, bis ein
     * Mitarbeiter entscheidet. Eine noch offene ältere Anfrage wird abgelehnt.
     *
     * @param array{mode: string, target: string|null, supplierId: string|null, supplierName: string|null, started: bool|null} $exchange
     */
    /**
     * @param array<string, string> $via Weg im Protokoll (z. B. channel account)
     */
    private function requestExchange(ProbaArtworkEntity $artwork, string $fileId, int $versionNumber, ProbaUploadEntity $upload, string $path, string $source, string $reason, ?string $note, ?string $userId, ?string $customerId, array $exchange, Context $context, array $via = [], bool $adopted = false): string
    {
        $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $older = $this->artworkFileRepository->searchIds((new Criteria())
            ->addFilter(new EqualsFilter('artworkId', $artwork->getId()))
            ->addFilter(new EqualsFilter('status', ArtworkFileStatus::REQUESTED)), $context)->getIds();
        $older = array_values(array_filter($older, static fn ($id): bool => $id !== $fileId));
        if ($older !== []) {
            $this->artworkFileRepository->update(array_map(static fn ($id): array => ['id' => $id, 'status' => ArtworkFileStatus::REJECTED, 'supersededAt' => $now], $older), $context);
        }
        if (!$adopted) {
            $this->adopt($upload, $path, $fileId, $artwork->getId(), $context); // bei Teilen schon in adoptParts()
        }

        $actor = $userId !== null ? LogActor::USER : ($customerId !== null ? LogActor::CUSTOMER : LogActor::SYSTEM);
        $this->logRepository->create([
            [
                'artworkId' => $artwork->getId(), 'artworkFileId' => $fileId, 'action' => 'file.added',
                'newValue' => ['versionNumber' => $versionNumber, 'source' => $source, 'fileName' => $upload->getFileName(), 'quickCheck' => $upload->getQuickCheckStatus(), 'status' => ArtworkFileStatus::REQUESTED] + $via,
                'reason' => mb_substr($reason, 0, 1000), 'actorType' => $actor, 'userId' => $userId, 'customerId' => $customerId,
            ],
            [
                'artworkId' => $artwork->getId(), 'artworkFileId' => $fileId, 'action' => 'exchange.requested',
                'newValue' => ['versionNumber' => $versionNumber, 'target' => $exchange['target'], 'started' => $exchange['started'], 'replacedRequests' => \count($older)] + $via,
                'reason' => 'Datentausch nach der Übergabe angefragt' . ($note !== null && trim($note) !== '' ? ': ' . mb_substr(trim($note), 0, 500) : ''),
                'actorType' => $actor, 'userId' => $userId, 'customerId' => $customerId,
            ],
        ], $context);

        $this->workflow->setStatus($artwork, ArtworkStatus::EXCHANGE_REQUESTED, 'Datentausch angefragt (Version ' . $versionNumber . ')', $context, $userId === null ? $customerId : null);

        $order = $artwork->getOrder();
        if ($order !== null) {
            $this->dispatchEvent(new ArtworkExchangeRequestedEvent($order, [
                'id' => $artwork->getId(), 'status' => ArtworkStatus::EXCHANGE_REQUESTED, 'delivery' => $artwork->getDelivery(),
                'lineItemId' => $artwork->getOrderLineItemId(), 'lineItemLabel' => $artwork->getOrderLineItem()?->getLabel(),
                'versionId' => $fileId, 'versionNumber' => $versionNumber, 'currentVersionId' => $artwork->getCurrentFileId(),
                'fileName' => $upload->getFileName(), 'source' => $source, 'note' => $note,
                'target' => $exchange['target'], 'supplierId' => $exchange['supplierId'], 'supplierName' => $exchange['supplierName'],
            ], $context));
        }

        return $fileId;
    }

    /**
     * Datentausch entscheiden (Admin-API 0.6, Recht ld_proba.release prüft der Aufrufer): accept = angefragte Version
     * wird aktuell und neu eingeordnet, Übergaben gesperrt (danach freigeben und neu übergeben); decline = Anfrage
     * abgelehnt, zurück auf released.
     */
    public function decideExchange(string $artworkId, string $versionId, string $decision, ?string $note, ?string $text, Context $context): void
    {
        $userId = self::userId($context);
        $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($artworkId, $versionId, $decision, $note, $text, $userId): void {
            if (!\in_array($decision, [ExchangeRules::DECISION_ACCEPT, ExchangeRules::DECISION_DECLINE], true)) {
                throw new WorkflowException(422, 'PROBA__DECISION_INVALID', 'approval.decision_invalid');
            }
            $artwork = $this->workflow->load($artworkId, $c);
            if ($artwork->getStatus() !== ArtworkStatus::EXCHANGE_REQUESTED) {
                throw WorkflowException::statusNotAllowed($artworkId, $artwork->getStatus(), 'exchange_decide');
            }
            $files = $this->files($artworkId, $c);
            $requested = $files[$versionId] ?? null;
            if ($requested === null || $requested->getStatus() !== ArtworkFileStatus::REQUESTED) {
                $open = array_values(array_filter($files, static fn (ProbaArtworkFileEntity $f): bool => $f->getStatus() === ArtworkFileStatus::REQUESTED));
                throw WorkflowException::versionOutdated($artworkId, $versionId, ($open[0] ?? null)?->getId());
            }
            $previous = $artwork->getCurrentFileId() !== null ? ($files[$artwork->getCurrentFileId()] ?? null) : null;
            $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
            $actor = $userId !== null ? LogActor::USER : LogActor::SYSTEM;
            $order = $artwork->getOrder();
            $handover = $this->handovers->exchangeInfo($artworkId, $artwork->getOrderLineItemId(), $c);

            if ($decision === ExchangeRules::DECISION_DECLINE) {
                $this->artworkFileRepository->update([['id' => $requested->getId(), 'status' => ArtworkFileStatus::REJECTED, 'supersededAt' => $now]], $c);
                $this->logRepository->create([[
                    'artworkId' => $artworkId, 'artworkFileId' => $requested->getId(), 'action' => 'exchange.declined',
                    'newValue' => ['versionNumber' => $requested->getVersionNumber(), 'text' => $text !== null ? mb_substr($text, 0, 1000) : null],
                    'reason' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 1000) : 'Datentausch abgelehnt', 'actorType' => $actor, 'userId' => $userId,
                ]], $c);
                $this->workflow->setStatus($artwork, ArtworkStatus::RELEASED, 'Datentausch abgelehnt (Version ' . $requested->getVersionNumber() . ')', $c);
                $decided = 'declined';
            } else {
                $this->artworkFileRepository->update(array_values(array_filter([
                    ['id' => $requested->getId(), 'status' => ArtworkFileStatus::CURRENT],
                    $previous !== null ? ['id' => $previous->getId(), 'status' => ArtworkFileStatus::SUPERSEDED, 'supersededAt' => $now] : null,
                ])), $c);
                $this->artworkRepository->update([['id' => $artworkId, 'currentFileId' => $requested->getId()]], $c);
                $this->logRepository->create([[
                    'artworkId' => $artworkId, 'artworkFileId' => $requested->getId(), 'action' => 'exchange.accepted',
                    'oldValue' => ['versionNumber' => $previous?->getVersionNumber()],
                    'newValue' => ['versionNumber' => $requested->getVersionNumber(), 'target' => $handover['target']],
                    'reason' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 1000) : 'Datentausch angenommen: neu prüfen, dann neu übergeben',
                    'actorType' => $actor, 'userId' => $userId,
                ]], $c);
                // Übergaben der alten Version gesperrt (L6), danach neu prüfen und per Klick übergeben (Benutzer)
                $this->handovers->supersedeForArtwork($artworkId, $c);
                $artwork->setCurrentFileId($requested->getId());
                if ($requested->getSource() === ArtworkFileSource::STAFF) {
                    $status = $artwork->getCheckOption() === CheckOption::TAKEOVER ? ArtworkStatus::IN_WORK : ArtworkStatus::MANUAL_REVIEW;
                    $reason = 'Datentausch angenommen, Version ' . $requested->getVersionNumber() . ' (Mitarbeiter)';
                } else {
                    $triage = ArtworkTriage::decide($artwork->getCheckOption(), $requested->getQuickCheck());
                    $status = $triage['status'];
                    $reason = 'Datentausch angenommen, Version ' . $requested->getVersionNumber() . ': ' . $triage['reason'];
                }
                $this->workflow->setStatus($artwork, $status, $reason, $c);
                $this->deepCheck->scheduleFile($requested->getId(), $c);
                if ($order !== null && $previous !== null) {
                    $this->dispatchEvent(new ArtworkSupersededEvent($order, [
                        'id' => $artworkId, 'status' => $status, 'delivery' => $artwork->getDelivery(), 'lineItemId' => $artwork->getOrderLineItemId(),
                        'lineItemLabel' => $artwork->getOrderLineItem()?->getLabel(), 'versionNumber' => $requested->getVersionNumber(),
                        'fileName' => $requested->getFileName(), 'previousVersionNumber' => $previous->getVersionNumber(),
                    ], $c));
                }
                $decided = 'accepted';
            }

            if ($order !== null) {
                $this->dispatchEvent(new ArtworkExchangeDecidedEvent($order, [
                    'id' => $artworkId, 'status' => $artwork->getStatus(), 'delivery' => $artwork->getDelivery(),
                    'lineItemId' => $artwork->getOrderLineItemId(), 'lineItemLabel' => $artwork->getOrderLineItem()?->getLabel(),
                    'decision' => $decided, 'versionId' => $requested->getId(), 'versionNumber' => $requested->getVersionNumber(),
                    'previousVersionId' => $previous?->getId(), 'target' => $handover['target'], 'supplierId' => $handover['supplierId'],
                    'message' => $text !== null && trim($text) !== '' ? mb_substr(trim($text), 0, 5000) : null,
                ], $c));
            }
        });
    }

    private function dispatchEvent(AbstractArtworkFlowEvent $event): void
    {
        try {
            $this->dispatcher->dispatch($event, $event->getName());
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Ereignis zum Datentausch fehlgeschlagen', ['event' => $event->getName(), 'error' => $e->getMessage()]);
        }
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

    /**
     * Teile ablegen (`<Pfad>_<Teil>`) und zu einem PDF zusammenführen; ohne Erfolg zeigt die Version auf Teil a und
     * bekommt den Prüfpunkt „Teile zusammenführen“. Protokoll.
     *
     * @param list<ProbaUploadEntity> $uploads
     * @param array<string, mixed>    $combined ArtworkPartsService::combine()
     */
    private function adoptParts(array $uploads, array $combined, string $path, string $fileId, string $artworkId, Context $context): void
    {
        foreach ($uploads as $index => $item) {
            $this->adopt($item, ArtworkPartsService::pathOf($combined, $index, $path), $fileId, $artworkId, $context, false);
        }
        $keys = array_column($combined['parts'], 'key');
        $result = $this->parts->merge($combined['parts'], $path);
        if ($result !== null) {
            $this->artworkFileRepository->update([['id' => $fileId, 'size' => $result['size'], 'sha256' => $result['sha256']]], $context);
            $this->logRepository->create([['artworkId' => $artworkId, 'artworkFileId' => $fileId, 'action' => 'file.parts_merged',
                'newValue' => ['parts' => $keys, 'size' => $result['size']], 'reason' => 'Mehrere Dateien zu einem Datenstand zusammengeführt', 'actorType' => LogActor::SYSTEM]], $context);

            return;
        }
        $this->artworkFileRepository->update([['id' => $fileId, 'storagePath' => (string) $combined['parts'][0]['storagePath'],
            'note' => 'Teile nicht zusammengeführt – bitte von Hand zusammenführen',
            'checkItems' => [['ruleKey' => 'files.merge', 'result' => CheckResult::NOT_CHECKED, 'origin' => CheckOrigin::QUICK_CHECK, 'manual' => true,
                'message' => ProbaTexts::get('files.merge_failed', 'de-DE', ['parts' => implode(', ', array_map('strtoupper', $keys))]), 'done' => false, 'position' => 499]]]], $context);
        $this->logRepository->create([['artworkId' => $artworkId, 'artworkFileId' => $fileId, 'action' => 'file.parts_merge_failed',
            'newValue' => ['parts' => $keys], 'reason' => 'Teile konnten nicht zusammengeführt werden (qpdf)', 'actorType' => LogActor::SYSTEM]], $context);
    }

    private function adopt(ProbaUploadEntity $upload, string $path, string $fileId, string $artworkId, Context $context, bool $versionPath = true): void
    {
        $storagePath = (string) $upload->getStoragePath();
        try {
            $this->privateFilesystem->move($storagePath, $path);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Datei der Version nicht verschoben', ['uploadId' => $upload->getId(), 'error' => $e->getMessage()]);
            $path = $storagePath;
            if ($versionPath) {
                $this->artworkFileRepository->update([['id' => $fileId, 'storagePath' => $path]], $context);
            }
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
