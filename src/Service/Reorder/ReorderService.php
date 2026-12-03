<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Reorder;

use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkCollection;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileSource;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileStatus;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileEntity;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkReusedEvent;
use Lohndruckerei\Proba\Service\LogWriter;
use Lohndruckerei\Proba\Service\Order\OrderArtworkService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkWorkflowService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Nachbestellung mit übernommenen Druckdaten (KONZEPT Q49, INTEGRATION.md „Nachbestellung“).
 *
 * Für jede neue Position mit Wahl `reuse` kopiert Proba die aktuelle Version der freigegebenen Quellposition als neue
 * Version (Quelle `reorder`, gleicher Dateiname und sha256). Gleiche Sollwerte → `approved`, sonst `manual_review`.
 * Hinweis an der Position (`reuse`), Protokoll `artwork.reused`, Ereignis `proba.artwork.reused`, danach
 * `status_changed` mit reason `reorder_reused`. Ohne freigegebene Quelle bleibt die Position, wie sie ist
 * (`reuse.withoutData`, Protokoll `artwork.reorder_without_data`). Läuft je Position nur einmal.
 */
class ReorderService
{
    private const DIR = 'ld-proba/artwork/';

    /**
     * @param EntityRepository<ProbaArtworkCollection> $artworkRepository
     */
    public function __construct(
        private readonly EntityRepository $artworkRepository,
        private readonly EntityRepository $artworkFileRepository,
        private readonly FilesystemOperator $privateFilesystem,
        private readonly ArtworkWorkflowService $workflow,
        private readonly LogWriter $logs,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, string> $mapping neue → alte Bestellposition (nur Wahl `reuse`)
     * @param array<string, mixed>  $meta    eventId, actor (customerId), occurredAt aus dem Ereignis des Partnerportals
     *
     * @return array<string, string> je neuer Position: reused, without_data, skipped
     */
    public function reuse(array $mapping, array $meta, Context $context): array
    {
        if ($mapping === []) {
            return [];
        }
        $artworks = $this->byLineItem(array_merge(array_keys($mapping), array_values($mapping)), $context);
        $result = [];
        foreach ($mapping as $newLineItemId => $oldLineItemId) {
            $target = $artworks[$newLineItemId] ?? null;
            $source = $artworks[$oldLineItemId] ?? null;
            if (!$target instanceof ProbaArtworkEntity || $target->getReuse() !== null || !ReuseRules::targetOpen($target->getStatus())) {
                $result[$newLineItemId] = 'skipped';
                continue;
            }
            try {
                $result[$newLineItemId] = $source instanceof ProbaArtworkEntity && ReuseRules::sourceUsable($source->getStatus(), $source->getCurrentFileId())
                    ? $this->copy($source, $target, $meta, $context)
                    : $this->withoutData($source, $target, $oldLineItemId, $meta, $context);
            } catch (\Throwable $e) {
                $this->logger->error('Proba: Druckdaten der Nachbestellung nicht übernommen', ['lineItemId' => $newLineItemId, 'error' => $e->getMessage()]);
                $result[$newLineItemId] = 'skipped';
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function copy(ProbaArtworkEntity $source, ProbaArtworkEntity $target, array $meta, Context $context): string
    {
        $file = $source->getFiles()?->get((string) $source->getCurrentFileId());
        if (!$file instanceof ProbaArtworkFileEntity || $file->getStoragePath() === null) {
            return $this->withoutData($source, $target, $source->getOrderLineItemId(), $meta, $context);
        }
        $changed = ReuseRules::changed($source->getTarget(), $target->getTarget());
        $status = ReuseRules::status($changed);
        $fileId = Uuid::randomHex();
        $path = self::DIR . $target->getId() . '/' . $fileId;
        $this->privateFilesystem->copy($file->getStoragePath(), $path);

        $versionNumber = 1;
        foreach ($target->getFiles() ?? [] as $existing) {
            $versionNumber = max($versionNumber, $existing->getVersionNumber() + 1);
        }
        $quickCheck = $file->getQuickCheck() ?? [];
        $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $reuse = [
            'sourceOrderId' => $source->getOrderId(),
            'sourceOrderNumber' => (string) $source->getOrder()?->getOrderNumber(),
            'sourceLineItemId' => $source->getOrderLineItemId(),
            'sourcePosition' => $source->getOrderLineItem()?->getPosition(),
            'sourceArtworkId' => $source->getId(),
            'sourceVersionId' => $file->getId(),
            'sourceVersionNumber' => $file->getVersionNumber(),
            'fileName' => $file->getFileName(),
            'sameTarget' => $changed === [],
            'changed' => $changed,
            'reusedAt' => $now,
            'portalEventId' => isset($meta['eventId']) && \is_string($meta['eventId']) ? $meta['eventId'] : null,
        ];

        $this->artworkFileRepository->create([[
            'id' => $fileId,
            'artworkId' => $target->getId(),
            'versionNumber' => $versionNumber,
            'status' => ArtworkFileStatus::CURRENT,
            'source' => ArtworkFileSource::REORDER,
            'customerId' => self::customerId($meta),
            'fileName' => $file->getFileName(),
            'size' => $file->getSize(),
            'mimeType' => $file->getMimeType(),
            'sha256' => $file->getSha256(),
            'type' => $file->getType(),
            'storagePath' => $path,
            'pageCount' => $file->getPageCount(),
            'colorSpace' => $file->getColorSpace(),
            'analysis' => $file->getAnalysis(),
            'quickCheck' => $quickCheck,
            'quickCheckStatus' => $file->getQuickCheckStatus(),
            'distribution' => $file->getDistribution(),
            'answers' => $file->getAnswers(),
            'checkItems' => OrderArtworkService::checkItems($quickCheck, $file->getAnalysis()['manualItems'] ?? []),
        ]], $context);
        $this->artworkRepository->update([[
            'id' => $target->getId(), 'currentFileId' => $fileId, 'receivedAt' => $now, 'reuse' => $reuse,
            'cutContourColor' => $target->getCutContourColor() ?? $source->getCutContourColor(),
        ]], $context);
        $target->setCurrentFileId($fileId);
        $target->setReuse($reuse);

        $this->log($target, $fileId, 'artwork.reused', $reuse, $meta, $context);

        $order = $target->getOrder();
        if ($order !== null) {
            $this->dispatcher->dispatch(new ArtworkReusedEvent($order, [
                'id' => $target->getId(), 'status' => $status, 'orderId' => $target->getOrderId(),
                'lineItemId' => $target->getOrderLineItemId(), 'lineItemLabel' => $target->getOrderLineItem()?->getLabel(),
                'versionId' => $fileId, 'versionNumber' => $versionNumber, 'fileName' => $file->getFileName(), 'archiveFileId' => null,
                'reuse' => array_diff_key($reuse, ['portalEventId' => true, 'reusedAt' => true, 'fileName' => true, 'sourcePosition' => true]),
                'portalEventId' => $reuse['portalEventId'],
                'actorType' => self::customerId($meta) !== null ? LogActor::CUSTOMER : LogActor::SYSTEM,
                'actor' => self::customerId($meta) ?? 'system',
                'occurredAt' => $now,
            ], $context), ArtworkReusedEvent::EVENT_NAME);
        }
        $this->workflow->setStatus($target, $status, ReuseRules::REASON, $context, self::customerId($meta));

        return 'reused';
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function withoutData(?ProbaArtworkEntity $source, ProbaArtworkEntity $target, string $oldLineItemId, array $meta, Context $context): string
    {
        $reuse = [
            'withoutData' => true,
            'sourceOrderNumber' => (string) $source?->getOrder()?->getOrderNumber(),
            'sourceLineItemId' => $oldLineItemId,
            'portalEventId' => isset($meta['eventId']) && \is_string($meta['eventId']) ? $meta['eventId'] : null,
        ];
        $this->artworkRepository->update([['id' => $target->getId(), 'reuse' => $reuse]], $context);
        $target->setReuse($reuse);
        $this->log($target, null, 'artwork.reorder_without_data', $reuse + ['sourceStatus' => $source?->getStatus()], $meta, $context);

        return 'without_data';
    }

    /**
     * @param array<string, mixed> $value
     * @param array<string, mixed> $meta
     */
    private function log(ProbaArtworkEntity $artwork, ?string $fileId, string $action, array $value, array $meta, Context $context): void
    {
        $customerId = self::customerId($meta);
        $this->logs->write($context, [
            'artworkId' => $artwork->getId(),
            'artworkFileId' => $fileId,
            'action' => $action,
            'newValue' => $value + ['channel' => 'portal'],
            'reason' => ReuseRules::REASON,
            'actorType' => $customerId !== null ? LogActor::CUSTOMER : LogActor::SYSTEM,
            'customerId' => $customerId,
        ]);
    }

    /**
     * @param list<string> $lineItemIds
     *
     * @return array<string, ProbaArtworkEntity>
     */
    private function byLineItem(array $lineItemIds, Context $context): array
    {
        $criteria = (new Criteria())->addFilter(new EqualsAnyFilter('orderLineItemId', array_values(array_unique($lineItemIds))));
        $criteria->addAssociation('order.orderCustomer');
        $criteria->addAssociation('orderLineItem');
        $criteria->addAssociation('files');
        $list = [];
        foreach ($this->artworkRepository->search($criteria, $context)->getEntities() as $artwork) {
            /** @var ProbaArtworkEntity $artwork */
            $list[$artwork->getOrderLineItemId()] = $artwork;
        }

        return $list;
    }

    /**
     * @param array<string, mixed> $meta
     */
    private static function customerId(array $meta): ?string
    {
        $actor = $meta['actor'] ?? null;

        return \is_string($actor) && Uuid::isValid($actor) ? $actor : null;
    }
}
