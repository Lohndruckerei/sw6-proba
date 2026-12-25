<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Account;

use Lohndruckerei\Proba\Service\Move\MoveFreeze;
use Lohndruckerei\Proba\Core\Content\Acknowledgement\AcknowledgementSource;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileSource;
use Lohndruckerei\Proba\Core\Content\Message\MessageKind;
use Lohndruckerei\Proba\Service\QuickCheck\CheckProfileResolver;
use Lohndruckerei\Proba\Service\Reorder\ReuseRules;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Service\Naming\BaseNumberService;
use Lohndruckerei\Proba\Service\Naming\VersionParts;
use Lohndruckerei\Proba\Service\Upload\UploadException;
use Lohndruckerei\Proba\Service\Upload\UploadOptions;
use Lohndruckerei\Proba\Service\Workflow\ApprovalService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkLinkService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkVersionService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkWorkflowService;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;


/**
 * Druckdaten im Kundenkonto (Store-API 0.7, U8/U9, account-artwork.schema.json): nur angemeldete Kunden (keine Gäste,
 * Q35), nur eigene Bestellungen. Nur Kundensicht: Vorname des Mitarbeiters, keine internen Notizen, keine Checkliste,
 * kein Prüfbericht, nichts aus EK oder Marge.
 * Neue Daten gehen über denselben Weg wie der Link „Neue Daten hochladen“ (Quelle customer, Weg account im Protokoll).
 */
class ArtworkAccountService
{
    public const CHANNEL = 'account';
    private const MAX_ORDERS = 50;

    /** @var array<string, string|null> */
    private array $firstNames = [];

    public function __construct(
        private readonly EntityRepository $artworkRepository,
        private readonly EntityRepository $orderRepository,
        private readonly EntityRepository $messageRepository,
        private readonly EntityRepository $logRepository,
        private readonly EntityRepository $userRepository,
        private readonly ArtworkWorkflowService $workflow,
        private readonly ArtworkVersionService $versions,
        private readonly ArtworkLinkService $links,
        private readonly ApprovalService $approvals,
        private readonly UploadOptions $options,
        private readonly CheckProfileResolver $profiles,
        private readonly BaseNumberService $numbers,
        private readonly EntityRepository $approvalRepository,
        private readonly CompanyScope $company,
        private readonly MoveFreeze $freeze,
    ) {
    }

    /**
     * Kurzstand je Bestellung für die Bestellübersicht; unbekannte oder fremde IDs fehlen einfach.
     *
     * @param list<mixed> $orderIds
     *
     * @return array{orders: list<array<string, mixed>>}
     */
    public function summary(array $orderIds, SalesChannelContext $context): array
    {
        $customerId = $this->customerId($context);
        $ids = array_slice(array_values(array_unique(array_filter($orderIds, static fn ($id): bool => \is_string($id) && Uuid::isValid($id)))), 0, self::MAX_ORDERS);
        if ($ids === []) {
            return ['orders' => []];
        }
        $orders = $this->orders($ids, $this->company->customerIds($customerId), $context->getContext());
        $artworks = $this->artworkRepository->search(
            (new Criteria())->addFilter(new EqualsAnyFilter('orderId', array_keys($orders))),
            $context->getContext()
        )->getEntities();
        $actions = [];
        $statuses = [];
        foreach ($artworks as $artwork) {
            $status = $this->freeze->customerStatus($artwork);
            $actions[$artwork->getOrderId()][] = AccountRules::nextAction($status);
            $statuses[$artwork->getOrderId()][] = $status;
        }
        $list = [];
        foreach ($ids as $id) {
            if (isset($orders[$id], $actions[$id])) {
                $list[] = ['orderId' => $id] + AccountRules::summary($actions[$id], $statuses[$id]);
            }
        }

        return ['orders' => $list];
    }

    /**
     * Druckdaten aller Positionen einer eigenen Bestellung.
     *
     * @return array<string, mixed>
     */
    public function order(string $orderId, SalesChannelContext $context, string $routePrefix): array
    {
        $customerId = $this->customerId($context);
        $order = Uuid::isValid($orderId) ? ($this->orders([$orderId], $this->company->customerIds($customerId), $context->getContext())[$orderId] ?? null) : null;
        if ($order === null) {
            throw new UploadException(404, 'PROBA__ORDER_NOT_FOUND', 'account.order_not_found');
        }
        $artworks = $this->artworkRepository->search(
            (new Criteria())->addFilter(new EqualsFilter('orderId', $orderId))->addAssociation('orderLineItem')->addAssociation('currentFile'),
            $context->getContext()
        )->getEntities()->getElements();
        usort($artworks, static fn (ProbaArtworkEntity $a, ProbaArtworkEntity $b): int => (int) $a->getOrderLineItem()?->getPosition() <=> (int) $b->getOrderLineItem()?->getPosition());

        return [
            'orderId' => $orderId,
            'orderNumber' => (string) $order->getOrderNumber(),
            'items' => array_map(fn (ProbaArtworkEntity $a): array => $this->item($a, $order, $context, $routePrefix), $artworks),
        ];
    }

    /**
     * Neue Daten aus dem Konto (U8) bzw. Anfrage zum Datentausch nach der Übergabe (U9).
     *
     * @param array<string, mixed> $body {uploadId, currentVersionId, acknowledgements?, distribution?, answers?}
     *
     * @return array<string, mixed> neuer Stand der Position ($defs/item)
     */
    public function attach(string $lineItemId, array $body, SalesChannelContext $context, string $routePrefix, ?string $ip): array
    {
        [$artwork, $order] = $this->artwork($lineItemId, $context, false, CompanyScope::UPLOAD);
        $uploadIds = VersionParts::uploadIds($body); // ab 0.9 auch uploadIds[] (Teile a, b …)
        if ($uploadIds === null || $uploadIds === []) {
            throw UploadException::invalid('uploadId');
        }
        if (!\array_key_exists('currentVersionId', $body) || ($body['currentVersionId'] !== null && !\is_string($body['currentVersionId']))) {
            throw UploadException::invalid('currentVersionId');
        }
        $upload = AccountRules::upload($artwork->getStatus(), AccountRules::orderClosed($order->getStateMachineState()?->getTechnicalName()));
        if (!$upload['canUpload']) {
            throw new UploadException(409, 'PROBA__UPLOAD_NOT_ALLOWED', 'account.upload_not_allowed', [],
                ['uploadBlockedReason' => $upload['uploadBlockedReason'], 'item' => $this->item($artwork, $order, $context, $routePrefix)]);
        }
        // Nie mit veralteten Daten arbeiten (W5): die Datei gilt der Version, die der Kunde gesehen hat
        if ($body['currentVersionId'] !== $artwork->getCurrentFileId()) {
            throw new UploadException(409, 'PROBA__VERSION_OUTDATED', 'account.version_outdated', [], ['item' => $this->item($artwork, $order, $context, $routePrefix)]);
        }

        $this->links->attachUpload(
            $artwork,
            $uploadIds,
            \is_array($body['acknowledgements'] ?? null) ? array_values($body['acknowledgements']) : [],
            $context,
            $ip,
            \is_array($body['distribution'] ?? null) ? array_values($body['distribution']) : null,
            \is_array($body['answers'] ?? null) ? array_values($body['answers']) : null,
            'Neue Daten im Kundenkonto',
            ArtworkFileSource::CUSTOMER,
            AcknowledgementSource::SHOP,
            self::CHANNEL,
        );
        $this->closeOpenLinks($artwork->getId(), $context->getContext());

        [$artwork, $order] = $this->artwork($lineItemId, $context, false, CompanyScope::UPLOAD);

        return $this->item($artwork, $order, $context, $routePrefix);
    }

    /**
     * Antwort auf eine Rückfrage (Store-API 0.9.9): Text an die Akte, Status zurück in die Prüfung.
     *
     * @param array<string, mixed> $body {text, currentVersionId}
     *
     * @return array<string, mixed> neuer Stand der Position ($defs/item)
     */
    public function reply(string $lineItemId, array $body, SalesChannelContext $context, string $routePrefix): array
    {
        [$artwork, $order] = $this->artwork($lineItemId, $context, false, CompanyScope::UPLOAD);
        $text = \is_string($body['text'] ?? null) ? trim($body['text']) : '';
        if ($text === '' || mb_strlen($text) > 5000) {
            throw UploadException::invalid('text');
        }
        if (!\array_key_exists('currentVersionId', $body) || ($body['currentVersionId'] !== null && !\is_string($body['currentVersionId']))) {
            throw UploadException::invalid('currentVersionId');
        }
        if ($artwork->getStatus() !== ArtworkStatus::QUESTION) {
            throw new UploadException(409, 'PROBA__NO_QUESTION_OPEN', 'account.no_question_open', [], ['item' => $this->item($artwork, $order, $context, $routePrefix)]);
        }
        if ($body['currentVersionId'] !== $artwork->getCurrentFileId()) {
            throw new UploadException(409, 'PROBA__VERSION_OUTDATED', 'account.version_outdated', [], ['item' => $this->item($artwork, $order, $context, $routePrefix)]);
        }
        $customer = $context->getCustomer();
        $name = $customer !== null ? trim($customer->getFirstName() . ' ' . $customer->getLastName()) : null;
        $this->workflow->answer($artwork->getId(), $artwork->getCurrentFileId(), $text, $customer?->getId(), $name !== '' ? $name : null, $context->getContext());

        [$artwork, $order] = $this->artwork($lineItemId, $context, false, CompanyScope::UPLOAD);

        return $this->item($artwork, $order, $context, $routePrefix);
    }

    /**
     * Aktuelle Version der eigenen Position (Datei herunterladen bzw. im Browser zeigen, Q40).
     */
    public function currentFileId(string $lineItemId, SalesChannelContext $context): string
    {
        [$artwork] = $this->artwork($lineItemId, $context);
        if ($artwork->getCurrentFileId() === null) {
            throw new UploadException(404, 'PROBA__LINE_ITEM_NOT_FOUND', 'account.file_not_found'); // Vertrag: noch keine Datei = 404 LINE_ITEM_NOT_FOUND
        }

        return $artwork->getCurrentFileId();
    }

    /**
     * @return array<string, mixed> approval.schema.json
     */
    public function approval(string $lineItemId, SalesChannelContext $context, string $routePrefix): array
    {
        [$artwork] = $this->artwork($lineItemId, $context, true);

        return $this->approvals->viewForArtwork($artwork, $context, self::approvalBase($routePrefix, $lineItemId));
    }

    /**
     * @param array<string, mixed> $body wie POST /ld-proba/approval/{token}/decide
     *
     * @return array<string, mixed>
     */
    public function decideApproval(string $lineItemId, array $body, SalesChannelContext $context, string $routePrefix, ?string $ip): array
    {
        [$artwork] = $this->artwork($lineItemId, $context, true);

        return $this->approvals->decideForArtwork($artwork, $body, $context, self::approvalBase($routePrefix, $lineItemId), $ip);
    }

    public function approvalFileId(string $lineItemId, SalesChannelContext $context): string
    {
        [$artwork] = $this->artwork($lineItemId, $context, true);

        return $this->approvals->proofFileIdForArtwork($artwork, $context);
    }

    /**
     * Angemeldeter Kunde; Gäste haben kein Konto (Q35) und nutzen die Links aus den Mails.
     */
    public function customerId(SalesChannelContext $context): string
    {
        $customer = $context->getCustomer();
        if ($customer === null || $customer->getGuest()) {
            throw new UploadException(401, 'PROBA__LOGIN_REQUIRED', 'account.login_required');
        }

        return $customer->getId();
    }

    /**
     * Position einer eigenen Bestellung mit Druckdaten (fremd, unbekannt, ohne Druck → 404).
     *
     * @return array{0: ProbaArtworkEntity, 1: OrderEntity}
     */
    private function artwork(string $lineItemId, SalesChannelContext $context, bool $ownerOnly = false, string $permission = CompanyScope::READ): array
    {
        $customerId = $this->customerId($context);
        $scope = $ownerOnly ? [$customerId] : $this->company->customerIds($customerId, $permission);
        $artwork = Uuid::isValid($lineItemId) ? $this->artworkRepository->search(
            (new Criteria())->addFilter(new EqualsFilter('orderLineItemId', $lineItemId))->setLimit(1),
            $context->getContext()
        )->getEntities()->first() : null;
        $order = $artwork instanceof ProbaArtworkEntity ? ($this->orders([$artwork->getOrderId()], $scope, $context->getContext())[$artwork->getOrderId()] ?? null) : null;
        if (!$artwork instanceof ProbaArtworkEntity || $order === null) {
            throw new UploadException(404, 'PROBA__LINE_ITEM_NOT_FOUND', 'account.line_item_not_found');
        }

        return [$this->workflow->load($artwork->getId(), $context->getContext()), $order];
    }

    /**
     * Eigene Bestellungen (Live-Version) mit Status.
     *
     * @param list<string> $ids
     * @param list<string> $customerIds Besteller, bei Firmenkonto auch die Kollegen (CompanyScope)
     *
     * @return array<string, OrderEntity>
     */
    private function orders(array $ids, array $customerIds, Context $context): array
    {
        $criteria = (new Criteria($ids))
            ->addFilter(CustomerScope::filter($customerIds))   // dieselbe Kundenprüfung wie das Partnerportal
            ->addAssociation('stateMachineState');
        $orders = [];
        foreach ($this->orderRepository->search($criteria, $context)->getEntities() as $order) {
            $orders[$order->getId()] = $order;
        }

        return $orders;
    }

    /**
     * @return array<string, mixed> account-artwork.schema.json $defs/item
     */
    private function item(ProbaArtworkEntity $artwork, OrderEntity $order, SalesChannelContext $context, string $routePrefix): array
    {
        $system = $context->getContext();
        $status = $this->freeze->customerStatus($artwork);
        // intern verschoben: der Kunde sieht den alten Stand, Aktionen richten sich nach dem echten
        $frozenView = $status !== $artwork->getStatus();
        $lineItemId = $artwork->getOrderLineItemId();
        $target = $artwork->getTarget() ?? [];
        $profile = $this->profiles->resolve($target === [] ? null : $target, $system);
        $locale = $context->getLanguageInfo()->localeCode;
        $upload = AccountRules::upload($status, AccountRules::orderClosed($order->getStateMachineState()?->getTechnicalName()));
        $file = $artwork->getCurrentFile();
        $baseNumber = $this->numbers->forArtwork($artwork->getOrder() !== null ? $artwork : $artwork->assign(['order' => $order]));

        return [
            'orderLineItemId' => $lineItemId,
            'baseNumber' => $baseNumber,
            'position' => (int) $artwork->getOrderLineItem()?->getPosition(),
            'label' => (string) $artwork->getOrderLineItem()?->getLabel(),
            'quantity' => (int) $artwork->getOrderLineItem()?->getQuantity(),
            'status' => $status,
            'nextAction' => AccountRules::nextAction($status),
            'canUpload' => $upload['canUpload'] && !$frozenView,
            'uploadBlockedReason' => $upload['uploadBlockedReason'],
            'exchange' => AccountRules::exchange($artwork->getStatus()),
            'reuse' => ($r = ReuseRules::view($artwork->getReuse())) !== null
                ? ['sourceOrderNumber' => $r['sourceOrderNumber'], 'fileName' => $r['fileName'], 'sameTarget' => $r['sameTarget']]
                : null,
            'deliveryNote' => \in_array($status, [ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING], true) ? ProbaTexts::get('account.delivery_note', $locale) : null,
            'message' => $this->message($artwork, $status, $system),
            'currentFile' => $file === null ? null : [
                'versionId' => $file->getId(),
                'versionNumber' => $file->getVersionNumber(),
                'fileName' => $file->getFileName(),
                'uploadedAt' => $file->getCreatedAt()?->format(\DATE_ATOM),
                'source' => $file->getSource(),
                'fileUrl' => $file->getStoragePath() !== null ? $routePrefix . '/account/line-item/' . $lineItemId . '/file' : null,
                'pageCount' => $file->getPageCount(),
                'parts' => VersionParts::customerView($file->getParts(), $baseNumber, $file->getVersionNumber()),
            ],
            'versions' => $this->versionList($artwork, $baseNumber, $routePrefix, $system),
            'exchangeRequest' => $this->exchangeRequest($artwork->getId(), $system),
            'target' => [
                'widthMm' => $target['widthMm'] ?? null,
                'heightMm' => $target['heightMm'] ?? null,
                'bleedMm' => $profile['bleedMm'],
                'safetyMm' => $profile['safetyMm'],
                'quantity' => (int) ($target['quantity'] ?? $artwork->getOrderLineItem()?->getQuantity()),
                'sides' => (int) ($target['sides'] ?? 1),
                'cutType' => $target['cutType'] ?? null,
            ],
            'contactEmail' => $this->options->mail($context->getSalesChannelId()),
        ];
    }

    /**
     * Versionshistorie (Store-API 0.9 (3)): alle Versionen, die der Kunde sehen darf, neueste zuerst (AccountRules::versions).
     *
     * @return list<array<string, mixed>>
     */
    private function versionList(ProbaArtworkEntity $artwork, string $baseNumber, string $routePrefix, Context $context): array
    {
        $approvals = $this->approvalRepository->search((new Criteria())
            ->addFilter(new EqualsFilter('artworkId', $artwork->getId()))
            ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING)), $context)->getEntities();
        $proofs = [];
        $latest = null;
        foreach ($approvals as $approval) {
            $proofs[$approval->getArtworkFileId()] = true;
            $latest ??= $approval->getArtworkFileId();
        }
        $files = [];
        foreach ($this->versions->files($artwork->getId(), $context) as $file) {
            $files[] = [
                'id' => $file->getId(), 'versionNumber' => $file->getVersionNumber(), 'fileName' => $file->getFileName(),
                'parts' => $file->getParts(), 'uploadedAt' => $file->getCreatedAt()?->format(\DATE_ATOM), 'source' => $file->getSource(),
                'status' => $file->getStatus(), 'approvedAt' => $file->getApprovedAt()?->format(\DATE_ATOM), 'approvedBy' => $file->getApprovedBy(),
                'proof' => isset($proofs[$file->getId()]),
            ];
        }

        return AccountRules::versions($files, $artwork->getCurrentFileId(), $baseNumber, $latest,
            $routePrefix . '/account/line-item/' . $artwork->getOrderLineItemId() . '/approval/file');
    }

    /**
     * Letzte offene Nachricht an den Kunden: Fehlermeldung (customer_action) bzw. Rückfrage (question).
     *
     * @return array{kind: string, text: string, createdAt: string|null, author: string|null}|null
     */
    private function message(ProbaArtworkEntity $artwork, string $status, Context $context): ?array
    {
        $kind = match ($status) {
            ArtworkStatus::CUSTOMER_ACTION => MessageKind::REJECTION,
            ArtworkStatus::QUESTION => MessageKind::QUESTION,
            default => null,
        };
        if ($kind === null) {
            return null;
        }
        $message = $this->messageRepository->search((new Criteria())
            ->addFilter(new EqualsFilter('artworkId', $artwork->getId()))
            ->addFilter(new EqualsFilter('direction', MessageKind::DIRECTION_OUT))
            ->addFilter(new EqualsFilter('kind', $kind))
            ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING))
            ->setLimit(1), $context)->getEntities()->first();
        if ($message === null) {
            return null;
        }

        return ['kind' => $kind, 'text' => $message->getText(), 'createdAt' => $message->getCreatedAt()?->format(\DATE_ATOM), 'author' => $this->firstName($message->getUserId(), $context)];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function exchangeRequest(string $artworkId, Context $context): ?array
    {
        $logs = $this->logRepository->search((new Criteria())
            ->addFilter(new EqualsFilter('artworkId', $artworkId))
            ->addFilter(new EqualsAnyFilter('action', ['exchange.requested', 'exchange.declined', 'exchange.accepted']))
            ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING))
            ->setLimit(20), $context)->getEntities();
        if ($logs->count() === 0) {
            return null;
        }
        $decisions = [];
        foreach ($logs as $log) {
            $decisions[] = [
                'action' => $log->getAction(), 'fileId' => $log->getArtworkFileId(),
                'createdAt' => $log->getCreatedAt()?->format(\DATE_ATOM),
                'text' => \is_string($log->getNewValue()['text'] ?? null) ? $log->getNewValue()['text'] : null,
            ];
        }
        $files = [];
        foreach ($this->versions->files($artworkId, $context) as $file) {
            $files[] = ['id' => $file->getId(), 'status' => $file->getStatus(), 'fileName' => $file->getFileName(), 'createdAt' => $file->getCreatedAt()?->format(\DATE_ATOM)];
        }

        return AccountRules::exchangeRequest($files, $decisions);
    }

    /**
     * Offene Links „Neue Daten hochladen“ der Position gelten nach dem Upload aus dem Konto als benutzt.
     */
    private function closeOpenLinks(string $artworkId, Context $context): void
    {
        $ids = $this->messageRepository->searchIds((new Criteria())
            ->addFilter(new EqualsFilter('artworkId', $artworkId))
            ->addFilter(new EqualsAnyFilter('kind', ArtworkLinkService::LINK_KINDS))
            ->addFilter(new EqualsFilter('linkUsedAt', null)), $context)->getIds();
        if ($ids !== []) {
            $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
            $this->messageRepository->update(array_map(static fn ($id): array => ['id' => $id, 'linkUsedAt' => $now], array_values($ids)), $context);
        }
    }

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

    private static function approvalBase(string $routePrefix, string $lineItemId): string
    {
        return $routePrefix . '/account/line-item/' . $lineItemId . '/approval';
    }
}
