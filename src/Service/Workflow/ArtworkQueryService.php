<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Proba\Service\Move\MoveFreeze;
use Lohndruckerei\Proba\Core\Content\Approval\ProbaApprovalEntity;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileStatus;
use Lohndruckerei\Proba\Service\Handover\ExchangeRules;
use Lohndruckerei\Proba\Service\Handover\HandoverService;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkCollection;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileSource;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileEntity;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Core\Content\CheckItem\ProbaCheckItemEntity;
use Lohndruckerei\Proba\Core\Content\Message\ProbaMessageEntity;
use Lohndruckerei\Proba\Core\Content\MessageBlock\ProbaMessageBlockEntity;
use Lohndruckerei\Proba\Service\ArtworkStatusProvider;
use Lohndruckerei\Proba\Service\Naming\ArtworkNaming;
use Lohndruckerei\Proba\Service\Naming\BaseNumberService;
use Lohndruckerei\Proba\Service\Naming\VersionParts;
use Lohndruckerei\Proba\Service\Payment\PaymentHoldRules;
use Lohndruckerei\Proba\Service\Preflight\DeepCheckView;
use Lohndruckerei\Proba\Service\QuickCheck\ManualItems;
use Lohndruckerei\Proba\Service\QuickCheck\QuickCheckService;
use Lohndruckerei\Proba\Service\Production\ProductionReturnRules;
use Lohndruckerei\Proba\Service\Reorder\ReuseRules;
use Lohndruckerei\Proba\Service\Station\StationRules;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\ContainsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\MultiFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\NotFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;


/**
 * Lese-Seite des Arbeitsplatzes (Vertrag admin-api.yaml 0.1): Zähler je Bereich, Listen, Akte, Datei einer Version,
 * Textbausteine – fertig im Format der Schemas admin-queue / admin-artwork. Die Admin-Controller des Arbeitsplatzes
 * prüfen `ld_proba.viewer` und geben die Arrays unverändert aus. Lesen läuft im System-Scope.
 */
class ArtworkQueryService
{
    /** Bereiche und Status (KONZEPT 3.6, Vertrag admin-api „workspace/{area}“) */
    public const AREAS = [
        'eingang' => [ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING],
        'pruefung' => [ArtworkStatus::CHECKING, ArtworkStatus::MANUAL_REVIEW, ArtworkStatus::IN_WORK],
        'ausgang' => [ArtworkStatus::CUSTOMER_ACTION, ArtworkStatus::QUESTION, ArtworkStatus::AWAITING_APPROVAL],
        'freigabe' => [ArtworkStatus::APPROVED, ArtworkStatus::EXCHANGE_REQUESTED, ArtworkStatus::RELEASED],
    ];
    public const RELEASED_DAYS = 14;
    private const MAX_LIST = 500;
    private const LOG_LIMIT = 100;
    /** Protokoll-Aktionen, die den Beginn des aktuellen Status markieren (waitingSince) */
    private const WAITING_ACTIONS = ['status', 'artwork.created'];

    /** Aktionen, die ld_proba.editor brauchen (sonst reicht ld_proba.viewer für nichts davon) */
    private const EDITOR_ACTIONS = ['check_item', 'reject', 'question', 'resume', 'note', 'upload', 'approve', 'approval_request', 'approval_reminders_restart', 'request_decide', 'data_service'];

    /**
     * @param EntityRepository<ProbaArtworkCollection> $artworkRepository
     */
    public function __construct(
        private readonly EntityRepository $artworkRepository,
        private readonly EntityRepository $messageBlockRepository,
        private readonly EntityRepository $userRepository,
        private readonly EntityRepository $languageRepository,
        private readonly EntityRepository $artworkFileRepository,
        private readonly FilesystemOperator $privateFilesystem,
        private readonly Connection $connection,
        private readonly HandoverService $handovers,
        private readonly BaseNumberService $numbers,
        /** Ordo (lose, on-invalid="null"): vorhanden = Ordo legt Kundenservice-Aufgaben selbst an (Q47) */
        private readonly ?object $ordo = null,
        private readonly ?MoveFreeze $moves = null,
    ) {
    }

    /**
     * @return array{areas: array<string, array{total: int, overdue: int, dueToday: int}>}
     */
    public function counts(Context $context, bool $withCustomerService = true): array
    {
        $areas = array_fill_keys(array_keys(self::AREAS), ['total' => 0, 'overdue' => 0, 'dueToday' => 0]);
        $statusArea = [];
        foreach (self::AREAS as $area => $statuses) {
            foreach ($statuses as $status) {
                $statusArea[$status] = $area;
            }
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT a.`status`, a.`updated_at`, a.`created_at`, a.`payment_hold`, a.`external_request`,
                    JSON_UNQUOTE(JSON_EXTRACT(oli.`payload`, \'$.ldDeliveryDate\')) AS due
               FROM `ld_proba_artwork` a
               JOIN `order_line_item` oli ON oli.`id` = a.`order_line_item_id` AND oli.`version_id` = a.`order_line_item_version_id`
              WHERE a.`status` IN (:statuses)',
            ['statuses' => array_keys($statusArea)],
            ['statuses' => ArrayParameterType::STRING]
        );
        // Zahlungstor (Admin-API 0.12): angehaltene Positionen zählen nur im Eingang
        $areas['eingang']['paymentHold'] = 0;
        // Anfragen von außen (Ordo 1.22, 5.13.5): offene stehen im Eingang, wie das Zahlungstor
        $areas['eingang']['requests'] = 0;
        foreach ($rows as $row) {
            $hold = \is_string($row['payment_hold'] ?? null) ? json_decode($row['payment_hold'], true) : null;
            $held = PaymentHoldRules::active(\is_array($hold) ? $hold : null);
            $request = \is_string($row['external_request'] ?? null) ? json_decode($row['external_request'], true) : null;
            $asked = StationRules::openRequest(\is_array($request) ? $request : null) !== null;
            // Übergebene Positionen sind keine offene Arbeit mehr (Testtag B21): sie zählen nur mit Zahlungstor/Anfrage, die Liste zeigt sie 14 Tage als Verlauf
            if (!$held && !$asked && $row['status'] === ArtworkStatus::RELEASED) {
                continue;
            }
            $area = $held || $asked ? 'eingang' : $statusArea[$row['status']];
            ++$areas[$area]['total'];
            if ($held) {
                ++$areas['eingang']['paymentHold'];
            }
            if ($asked) {
                ++$areas['eingang']['requests'];
            }
            $urgency = self::urgency(\is_string($row['due']) && $row['due'] !== 'null' ? $row['due'] : null);
            if ($urgency === 'overdue') {
                ++$areas[$area]['overdue'];
            } elseif ($urgency === 'today') {
                ++$areas[$area]['dueToday'];
            }
        }

        // Kundenservice-Fälle (Admin-API 0.5): nach drei Erinnerungen bzw. Freigabe-Link abgelaufen
        foreach ($areas as $area => $values) {
            $areas[$area]['customerService'] = 0;
        }
        // Kundenservice lädt ganze Positionen; die Stationszahlen brauchen ihn nicht
        if (!$withCustomerService) {
            return ['areas' => $areas];
        }
        $criteria = (new Criteria())
            ->addFilter(new EqualsAnyFilter('status', [ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING, ArtworkStatus::AWAITING_APPROVAL]))
            ->addAssociation('approvals')
            ->setLimit(self::MAX_LIST * 4);
        $reasons = [];
        foreach ($context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->artworkRepository->search($criteria, $c)->getEntities()) as $artwork) {
            $case = $this->customerService($artwork);
            if ($case !== null) {
                $reasons[] = $case['reason'];
                ++$areas[self::areaOf($artwork->getStatus(), $artwork->getPaymentHold())]['customerService'];
            }
        }

        return ['areas' => $areas, 'customerService' => CustomerServiceRules::counts($reasons, $this->ordo !== null)];
    }

    /**
     * Fall für den Kundenservice (CustomerServiceRules) oder null.
     *
     * @return array{reason: string, since: string|null}|null
     */
    private function customerService(ProbaArtworkEntity $artwork): ?array
    {
        $latest = $this->latestApproval($artwork);

        return CustomerServiceRules::reason(
            $artwork->getStatus(),
            $artwork->getRemindersStoppedAt(),
            $latest !== null ? ApprovalRules::state($latest->getResult(), $latest->getSupersededAt(), $latest->getExpiresAt(),
                $artwork->getStatus(), $artwork->getCurrentFileId(), $latest->getArtworkFileId()) : null,
            $latest?->getRemindersStoppedAt(),
            $latest?->getExpiresAt(),
            $this->ordo !== null,
        );
    }

    private function latestApproval(ProbaArtworkEntity $artwork): ?ProbaApprovalEntity
    {
        $latest = null;
        foreach ($artwork->getApprovals() ?? [] as $approval) {
            if ($latest === null || $approval->getCreatedAt() > $latest->getCreatedAt()) {
                $latest = $approval;
            }
        }

        return $latest;
    }

    /**
     * @param array<string, mixed> $request listRequest (page, limit, term, filter, sort)
     *
     * @return array{total: int, page: int, limit: int, items: list<array<string, mixed>>}
     */
    public function list(string $area, array $request, Context $context): array
    {
        if ($area !== 'archiv' && !isset(self::AREAS[$area])) {
            throw new WorkflowException(404, 'PROBA__AREA_UNKNOWN', 'workflow.area_unknown', ['area' => $area]);
        }
        $page = max(1, (int) ($request['page'] ?? 1));
        $limit = max(1, min(100, (int) ($request['limit'] ?? 25)));
        $sort = \in_array($request['sort'] ?? null, ['urgency', 'orderDate', 'waitingSince'], true) ? $request['sort'] : 'urgency';
        $filter = \is_array($request['filter'] ?? null) ? $request['filter'] : [];
        $locale = $this->locale($context);

        $criteria = self::listCriteria($area);
        // Zahlungstor (Admin-API 0.12) und offene Anfragen von außen (Ordo 1.22): nur im Eingang (unabhängig vom Status), sonst nirgends
        $held = $this->heldIds();
        $pinned = array_values(array_unique([...$held, ...$this->requestIds()]));
        if ($area === 'eingang') {
            $criteria->addFilter($pinned === [] ? new EqualsAnyFilter('status', self::AREAS[$area]) : new MultiFilter(MultiFilter::CONNECTION_OR, [
                new EqualsAnyFilter('status', self::AREAS[$area]), new EqualsAnyFilter('id', $pinned),
            ]));
        } elseif ($area !== 'archiv') {
            $criteria->addFilter(new EqualsAnyFilter('status', self::AREAS[$area]));
            if ($pinned !== []) {
                $criteria->addFilter(new NotFilter(NotFilter::CONNECTION_AND, [new EqualsAnyFilter('id', $pinned)]));
            }
        }
        // Prüfstationen (Ordo-Stationen, P3): nur bestimmte Prüfprofile bzw. Auffangstation = alle außer den Profilen anderer Stationen
        $profiles = self::idList($filter['checkProfileIds'] ?? null);
        if ($profiles !== []) {
            $criteria->addFilter(new EqualsAnyFilter('checkProfileId', $profiles));
        }
        $excluded = self::idList($filter['excludeCheckProfileIds'] ?? null);
        if ($excluded !== []) {
            $criteria->addFilter(new MultiFilter(MultiFilter::CONNECTION_OR, [
                new EqualsFilter('checkProfileId', null),
                new NotFilter(NotFilter::CONNECTION_AND, [new EqualsAnyFilter('checkProfileId', $excluded)]),
            ]));
        }
        if (\is_bool($filter['paymentHold'] ?? null)) {
            $criteria->addFilter($filter['paymentHold']
                ? new EqualsAnyFilter('id', $held === [] ? [Uuid::randomHex()] : $held)
                : new NotFilter(NotFilter::CONNECTION_AND, [new EqualsAnyFilter('id', $held === [] ? [Uuid::randomHex()] : $held)]));
        }
        if ($area === 'freigabe') {
            $criteria->addFilter(new MultiFilter(MultiFilter::CONNECTION_OR, [
                new EqualsAnyFilter('status', [ArtworkStatus::APPROVED, ArtworkStatus::EXCHANGE_REQUESTED]),
                new RangeFilter('updatedAt', [RangeFilter::GTE => (new \DateTimeImmutable('-' . self::RELEASED_DAYS . ' days'))->format(\DATE_ATOM)]),
            ]));
        }
        if (\is_array($filter['status'] ?? null) && $filter['status'] !== []) {
            $criteria->addFilter(new EqualsAnyFilter('status', array_values(array_map('strval', $filter['status']))));
        }
        if (\is_array($filter['checkOption'] ?? null) && $filter['checkOption'] !== []) {
            $criteria->addFilter(new EqualsAnyFilter('checkOption', array_values(array_map('strval', $filter['checkOption']))));
        }
        $term = trim((string) ($request['term'] ?? ''));
        if ($term !== '') {
            $term = mb_substr($term, 0, 100);
            $criteria->addFilter(new MultiFilter(MultiFilter::CONNECTION_OR, [
                new ContainsFilter('order.orderNumber', $term),
                new ContainsFilter('order.orderCustomer.lastName', $term),
                new ContainsFilter('order.orderCustomer.firstName', $term),
                new ContainsFilter('order.orderCustomer.company', $term),
                new ContainsFilter('order.orderCustomer.email', $term),
                new ContainsFilter('files.fileName', $term),
                new ContainsFilter('baseNumber', $term),
                ...self::baseNumberFilters($term),
            ]));
        }

        $artworks = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->artworkRepository->search($criteria, $c)->getEntities());
        $items = [];
        $positions = $this->moves?->positions(array_values(array_map(static fn (ProbaArtworkEntity $a): string => $a->getOrderLineItemId(), $artworks->getElements())), $context) ?? [];
        foreach ($artworks as $artwork) {
            $items[] = $this->queueItem($artwork, $locale) + ['ordo' => $positions[$artwork->getOrderLineItemId()] ?? null];
        }

        if (\is_array($filter['urgency'] ?? null) && $filter['urgency'] !== []) {
            $items = array_values(array_filter($items, static fn (array $i): bool => \in_array($i['urgency'], $filter['urgency'], true)));
        }
        usort($items, static function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'orderDate' => strcmp($b['order']['orderDate'], $a['order']['orderDate']),
                'waitingSince' => strcmp($a['waitingSince'], $b['waitingSince']),
                default => [self::RANK[$a['urgency']], $a['dueDate'] ?? '9999', $a['waitingSince']] <=> [self::RANK[$b['urgency']], $b['dueDate'] ?? '9999', $b['waitingSince']],
            };
        });

        return ['total' => \count($items), 'page' => $page, 'limit' => $limit, 'items' => \array_slice($items, ($page - 1) * $limit, $limit)];
    }

    private const RANK = [CustomerServiceRules::URGENCY => -1, 'overdue' => 0, 'today' => 1, 'normal' => 2];

    /**
     * Suche nach der Grundnummer (Admin-API 0.13): „270001-1“, „270001 1“, „FG_270001 - 1-2“, „270001 - 1-2_a“ finden
     * „270001 - 1“; ohne Position die Bestellnummer (ArtworkNaming::searchCandidates).
     *
     * @return list<EqualsFilter|ContainsFilter>
     */
    private static function baseNumberFilters(string $term): array
    {
        $filters = [];
        foreach (ArtworkNaming::searchCandidates($term) as $candidate) {
            $filters[] = $candidate['position'] !== null
                ? new EqualsFilter('baseNumber', $candidate['baseNumber'])
                : new ContainsFilter('order.orderNumber', $candidate['orderNumber']);
        }

        return $filters;
    }

    /**
     * Akte einer Position (Vertrag admin-artwork.schema.json).
     *
     * @return array<string, mixed>
     */
    /**
     * Prüfprofil der Akte (PT-2): Name und wirksame Vorgaben; null, wenn die Akte keins festhält (ältere Akten).
     *
     * @return array{id: string, name: string, bleedMm: float|null, safetyMm: float|null}|null
     */
    private function checkProfile(?string $id): ?array
    {
        if ($id === null || preg_match('/^[0-9a-f]{32}$/', $id) !== 1) {
            return null;
        }
        $row = $this->connection->fetchAssociative('SELECT `name`, `bleed_mm`, `safety_mm` FROM `ld_proba_check_profile` WHERE `id` = :id', ['id' => hex2bin($id)]);

        return $row === false ? null : ['id' => $id, 'name' => (string) $row['name'], 'bleedMm' => $row['bleed_mm'] !== null ? (float) $row['bleed_mm'] : null, 'safetyMm' => $row['safety_mm'] !== null ? (float) $row['safety_mm'] : null];
    }

    public function artwork(string $artworkId, Context $context): array
    {
        if (!Uuid::isValid($artworkId)) {
            throw WorkflowException::notFound();
        }
        $criteria = $this->baseCriteria([$artworkId]);
        $criteria->addAssociation('files.checkItems');
        $criteria->addAssociation('files.acknowledgements');
        $criteria->getAssociation('messages')->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING));
        $criteria->getAssociation('logs')->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING))->setLimit(self::LOG_LIMIT);
        $artwork = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->artworkRepository->search($criteria, $c)->getEntities()->first());
        if (!$artwork instanceof ProbaArtworkEntity) {
            throw WorkflowException::notFound();
        }
        $locale = $this->locale($context);
        $users = $this->userNames($artwork, $context);
        $customerName = $this->customerName($artwork);

        $files = array_values($artwork->getFiles()?->getElements() ?? []);
        usort($files, static fn (ProbaArtworkFileEntity $a, ProbaArtworkFileEntity $b): int => $b->getVersionNumber() <=> $a->getVersionNumber());
        $current = $artwork->getCurrentFileId() !== null ? $artwork->getFiles()?->get($artwork->getCurrentFileId()) : null;

        $checklist = [];
        foreach ($current?->getCheckItems() ?? [] as $item) {
            $checklist[] = $this->checkItem($item, $users, $locale);
        }
        usort($checklist, static fn (array $a, array $b): int => [$a['done'], $a['position']] <=> [$b['done'], $b['position']]);
        $checklist = array_map(static function (array $i): array { unset($i['position']); return $i; }, $checklist);

        $acknowledgements = [];
        foreach ($files as $file) {
            foreach ($file->getAcknowledgements() ?? [] as $ack) {
                $acknowledgements[] = [
                    'versionId' => $file->getId(), 'ruleKey' => $ack->getRuleKey(), 'wording' => $ack->getWording(),
                    'acknowledgedAt' => $ack->getAcknowledgedAt()->format(\DATE_ATOM), 'source' => $ack->getSource(), 'ipAddress' => $ack->getIpAddress(),
                ];
            }
        }

        $messages = [];
        foreach ($artwork->getMessages() ?? [] as $message) {
            /** @var ProbaMessageEntity $message */
            $messages[] = [
                'id' => $message->getId(), 'direction' => $message->getDirection(), 'kind' => $message->getKind(), 'text' => $message->getText(),
                'blockKeys' => array_values($message->getBlockKeys() ?? []), 'versionId' => $message->getArtworkFileId(),
                'author' => $message->getAuthorName() ?? ($message->getCustomerId() !== null ? $customerName : ProbaTexts::get('actor.system', $locale)),
                'createdAt' => $message->getCreatedAt()?->format(\DATE_ATOM),
                'link' => $message->getLinkExpiresAt() !== null
                    ? ['expiresAt' => $message->getLinkExpiresAt()->format(\DATE_ATOM), 'usedAt' => $message->getLinkUsedAt()?->format(\DATE_ATOM)]
                    : null,
            ];
        }

        $log = [];
        foreach ($artwork->getLogs() ?? [] as $entry) {
            $log[] = [
                'action' => $entry->getAction(),
                'actor' => $entry->getActorName() ?? ($entry->getUserId() !== null ? ($users[$entry->getUserId()] ?? '?') : ($entry->getCustomerId() !== null ? $customerName : ProbaTexts::get('actor.system', $locale))),
                'actorType' => $entry->getActorType(), 'oldValue' => $entry->getOldValue(), 'newValue' => $entry->getNewValue(),
                'reason' => $entry->getReason(), 'createdAt' => $entry->getCreatedAt()?->format(\DATE_ATOM),
            ];
        }

        $order = $artwork->getOrder();
        $lineItem = $artwork->getOrderLineItem();
        $external = $artwork->getExternalChannel() !== null ? ['channel' => $artwork->getExternalChannel(), 'note' => $artwork->getExternalNote()] : null;

        $baseNumber = $this->numbers->forArtwork($artwork);

        return [
            'artworkId' => $artwork->getId(),
            'baseNumber' => $baseNumber,
            'status' => $artwork->getStatus(),
            'area' => self::areaOf($artwork->getStatus(), $artwork->getPaymentHold()),
            'paymentHold' => PaymentHoldRules::view($artwork->getPaymentHold()),
            'order' => [
                'id' => $artwork->getOrderId(),
                'orderNumber' => (string) $order?->getOrderNumber(),
                'orderDate' => ($order?->getOrderDateTime() ?? $artwork->getCreatedAt())?->format(\DATE_ATOM),
                'adminUrl' => '#/sw/order/detail/' . $artwork->getOrderId(),
            ],
            'customer' => $this->customer($artwork),
            'lineItem' => [
                'id' => $artwork->getOrderLineItemId(),
                'label' => (string) $lineItem?->getLabel(),
                'quantity' => (int) $lineItem?->getQuantity(),
                'position' => (int) $lineItem?->getPosition(),
                'options' => $this->options($artwork),
            ],
            'target' => $artwork->getTarget(),
            'checkProfile' => $this->checkProfile($artwork->getCheckProfileId()),
            'checkProfile' => $this->checkProfile($artwork->getCheckProfileId()),
            'reuse' => ReuseRules::view($artwork->getReuse()),
            'productionReturn' => ProductionReturnRules::view($artwork->getProductionReturn()),
            'externalRequest' => StationRules::view($artwork->getExternalRequest()),
            'reorderWithoutData' => ($artwork->getReuse()['withoutData'] ?? false) === true
                ? ['sourceOrderNumber' => (string) ($artwork->getReuse()['sourceOrderNumber'] ?? ''), 'sourceLineItemId' => $artwork->getReuse()['sourceLineItemId'] ?? null]
                : null,
            'checkOption' => $artwork->getCheckOption(),
            'delivery' => $artwork->getDelivery(),
            'external' => $external,
            'cutContourColor' => $artwork->getCutContourColor(),
            'dueDate' => $this->dueDate($artwork),
            'receivedAt' => $artwork->getReceivedAt()?->format(\DATE_ATOM),
            'reminders' => [
                'count' => $artwork->getReminderCount(),
                'lastAt' => $artwork->getLastReminderAt()?->format(\DATE_ATOM),
                'stoppedAt' => $artwork->getRemindersStoppedAt()?->format(\DATE_ATOM),
            ],
            'currentVersionId' => $artwork->getCurrentFileId(),
            'files' => array_map(fn (ProbaArtworkFileEntity $f): array => $this->file($f, $users, $customerName, $baseNumber), $files),
            'checklist' => $checklist,
            'checklistSummary' => ArtworkStatusProvider::toArray($artwork->assign(['currentFile' => $current]))['checklist'],
            'acknowledgements' => $acknowledgements,
            'messages' => $messages,
            'approval' => $this->approval($artwork),
            'ordo' => $this->moves?->positions([$artwork->getOrderLineItemId()], $context)[$artwork->getOrderLineItemId()] ?? null,
            'changedSinceApproval' => $this->changedSinceApproval($artwork),
            'exchange' => $this->exchange($artwork, $files),
            'log' => $log,
            'allowedActions' => $this->allowedActions($artwork, $context),
        ] + $this->handoverInfo($artwork, $context);
    }

    /**
     * Ziel (`destination`, nicht `target` = Sollwerte) und Übergaben für die Akte (Admin-API 0.2). Fehler der Partner
     * brechen die Akte nie.
     *
     * @return array{destination: array<string, mixed>|null, handovers: list<array<string, mixed>>}
     */
    private function handoverInfo(ProbaArtworkEntity $artwork, Context $context): array
    {
        try {
            return $context->scope(Context::SYSTEM_SCOPE, fn (Context $c): array => [
                'destination' => \in_array($artwork->getStatus(), [ArtworkStatus::APPROVED, ArtworkStatus::RELEASED, ArtworkStatus::EXCHANGE_REQUESTED, ArtworkStatus::MANUAL_REVIEW, ArtworkStatus::IN_WORK, ArtworkStatus::AWAITING_APPROVAL, ArtworkStatus::CHECKING], true)
                    ? $this->handovers->destination($artwork->getId(), $c) : null,
                'handovers' => $this->handovers->forArtwork($artwork->getId(), $c),
            ]);
        } catch (\Throwable) {
            return ['destination' => null, 'handovers' => []];
        }
    }

    /** Download-Name `<internalName>.<Endung>` (Arbeitsplatz, Admin-API 0.13) */
    public const NAME_INTERNAL = 'internal';
    /** Download-Name `FG_<baseNumber>[-Version].pdf` (Freigabedatei, Store-API 0.9 (2)) */
    public const NAME_PROOF = 'proof';
    /** Download-Name = Dateiname des Kunden (eigene Datei im Konto, p24-1 b) */
    public const NAME_CUSTOMER = 'customer';

    /**
     * Datei einer Version zum Anzeigen bzw. Herunterladen. Ab 0.13/0.9 nach dem Nummernschema benannt (`$naming`);
     * `$part` (a, b …) liefert das Original eines Teils einer zusammengeführten Version (404, wenn es ihn nicht gibt).
     *
     * @return array{stream: resource, file: ProbaArtworkFileEntity, downloadName: string, size: int, mimeType: ?string, type: ?string}
     */
    public function fileStream(string $fileId, Context $context, string $naming = self::NAME_INTERNAL, ?string $part = null): array
    {
        if (!Uuid::isValid($fileId)) {
            throw WorkflowException::notFound();
        }
        $criteria = (new Criteria([$fileId]))->addAssociation('artwork.order')->addAssociation('artwork.orderLineItem');
        $file = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->artworkFileRepository->search($criteria, $c)->getEntities()->first());
        if (!$file instanceof ProbaArtworkFileEntity) {
            throw WorkflowException::notFound();
        }
        $source = ['storagePath' => $file->getStoragePath(), 'fileName' => $file->getFileName(), 'type' => $file->getType(),
            'mimeType' => $file->getMimeType(), 'size' => $file->getSize()];
        if ($part !== null && $part !== '') {
            $source = VersionParts::find($file->getParts(), $part);
            if ($source === null) {
                throw WorkflowException::notFound();
            }
        }
        $path = \is_string($source['storagePath'] ?? null) ? $source['storagePath'] : null;
        if ($path === null || !$this->privateFilesystem->fileExists($path)) {
            throw WorkflowException::notFound();
        }
        $base = $file->getArtwork() !== null ? $this->numbers->forArtwork($file->getArtwork()) : 'proba';
        $customerName = (string) ($source['fileName'] ?? $file->getFileName());
        $name = match ($naming) {
            self::NAME_CUSTOMER => $customerName,
            self::NAME_PROOF => ArtworkNaming::proofFileName($base, $file->getVersionNumber()),
            default => ArtworkNaming::fileName(
                ArtworkNaming::internalName($base, $file->getVersionNumber(), $part !== null && $part !== '' ? $part : null),
                ArtworkNaming::extension($customerName, \is_string($source['type'] ?? null) ? $source['type'] : null),
            ),
        };

        return [
            'stream' => $this->privateFilesystem->readStream($path), 'file' => $file, 'downloadName' => $name,
            'size' => (int) ($source['size'] ?? 0), 'mimeType' => \is_string($source['mimeType'] ?? null) ? $source['mimeType'] : null,
            'type' => \is_string($source['type'] ?? null) ? $source['type'] : null,
        ];
    }

    /**
     * @return array{blocks: list<array<string, mixed>>}
     */
    public function messageBlocks(Context $context): array
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('active', true))->addSorting(new FieldSorting('position'));
        $blocks = [];
        foreach ($context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->messageBlockRepository->search($criteria, $c)->getEntities()) as $block) {
            /** @var ProbaMessageBlockEntity $block */
            $blocks[] = [
                'id' => $block->getId(), 'key' => $block->getKey(), 'ruleKey' => $block->getRuleKey(),
                'name' => (string) ($block->getTranslation('name') ?? $block->getName()),
                'text' => (string) ($block->getTranslation('text') ?? $block->getText()),
                'position' => $block->getPosition(),
            ];
        }

        return ['blocks' => $blocks];
    }

    /**
     * Bereich der Position; mit Zahlungstor (Admin-API 0.12) immer der Eingang.
     *
     * @param array<string, mixed>|null $paymentHold
     */
    public static function areaOf(string $status, ?array $paymentHold = null): string
    {
        if (PaymentHoldRules::active($paymentHold)) {
            return 'eingang';
        }
        foreach (self::AREAS as $area => $statuses) {
            if (\in_array($status, $statuses, true)) {
                return $area;
            }
        }

        return 'archiv';
    }

    public static function urgency(?string $dueDate): string
    {
        if ($dueDate === null || preg_match('/^\d{4}-\d{2}-\d{2}/', $dueDate) !== 1) {
            return 'normal';
        }
        // Kalendertag in Europe/Berlin (Welle 5): der Server läuft in UTC, zwischen 0 und 1 bzw. 2 Uhr wäre „heute“ sonst gestern
        $today = (new \DateTimeImmutable('now', new \DateTimeZone(ArtworkReminderService::TIMEZONE)))->format('Y-m-d');
        $due = substr($dueDate, 0, 10);

        return $due < $today ? 'overdue' : ($due === $today ? 'today' : 'normal');
    }

    /**
     * IDs der Positionen, deren Bestellung auf die Zahlung wartet (Zahlungstor, Admin-API 0.12).
     *
     * @return list<string>
     */
    /**
     * Positionen mit offener Anfrage von außen (Ordo 1.22, 5.13.5).
     *
     * @return list<string>
     */
    private function requestIds(): array
    {
        try {
            $ids = $this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(`id`)) FROM `ld_proba_artwork`
                  WHERE `status` <> \'cancelled\' AND `external_request` IS NOT NULL AND JSON_UNQUOTE(JSON_EXTRACT(`external_request`, \'$.state\')) = \'open\''
            );
        } catch (\Throwable) {
            return []; // Migration noch nicht gelaufen
        }

        return array_values(array_map('strval', $ids));
    }

    /**
     * Liste von IDs aus einem Filter (nur gültige, klein).
     *
     * @return list<string>
     */
    private static function idList(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_map('strtolower', array_filter($value, static fn ($id): bool => \is_string($id) && Uuid::isValid($id)))));
    }

    /**
     * Zähler der Prüfstationen (Ordo-Stationen vom Typ `proba.check`, P3) in einer Abfrage: je Station die Positionen der Prüfung
     * mit passendem Prüfprofil; Auffangstationen zählen alles, was keine Station mit Filter nimmt. Wie der Bereich „Prüfung“ ohne
     * Positionen, die auf die Zahlung warten oder eine offene Anfrage haben (die stehen im Eingang).
     *
     * @param list<array<string, mixed>> $stations `{id, config}`
     *
     * @return array<string, array{count: int, warn: bool}>
     */
    public function checkStationCounts(array $stations): array
    {
        $pinned = array_flip([...$this->heldIds(), ...$this->requestIds()]);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(a.`id`)) AS id, LOWER(HEX(a.`check_profile_id`)) AS profile,
                    JSON_UNQUOTE(JSON_EXTRACT(oli.`payload`, \'$.ldDeliveryDate\')) AS due
               FROM `ld_proba_artwork` a
               JOIN `order_line_item` oli ON oli.`id` = a.`order_line_item_id` AND oli.`version_id` = a.`order_line_item_version_id`
              WHERE a.`status` IN (:statuses)',
            ['statuses' => self::AREAS['pruefung']],
            ['statuses' => ArrayParameterType::STRING]
        );
        $filtered = [];
        foreach ($stations as $station) {
            array_push($filtered, ...StationRules::profileFilter($station['config'] ?? []));
        }
        $result = [];
        foreach ($stations as $station) {
            $id = (string) ($station['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $own = StationRules::profileFilter($station['config'] ?? []);
            $count = 0;
            $warn = false;
            foreach ($rows as $row) {
                if (isset($pinned[$row['id']])) {
                    continue;
                }
                $profile = $row['profile'] !== null && $row['profile'] !== '' ? (string) $row['profile'] : null;
                $matches = $own !== [] ? ($profile !== null && \in_array($profile, $own, true)) : ($profile === null || !\in_array($profile, $filtered, true));
                if ($matches) {
                    ++$count;
                    $warn = $warn || self::urgency(\is_string($row['due']) && $row['due'] !== 'null' ? $row['due'] : null) === 'overdue';
                }
            }
            $result[$id] = ['count' => $count, 'warn' => $warn];
        }

        return $result;
    }

    /**
     * Zählvertrag „zu tun“ und „Info“ (Ordo-Vertrag 1.44, admin-api.md 5.27): je Station des Plugins Proba `todo` (Handlung steht an),
     * `info` (übrige Zeilen der ungefilterten Liste, z. B. übergebene Positionen im Verlauf, Archiv) und `warn` (überfällige `todo`).
     * Eine Abfrage je Typ für alle Stationen, nicht je Station. Prüfstationen (`proba.check`) zählen wie checkStationCounts.
     *
     * @param list<array<string, mixed>> $stations `{id, typeKey, config}`
     *
     * @return array<string, array{todo: int, info: int, warn: int}>
     */
    public function stationCounts(array $stations, Context $context): array
    {
        $result = [];
        $checks = array_values(array_filter($stations, static fn (array $s): bool => ($s['typeKey'] ?? '') === 'proba.check'));
        foreach ($this->checkStationCounts($checks) as $id => $row) {
            $result[$id] = ['todo' => $row['count'], 'info' => 0, 'warn' => $row['warn'] ? 1 : 0];
        }
        $areaOf = static function (string $typeKey): ?string {
            $map = ['proba.inbox' => 'eingang', 'proba.customer' => 'ausgang', 'proba.release' => 'freigabe'];
            if (isset($map[$typeKey])) {
                return $map[$typeKey];
            }

            return str_starts_with($typeKey, 'list:ld.proba.workspace/') ? substr($typeKey, \strlen('list:ld.proba.workspace/')) : null;
        };
        $counts = null;
        $lists = [];
        foreach ($stations as $station) {
            $id = (string) ($station['id'] ?? '');
            $area = $areaOf((string) ($station['typeKey'] ?? ''));
            if ($id === '' || $area === null || isset($result[$id])) {
                continue;
            }
            if ($area === 'archiv') {
                $lists['archiv'] ??= $this->listTotal('archiv');
                $result[$id] = ['todo' => 0, 'info' => $lists['archiv'], 'warn' => 0];

                continue;
            }
            if (!isset(self::AREAS[$area])) {
                continue;
            }
            $counts ??= $this->counts($context, false)['areas'];
            $todo = (int) ($counts[$area]['total'] ?? 0);
            $info = 0;
            if ($area === 'freigabe') {
                // der Verlauf (übergeben, 14 Tage) steht in der Liste, ist aber keine offene Arbeit
                $lists['freigabe'] ??= $this->listTotal('freigabe');
                $info = max(0, $lists['freigabe'] - $todo);
            }
            $result[$id] = ['todo' => $todo, 'info' => $info, 'warn' => (int) ($counts[$area]['overdue'] ?? 0)];
        }

        return $result;
    }

    /**
     * Zahl der Zeilen der ungefilterten Liste (wie `list()['total']`), ohne die Positionen zu laden.
     * Nur `archiv` und `freigabe`.
     */
    private function listTotal(string $area): int
    {
        if ($area === 'archiv') {
            return min(self::MAX_LIST, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `ld_proba_artwork`'));
        }
        $pinned = array_values(array_unique([...$this->heldIds(), ...$this->requestIds()]));
        $count = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM `ld_proba_artwork`
              WHERE `status` IN (:statuses) AND (`status` IN (:open) OR `updated_at` >= :since)' . ($pinned === [] ? '' : ' AND LOWER(HEX(`id`)) NOT IN (:pinned)'),
            [
                'statuses' => self::AREAS['freigabe'],
                'open' => [ArtworkStatus::APPROVED, ArtworkStatus::EXCHANGE_REQUESTED],
                'since' => (new \DateTimeImmutable('-' . self::RELEASED_DAYS . ' days', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v'),
            ] + ($pinned === [] ? [] : ['pinned' => $pinned]),
            ['statuses' => ArrayParameterType::STRING, 'open' => ArrayParameterType::STRING] + ($pinned === [] ? [] : ['pinned' => ArrayParameterType::STRING])
        );

        return min(self::MAX_LIST, $count);
    }

    private function heldIds(): array
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `ld_proba_artwork`
              WHERE `status` <> \'cancelled\' AND `payment_hold` IS NOT NULL AND JSON_TYPE(JSON_EXTRACT(`payment_hold`, \'$.since\')) = \'STRING\''
        );

        return array_values(array_map('strval', $ids));
    }

    /**
     * @param list<string>|null $ids
     */
    /**
     * Kriterien der Listen (Tempo): nur was der Listeneintrag braucht. Vom Protokoll nur Statuswechsel und Anlage
     * (für waitingSince), keine Nachrichten. Höchstens MAX_LIST Positionen; in den Arbeitsbereichen die ältesten
     * (dringendsten), im Archiv die neuesten.
     */
    public static function listCriteria(string $area): Criteria
    {
        $plan = self::listPlan($area);
        $criteria = new Criteria();
        foreach ($plan['associations'] as $association) {
            $criteria->addAssociation($association);
        }
        $criteria->getAssociation('logs')->addFilter(new EqualsAnyFilter('action', $plan['logActions']));
        $criteria->setLimit($plan['limit']);
        $criteria->addSorting(new FieldSorting('createdAt', $plan['newestFirst'] ? FieldSorting::DESCENDING : FieldSorting::ASCENDING));

        return $criteria;
    }

    /**
     * Was eine Liste lädt, als reine Daten (testbar ohne Shopware).
     *
     * @return array{associations: list<string>, logActions: list<string>, limit: int, newestFirst: bool}
     */
    public static function listPlan(string $area): array
    {
        return [
            'associations' => ['order.orderCustomer', 'orderLineItem', 'currentFile.checkItems', 'approvals'],
            'logActions' => self::WAITING_ACTIONS,
            'limit' => self::MAX_LIST,
            'newestFirst' => $area === 'archiv',
        ];
    }

    private function baseCriteria(?array $ids = null): Criteria
    {
        $criteria = new Criteria($ids);
        $criteria->addAssociation('order.orderCustomer');
        $criteria->addAssociation('orderLineItem');
        $criteria->addAssociation('currentFile.checkItems');
        $criteria->addAssociation('messages');
        $criteria->addAssociation('logs');
        $criteria->addAssociation('approvals');

        return $criteria;
    }

    /**
     * Offene Anfrage zum Datentausch (Admin-API 0.6 `exchange`), null, wenn keine.
     *
     * @param array<int|string, ProbaArtworkFileEntity> $files
     *
     * @return array<string, mixed>|null
     */
    private function exchange(ProbaArtworkEntity $artwork, array $files): ?array
    {
        $requested = null;
        foreach ($files as $file) {
            if ($file->getStatus() === ArtworkFileStatus::REQUESTED && ($requested === null || $file->getVersionNumber() > $requested->getVersionNumber())) {
                $requested = $file;
            }
        }
        if ($requested === null) {
            return null;
        }
        $info = $this->handovers->exchangeInfo($artwork->getId(), $artwork->getOrderLineItemId(), Context::createDefaultContext());

        return [
            'versionId' => $requested->getId(),
            'versionNumber' => $requested->getVersionNumber(),
            'currentVersionId' => $artwork->getCurrentFileId(),
            'requestedAt' => $requested->getCreatedAt()?->format(\DATE_ATOM),
            'source' => $requested->getSource(),
            'note' => $requested->getNote(),
            'target' => $info['target'],
            'supplierName' => $info['supplierName'],
        ];
    }

    /**
     * Hat der Kunde eine andere Datei freigegeben als die aktuelle? (Admin-API 0.15; z. B. nach „Verschieben“ zurück in die Prüfung)
     *
     * @return array{approvedVersionNumber: int|null, approvedAt: string|null}|null
     */
    private function changedSinceApproval(ProbaArtworkEntity $artwork): ?array
    {
        $approved = [];
        foreach ($artwork->getApprovals() ?? [] as $approval) {
            $approved[] = [
                'result' => $approval->getResult(), 'fileId' => $approval->getArtworkFileId(),
                'createdAt' => $approval->getCreatedAt()?->format(\DATE_ATOM), 'decidedAt' => $approval->getDecidedAt()?->format(\DATE_ATOM),
            ];
        }
        $last = ApprovalRules::changedSinceApproval($approved, $artwork->getCurrentFileId());

        return $last === null ? null : [
            'approvedVersionNumber' => $artwork->getFiles()?->get($last['fileId'])?->getVersionNumber(),
            'approvedAt' => $last['decidedAt'],
        ];
    }

    /**
     * Aktueller bzw. letzter Korrekturabzug (Admin-API 0.4 `approval`), null, wenn nie gesendet.
     *
     * @return array<string, mixed>|null
     */
    private function approval(ProbaArtworkEntity $artwork): ?array
    {
        $latest = $this->latestApproval($artwork);
        if ($latest === null) {
            return null;
        }
        $version = $artwork->getFiles()?->get($latest->getArtworkFileId());

        return [
            'id' => $latest->getId(),
            'state' => ApprovalRules::state($latest->getResult(), $latest->getSupersededAt(), $latest->getExpiresAt(),
                $artwork->getStatus(), $artwork->getCurrentFileId(), $latest->getArtworkFileId()),
            'versionId' => $latest->getArtworkFileId(),
            'versionNumber' => $version?->getVersionNumber() ?? ($artwork->getCurrentFile()?->getId() === $latest->getArtworkFileId() ? $artwork->getCurrentFile()?->getVersionNumber() : null),
            'sentAt' => $latest->getCreatedAt()?->format(\DATE_ATOM),
            'expiresAt' => $latest->getExpiresAt()->format(\DATE_ATOM),
            'reminderCount' => $latest->getReminderCount(),
            'lastReminderAt' => $latest->getLastReminderAt()?->format(\DATE_ATOM),
            'remindersStoppedAt' => $latest->getRemindersStoppedAt()?->format(\DATE_ATOM),
            'decidedAt' => $latest->getDecidedAt()?->format(\DATE_ATOM),
            // G-25: Wunschtext bzw. Anmerkung des Kunden und sein Name direkt auf der Karte (Admin-API 0.14.2)
            'comment' => $latest->getComment(),
            'decidedBy' => $latest->getName(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function queueItem(ProbaArtworkEntity $artwork, string $locale): array
    {
        $file = $artwork->getCurrentFile();
        $due = $this->dueDate($artwork);
        $order = $artwork->getOrder();
        $case = $this->customerService($artwork);

        return [
            'artworkId' => $artwork->getId(),
            'baseNumber' => $this->numbers->forArtwork($artwork),
            'status' => $artwork->getStatus(),
            'area' => self::areaOf($artwork->getStatus(), $artwork->getPaymentHold()),
            'paymentHold' => PaymentHoldRules::view($artwork->getPaymentHold()),
            'order' => [
                'id' => $artwork->getOrderId(),
                'orderNumber' => (string) $order?->getOrderNumber(),
                'orderDate' => ($order?->getOrderDateTime() ?? $artwork->getCreatedAt())?->format(\DATE_ATOM),
            ],
            'customer' => $this->customer($artwork),
            'lineItem' => [
                'id' => $artwork->getOrderLineItemId(),
                'label' => (string) $artwork->getOrderLineItem()?->getLabel(),
                'quantity' => (int) $artwork->getOrderLineItem()?->getQuantity(),
                'position' => (int) $artwork->getOrderLineItem()?->getPosition(),
            ],
            'checkOption' => $artwork->getCheckOption(),
            'delivery' => $artwork->getDelivery(),
            'externalChannel' => $artwork->getExternalChannel(),
            'currentFile' => $file === null ? null : [
                'id' => $file->getId(), 'versionNumber' => $file->getVersionNumber(), 'fileName' => $file->getFileName(),
                'type' => $file->getType() ?? 'other', 'quickCheckStatus' => $file->getQuickCheckStatus(),
                'createdAt' => $file->getCreatedAt()?->format(\DATE_ATOM),
            ],
            'checklist' => ArtworkStatusProvider::toArray($artwork)['checklist'],
            'dueDate' => $due,
            'waitingSince' => $this->waitingSince($artwork),
            'reminderCount' => $artwork->getReminderCount(),
            'urgency' => $case !== null ? CustomerServiceRules::URGENCY : self::urgency($due),
            'customerService' => $case,
            'reuse' => ($r = ReuseRules::view($artwork->getReuse())) !== null ? ['sourceOrderNumber' => $r['sourceOrderNumber'], 'sameTarget' => $r['sameTarget']] : null,
            'productionReturn' => ProductionReturnRules::queueView($artwork->getProductionReturn(), $artwork->getStatus()),
            'externalRequest' => StationRules::view(StationRules::openRequest($artwork->getExternalRequest())),
            'nextAction' => StationRules::openRequest($artwork->getExternalRequest()) !== null
                ? ProbaTexts::get('next.external_request', $locale)
                : (PaymentHoldRules::active($artwork->getPaymentHold())
                ? ProbaTexts::get('next.payment_hold', $locale)
                : ($case !== null
                ? ProbaTexts::get(CustomerServiceRules::nextActionKey($case['reason']), $locale)
                : (ProbaTexts::get('next.' . $artwork->getStatus(), $locale) === 'next.' . $artwork->getStatus() ? null : ProbaTexts::get('next.' . $artwork->getStatus(), $locale)))),
        ];
    }

    /**
     * Seit wann im aktuellen Status: letzter Statuswechsel im Protokoll, sonst Anlage.
     */
    private function waitingSince(ProbaArtworkEntity $artwork): string
    {
        $latest = $artwork->getCreatedAt();
        foreach ($artwork->getLogs() ?? [] as $log) {
            if (\in_array($log->getAction(), self::WAITING_ACTIONS, true) && $log->getCreatedAt() !== null && ($latest === null || $log->getCreatedAt() > $latest)) {
                $latest = $log->getCreatedAt();
            }
        }

        return ($latest ?? new \DateTimeImmutable())->format(\DATE_ATOM);
    }

    private function dueDate(ProbaArtworkEntity $artwork): ?string
    {
        $date = $artwork->getOrderLineItem()?->getPayload()['ldDeliveryDate'] ?? null;

        return \is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}/', $date) === 1 ? substr($date, 0, 10) : null;
    }

    /**
     * @return array{name: string, company: string|null, email: string|null, customerNumber: string|null}
     */
    private function customer(ProbaArtworkEntity $artwork): array
    {
        $customer = $artwork->getOrder()?->getOrderCustomer();

        return [
            'name' => $this->customerName($artwork),
            'company' => $customer?->getCompany() ?: null,
            'email' => $customer?->getEmail() ?: null,
            'customerNumber' => $customer?->getCustomerNumber() ?: null,
        ];
    }

    private function customerName(ProbaArtworkEntity $artwork): string
    {
        $customer = $artwork->getOrder()?->getOrderCustomer();

        return $customer !== null ? trim($customer->getFirstName() . ' ' . $customer->getLastName()) : '';
    }

    /**
     * Konfiguration lesbar (Mensura-Payload: Gruppe und Wert mit Namen).
     *
     * @return list<array{group: string, value: string}>
     */
    private function options(ProbaArtworkEntity $artwork): array
    {
        $options = [];
        foreach ((array) ($artwork->getOrderLineItem()?->getPayload()['ldMensura']['options'] ?? []) as $option) {
            if (\is_array($option)) {
                $options[] = [
                    'group' => (string) ($option['groupName'] ?? $option['group'] ?? ''),
                    'value' => (string) ($option['valueName'] ?? $option['value'] ?? ''),
                ];
            }
        }

        return $options;
    }

    /**
     * @param array<string, string> $users
     *
     * @return array<string, mixed>
     */
    private function checkItem(ProbaCheckItemEntity $item, array $users, string $locale): array
    {
        // feste Punkte des Prüfprofils (Q48) tragen ihren Text selbst
        $label = $item->getManual() && ManualItems::isManualKey($item->getRuleKey()) && $item->getMessage() !== null
            ? $item->getMessage()
            : ProbaTexts::get('rule.' . $item->getRuleKey(), $locale);

        return [
            'id' => $item->getId(),
            'ruleKey' => $item->getRuleKey(),
            'label' => $label === 'rule.' . $item->getRuleKey() ? $item->getRuleKey() : $label,
            'result' => $item->getResult(),
            'origin' => $item->getOrigin(),
            'manual' => $item->getManual(),
            'message' => $item->getMessage(),
            'value' => $item->getValue(),
            'expected' => $item->getExpected(),
            'done' => $item->getDone(),
            'doneBy' => $item->getDone()
                ? ($item->getDoneByUserId() !== null ? ($users[$item->getDoneByUserId()] ?? '?') : ProbaTexts::get('actor.system', $locale))
                : null,
            'doneAt' => $item->getDone() ? ($item->getDoneAt() ?? $item->getCreatedAt())?->format(\DATE_ATOM) : null,
            'note' => $item->getNote(),
            'position' => $item->getPosition(),
        ];
    }

    /**
     * @param array<string, string> $users
     *
     * @return array<string, mixed>
     */
    private function file(ProbaArtworkFileEntity $file, array $users, string $customerName, string $baseNumber): array
    {
        $fileUrl = '/api/_action/ld-proba/artwork-file/' . $file->getId() . '/file';
        $analysis = $file->getAnalysis() ?? [];
        $uploadedBy = match ($file->getSource()) {
            ArtworkFileSource::STAFF => $file->getUserId() !== null ? ($users[$file->getUserId()] ?? null) : null,
            default => $customerName !== '' ? $customerName : null,
        };

        return [
            'id' => $file->getId(),
            'versionNumber' => $file->getVersionNumber(),
            'status' => $file->getStatus(),
            'source' => $file->getSource(),
            'uploadedBy' => $uploadedBy,
            'fileName' => $file->getFileName(),
            'internalName' => ArtworkNaming::internalName($baseNumber, $file->getVersionNumber()), // Admin-API 0.13
            'parts' => VersionParts::adminView($file->getParts(), $baseNumber, $file->getVersionNumber(), $fileUrl),
            'size' => $file->getSize(),
            'type' => $file->getType() ?? 'other',
            'sha256' => $file->getSha256(),
            'pageCount' => $file->getPageCount(),
            'colorSpace' => $file->getColorSpace(),
            'pageList' => array_values($analysis['pageList'] ?? []),
            'spotColors' => array_values($analysis['spotColors'] ?? []),
            'cutContour' => $analysis['cutContour'] ?? null,
            'quickCheck' => $file->getQuickCheck() ?? ['status' => CheckResult::NOT_CHECKED, 'results' => []],
            'deepCheck' => DeepCheckView::fromReport($file->getReport()),   // Admin-API 0.8, nur Admin
            'distribution' => array_values($file->getDistribution() ?? []),
            'answers' => array_values($file->getAnswers() ?? []),
            'note' => $file->getNote(),
            'createdAt' => $file->getCreatedAt()?->format(\DATE_ATOM),
            'supersededAt' => $file->getSupersededAt()?->format(\DATE_ATOM),
            'checkedAt' => $file->getCheckedAt()?->format(\DATE_ATOM),
            'approvedAt' => $file->getApprovedAt()?->format(\DATE_ATOM),
            'handedOverAt' => $file->getHandedOverAt()?->format(\DATE_ATOM),
            'fileUrl' => $fileUrl,
            'preview' => QuickCheckService::preview($file->getType() ?? 'other'),
        ];
    }

    /**
     * Aktionen nach Status (ArtworkWorkflowService::ALLOWED) und Rechten des Benutzers.
     *
     * @return list<string>
     */
    private function allowedActions(ProbaArtworkEntity $artwork, Context $context): array
    {
        $actions = [];
        foreach (ArtworkWorkflowService::ALLOWED as $action => $statuses) {
            if (\in_array($artwork->getStatus(), $statuses, true)) {
                $actions[] = $action;
            }
        }
        $actions[] = 'note';
        // Korrekturabzug senden bzw. neu senden; Erinnerungen neu starten nach der dritten (Admin-API 0.4)
        if ($artwork->getCurrentFileId() !== null && \in_array($artwork->getStatus(), ApprovalRules::REQUEST_ALLOWED, true)) {
            $actions[] = 'approval_request';
        }
        $approval = $this->approval($artwork);
        if ($approval !== null && $approval['state'] === ApprovalRules::STATE_OPEN && $approval['remindersStoppedAt'] !== null) {
            $actions[] = 'approval_reminders_restart';
        }
        // nach der Übergabe: Upload wird zum Datentausch (Admin-API 0.6)
        if (\in_array($artwork->getStatus(), ArtworkVersionService::ACCEPTS_VERSION, true) || \in_array($artwork->getStatus(), ExchangeRules::STATUSES, true)) {
            $actions[] = 'upload';
        }
        if ($artwork->getStatus() === ArtworkStatus::EXCHANGE_REQUESTED) {
            foreach ($artwork->getFiles() ?? [] as $file) {
                if ($file->getStatus() === ArtworkFileStatus::REQUESTED) {
                    $actions[] = 'exchange_decide';
                    break;
                }
            }
        }
        if ($artwork->getCurrentFileId() === null) {
            $actions = array_values(array_diff($actions, ['check_item', 'question']));
        } elseif ($artwork->getOrderId() !== null) {
            // Datenservice vorschlagen (Ordo 1.26, 5.17.4, E20): nur mit Druckdaten und Bestellung; das Zahlungstor nimmt es heraus
            $actions[] = 'data_service';
        }

        // storniert (Testtag B19): Akte geschlossen, nur Notizen
        if ($artwork->getStatus() === ArtworkStatus::CANCELLED) {
            $actions = ['note'];
        }

        $source = $context->getSource();
        if ($source instanceof AdminApiSource && !$source->isAdmin() && !$source->isAllowed('ld_proba.editor')) {
            $actions = array_values(array_diff($actions, self::EDITOR_ACTIONS));
        }
        if (\in_array($artwork->getStatus(), [ArtworkStatus::RELEASED, ArtworkStatus::EXCHANGE_REQUESTED], true)
            && $context->scope(Context::SYSTEM_SCOPE, fn (Context $c): bool => $this->handovers->resendable($artwork->getId(), $c))) {
            $actions[] = 'resend';
        }
        // Übergeben und erneut senden nur mit eigenem Recht (Q20)
        if ($source instanceof AdminApiSource && !$source->isAdmin() && !$source->isAllowed('ld_proba.release')) {
            $actions = array_values(array_diff($actions, ['release', 'resend', 'exchange_decide']));
        }

        // Zahlungstor (Admin-API 0.12): nur Notiz und neue Daten
        $actions = PaymentHoldRules::filterActions(array_values(array_unique($actions)), $artwork->getPaymentHold());
        // Anfrage von außen entscheiden (Ordo 1.22, 5.13.5), auch während des Zahlungstors
        if (StationRules::openRequest($artwork->getExternalRequest()) !== null
            && (!$source instanceof AdminApiSource || $source->isAdmin() || $source->isAllowed('ld_proba.editor'))) {
            $actions[] = 'request_decide';
        }

        return $actions;
    }

    /**
     * Namen der Benutzer, die in Checkliste, Versionen und Protokoll vorkommen.
     *
     * @return array<string, string>
     */
    private function userNames(ProbaArtworkEntity $artwork, Context $context): array
    {
        $ids = [];
        foreach ($artwork->getFiles() ?? [] as $file) {
            if ($file->getUserId() !== null) {
                $ids[] = $file->getUserId();
            }
            foreach ($file->getCheckItems() ?? [] as $item) {
                if ($item->getDoneByUserId() !== null) {
                    $ids[] = $item->getDoneByUserId();
                }
            }
        }
        foreach ($artwork->getLogs() ?? [] as $log) {
            if ($log->getUserId() !== null) {
                $ids[] = $log->getUserId();
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }
        $names = [];
        foreach ($context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->userRepository->search(new Criteria($ids), $c)->getEntities()) as $user) {
            $names[$user->getId()] = trim($user->getFirstName() . ' ' . $user->getLastName()) ?: $user->getUsername();
        }

        return $names;
    }

    private function locale(Context $context): string
    {
        $criteria = (new Criteria([$context->getLanguageId()]))->addAssociation('locale');
        $language = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->languageRepository->search($criteria, $c)->getEntities()->first());

        return $language?->getLocale()?->getCode() ?? 'de-DE';
    }
}
