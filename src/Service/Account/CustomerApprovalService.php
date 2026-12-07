<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Account;

use Lohndruckerei\Proba\Service\Upload\FileMime;
use Lohndruckerei\Proba\Core\Content\Approval\ProbaApprovalEntity;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Service\Upload\UploadException;
use Lohndruckerei\Proba\Service\Workflow\ApprovalRules;
use Lohndruckerei\Proba\Service\Workflow\ApprovalService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkQueryService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkWorkflowService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Freigaben für Geschäftskunden nach Freigabe-ID (INTEGRATION.md 3.1, Partnerportal): nur Bestellungen der
 * übergebenen Kunden (CustomerScope, dieselbe Prüfung wie im Kundenkonto), sonst „nicht gefunden“. Rechte, Bereich und
 * Firmenkonto prüft der Aufrufer. Logik, Protokoll (Weg `portal`) und Ereignisse wie beim Mail-Link (ApprovalService).
 */
class CustomerApprovalService
{
    public const STATE_FILTERS = ['open', 'decided', 'all'];
    private const MAX_LIMIT = 100;
    private const DEFAULT_LIMIT = 25;
    private const MAX_SCAN = 1000;

    public function __construct(
        private readonly EntityRepository $approvalRepository,
        private readonly ApprovalService $approvals,
        private readonly ArtworkWorkflowService $workflow,
        private readonly ArtworkQueryService $query,
    ) {
    }

    /**
     * Offene und zuletzt entschiedene Freigaben der Kunden; je Position nur der jüngste Korrekturabzug.
     *
     * @param array<mixed>         $customerIds
     * @param array<string, mixed> $filter state open|decided|all, page, limit
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, limit: int}
     */
    public function list(array $customerIds, array $filter, Context $context): array
    {
        $ids = CustomerScope::ids($customerIds);
        $state = \in_array($filter['state'] ?? null, self::STATE_FILTERS, true) ? $filter['state'] : 'open';
        $page = max(1, (int) ($filter['page'] ?? 1));
        $limit = max(1, min(self::MAX_LIMIT, (int) ($filter['limit'] ?? self::DEFAULT_LIMIT)));
        if ($ids === []) {
            return ['items' => [], 'total' => 0, 'page' => $page, 'limit' => $limit];
        }

        $criteria = (new Criteria())
            ->addFilter(CustomerScope::filter($ids, 'artwork.order'))
            ->addAssociation('artwork.order')
            ->addAssociation('artwork.orderLineItem')
            ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING))
            ->setLimit(self::MAX_SCAN);
        $rows = [];
        $seen = [];
        foreach ($this->approvalRepository->search($criteria, $context)->getEntities() as $approval) {
            $artwork = $approval->getArtwork();
            if (!$artwork instanceof ProbaArtworkEntity || isset($seen[$artwork->getId()])) {
                continue; // je Position nur der jüngste (Annahme A3)
            }
            $seen[$artwork->getId()] = true;
            $summary = $this->approvals->summary($approval, $artwork, $context);
            if (!self::matches($summary['state'], $state)) {
                continue;
            }
            $rows[] = [
                'approvalId' => $approval->getId(),
                'orderId' => $artwork->getOrderId(),
                'orderNumber' => (string) $artwork->getOrder()?->getOrderNumber(),
                'lineItemId' => $artwork->getOrderLineItemId(),
                'label' => (string) $artwork->getOrderLineItem()?->getLabel(),
                'position' => (int) $artwork->getOrderLineItem()?->getPosition(),
                'versionNumber' => $summary['versionNumber'],
                'fileName' => $summary['fileName'],
                'state' => $summary['state'],
                'requestedAt' => $approval->getCreatedAt()?->format(\DATE_ATOM),
                'expiresAt' => $approval->getExpiresAt()->format(\DATE_ATOM),
                'decidedAt' => $approval->getDecidedAt()?->format(\DATE_ATOM),
            ];
        }
        usort($rows, [self::class, 'compare']);

        return ['items' => \array_slice($rows, ($page - 1) * $limit, $limit), 'total' => \count($rows), 'page' => $page, 'limit' => $limit];
    }

    /**
     * @param array<mixed> $customerIds
     *
     * @return array<string, mixed> approval.schema.json
     */
    public function viewById(string $approvalId, array $customerIds, SalesChannelContext $context, ?string $fileBase = null): array
    {
        [$approval, $artwork] = $this->find($approvalId, $customerIds, $context->getContext());

        return self::withIds($this->approvals->viewApproval($approval, $artwork, $context, $fileBase), $artwork);
    }

    /**
     * Datei des Korrekturabzugs als Strom (Annahme A2).
     *
     * @param array<mixed> $customerIds
     *
     * @return array{stream: resource, fileName: string, mimeType: string, size: int}
     */
    public function fileById(string $approvalId, array $customerIds, SalesChannelContext $context): array
    {
        [$approval] = $this->find($approvalId, $customerIds, $context->getContext());
        ['stream' => $stream, 'file' => $file, 'downloadName' => $name] = $this->query->fileStream($approval->getArtworkFileId(), $context->getContext(), ArtworkQueryService::NAME_PROOF);

        return ['stream' => $stream, 'fileName' => $name, 'mimeType' => FileMime::resolve($file->getType(), $file->getMimeType()), 'size' => (int) $file->getSize()];
    }

    /**
     * @param array<mixed>         $customerIds
     * @param array<string, mixed> $body wie POST /ld-proba/approval/{token}/decide
     *
     * @return array<string, mixed> neuer Stand wie viewById
     */
    public function decideById(string $approvalId, array $customerIds, array $body, SalesChannelContext $context, ?string $ip = null, ?string $fileBase = null): array
    {
        [$approval, $artwork] = $this->find($approvalId, $customerIds, $context->getContext());

        return self::withIds($this->approvals->decidePortal($approval, $artwork, $body, $context, $fileBase, $ip), $artwork);
    }

    /**
     * 3.1.1: Bestellung und Position mitliefern, damit das Portal nicht über Bestellnummer und Position suchen muss.
     *
     * @param array<string, mixed> $view
     *
     * @return array<string, mixed>
     */
    private static function withIds(array $view, ProbaArtworkEntity $artwork): array
    {
        return ['orderId' => $artwork->getOrderId(), 'lineItemId' => $artwork->getOrderLineItemId()] + $view;
    }

    public static function matches(string $state, string $filter): bool
    {
        return match ($filter) {
            'open' => $state === ApprovalRules::STATE_OPEN,
            'decided' => \in_array($state, [ApprovalRules::STATE_APPROVED, ApprovalRules::STATE_REJECTED], true),
            default => $state !== ApprovalRules::STATE_SUPERSEDED,
        };
    }

    /**
     * Offen zuerst nach Ablauf (bald ablaufend oben), dann entschiedene nach Entscheidung (neueste oben).
     *
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    public static function compare(array $a, array $b): int
    {
        $openA = $a['state'] === ApprovalRules::STATE_OPEN;
        $openB = $b['state'] === ApprovalRules::STATE_OPEN;
        if ($openA !== $openB) {
            return $openA ? -1 : 1;
        }
        if ($openA) {
            return strcmp((string) $a['expiresAt'], (string) $b['expiresAt']);
        }

        return strcmp((string) ($b['decidedAt'] ?? $b['expiresAt']), (string) ($a['decidedAt'] ?? $a['expiresAt']));
    }

    /**
     * @param array<mixed> $customerIds
     *
     * @return array{0: ProbaApprovalEntity, 1: ProbaArtworkEntity}
     */
    private function find(string $approvalId, array $customerIds, Context $context): array
    {
        $ids = CustomerScope::ids($customerIds);
        $approval = $ids !== [] && Uuid::isValid($approvalId) ? $this->approvalRepository->search(
            (new Criteria([$approvalId]))->addFilter(CustomerScope::filter($ids, 'artwork.order')),
            $context
        )->getEntities()->first() : null;
        if (!$approval instanceof ProbaApprovalEntity) {
            throw new UploadException(404, 'PROBA__APPROVAL_INVALID', 'approval.invalid');
        }

        return [$approval, $this->workflow->load($approval->getArtworkId(), $context)];
    }
}
