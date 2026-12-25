<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

use Lohndruckerei\Proba\Service\Move\MoveFreeze;
use Lohndruckerei\Proba\Core\Content\Acknowledgement\AcknowledgementSource;
use Lohndruckerei\Proba\Core\Content\Approval\ProbaApprovalEntity;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileSource;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileEntity;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Core\Content\Message\MessageKind;
use Lohndruckerei\Proba\Core\Content\Message\ProbaMessageEntity;
use Lohndruckerei\Proba\Core\Event\Flow\AbstractArtworkFlowEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovalDeclinedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovalRequestedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovedEvent;
use Lohndruckerei\Proba\Service\Handover\TokenVault;
use Lohndruckerei\Proba\Service\Payment\PaymentHoldRules;
use Lohndruckerei\Proba\Service\QuickCheck\CheckProfileResolver;
use Lohndruckerei\Proba\Service\Naming\VersionParts;
use Lohndruckerei\Proba\Service\Upload\UploadException;
use Lohndruckerei\Proba\Service\Upload\UploadOptions;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Druckfreigabe des Korrekturabzugs (K2, Store-API 0.5.1):
 * - request(): Mitarbeiter (Arbeitsplatz) bzw. Ordo-Kundenservice sendet den Korrekturabzug der aktuellen Version →
 *   awaiting_approval, Link /ld-proba/freigabe/{token} im Ereignis proba.artwork.approval_requested (Mail per Flow)
 * - view(): Stand für die Freigabeseite (approval.schema.json)
 * - decide(): Kunde gibt frei (→ approved) oder lehnt ab (Kommentar → Arbeitsplatz, Q25; neue Daten → neue Version
 *   wie beim Link „Neue Daten hochladen“)
 *
 * Höchstens ein offener Korrekturabzug je Position: ein neuer macht die älteren `superseded`, ebenso jede neue Version.
 * Jede Entscheidung wird gespeichert (Zeitpunkt, IP, Version, Wortlaut mit Hash, Name, Kommentar) und protokolliert.
 */
class ApprovalService
{
    public const PAGE_PATH = '/ld-proba/freigabe/';

    /** Weg der Entscheidung im Protokoll (Store-API 0.7) */
    public const CHANNEL_LINK = 'link';
    public const CHANNEL_ACCOUNT = 'account';
    public const CHANNEL_PORTAL = 'portal';

    /** je Weg: Quelle der Hinweis-Bestätigung, Quelle einer neuen Version, Protokolltexte */
    private const VIA = [
        self::CHANNEL_LINK => ['ack' => AcknowledgementSource::LINK, 'file' => ArtworkFileSource::LINK,
            'approved' => 'Druckfreigabe über den Link', 'upload' => 'Neue Daten zum Korrekturabzug'],
        self::CHANNEL_ACCOUNT => ['ack' => AcknowledgementSource::SHOP, 'file' => ArtworkFileSource::CUSTOMER,
            'approved' => 'Druckfreigabe durch den Kunden im Konto', 'upload' => 'Neue Daten zum Korrekturabzug im Kundenkonto'],
        self::CHANNEL_PORTAL => ['ack' => AcknowledgementSource::PORTAL, 'file' => ArtworkFileSource::PORTAL,
            'approved' => 'Druckfreigabe durch den Kunden im Partnerportal', 'upload' => 'Neue Daten zum Korrekturabzug im Partnerportal'],
    ];

    /** Dateitypen, die der Browser selbst zeigen kann (PDF über pdf.js) */
    private const BROWSER_TYPES = ['pdf', 'jpg', 'png'];

    /** @var array<string, string> Sprach-ID → Locale */
    private array $locales = [];

    public function __construct(
        private readonly EntityRepository $approvalRepository,
        private readonly EntityRepository $messageRepository,
        private readonly EntityRepository $acknowledgementRepository,
        private readonly EntityRepository $logRepository,
        private readonly EntityRepository $languageRepository,
        private readonly EntityRepository $userRepository,
        private readonly ArtworkWorkflowService $workflow,
        private readonly ArtworkVersionService $versions,
        private readonly ArtworkLinkService $links,
        private readonly CheckProfileResolver $profiles,
        private readonly UploadOptions $options,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        private readonly ?TokenVault $vault = null,
        private readonly ?MoveFreeze $freeze = null,
    ) {
    }

    /**
     * Korrekturabzug der aktuellen Version senden.
     *
     * @return array{approvalId: string, token: string, approvalUrl: string|null, expiresAt: string}
     */
    public function request(string $artworkId, ?string $versionId, ?string $text, Context $context): array
    {
        $userId = self::userId($context);

        return $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($artworkId, $versionId, $text, $userId): array {
            $artwork = $this->workflow->load($artworkId, $c);
            if ($versionId !== $artwork->getCurrentFileId() || $artwork->getCurrentFileId() === null) {
                throw WorkflowException::versionOutdated($artworkId, $versionId, $artwork->getCurrentFileId());
            }
            if (!\in_array($artwork->getStatus(), ApprovalRules::REQUEST_ALLOWED, true)) {
                throw WorkflowException::statusNotAllowed($artworkId, $artwork->getStatus(), 'approval_request');
            }
            // Zahlungstor (Q51): kein Korrekturabzug, solange die Bestellung auf die Zahlung wartet
            if (!PaymentHoldRules::allows($artwork->getPaymentHold(), 'approval_request')) {
                throw WorkflowException::paymentHold($artworkId, 'approval_request');
            }
            $order = $artwork->getOrder();
            if ($order === null) {
                throw WorkflowException::notFound();
            }
            $now = new \DateTimeImmutable();
            $superseded = $this->supersedeOpen($artworkId, $c);

            $messageId = null;
            $text = $text !== null ? trim(mb_substr($text, 0, 5000)) : '';
            if ($text !== '') {
                $messageId = Uuid::randomHex();
                $this->messageRepository->create([[
                    'id' => $messageId, 'artworkId' => $artworkId, 'artworkFileId' => $artwork->getCurrentFileId(),
                    'direction' => MessageKind::DIRECTION_OUT, 'kind' => MessageKind::APPROVAL_REQUEST, 'text' => $text,
                    'notifyCustomer' => true, 'userId' => $userId, 'authorName' => $this->userName($userId, $c),
                ]], $c);
            }

            $token = ArtworkWorkflowService::newToken();
            $approvalId = Uuid::randomHex();
            $expires = $now->modify('+' . $this->workflow->customerLinkDays() . ' days');
            $this->approvalRepository->create([[
                'id' => $approvalId, 'artworkId' => $artworkId, 'artworkFileId' => $artwork->getCurrentFileId(),
                'messageId' => $messageId, 'tokenHash' => hash('sha256', $token), 'expiresAt' => $expires->format(\DATE_ATOM),
                'linkToken' => $this->vault?->encrypt($token), // derselbe Link in der Erinnerung (Q24)
                'userId' => $userId,
            ]], $c);

            $version = $artwork->getCurrentFile()?->getVersionNumber() ?? 1;
            // System-Scope behält die Quelle (Benutzer) für Protokoll und status_changed
            $this->workflow->setStatus($artwork, ArtworkStatus::AWAITING_APPROVAL, 'Korrekturabzug gesendet (Version ' . $version . ')', $c);
            $this->log($artwork, 'approval.requested', null, ['approvalId' => $approvalId, 'versionNumber' => $version, 'expiresAt' => $expires->format(\DATE_ATOM), 'superseded' => $superseded], null, $userId, null, $c);

            $url = $this->workflow->shopUrl($order, self::PAGE_PATH . $token, $c);
            $this->dispatch(new ArtworkApprovalRequestedEvent($order, $this->values($artwork, ArtworkStatus::AWAITING_APPROVAL) + [
                'approvalUrl' => $url, 'approvalExpiresAt' => $expires->format(\DATE_ATOM), 'message' => $text !== '' ? $text : null,
            ], $c));

            return ['approvalId' => $approvalId, 'token' => $token, 'approvalUrl' => $url, 'expiresAt' => $expires->format(\DATE_ATOM)];
        });
    }

    /**
     * @return array<string, mixed> approval.schema.json
     */
    public function view(string $token, SalesChannelContext $context, string $routePrefix): array
    {
        [$approval, $artwork] = $this->find($token, $context->getContext());

        return $this->toArray($approval, $artwork, $routePrefix . '/approval/' . $token, $context);
    }

    /**
     * @param array<string, mixed> $body decide-Body laut Vertrag
     *
     * @return array<string, mixed> neuer Stand
     */
    public function decide(string $token, array $body, SalesChannelContext $context, string $routePrefix, ?string $ip): array
    {
        [$approval, $artwork] = $this->find($token, $context->getContext());
        $this->decideApproval($approval, $artwork, $body, $context, $routePrefix . '/approval/' . $token, $ip, self::CHANNEL_LINK);

        return $this->view($token, $context, $routePrefix);
    }

    /**
     * Kundenkonto (Store-API 0.7, Q37): offener bzw. zuletzt entschiedener Korrekturabzug der Position. Den Besitz der
     * Position prüft der Aufrufer (ArtworkAccountService); der Link aus der Mail ist nur als Hash gespeichert.
     *
     * @return array<string, mixed> approval.schema.json
     */
    public function viewForArtwork(ProbaArtworkEntity $artwork, SalesChannelContext $context, string $base): array
    {
        return $this->toArray($this->latest($artwork, $context->getContext()), $artwork, $base, $context);
    }

    /**
     * Kundenkonto: Entscheidung wie über den Mail-Link; danach ist auch der Link entschieden (dieselbe Freigabe).
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    public function decideForArtwork(ProbaArtworkEntity $artwork, array $body, SalesChannelContext $context, string $base, ?string $ip): array
    {
        $approval = $this->latest($artwork, $context->getContext());
        $this->decideApproval($approval, $artwork, $body, $context, $base, $ip, self::CHANNEL_ACCOUNT);
        $artwork = $this->workflow->load($artwork->getId(), $context->getContext());

        return $this->toArray($this->latest($artwork, $context->getContext()), $artwork, $base, $context);
    }

    public function proofFileIdForArtwork(ProbaArtworkEntity $artwork, SalesChannelContext $context): string
    {
        return $this->latest($artwork, $context->getContext())->getArtworkFileId();
    }

    /**
     * Partnerportal (INTEGRATION.md 3.1): Freigabe nach ID. Den Besitz prüft der Aufrufer (CustomerApprovalService).
     *
     * @return array<string, mixed> approval.schema.json
     */
    public function viewApproval(ProbaApprovalEntity $approval, ProbaArtworkEntity $artwork, SalesChannelContext $context, ?string $base): array
    {
        return $this->toArray($approval, $artwork, $base, $context);
    }

    /**
     * Partnerportal: Entscheidung über eine bestimmte Freigabe (Weg `portal`); beim Ablehnen auch mit neuer Datei (`uploadIds[]`, Kommentar freiwillig).
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    public function decidePortal(ProbaApprovalEntity $approval, ProbaArtworkEntity $artwork, array $body, SalesChannelContext $context, ?string $base, ?string $ip): array
    {
        $this->decideApproval($approval, $artwork, $body, $context, $base, $ip, self::CHANNEL_PORTAL);
        $system = $context->getContext();
        $fresh = $this->approvalRepository->search(new Criteria([$approval->getId()]), $system)->getEntities()->first();

        return $this->toArray($fresh instanceof ProbaApprovalEntity ? $fresh : $approval, $this->workflow->load($artwork->getId(), $system), $base, $context);
    }

    /**
     * Stand einer Freigabe für Listen (approval.schema.json state) mit Version und Datei.
     *
     * @return array{state: string, versionNumber: int|null, fileName: string|null}
     */
    public function summary(ProbaApprovalEntity $approval, ProbaArtworkEntity $artwork, Context $context): array
    {
        $file = $this->file($approval, $context);

        return ['state' => $this->state($approval, $artwork), 'versionNumber' => $file?->getVersionNumber(), 'fileName' => $file?->getFileName()];
    }

    /**
     * Jüngster Korrekturabzug der Position (offen oder zuletzt entschieden).
     */
    private function latest(ProbaArtworkEntity $artwork, Context $context): ProbaApprovalEntity
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('artworkId', $artwork->getId()))
            ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING))
            ->setLimit(1);
        $approval = $this->approvalRepository->search($criteria, $context)->getEntities()->first();
        if (!$approval instanceof ProbaApprovalEntity) {
            throw new UploadException(404, 'PROBA__APPROVAL_NOT_OPEN', 'approval.not_open');
        }

        return $approval;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function decideApproval(ProbaApprovalEntity $approval, ProbaArtworkEntity $artwork, array $body, SalesChannelContext $context, ?string $base, ?string $ip, string $channel): void
    {
        $system = $context->getContext();
        $account = $channel !== self::CHANNEL_LINK;
        $via = self::VIA[$channel] ?? self::VIA[self::CHANNEL_LINK];
        $state = $this->state($approval, $artwork);
        if ($state === ApprovalRules::STATE_APPROVED || $state === ApprovalRules::STATE_REJECTED) {
            throw new UploadException(410, 'PROBA__APPROVAL_DECIDED', 'approval.decided');
        }
        if ($state === ApprovalRules::STATE_SUPERSEDED || ($body['versionId'] ?? null) !== $approval->getArtworkFileId()) {
            throw new UploadException(409, 'PROBA__APPROVAL_SUPERSEDED', 'approval.superseded', [], ['approval' => $this->toArray($approval, $artwork, $base, $context)]);
        }
        if ($state === ApprovalRules::STATE_EXPIRED) {
            throw new UploadException(410, 'PROBA__APPROVAL_EXPIRED', 'approval.expired', ['mail' => $this->options->mail($context->getSalesChannelId())]);
        }

        $file = $this->file($approval, $system);
        $locale = $this->locale($artwork, $system);
        $text = ApprovalRules::approvalText($file?->getVersionNumber() ?? 1, $locale);
        $required = ApprovalRules::acknowledgements($file?->getQuickCheck(), $this->acknowledged($approval->getArtworkFileId(), $system), $locale);
        $canUpload = !\in_array($artwork->getStatus(), ApprovalRules::NO_UPLOAD, true);
        $error = ApprovalRules::validate($body, $text['hash'], array_column($required, 'key'), $canUpload);
        if ($error !== null) {
            throw new UploadException($error[0], $error[1], $error[2], [], $error[3] ?? []);
        }

        $customerId = $artwork->getOrder()?->getOrderCustomer()?->getCustomerId();
        $name = \is_string($body['name'] ?? null) && trim($body['name']) !== '' ? mb_substr(trim($body['name']), 0, 255) : null;
        $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $order = $artwork->getOrder();

        if ($body['decision'] === 'approve') {
            $writes = [];
            foreach ($required as $ack) {
                $writes[] = [
                    'artworkFileId' => $approval->getArtworkFileId(), 'ruleKey' => $ack['key'], 'wording' => $ack['message'] . ' ' . $ack['text'],
                    'source' => $via['ack'], 'customerId' => $customerId, 'ipAddress' => $ip, 'acknowledgedAt' => $now,
                ];
            }
            if ($writes !== []) {
                $this->acknowledgementRepository->create($writes, $system);
            }
            $this->approvalRepository->update([[
                'id' => $approval->getId(), 'result' => ApprovalRules::RESULT_APPROVED, 'decidedAt' => $now, 'ipAddress' => $ip,
                'name' => $name, 'approvalText' => $text['text'], 'approvalTextHash' => $text['hash'], 'customerId' => $customerId,
            ]], $system);
            $this->workflow->setStatus($artwork, ArtworkStatus::APPROVED, 'Druckfreigabe durch den Kunden (Version ' . ($file?->getVersionNumber() ?? 1) . ')', $system, $customerId);
            $this->workflow->stampApproved($artwork, 'customer', $system);
            $this->log($artwork, 'approval.approved', null, ['approvalId' => $approval->getId(), 'versionNumber' => $file?->getVersionNumber(), 'name' => $name,
                'acknowledgements' => array_column($required, 'key'), 'channel' => $channel],
                $via['approved'], null, $customerId, $system, $ip);
            if ($order !== null) {
                $this->dispatch(new ArtworkApprovedEvent($order, $this->values($artwork, ArtworkStatus::APPROVED) + ['automatic' => false, 'source' => 'customer'], $system));
            }

            return;
        }

        // Ändern: erst die neuen Daten anhängen (prüft Hinweise, Aufteilung, Antworten), dann die Entscheidung speichern
        $comment = \is_string($body['comment'] ?? null) && trim($body['comment']) !== '' ? mb_substr(trim($body['comment']), 0, 5000) : null;
        $newFileId = null;
        $uploadIds = VersionParts::uploadIds($body); // ab 0.9 auch uploadIds[] (Teile a, b …)
        if ($uploadIds === []) {
            throw UploadException::invalid('uploadIds');
        }
        if ($uploadIds !== null) {
            $newFileId = $this->links->attachUpload(
                $artwork,
                $uploadIds,
                \is_array($body['acknowledgements'] ?? null) ? array_values($body['acknowledgements']) : [],
                $context,
                $ip,
                \is_array($body['distribution'] ?? null) ? array_values($body['distribution']) : null,
                \is_array($body['answers'] ?? null) ? array_values($body['answers']) : null,
                $via['upload'],
                $via['file'],
                $via['ack'],
                $account ? $channel : null,
            );
        }
        $this->approvalRepository->update([[
            'id' => $approval->getId(), 'result' => ApprovalRules::RESULT_REJECTED, 'decidedAt' => $now, 'ipAddress' => $ip,
            'name' => $name, 'comment' => $comment, 'newFileId' => $newFileId, 'customerId' => $customerId,
        ]], $system);
        if ($comment !== null) {
            $this->messageRepository->create([[
                'artworkId' => $artwork->getId(), 'artworkFileId' => $approval->getArtworkFileId(),
                'direction' => MessageKind::DIRECTION_IN, 'kind' => MessageKind::ANSWER, 'text' => $comment,
                'customerId' => $customerId, 'authorName' => $name,
            ]], $system);
        }
        if ($newFileId === null) {
            $artwork = $this->workflow->load($artwork->getId(), $system);
            $this->workflow->setStatus($artwork, ApprovalRules::statusAfterDecline($artwork->getCheckOption()), 'Korrekturabzug abgelehnt: ' . mb_substr((string) $comment, 0, 200), $system, $customerId);
        } else {
            $artwork = $this->workflow->load($artwork->getId(), $system);
        }
        $this->log($artwork, 'approval.rejected', null, ['approvalId' => $approval->getId(), 'newVersion' => $newFileId !== null, 'name' => $name,
            'channel' => $channel], $comment, null, $customerId, $system, $ip);
        if ($order !== null) {
            $this->dispatch(new ArtworkApprovalDeclinedEvent($order, $this->values($artwork, $artwork->getStatus()) + ['comment' => $comment, 'newVersion' => $newFileId !== null], $system));
        }
    }

    /**
     * Version des Korrekturabzugs zum Token (für Datei und Vorschau).
     */
    public function proofFileId(string $token, SalesChannelContext $context): string
    {
        return $this->find($token, $context->getContext())[0]->getArtworkFileId();
    }

    /**
     * @return array{0: ProbaApprovalEntity, 1: ProbaArtworkEntity}
     */
    private function find(string $token, Context $context): array
    {
        if (preg_match('/^[A-Za-z0-9_-]{32,128}$/', $token) !== 1) {
            throw new UploadException(404, 'PROBA__APPROVAL_INVALID', 'approval.invalid');
        }
        $criteria = (new Criteria())->addFilter(new EqualsFilter('tokenHash', hash('sha256', $token)))->setLimit(1);
        $approval = $this->approvalRepository->search($criteria, $context)->getEntities()->first();
        if (!$approval instanceof ProbaApprovalEntity) {
            throw new UploadException(404, 'PROBA__APPROVAL_INVALID', 'approval.invalid');
        }

        return [$approval, $this->workflow->load($approval->getArtworkId(), $context)];
    }

    private function state(ProbaApprovalEntity $approval, ProbaArtworkEntity $artwork): string
    {
        return ApprovalRules::state(
            $approval->getResult(), $approval->getSupersededAt(), $approval->getExpiresAt(),
            $this->freeze?->customerStatus($artwork) ?? $artwork->getStatus(), $artwork->getCurrentFileId(), $approval->getArtworkFileId(),
        );
    }

    /**
     * Ältere offene Korrekturabzüge der Position überholen (höchstens einer offen).
     */
    private function supersedeOpen(string $artworkId, Context $context): int
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('artworkId', $artworkId))
            ->addFilter(new EqualsFilter('result', null))
            ->addFilter(new EqualsFilter('supersededAt', null));
        $ids = $this->approvalRepository->searchIds($criteria, $context)->getIds();
        if ($ids === []) {
            return 0;
        }
        $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $this->approvalRepository->update(array_map(static fn ($id): array => ['id' => $id, 'supersededAt' => $now], array_values($ids)), $context);

        return \count($ids);
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param string $base Pfad der Freigabe ohne `/file` (Mail-Link: {prefix}/approval/{token}, Konto: …/line-item/{id}/approval)
     */
    private function toArray(ProbaApprovalEntity $approval, ProbaArtworkEntity $artwork, ?string $base, SalesChannelContext $context): array
    {
        $system = $context->getContext();
        $state = $this->state($approval, $artwork);
        $file = $this->file($approval, $system);
        $locale = $this->locale($artwork, $system);
        $target = $artwork->getTarget() ?? [];
        $profile = $this->profiles->resolve($target === [] ? null : $target, $system);
        $version = $file?->getVersionNumber() ?? 1;
        $browser = \in_array($file?->getType(), self::BROWSER_TYPES, true);

        $message = null;
        if ($approval->getMessageId() !== null) {
            $entity = $this->messageRepository->search(new Criteria([$approval->getMessageId()]), $system)->getEntities()->first();
            if ($entity instanceof ProbaMessageEntity) {
                $message = [
                    'text' => $entity->getText(),
                    'createdAt' => $entity->getCreatedAt()?->format(\DATE_ATOM),
                    'author' => $this->firstName($entity->getUserId(), $system), // nur der Vorname, nie der Benutzername
                ];
            }
        }

        $pageList = [];
        foreach ($file?->getAnalysis()['pageList'] ?? [] as $page) {
            if (\is_array($page)) {
                $pageList[] = $page + ['safetyMm' => (float) $profile['safetyMm']];
            }
        }
        $distribution = [];
        foreach ($file?->getDistribution() ?? [] as $row) {
            if (\is_array($row) && isset($row['page'], $row['quantity'])) {
                $distribution[] = ['page' => (int) $row['page'], 'quantity' => (int) $row['quantity']];
            }
        }
        $open = $state === ApprovalRules::STATE_OPEN;

        return [
            'state' => $state,
            'orderNumber' => (string) $artwork->getOrder()?->getOrderNumber(),
            'lineItem' => [
                'label' => (string) $artwork->getOrderLineItem()?->getLabel(),
                'quantity' => (int) $artwork->getOrderLineItem()?->getQuantity(),
                'position' => (int) $artwork->getOrderLineItem()?->getPosition(),
            ],
            'message' => $message,
            'proof' => [
                'versionId' => $approval->getArtworkFileId(),
                'version' => $version,
                'fileName' => (string) $file?->getFileName(),
                'pageCount' => max(1, (int) $file?->getPageCount()),
                'source' => $file?->getSource(),
                'preview' => [
                    'server' => false, // Vorschaubilder vom Server erst mit den freien Werkzeugen
                    'browser' => $browser,
                    'fileUrl' => $browser && $base !== null ? $base . '/file' : null,
                ],
                'pageList' => $pageList,
                'createdAt' => $file?->getCreatedAt()?->format(\DATE_ATOM),
            ],
            'summary' => [
                'widthMm' => $target['widthMm'] ?? null,
                'heightMm' => $target['heightMm'] ?? null,
                'sides' => (int) ($target['sides'] ?? 1),
                'cutType' => $target['cutType'] ?? null,
                'cutContourColor' => $artwork->getCutContourColor(),
                'distribution' => $distribution,
                'checks' => ApprovalRules::checks($file?->getQuickCheck(), $locale),
            ],
            'acknowledgements' => $open ? ApprovalRules::acknowledgements($file?->getQuickCheck(), $this->acknowledged($approval->getArtworkFileId(), $system), $locale) : [],
            'approvalText' => ApprovalRules::approvalText($version, $locale),
            'expiresAt' => $approval->getExpiresAt()->format(\DATE_ATOM),
            'canDecide' => $open,
            'canUpload' => $open && !\in_array($artwork->getStatus(), ApprovalRules::NO_UPLOAD, true),
            'target' => [
                'widthMm' => $target['widthMm'] ?? null,
                'heightMm' => $target['heightMm'] ?? null,
                'bleedMm' => $profile['bleedMm'],
                'safetyMm' => $profile['safetyMm'],
                'quantity' => (int) ($target['quantity'] ?? $artwork->getOrderLineItem()?->getQuantity()),
                'sides' => (int) ($target['sides'] ?? 1),
                'cutType' => $target['cutType'] ?? null,
            ],
            'decision' => $approval->getResult() === null ? null : [
                'result' => $approval->getResult(),
                'decidedAt' => $approval->getDecidedAt()?->format(\DATE_ATOM),
                'name' => $approval->getName(),
                'comment' => $approval->getComment(),
                'newVersion' => $approval->getNewFileId() !== null,
            ],
            'contactEmail' => $this->options->mail($context->getSalesChannelId()),
            'customerName' => self::customerName($artwork),
        ];
    }

    /**
     * Vor- und Nachname aus der Bestellung zum Vorbelegen (Q26, Store-API 0.5.2).
     */
    private static function customerName(ProbaArtworkEntity $artwork): ?string
    {
        $customer = $artwork->getOrder()?->getOrderCustomer();
        $name = $customer !== null ? trim($customer->getFirstName() . ' ' . $customer->getLastName()) : '';

        return $name !== '' ? $name : null;
    }

    private function firstName(?string $userId, Context $context): ?string
    {
        if ($userId === null) {
            return null;
        }
        $user = $this->userRepository->search(new Criteria([$userId]), $context)->getEntities()->first();
        $name = $user !== null ? trim((string) $user->getFirstName()) : '';

        return $name !== '' ? $name : null;
    }

    private function file(ProbaApprovalEntity $approval, Context $context): ?ProbaArtworkFileEntity
    {
        return $this->versions->files($approval->getArtworkId(), $context)[$approval->getArtworkFileId()] ?? null;
    }

    /**
     * @return list<string> schon bestätigte Hinweise der Version
     */
    private function acknowledged(string $fileId, Context $context): array
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('artworkFileId', $fileId));
        $keys = [];
        foreach ($this->acknowledgementRepository->search($criteria, $context)->getEntities() as $ack) {
            $keys[] = $ack->getRuleKey();
        }

        return array_values(array_unique($keys));
    }

    /**
     * Sprache der Bestellung (Wortlaut und Hash hängen daran).
     */
    private function locale(ProbaArtworkEntity $artwork, Context $context): string
    {
        $languageId = $artwork->getOrder()?->getLanguageId() ?? Defaults::LANGUAGE_SYSTEM;
        if (!isset($this->locales[$languageId])) {
            $language = $this->languageRepository->search((new Criteria([$languageId]))->addAssociation('locale'), $context)->getEntities()->first();
            $this->locales[$languageId] = $language?->getLocale()?->getCode() ?? 'de-DE';
        }

        return $this->locales[$languageId];
    }

    /**
     * @return array<string, mixed>
     */
    private function values(ProbaArtworkEntity $artwork, string $status): array
    {
        return [
            'id' => $artwork->getId(),
            'status' => $status,
            'delivery' => $artwork->getDelivery(),
            'lineItemId' => $artwork->getOrderLineItemId(),
            'lineItemLabel' => $artwork->getOrderLineItem()?->getLabel(),
            'versionNumber' => $artwork->getCurrentFile()?->getVersionNumber(),
            'fileName' => $artwork->getCurrentFile()?->getFileName(),
        ];
    }

    /**
     * @param array<string, mixed>|null $old
     * @param array<string, mixed>|null $new
     */
    private function log(ProbaArtworkEntity $artwork, string $action, ?array $old, ?array $new, ?string $reason, ?string $userId, ?string $customerId, Context $context, ?string $ip = null): void
    {
        try {
            $this->logRepository->create([[
                'artworkId' => $artwork->getId(), 'artworkFileId' => $artwork->getCurrentFileId(), 'action' => $action,
                'oldValue' => $old, 'newValue' => $new === null ? null : $new + ($ip !== null ? ['ip' => $ip] : []),
                'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : null,
                'actorType' => $userId !== null ? LogActor::USER : ($customerId !== null ? LogActor::CUSTOMER : LogActor::SYSTEM),
                'userId' => $userId, 'customerId' => $customerId,
                'actorName' => $userId !== null ? $this->userName($userId, $context) : null,
            ]], $context);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Protokoll der Druckfreigabe fehlgeschlagen', ['artworkId' => $artwork->getId(), 'error' => $e->getMessage()]);
        }
    }

    private function dispatch(AbstractArtworkFlowEvent $event): void
    {
        try {
            $this->dispatcher->dispatch($event, $event->getName());
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Ereignis der Druckfreigabe fehlgeschlagen', ['event' => $event->getName(), 'error' => $e->getMessage()]);
        }
    }

    private function userName(?string $userId, Context $context): ?string
    {
        if ($userId === null) {
            return null;
        }
        $user = $this->userRepository->search(new Criteria([$userId]), $context)->getEntities()->first();

        return $user !== null ? (trim($user->getFirstName() . ' ' . $user->getLastName()) ?: $user->getUsername()) : null;
    }

    private static function userId(Context $context): ?string
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource ? $source->getUserId() : null;
    }
}
