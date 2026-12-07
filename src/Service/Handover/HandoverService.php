<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Handover;

use Lohndruckerei\Proba\Service\Reorder\ReuseRules;
use Lohndruckerei\Proba\Service\Upload\FileMime;
use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileEntity;
use Lohndruckerei\Proba\Core\Content\Handover\ProbaHandoverEntity;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Core\Event\Flow\AbstractArtworkFlowEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkHandoverDownloadedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkHandoverFailedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkHandoverSentEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkReleasedEvent;
use Lohndruckerei\Proba\Service\Handover\JobSheet\JobSheetData;
use Lohndruckerei\Proba\Service\Naming\ArtworkNaming;
use Lohndruckerei\Proba\Service\Naming\BaseNumberService;
use Lohndruckerei\Proba\Service\Handover\JobSheet\JobSheetService;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Service\Workflow\ArtworkWorkflowService;
use Lohndruckerei\Proba\Service\Workflow\WorkflowException;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\NotFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;


/**
 * Übergabe an die Produktion (Opus) bzw. an Lieferanten (uebergabe.md 1.4, KONZEPT 2.8, 3.7):
 * - Ziel je Position: Ordo (PositionTargetProvider), sonst Standard-Lieferant des Materials (LieferLotse
 *   MaterialSupplierProvider), sonst intern; ohne Ordo darf der Mitarbeiter wählen
 * - Paket: Datei der freigegebenen Version einheitlich benannt unter `ld-proba/handover/{id}/`
 * - Opus: Ereignis proba.artwork.released (target opus), Opus legt den Job an
 * - Lieferant: Download-Link (signiert, Gültigkeit einstellbar) und Versand über den LieferLotse
 *   (SupplierArtworkService::send); ohne LieferLotse bzw. bei Fehler von Hand (Paket herunterladen, Link kopieren)
 *
 * Partner-Dienste sind optional (on-invalid="null"); fehlt einer, gilt der Rückfall aus dem Vertrag.
 * Rechte prüft der Aufrufer (Admin-Controller: approve ld_proba.editor, release/resend ld_proba.release).
 */
class HandoverService
{
    public const DIR = 'ld-proba/handover/';
    public const DOWNLOAD_PATH = '/ld-proba/supplier-download/';
    public const CONFIG_LINK_DAYS = 'LdProba.config.supplierLinkDays';

    public function __construct(
        private readonly EntityRepository $handoverRepository,
        private readonly EntityRepository $artworkRepository,
        private readonly EntityRepository $logRepository,
        private readonly ArtworkWorkflowService $workflow,
        private readonly FilesystemOperator $privateFilesystem,
        private readonly SystemConfigService $config,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        private readonly EntityRepository $userRepository,
        private readonly TokenVault $vault,
        private readonly BaseNumberService $numbers,
        private readonly ?object $positionTargetProvider = null,
        private readonly ?object $materialSupplierProvider = null,
        private readonly ?object $supplierArtworkService = null,
        private readonly ?JobSheetService $jobSheets = null,
        private readonly ?object $jobStatusProvider = null,
    ) {
    }

    /**
     * Datentausch nach der Übergabe (uebergabe.md 5.1): Ziel der letzten gültigen Übergabe und ob direkt ersetzt
     * (intern vor Produktionsstart) oder angefragt wird. Opus lose über JobStatusProvider::forLineItem().
     *
     * @return array{mode: string, target: string|null, supplierId: string|null, supplierName: string|null, started: bool|null}
     */
    public function exchangeInfo(string $artworkId, string $lineItemId, Context $context): array
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('artworkId', $artworkId))
            ->addFilter(new NotFilter(NotFilter::CONNECTION_AND, [new EqualsFilter('status', HandoverRules::STATUS_SUPERSEDED)]))
            ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING))
            ->setLimit(1);
        $handover = $this->handoverRepository->search($criteria, $context)->getEntities()->first();
        $target = $handover instanceof ProbaHandoverEntity ? $handover->getTarget() : null;

        $started = null;
        $hasOpus = $this->jobStatusProvider !== null && method_exists($this->jobStatusProvider, 'forLineItem');
        if ($hasOpus && $target === HandoverRules::TARGET_OPUS) {
            try {
                $job = $this->jobStatusProvider->forLineItem($lineItemId, $context);
                $started = \is_array($job) ? (bool) ($job['started'] ?? false) : null;
            } catch (\Throwable $e) {
                $this->logger->warning('Proba: Stand der Produktion nicht lesbar', ['lineItemId' => $lineItemId, 'error' => $e->getMessage()]);
            }
        }

        return [
            'mode' => ExchangeRules::mode($target, $hasOpus, $started),
            'target' => $target,
            'supplierId' => $handover instanceof ProbaHandoverEntity ? $handover->getSupplierId() : null,
            'supplierName' => $handover instanceof ProbaHandoverEntity ? $handover->getSupplierName() : null,
            'started' => $started,
        ];
    }

    /**
     * Ziel der Position für Akte und Übergabe, bei Lieferanten mit den Schnittstellen „Druckdaten senden“.
     *
     * @param array<string, mixed>|null $manual Wahl des Mitarbeiters ohne Ordo ({supplierId} bzw. {target: opus})
     *
     * @return array<string, mixed>
     */
    public function target(string $artworkId, Context $context, ?array $manual = null): array
    {
        $artwork = $this->workflow->load($artworkId, $context);
        $target = $this->resolveTarget($artwork, $context, $manual);
        $target['interfaces'] = $target['available'] && $target['target'] === HandoverRules::TARGET_SUPPLIER && $target['supplierId'] !== null
            ? $this->interfaces($target['supplierId'], $context)
            : [];
        $target['canChoose'] = $this->positionTargetProvider === null;

        return $target;
    }

    /**
     * Ziel für die Akte (Admin-API 0.2 `destination`), null solange offen.
     *
     * @return array<string, mixed>|null
     */
    public function destination(string $artworkId, Context $context): ?array
    {
        $target = $this->target($artworkId, $context);

        return HandoverRules::destination($target, $target['canChoose'], $target['interfaces']);
    }

    /**
     * Übergeben (Klick, Q22): `approved` → `released`, Paket bilden, an Opus bzw. Lieferant.
     *
     * @param string|null $supplierId Wahl des Mitarbeiters, nur ohne Ordo (destination.chooseable)
     *
     * @return array<string, mixed> Übergabe (wie in der Akte)
     */
    public function release(string $artworkId, ?string $versionId, ?string $supplierId, ?string $interfaceId, ?string $note, Context $context): array
    {
        $userId = self::userId($context);
        $manual = $supplierId !== null && $supplierId !== '' ? ['supplierId' => $supplierId] : null;

        return $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($artworkId, $versionId, $interfaceId, $manual, $note, $userId, $context): array {
            $artwork = $this->workflow->guard($artworkId, $versionId, 'release', $c);
            if ($manual !== null && $this->positionTargetProvider !== null) {
                throw new WorkflowException(409, 'PROBA__TARGET_FROM_ORDO', 'handover.target_ordo', [], ['artworkId' => $artworkId]);
            }
            $target = $this->resolveTarget($artwork, $c, $manual);
            if (!$target['available']) {
                throw new WorkflowException(409, 'PROBA__TARGET_OPEN', $target['reason'] === 'no_supplier' ? 'handover.no_supplier' : 'handover.target_missing', [], ['artworkId' => $artworkId, 'reason' => $target['reason'], 'suppliers' => $target['choices']]);
            }
            if ($note !== null && trim($note) !== '') {
                $this->workflow->note($artworkId, $note, $context);
            }
            $file = $artwork->getCurrentFile();
            $order = $artwork->getOrder();
            if ($file === null || $order === null) {
                throw WorkflowException::notFound();
            }

            $handoverId = Uuid::randomHex();
            // Übergabe 1.8 (p25-2 c): Teile einzeln nur für Lieferanten aus der Einstellung, sonst zusammengeführt
            $fileMode = HandoverRules::fileMode(\count($file->getParts() ?? []) > 1, $target['supplierId'] ?? null, $this->config->get(HandoverRules::CONFIG_PARTS_SUPPLIERS));
            $files = $this->package($artwork, $file, $handoverId, $fileMode);
            $supplier = $target['target'] === HandoverRules::TARGET_SUPPLIER;
            $token = $supplier ? ArtworkWorkflowService::newToken() : null;
            $expires = $supplier ? (new \DateTimeImmutable())->modify('+' . $this->linkDays() . ' days') : null;
            $superseded = $this->supersedeActive($artworkId, $handoverId, $c);

            $this->handoverRepository->create([[
                'id' => $handoverId, 'artworkId' => $artworkId, 'artworkFileId' => $file->getId(),
                'target' => $target['target'], 'supplierId' => $target['supplierId'], 'supplierName' => $target['supplierName'],
                'targetSource' => $target['source'], 'interfaceId' => $interfaceId,
                'channel' => $supplier ? HandoverRules::CHANNEL_MANUAL : HandoverRules::CHANNEL_EVENT,
                'files' => $files, 'fileMode' => $fileMode, 'linkTokenHash' => $token !== null ? hash('sha256', $token) : null,
                'linkToken' => $token !== null ? $this->vault->encrypt($token) : null,
                'linkExpiresAt' => $expires?->format(\DATE_ATOM),
                'status' => $supplier ? HandoverRules::STATUS_PREPARED : HandoverRules::STATUS_SENT,
                'sentAt' => $supplier ? null : (new \DateTimeImmutable())->format(\DATE_ATOM),
                'result' => $supplier ? null : ['success' => true, 'message' => ProbaTexts::get('handover.opus', 'de-DE')],
                'userId' => $userId,
            ]], $c);

            if ($file->getHandedOverAt() === null) {
                // Admin-API 0.13: erste Übergabe dieser Version (für Auswertungen)
                $this->artworkRepository->update([['id' => $artworkId, 'files' => [['id' => $file->getId(), 'handedOverAt' => (new \DateTimeImmutable())->format(\DATE_ATOM)]]]], $c);
            }

            // Auftragsblatt (uebergabe.md 4.1): ein PDF je Übergabe, kommt mit ins Paket; Fehler halten die Übergabe nicht auf
            $files = $this->addJobSheet($handoverId, $artwork, $files, $userId, $c);

            $reason = $supplier ? 'An Lieferant übergeben: ' . ($target['supplierName'] ?? '?') : 'An die interne Produktion übergeben';
            $this->workflow->setStatus($artwork, ArtworkStatus::RELEASED, $reason, $c);
            $this->log($artwork, 'handover.released', ['handoverId' => $handoverId, 'target' => $target['target'], 'supplierId' => $target['supplierId'],
                'supplierName' => $target['supplierName'], 'source' => $target['source'], 'versionNumber' => $file->getVersionNumber(), 'superseded' => $superseded], $reason, $userId, $c);

            $downloadUrl = $token !== null ? $this->workflow->shopUrl($order, self::DOWNLOAD_PATH . $token, $c) : null;
            $this->dispatch(new ArtworkReleasedEvent($order, $this->values($artwork) + [
                'handoverId' => $handoverId,
                'target' => $target['target'], 'supplierId' => $target['supplierId'], 'supplierName' => $target['supplierName'],
                'internal' => !$supplier, 'artworkId' => $artworkId, 'versionId' => $file->getId(), 'versionNumber' => $file->getVersionNumber(),
                // Übergabe 1.8: baseNumber und fileMode am Ereignis; bei parts alle Teile samt Auftragsblatt in diesem einen Ereignis
                'baseNumber' => $this->numbers->forArtwork($artwork), 'fileMode' => $fileMode,
                'files' => HandoverRules::eventFiles($files, $file->getVersionNumber(), $file->getPageCount(), $file->getDistribution() ?? [], $file->getAnswers() ?? [], $this->numbers->forArtwork($artwork)),
                'downloadUrl' => $downloadUrl,
                'reuse' => ReuseRules::view($artwork->getReuse()),
            ], $c));

            if ($supplier) {
                $this->send($handoverId, $artwork, $target['supplierId'], $files, $downloadUrl, $interfaceId, $userId, $c);
            }

            return $this->toArray($this->loadHandover($handoverId, $c), $artwork, $c, $downloadUrl);
        });
    }

    /**
     * Erneut senden (z. B. nach SFTP-Fehler) bzw. Link verlängern; erzeugt einen neuen Download-Link, der alte gilt
     * nicht mehr.
     *
     * @return array<string, mixed>
     */
    public function resend(string $handoverId, ?string $interfaceId, ?int $extendLinkDays, Context $context): array
    {
        $userId = self::userId($context);

        return $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($handoverId, $interfaceId, $extendLinkDays, $userId): array {
            $handover = Uuid::isValid($handoverId) ? $this->loadHandover($handoverId, $c) : null;
            if ($handover === null) {
                throw new WorkflowException(404, 'PROBA__HANDOVER_NOT_FOUND', 'handover.not_found');
            }
            if ($handover->getStatus() === HandoverRules::STATUS_SUPERSEDED || $handover->getTarget() !== HandoverRules::TARGET_SUPPLIER || $handover->getSupplierId() === null) {
                throw new WorkflowException(409, 'PROBA__HANDOVER_NOT_RESENDABLE', 'handover.not_resendable', [], ['handoverId' => $handoverId]);
            }
            $artwork = $this->workflow->load($handover->getArtworkId(), $c);
            $order = $artwork->getOrder();
            if ($order === null) {
                throw WorkflowException::notFound();
            }
            $token = ArtworkWorkflowService::newToken();
            $days = $extendLinkDays !== null && $extendLinkDays > 0 ? min($extendLinkDays, 365) : $this->linkDays();
            $this->handoverRepository->update([[
                'id' => $handoverId, 'linkTokenHash' => hash('sha256', $token), 'linkToken' => $this->vault->encrypt($token),
                'linkExpiresAt' => (new \DateTimeImmutable())->modify('+' . $days . ' days')->format(\DATE_ATOM),
            ]], $c);
            $downloadUrl = $this->workflow->shopUrl($order, self::DOWNLOAD_PATH . $token, $c);
            // gleiche Version erneut: nie „NEUE DRUCKDATEN“ (replacesPrevious false)
            $this->send($handoverId, $artwork, $handover->getSupplierId(), $handover->getFiles() ?? [], $downloadUrl, $interfaceId ?? $handover->getInterfaceId(), $userId, $c, true);

            return $this->toArray($this->loadHandover($handoverId, $c), $artwork, $c, $downloadUrl);
        });
    }

    /**
     * Download für den Lieferanten (Storefront-Route, ohne Login). Ohne Dateiname: die eine Datei bzw. alle als ZIP.
     *
     * @return array{stream: resource, name: string, mimeType: string, size: int|null}
     */
    public function download(string $token, ?string $fileName, Context $context): array
    {
        if (preg_match('/^[A-Za-z0-9_-]{32,128}$/', $token) !== 1) {
            throw new WorkflowException(404, 'PROBA__LINK_INVALID', 'handover.link_invalid');
        }
        $criteria = (new Criteria())->addFilter(new EqualsFilter('linkTokenHash', hash('sha256', $token)))->setLimit(1);
        $handover = $this->handoverRepository->search($criteria, $context)->getEntities()->first();
        if (!$handover instanceof ProbaHandoverEntity || !HandoverRules::linkUsable($handover->getStatus(), $handover->getLinkExpiresAt())) {
            throw new WorkflowException(404, 'PROBA__LINK_INVALID', 'handover.link_invalid');
        }
        $files = array_values(array_filter($handover->getFiles() ?? [], fn (array $f): bool => \is_string($f['path'] ?? null) && $this->privateFilesystem->fileExists($f['path'])));
        if ($fileName !== null) {
            $files = array_values(array_filter($files, static fn (array $f): bool => ($f['name'] ?? null) === $fileName));
        }
        if ($files === []) {
            throw new WorkflowException(404, 'PROBA__LINK_INVALID', 'handover.link_invalid');
        }

        if (\count($files) === 1) {
            $file = $files[0];
            $result = ['stream' => $this->privateFilesystem->readStream($file['path']), 'name' => (string) $file['name'],
                'mimeType' => (string) ($file['mimeType'] ?? 'application/octet-stream'), 'size' => isset($file['size']) ? (int) $file['size'] : null];
        } else {
            $result = $this->zip($files, $handover);
        }

        $count = $handover->getDownloadCount() + 1;
        $this->handoverRepository->update([[
            'id' => $handover->getId(), 'downloadCount' => $count, 'downloadedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'status' => \in_array($handover->getStatus(), [HandoverRules::STATUS_SENT, HandoverRules::STATUS_PREPARED, HandoverRules::STATUS_FAILED], true)
                ? HandoverRules::STATUS_DOWNLOADED : $handover->getStatus(),
        ]], $context);
        try {
            $artwork = $this->workflow->load($handover->getArtworkId(), $context);
            $this->log($artwork, 'handover.downloaded', ['handoverId' => $handover->getId(), 'fileName' => $fileName, 'downloadCount' => $count], null, null, $context);
            if ($artwork->getOrder() !== null) {
                $this->dispatch(new ArtworkHandoverDownloadedEvent($artwork->getOrder(), $this->values($artwork) + [
                    'handoverId' => $handover->getId(), 'fileName' => $fileName, 'downloadCount' => $count,
                    'supplierId' => $handover->getSupplierId(), 'supplierName' => $handover->getSupplierName(),
                ], $context));
            }
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Abruf der Übergabe nicht protokolliert', ['handoverId' => $handover->getId(), 'error' => $e->getMessage()]);
        }

        return $result;
    }

    /**
     * Übergaben der Position (neueste zuerst) für die Akte.
     *
     * @return list<array<string, mixed>>
     */
    public function forArtwork(string $artworkId, Context $context): array
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('artworkId', $artworkId))->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING));
        $handovers = $this->handoverRepository->search($criteria, $context)->getEntities();
        if ($handovers->count() === 0) {
            return [];
        }
        $artwork = $this->artworkRepository->search((new Criteria([$artworkId]))->addAssociation('files')->addAssociation('order'), $context)->getEntities()->first();
        $list = [];
        foreach ($handovers as $handover) {
            $list[] = $this->toArray($handover, $artwork instanceof ProbaArtworkEntity ? $artwork : null, $context, null);
        }

        return $list;
    }

    /**
     * Dateien der zuletzt übergebenen Version einer Position (ArtworkFileProvider, für Opus und LieferLotse).
     *
     * @return list<array<string, mixed>>
     */
    public function releasedFiles(string $lineItemId, Context $context): array
    {
        $artwork = $this->artworkRepository->search(
            (new Criteria())->addFilter(new EqualsFilter('orderLineItemId', $lineItemId))->addAssociation('files')->setLimit(1),
            $context
        )->getEntities()->first();
        if (!$artwork instanceof ProbaArtworkEntity) {
            return [];
        }
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('artworkId', $artwork->getId()))
            ->addFilter(new NotFilter(NotFilter::CONNECTION_AND, [new EqualsFilter('status', HandoverRules::STATUS_SUPERSEDED)]))
            ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING))
            ->setLimit(1);
        $handover = $this->handoverRepository->search($criteria, $context)->getEntities()->first();
        if (!$handover instanceof ProbaHandoverEntity) {
            return [];
        }
        $version = $artwork->getFiles()?->get($handover->getArtworkFileId());
        $extra = ['handoverId' => $handover->getId(), 'versionId' => $handover->getArtworkFileId(),
            'versionNumber' => $version?->getVersionNumber(), 'target' => $handover->getTarget(), 'fileMode' => $handover->getFileMode()];
        if ($version instanceof ProbaArtworkFileEntity) {
            // Übergabe 1.8: dieselben Einträge wie in proba.artwork.released (part, internalName, kind)
            $base = $this->numbers->forArtwork($artwork);
            $files = HandoverRules::eventFiles(array_map(static fn (array $f): array => $f + ['path' => null, 'sha256' => null], $handover->getFiles() ?? []), $version->getVersionNumber(), $version->getPageCount(), $version->getDistribution() ?? [], $version->getAnswers() ?? [], $base);

            return array_map(static fn (array $f, array $raw): array => $f + ['documentId' => $raw['documentId'] ?? null] + $extra, $files, $handover->getFiles() ?? []);
        }

        return array_map(static fn (array $f): array => [
            'name' => $f['name'], 'kind' => $f['kind'] ?? 'artwork', 'part' => $f['part'] ?? null, 'internalName' => $f['internalName'] ?? null,
            'archiveFileId' => $f['archiveFileId'] ?? null, 'path' => $f['path'], 'sha256' => $f['sha256'] ?? null,
            'documentId' => $f['documentId'] ?? null, 'pageCount' => null, 'distribution' => [], 'answers' => [], 'preview' => null,
        ] + $extra, $handover->getFiles() ?? []);
    }

    /**
     * Druckdaten für eine Lieferantenbestellung, die gerade gebildet wird (uebergabe.md 1.7, SupplierOrderBuiltEvent):
     * Dateien der Übergaben an diesen Lieferanten (Link aktiv) und Hinweise für Positionen, deren Druckdaten noch
     * nicht übergeben sind. Legt nichts an und ändert nichts (das Ereignis kommt auch bei der Vorschau).
     *
     * @param list<string> $lineItemIds Positionen der Bestellung (order_line_item.id)
     *
     * @return array{files: list<array{name: string, url: string}>, pending: list<string>, handoverIds: list<string>}
     */
    public function orderArtwork(string $supplierId, OrderEntity $order, array $lineItemIds, Context $context): array
    {
        $result = ['files' => [], 'pending' => [], 'handoverIds' => []];
        $lineItemIds = array_values(array_filter($lineItemIds, static fn ($id): bool => \is_string($id) && Uuid::isValid($id)));
        if ($lineItemIds === [] || !Uuid::isValid($supplierId)) {
            return $result;
        }
        $artworks = $this->artworkRepository->search(
            (new Criteria())->addFilter(new EqualsAnyFilter('orderLineItemId', $lineItemIds))->addAssociation('orderLineItem'),
            $context
        )->getEntities();
        if ($artworks->count() === 0) {
            return $result;
        }
        $handovers = $this->handoverRepository->search(
            (new Criteria())
                ->addFilter(new EqualsAnyFilter('artworkId', array_values($artworks->getIds())))
                ->addFilter(new EqualsFilter('target', HandoverRules::TARGET_SUPPLIER))
                ->addFilter(new NotFilter(NotFilter::CONNECTION_AND, [new EqualsFilter('status', HandoverRules::STATUS_SUPERSEDED)]))
                ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING)),
            $context
        )->getEntities();

        // Reihenfolge wie in der Bestellung
        $byLine = [];
        foreach ($artworks as $artwork) {
            $byLine[$artwork->getOrderLineItemId()] = $artwork;
        }
        foreach ($lineItemIds as $lineItemId) {
            $artwork = $byLine[$lineItemId] ?? null;
            if (!$artwork instanceof ProbaArtworkEntity) {
                continue; // Position ohne Druckdaten
            }
            $attached = null;
            foreach ($handovers as $handover) {
                if ($handover->getArtworkId() === $artwork->getId()
                    && OrderAttachmentRules::attachable($handover->getSupplierId(), $supplierId, $handover->getStatus(), $handover->getLinkExpiresAt())) {
                    $attached = $handover;
                    break;
                }
            }
            $token = $attached !== null ? $this->vault->decrypt($attached->getLinkToken()) : null;
            $url = $token !== null ? $this->workflow->shopUrl($order, self::DOWNLOAD_PATH . $token, $context) : null;
            if ($attached === null || $url === null) {
                $result['pending'][] = OrderAttachmentRules::pendingLine((int) $artwork->getOrderLineItem()?->getPosition(), (string) $artwork->getOrderLineItem()?->getLabel());
                continue;
            }
            array_push($result['files'], ...OrderAttachmentRules::files($attached->getFiles() ?? [], $url));
            $result['handoverIds'][] = $attached->getId();
        }

        return $result;
    }

    /**
     * Lieferantenbestellung wirklich gesendet (`lieferlotse.supplier_order.sent`): an den Übergaben, deren Links in
     * artworkFiles stehen, `orderAttachment` vermerken und `handover.order_attached` protokollieren.
     *
     * @param list<string> $tokens aus OrderAttachmentRules::tokens()
     *
     * @return int Anzahl vermerkter Übergaben
     */
    public function markOrderAttached(array $tokens, string $supplierOrderNumber, Context $context): int
    {
        if ($tokens === []) {
            return 0;
        }

        return $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($tokens, $supplierOrderNumber): int {
            $handovers = $this->handoverRepository->search(
                (new Criteria())->addFilter(new EqualsAnyFilter('linkTokenHash', array_map(static fn (string $t): string => hash('sha256', $t), $tokens))),
                $c
            )->getEntities();
            $attachment = OrderAttachmentRules::attachment($supplierOrderNumber, new \DateTimeImmutable());
            $count = 0;
            foreach ($handovers as $handover) {
                $result = $handover->getResult() ?? [];
                $result['orderAttachment'] = $attachment;
                $this->handoverRepository->update([['id' => $handover->getId(), 'result' => $result]], $c);
                try {
                    $artwork = $this->workflow->load($handover->getArtworkId(), $c);
                    $this->log($artwork, 'handover.order_attached', ['handoverId' => $handover->getId(), 'supplierId' => $handover->getSupplierId()] + $attachment,
                        ProbaTexts::get('handover.order_attached', 'de-DE', ['number' => $supplierOrderNumber]), null, $c);
                } catch (\Throwable $e) {
                    $this->logger->error('Proba: Lieferantenbestellung an der Übergabe nicht protokolliert', ['handoverId' => $handover->getId(), 'error' => $e->getMessage()]);
                }
                ++$count;
            }

            return $count;
        });
    }

    /**
     * Neue Version bzw. Datentausch: bisherige Übergaben ersetzt, ihre Links gesperrt (L6).
     */
    public function supersedeForArtwork(string $artworkId, Context $context): int
    {
        return $this->supersedeActive($artworkId, null, $context);
    }

    /**
     * @param list<array<string, mixed>> $files
     */
    private function send(string $handoverId, ProbaArtworkEntity $artwork, string $supplierId, array $files, ?string $downloadUrl, ?string $interfaceId, ?string $userId, Context $context, bool $resend = false): void
    {
        $order = $artwork->getOrder();
        if ($this->supplierArtworkService === null || !method_exists($this->supplierArtworkService, 'send') || $order === null) {
            $this->handoverRepository->update([[
                'id' => $handoverId, 'status' => HandoverRules::STATUS_PREPARED, 'channel' => HandoverRules::CHANNEL_MANUAL,
                'result' => ['success' => false, 'manual' => true, 'message' => ProbaTexts::get('handover.no_lieferlotse', 'de-DE')],
            ]], $context);
            $this->log($artwork, 'handover.manual', ['handoverId' => $handoverId], 'Ohne LieferLotse: von Hand übergeben', $userId, $context);

            return;
        }

        $payload = array_map(static fn (array $f): array => [
            'name' => (string) $f['name'], 'path' => $f['path'] ?? null,
            'url' => $downloadUrl !== null ? $downloadUrl . '/' . rawurlencode((string) $f['name']) : null, 'sha256' => $f['sha256'] ?? null,
            // Übergabe 1.8: Art, Teil und interner Name je Datei (LieferLotse ignoriert unbekannte Schlüssel)
            'kind' => (string) ($f['kind'] ?? 'artwork'), 'part' => $f['part'] ?? null, 'internalName' => $f['internalName'] ?? null,
        ], $files);
        $replacesPrevious = !$resend && $this->replacesPrevious($artwork->getId(), $handoverId, $supplierId, $context);
        try {
            // replacesPrevious ab LieferLotse 0.15.0; ältere Fassungen ignorieren das zusätzliche Argument
            $transport = $this->supplierArtworkService->send($supplierId, $order->getId(), $payload, $interfaceId, $context, $handoverId, $replacesPrevious);
            $result = [
                'success' => (bool) ($transport->success ?? false),
                'message' => (string) ($transport->message ?? ''),
                'details' => \is_array($transport->details ?? null) ? $transport->details : [],
            ];
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Versand über den LieferLotse fehlgeschlagen', ['handoverId' => $handoverId, 'error' => $e->getMessage()]);
            $result = ['success' => false, 'message' => mb_substr($e->getMessage(), 0, 500), 'details' => []];
        }

        $previous = $this->loadHandover($handoverId, $context)?->getResult()['orderAttachment'] ?? null;
        if (\is_array($previous)) {
            $result['orderAttachment'] = $previous; // erneutes Senden: Vermerk der Lieferantenbestellung bleibt
        }
        $status = HandoverRules::statusAfterSend($result);
        $channel = HandoverRules::channel(\is_string($result['details']['channel'] ?? null) ? $result['details']['channel'] : null);
        $usedInterface = \is_string($result['details']['interfaceId'] ?? null) && Uuid::isValid($result['details']['interfaceId']) ? $result['details']['interfaceId'] : $interfaceId;
        $this->handoverRepository->update([[
            'id' => $handoverId, 'status' => $status, 'channel' => mb_substr($channel, 0, 32), 'interfaceId' => $usedInterface,
            'result' => $result, 'sentAt' => $result['success'] ? (new \DateTimeImmutable())->format(\DATE_ATOM) : null,
        ]], $context);
        $this->log($artwork, $result['success'] ? 'handover.sent' : 'handover.failed', ['handoverId' => $handoverId, 'channel' => $channel, 'interfaceId' => $usedInterface, 'replacesPrevious' => $replacesPrevious], $result['message'], $userId, $context);

        $values = $this->values($artwork) + ['handoverId' => $handoverId, 'supplierId' => $supplierId, 'channel' => $channel, 'message' => $result['message'], 'downloadUrl' => $downloadUrl];
        $this->dispatch($result['success'] ? new ArtworkHandoverSentEvent($order, $values, $context) : new ArtworkHandoverFailedEvent($order, $values, $context));
    }

    /**
     * Hat die Position schon einmal eine andere Version an diesen Lieferanten übergeben (ersetzte Übergaben)?
     */
    private function replacesPrevious(string $artworkId, string $handoverId, string $supplierId, Context $context): bool
    {
        $current = $this->loadHandover($handoverId, $context);
        if ($current === null) {
            return false;
        }
        $earlier = $this->handoverRepository->search(
            (new Criteria())
                ->addFilter(new EqualsFilter('artworkId', $artworkId))
                ->addFilter(new EqualsFilter('target', HandoverRules::TARGET_SUPPLIER))
                ->addFilter(new EqualsFilter('status', HandoverRules::STATUS_SUPERSEDED)),
            $context
        )->getEntities();
        $list = [];
        foreach ($earlier as $handover) {
            if ($handover->getId() !== $handoverId) {
                $list[] = ['supplierId' => $handover->getSupplierId(), 'artworkFileId' => $handover->getArtworkFileId()];
            }
        }

        return OrderAttachmentRules::replacesPrevious($list, $supplierId, $current->getArtworkFileId());
    }

    /**
     * Auftragsblatt erzeugen (Shopware-Dokument), ins Übergabe-Verzeichnis legen und als Datei `job_sheet` anhängen.
     *
     * @param list<array<string, mixed>> $files
     *
     * @return list<array<string, mixed>>
     */
    private function addJobSheet(string $handoverId, ProbaArtworkEntity $artwork, array $files, ?string $userId, Context $context): array
    {
        if ($this->jobSheets === null) {
            return $files;
        }
        $name = JobSheetData::fileName($this->numbers->forArtwork($artwork)); // „270001 - 1_Auftragsblatt.pdf“ (Übergabe 1.8)
        try {
            $sheet = $this->jobSheets->generate($handoverId, $artwork->getOrderId(), $context);
            $path = self::DIR . $handoverId . '/' . $name;
            $this->privateFilesystem->write($path, $sheet['content']);
            $files[] = [
                'name' => $name, 'path' => $path, 'sha256' => hash('sha256', $sheet['content']), 'size' => \strlen($sheet['content']),
                'mimeType' => 'application/pdf', 'kind' => 'job_sheet', 'archiveFileId' => null, 'documentId' => $sheet['documentId'],
                'part' => null, 'internalName' => $this->numbers->forArtwork($artwork) . ArtworkNaming::JOB_SHEET_SUFFIX,
            ];
            $jobSheet = ['documentId' => $sheet['documentId'], 'documentNumber' => $sheet['documentNumber'], 'deepLinkCode' => $sheet['deepLinkCode'], 'fileName' => $name, 'error' => null];
            $this->log($artwork, 'handover.job_sheet', ['handoverId' => $handoverId, 'documentId' => $sheet['documentId'], 'documentNumber' => $sheet['documentNumber']], null, $userId, $context);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Auftragsblatt nicht erzeugt', ['handoverId' => $handoverId, 'error' => $e->getMessage()]);
            $jobSheet = ['documentId' => null, 'documentNumber' => null, 'deepLinkCode' => null, 'fileName' => null, 'error' => mb_substr($e->getMessage(), 0, 500)];
            $this->log($artwork, 'handover.job_sheet_failed', ['handoverId' => $handoverId], mb_substr($e->getMessage(), 0, 500), $userId, $context);
        }
        $this->handoverRepository->update([['id' => $handoverId, 'files' => $files, 'jobSheet' => $jobSheet]], $context);

        return $files;
    }

    /**
     * Datei der Version ins Übergabe-Verzeichnis kopieren, einheitlich benannt (Übergabe 1.8): `<baseNumber>.<Endung>`;
     * bei `fileMode` parts die Originale der Teile als `<baseNumber>_a.pdf`, `_b` … (alle in einem Paket).
     *
     * @return list<array<string, mixed>>
     */
    private function package(ProbaArtworkEntity $artwork, ProbaArtworkFileEntity $file, string $handoverId, ?string $fileMode = null): array
    {
        $base = $this->numbers->forArtwork($artwork);
        $parts = $fileMode === HandoverRules::FILE_MODE_PARTS ? ($file->getParts() ?? []) : [];
        $sources = $parts !== []
            ? array_map(static fn (array $p): array => ['path' => (string) ($p['storagePath'] ?? ''), 'part' => (string) $p['key'], 'fileName' => (string) ($p['fileName'] ?? ''),
                'type' => $p['type'] ?? 'pdf', 'mimeType' => $p['mimeType'] ?? null, 'sha256' => $p['sha256'] ?? null, 'size' => (int) ($p['size'] ?? 0),
                'pageCount' => $p['pageCount'] ?? null, 'uploadId' => $p['uploadId'] ?? null], $parts)
            : [['path' => (string) $file->getStoragePath(), 'part' => null, 'fileName' => $file->getFileName(), 'type' => $file->getType(), 'mimeType' => $file->getMimeType(),
                'sha256' => $file->getSha256(), 'size' => $file->getSize(), 'pageCount' => $file->getPageCount(), 'uploadId' => null]];
        $result = [];
        foreach ($sources as $source) {
            if ($source['path'] === '' || !$this->privateFilesystem->fileExists($source['path'])) {
                throw new WorkflowException(409, 'PROBA__HANDOVER_FILE_MISSING', 'handover.file_missing', [], ['artworkId' => $artwork->getId()]);
            }
        }
        foreach ($sources as $source) {
            // ab Übergabe 1.8 ohne Version und Präfix (p24-2 a); Teil nur bei fileMode parts
            $name = HandoverRules::fileName($base, $source['part'], ArtworkNaming::extension($source['fileName'], \is_string($source['type']) ? $source['type'] : null));
            $path = self::DIR . $handoverId . '/' . $name;
            $this->privateFilesystem->copy($source['path'], $path);
            $result[] = [
                'name' => $name, 'path' => $path, 'sha256' => $source['sha256'], 'size' => $source['size'],
                'mimeType' => FileMime::resolve(\is_string($source['type']) ? $source['type'] : null, $source['mimeType']),
                'kind' => 'artwork', 'archiveFileId' => null, 'part' => $source['part'],
                'internalName' => ArtworkNaming::internalName($base, $file->getVersionNumber(), $source['part']),
                'pageCount' => $source['pageCount'], 'uploadId' => $source['uploadId'],
            ];
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $files
     *
     * @return array{stream: resource, name: string, mimeType: string, size: int|null}
     */
    private function zip(array $files, ProbaHandoverEntity $handover): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ld-proba-zip-');
        $zip = new \ZipArchive();
        if ($tmp === false || $zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            throw new WorkflowException(500, 'PROBA__ZIP_FAILED', 'handover.link_invalid');
        }
        $temps = [];
        foreach ($files as $file) {
            $part = (string) tempnam(sys_get_temp_dir(), 'ld-proba-part-');
            $out = fopen($part, 'wb');
            $in = $this->privateFilesystem->readStream($file['path']);
            if ($out !== false) {
                stream_copy_to_stream($in, $out);
                fclose($out);
            }
            fclose($in);
            $zip->addFile($part, (string) $file['name']);
            $temps[] = $part;
        }
        $zip->close();
        foreach ($temps as $part) {
            @unlink($part);
        }
        $stream = fopen($tmp, 'rb');
        $size = filesize($tmp);
        @unlink($tmp); // unter Linux bleibt die offene Datei lesbar

        return ['stream' => $stream, 'name' => 'druckdaten_' . substr($handover->getId(), 0, 8) . '.zip', 'mimeType' => 'application/zip', 'size' => $size !== false ? $size : null];
    }

    /**
     * @param array<string, mixed>|null $manual
     *
     * @return array<string, mixed>
     */
    private function resolveTarget(ProbaArtworkEntity $artwork, Context $context, ?array $manual): array
    {
        $ordo = null;
        if ($this->positionTargetProvider !== null && method_exists($this->positionTargetProvider, 'forLineItem')) {
            try {
                $row = $this->positionTargetProvider->forLineItem($artwork->getOrderLineItemId(), $context);
                $ordo = \is_array($row) ? $row : null;
            } catch (\Throwable $e) {
                $this->logger->warning('Proba: Ziel aus Ordo nicht lesbar', ['artworkId' => $artwork->getId(), 'error' => $e->getMessage()]);
            }
        }
        $materialId = $artwork->getTarget()['materialId'] ?? null;
        $suppliers = null;
        $hasSuppliers = $this->materialSupplierProvider !== null && method_exists($this->materialSupplierProvider, 'forMaterial');
        if ($hasSuppliers && \is_string($materialId) && $materialId !== '') {
            try {
                $suppliers = $this->materialSupplierProvider->forMaterial($materialId);
            } catch (\Throwable $e) {
                $this->logger->warning('Proba: Lieferanten des Materials nicht lesbar', ['materialId' => $materialId, 'error' => $e->getMessage()]);
            }
        }

        return HandoverRules::target($this->positionTargetProvider !== null, $ordo, $hasSuppliers, \is_array($suppliers) ? $suppliers : null, $manual);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function interfaces(string $supplierId, Context $context): array
    {
        if ($this->supplierArtworkService === null || !method_exists($this->supplierArtworkService, 'interfacesFor')) {
            return [];
        }
        try {
            $list = $this->supplierArtworkService->interfacesFor($supplierId, $context);

            return \is_array($list) ? array_values($list) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private function supersedeActive(string $artworkId, ?string $byId, Context $context): int
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('artworkId', $artworkId))
            ->addFilter(new NotFilter(NotFilter::CONNECTION_AND, [new EqualsFilter('status', HandoverRules::STATUS_SUPERSEDED)]));
        $ids = $this->handoverRepository->searchIds($criteria, $context)->getIds();
        if ($ids === []) {
            return 0;
        }
        $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $this->handoverRepository->update(array_map(static fn ($id): array => [
            'id' => $id, 'status' => HandoverRules::STATUS_SUPERSEDED, 'supersededAt' => $now, 'supersededById' => $byId, 'linkTokenHash' => null, 'linkToken' => null,
        ], array_values($ids)), $context);

        return \count($ids);
    }

    private function loadHandover(string $handoverId, Context $context): ?ProbaHandoverEntity
    {
        $handover = $this->handoverRepository->search(new Criteria([$handoverId]), $context)->getEntities()->first();

        return $handover instanceof ProbaHandoverEntity ? $handover : null;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Übergabe in der Form der Admin-API 0.2 (`handovers[]` der Akte).
     *
     * @return array<string, mixed>
     */
    private function toArray(?ProbaHandoverEntity $handover, ?ProbaArtworkEntity $artwork, Context $context, ?string $downloadUrl): array
    {
        if ($handover === null) {
            return [];
        }
        $linkActive = HandoverRules::linkUsable($handover->getStatus(), $handover->getLinkExpiresAt());
        if ($downloadUrl === null && $linkActive && $artwork?->getOrder() !== null) {
            $token = $this->vault->decrypt($handover->getLinkToken());
            $downloadUrl = $token !== null ? $this->workflow->shopUrl($artwork->getOrder(), self::DOWNLOAD_PATH . $token, $context) : null;
        }
        $result = $handover->getResult() ?? [];
        $details = \is_array($result['details'] ?? null) ? $result['details'] : [];

        return [
            'id' => $handover->getId(),
            'versionId' => $handover->getArtworkFileId(),
            'versionNumber' => $artwork?->getFiles()?->get($handover->getArtworkFileId())?->getVersionNumber()
                ?? ($artwork?->getCurrentFile()?->getId() === $handover->getArtworkFileId() ? $artwork?->getCurrentFile()?->getVersionNumber() : null),
            'target' => $handover->getTarget(),
            'supplierId' => $handover->getSupplierId(),
            'supplierName' => $handover->getSupplierName(),
            'source' => $handover->getTargetSource(),
            'channel' => HandoverRules::channel($handover->getChannel()),
            'interfaceId' => $handover->getInterfaceId(),
            'interfaceName' => \is_string($details['interfaceName'] ?? null) ? $details['interfaceName'] : null,
            'status' => $handover->getStatus(),
            'message' => \is_string($result['message'] ?? null) && $result['message'] !== '' ? $result['message'] : null,
            'success' => isset($result['success']) ? (bool) $result['success'] : null,
            'downloadUrl' => $linkActive ? $downloadUrl : null,
            'linkExpiresAt' => $handover->getLinkExpiresAt()?->format(\DATE_ATOM),
            'linkActive' => $linkActive,
            'downloadCount' => $handover->getDownloadCount(),
            'files' => array_map(static fn (array $f): array => [
                'name' => (string) ($f['name'] ?? ''), 'sha256' => (string) ($f['sha256'] ?? ''), 'kind' => (string) ($f['kind'] ?? 'artwork'),
                'archiveFileId' => $f['archiveFileId'] ?? null, 'archiveDeleted' => (bool) ($f['archiveDeleted'] ?? false),
                'part' => \is_string($f['part'] ?? null) ? $f['part'] : null, // Admin-API 0.13
            ], $handover->getFiles() ?? []),
            'fileMode' => $handover->getFileMode(),
            'jobSheet' => $handover->getJobSheet(),
            'orderAttachment' => \is_array($result['orderAttachment'] ?? null) && \is_string($result['orderAttachment']['sentAt'] ?? null) ? [
                'supplierOrderNumber' => (string) ($result['orderAttachment']['supplierOrderNumber'] ?? ''),
                'sentAt' => $result['orderAttachment']['sentAt'],
            ] : null,
            'user' => $this->firstName($handover->getUserId(), $context),
            'createdAt' => $handover->getCreatedAt()?->format(\DATE_ATOM),
            'sentAt' => $handover->getSentAt()?->format(\DATE_ATOM),
            'downloadedAt' => $handover->getDownloadedAt()?->format(\DATE_ATOM),
            'supersededAt' => $handover->getSupersededAt()?->format(\DATE_ATOM),
        ];
    }

    /**
     * Ist für die Position eine Übergabe offen, die sich erneut senden lässt (allowedActions resend)?
     */
    public function resendable(string $artworkId, Context $context): bool
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('artworkId', $artworkId))
            ->addFilter(new EqualsFilter('target', HandoverRules::TARGET_SUPPLIER))
            ->addFilter(new NotFilter(NotFilter::CONNECTION_AND, [new EqualsFilter('status', HandoverRules::STATUS_SUPERSEDED)]))
            ->setLimit(1);

        return $this->handoverRepository->searchIds($criteria, $context)->getTotal() > 0;
    }

    /** @var array<string, string|null> */
    private array $firstNames = [];

    private function firstName(?string $userId, Context $context): ?string
    {
        if ($userId === null) {
            return null;
        }
        if (!\array_key_exists($userId, $this->firstNames)) {
            $user = $this->userRepository->search(new Criteria([$userId]), $context)->getEntities()->first();
            $name = $user !== null ? trim((string) $user->getFirstName()) : '';
            $this->firstNames[$userId] = $name !== '' ? $name : null;
        }

        return $this->firstNames[$userId];
    }

    private function linkDays(): int
    {
        $days = $this->config->getInt(self::CONFIG_LINK_DAYS);

        return $days > 0 ? min($days, 365) : HandoverRules::LINK_DAYS;
    }

    /**
     * @return array<string, mixed>
     */
    private function values(ProbaArtworkEntity $artwork): array
    {
        return [
            'id' => $artwork->getId(),
            'status' => $artwork->getStatus(),
            'delivery' => $artwork->getDelivery(),
            'lineItemId' => $artwork->getOrderLineItemId(),
            'lineItemLabel' => $artwork->getOrderLineItem()?->getLabel(),
            'fileName' => $artwork->getCurrentFile()?->getFileName(),
        ];
    }

    /**
     * @param array<string, mixed> $new
     */
    private function log(ProbaArtworkEntity $artwork, string $action, array $new, ?string $reason, ?string $userId, Context $context): void
    {
        try {
            $this->logRepository->create([[
                'artworkId' => $artwork->getId(), 'artworkFileId' => $artwork->getCurrentFileId(), 'action' => $action,
                'newValue' => $new, 'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : null,
                'actorType' => $userId !== null ? LogActor::USER : LogActor::SYSTEM, 'userId' => $userId,
            ]], $context);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Protokoll der Übergabe fehlgeschlagen', ['artworkId' => $artwork->getId(), 'error' => $e->getMessage()]);
        }
    }

    private function dispatch(AbstractArtworkFlowEvent $event): void
    {
        try {
            $this->dispatcher->dispatch($event, $event->getName());
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Ereignis der Übergabe fehlgeschlagen', ['event' => $event->getName(), 'error' => $e->getMessage()]);
        }
    }

    private static function userId(Context $context): ?string
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource ? $source->getUserId() : null;
    }
}
