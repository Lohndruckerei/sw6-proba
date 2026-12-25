<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

use Lohndruckerei\Proba\Core\Event\SilentArtworkEvent;
use Lohndruckerei\Proba\Service\Move\MoveFreeze;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkCollection;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileStatus;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Core\Content\CheckItem\ProbaCheckItemEntity;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Core\Content\Message\MessageKind;
use Lohndruckerei\Proba\Core\Content\MessageBlock\ProbaMessageBlockEntity;
use Lohndruckerei\Proba\Core\Event\Flow\AbstractArtworkFlowEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkQuestionEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkRejectedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkStatusChangedEvent;
use Lohndruckerei\Proba\Service\ArtworkStatusProvider;
use Lohndruckerei\Proba\Service\Payment\PaymentHoldRules;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;


/**
 * Aktionen des Arbeitsplatzes an einer Position (Vertrag admin-api.yaml 0.1): Checkliste abhaken, Fehlermeldung mit
 * Link „Neue Daten hochladen“, Rückfrage, fortsetzen, Notiz. Jede Aktion prüft Version (W5) und Status, wechselt den
 * Status mit Protokoll (wer, wann, Grund) und sendet die passenden Ereignisse `proba.artwork.*`.
 *
 * Rechte prüft der Aufrufer (Controller des Arbeitsplatzes, ld_proba.editor). Die Aktionen laufen danach im System-Scope,
 * damit die Rolle keine rohen Schreibrechte auf ld_proba_* braucht (sonst ließe sich der Workflow über die Entity-API
 * umgehen). Den Benutzer für Protokoll und Autor nimmt der Dienst weiter aus der Quelle des Context.
 */
class ArtworkWorkflowService
{
    public const LINK_VALID_DAYS = 14;
    public const LINK_PATH = '/ld-proba/neue-daten/';

    /** Status, in denen die Aktion erlaubt ist */
    public const ALLOWED = [
        'check_item' => [ArtworkStatus::CHECKING, ArtworkStatus::MANUAL_REVIEW, ArtworkStatus::IN_WORK],
        'reject' => [ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING, ArtworkStatus::CHECKING, ArtworkStatus::MANUAL_REVIEW, ArtworkStatus::IN_WORK, ArtworkStatus::QUESTION],
        'question' => [ArtworkStatus::CHECKING, ArtworkStatus::MANUAL_REVIEW, ArtworkStatus::IN_WORK],
        'resume' => [ArtworkStatus::QUESTION, ArtworkStatus::CUSTOMER_ACTION],
        // Volltest 2, V-5: Antwort des Kunden auf eine Rückfrage (Konto, Portal)
        'answer' => [ArtworkStatus::QUESTION],
        // Übergabe 1.4: Freigeben (ld_proba.editor) und Übergeben (ld_proba.release, HandoverService)
        'approve' => [ArtworkStatus::CHECKING, ArtworkStatus::MANUAL_REVIEW, ArtworkStatus::IN_WORK],
        'release' => [ArtworkStatus::APPROVED],
    ];

    /**
     * @param EntityRepository<ProbaArtworkCollection> $artworkRepository
     */
    public function __construct(
        private readonly EntityRepository $artworkRepository,
        private readonly EntityRepository $artworkFileRepository,
        private readonly EntityRepository $checkItemRepository,
        private readonly EntityRepository $messageRepository,
        private readonly EntityRepository $messageBlockRepository,
        private readonly EntityRepository $logRepository,
        private readonly EntityRepository $salesChannelDomainRepository,
        private readonly EntityRepository $userRepository,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly ?SystemConfigService $config = null,
        private readonly ?MoveFreeze $freeze = null,
    ) {
    }

    /**
     * @return array{item: ProbaCheckItemEntity, checklist: array<string, int>}
     */
    public function checkItem(string $artworkId, string $itemId, ?string $versionId, bool $done, ?string $note, Context $context): array
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $scoped): array => $this->checkItemScoped($artworkId, $itemId, $versionId, $done, $note, $scoped));
    }

    private function checkItemScoped(string $artworkId, string $itemId, ?string $versionId, bool $done, ?string $note, Context $context): array
    {
        $artwork = $this->guard($artworkId, $versionId, 'check_item', $context);
        $items = $artwork->getCurrentFile()?->getCheckItems();
        $item = $items?->get($itemId);
        if (!$item instanceof ProbaCheckItemEntity) {
            throw new WorkflowException(404, 'PROBA__CHECK_ITEM_NOT_FOUND', 'workflow.check_item_not_found');
        }

        $userId = self::userId($context);
        $this->checkItemRepository->update([[
            'id' => $itemId,
            'done' => $done,
            'doneByUserId' => $done ? $userId : null,
            'doneAt' => $done ? (new \DateTimeImmutable())->format(\DATE_ATOM) : null,
            'note' => $note !== null ? mb_substr(trim($note), 0, 1000) : $item->getNote(),
        ]], $context);
        $this->log($artwork, 'check_item', ['ruleKey' => $item->getRuleKey(), 'done' => $item->getDone()], ['ruleKey' => $item->getRuleKey(), 'done' => $done], $note, $context);

        $artwork = $this->load($artworkId, $context);
        $items = $artwork->getCurrentFile()?->getCheckItems();
        /** @var ProbaCheckItemEntity $updated */
        $updated = $items?->get($itemId);

        return ['item' => $updated, 'checklist' => ArtworkStatusProvider::toArray($artwork)['checklist']];
    }

    /**
     * Fehlermeldung (W3, K1): Nachricht mit Textbausteinen und Freitext, Link „Neue Daten hochladen“,
     * Version `rejected`, Status `customer_action`, Ereignis proba.artwork.rejected (nur bei notifyCustomer).
     *
     * @param list<string> $blockKeys
     *
     * @return array{messageId: string, uploadUrl: string|null, linkExpiresAt: string, token: string}
     */
    public function reject(string $artworkId, ?string $versionId, array $blockKeys, ?string $text, bool $notifyCustomer, ?int $validDays, Context $context): array
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $scoped): array => $this->rejectScoped($artworkId, $versionId, $blockKeys, $text, $notifyCustomer, $validDays ?? $this->customerLinkDays(), $scoped));
    }

    /**
     * Gültigkeit der Links für Kunden in Tagen (Einstellung customerLinkDays, Q21/Q24; Vorgabe 14): Link „Neue Daten
     * hochladen“ (Fehlermeldung, Erinnerung) und Freigabe-Link des Korrekturabzugs.
     */
    public function customerLinkDays(): int
    {
        $days = $this->config?->getInt('LdProba.config.customerLinkDays') ?? 0;

        return $days > 0 ? min($days, 365) : self::LINK_VALID_DAYS;
    }

    private function rejectScoped(string $artworkId, ?string $versionId, array $blockKeys, ?string $text, bool $notifyCustomer, int $validDays, Context $context): array
    {
        $artwork = $this->guard($artworkId, $versionId, 'reject', $context);
        $order = $artwork->getOrder();
        $message = $this->compose($blockKeys, $text, $order, $context);

        $token = self::newToken();
        $expires = (new \DateTimeImmutable())->modify('+' . max(1, min(365, $validDays)) . ' days');
        $messageId = Uuid::randomHex();
        $this->messageRepository->create([[
            'id' => $messageId,
            'artworkId' => $artworkId,
            'artworkFileId' => $artwork->getCurrentFileId(),
            'direction' => MessageKind::DIRECTION_OUT,
            'kind' => MessageKind::REJECTION,
            'text' => $message,
            'blockKeys' => array_values($blockKeys),
            'notifyCustomer' => $notifyCustomer,
            'linkTokenHash' => hash('sha256', $token),
            'linkExpiresAt' => $expires->format(\DATE_ATOM),
            'userId' => self::userId($context),
            'authorName' => $this->userName($context),
        ]], $context);

        if ($artwork->getCurrentFileId() !== null) {
            $this->artworkFileRepository->update([['id' => $artwork->getCurrentFileId(), 'status' => ArtworkFileStatus::REJECTED]], $context);
        }
        $this->setStatus($artwork, ArtworkStatus::CUSTOMER_ACTION, 'Fehlermeldung' . ($notifyCustomer ? ' an den Kunden' : ' (Kunde nicht per Mail informiert)'), $context);
        // G-21: Die Erinnerungen (1–3, dann Aufgabe für den Kundenservice) beginnen mit jeder Fehlermeldung neu
        $this->artworkRepository->update([['id' => $artworkId, 'reminderCount' => 0, 'lastReminderAt' => null, 'remindersStoppedAt' => null]], $context);

        $uploadUrl = $order !== null ? $this->uploadUrl($order, $token, $context) : null;
        if ($notifyCustomer && $order !== null) {
            $this->dispatch(new ArtworkRejectedEvent($order, $this->values($artwork, ArtworkStatus::CUSTOMER_ACTION) + [
                'message' => $message, 'uploadUrl' => $uploadUrl, 'linkExpiresAt' => $expires->format(\DATE_ATOM),
            ], $context));
        }

        return ['messageId' => $messageId, 'uploadUrl' => $uploadUrl, 'linkExpiresAt' => $expires->format(\DATE_ATOM), 'token' => $token];
    }

    /**
     * Rückfrage ohne neue Daten: Status `question`, Ereignis proba.artwork.question (nur bei notifyCustomer).
     *
     * @param list<string> $blockKeys
     */
    public function question(string $artworkId, ?string $versionId, array $blockKeys, ?string $text, bool $notifyCustomer, Context $context): string
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $scoped): string => $this->questionScoped($artworkId, $versionId, $blockKeys, $text, $notifyCustomer, $scoped));
    }

    private function questionScoped(string $artworkId, ?string $versionId, array $blockKeys, ?string $text, bool $notifyCustomer, Context $context): string
    {
        $artwork = $this->guard($artworkId, $versionId, 'question', $context);
        $order = $artwork->getOrder();
        $message = $this->compose($blockKeys, $text, $order, $context);
        $messageId = Uuid::randomHex();
        $this->messageRepository->create([[
            'id' => $messageId, 'artworkId' => $artworkId, 'artworkFileId' => $artwork->getCurrentFileId(),
            'direction' => MessageKind::DIRECTION_OUT, 'kind' => MessageKind::QUESTION, 'text' => $message,
            'blockKeys' => array_values($blockKeys), 'notifyCustomer' => $notifyCustomer,
            'userId' => self::userId($context), 'authorName' => $this->userName($context),
        ]], $context);
        $this->setStatus($artwork, ArtworkStatus::QUESTION, 'Rückfrage an den Kunden', $context);
        if ($notifyCustomer && $order !== null) {
            $this->dispatch(new ArtworkQuestionEvent($order, $this->values($artwork, ArtworkStatus::QUESTION) + ['message' => $message], $context));
        }

        return $messageId;
    }

    /**
     * Antwort des Kunden auf eine Rückfrage (Volltest 2, V-5, Store-API 0.9.9): wird als eingehende Nachricht gespeichert, die
     * Akte geht zurück in die Prüfung (`manual_review`, bei Übernahme `in_work`) und trägt „Kunde hat geantwortet“ im Verlauf.
     */
    public function answer(string $artworkId, ?string $versionId, string $text, ?string $customerId, ?string $authorName, Context $context): string
    {
        return $context->scope(Context::SYSTEM_SCOPE, function (Context $scoped) use ($artworkId, $versionId, $text, $customerId, $authorName): string {
            $artwork = $this->guard($artworkId, $versionId, 'answer', $scoped);
            $messageId = Uuid::randomHex();
            $this->messageRepository->create([[
                'id' => $messageId, 'artworkId' => $artworkId, 'artworkFileId' => $artwork->getCurrentFileId(),
                'direction' => MessageKind::DIRECTION_IN, 'kind' => MessageKind::ANSWER, 'text' => $text,
                'notifyCustomer' => false, 'customerId' => $customerId, 'authorName' => $authorName,
            ]], $scoped);
            $target = $artwork->getCheckOption() === CheckOption::TAKEOVER ? ArtworkStatus::IN_WORK : ArtworkStatus::MANUAL_REVIEW;
            $this->setStatus($artwork, $target, 'Kunde hat geantwortet', $scoped, $customerId);

            return $messageId;
        });
    }

    /**
     * Rückfrage erledigt bzw. ohne neue Daten weiter: zurück in die Prüfung (`manual_review`, bei Übernahme `in_work`).
     */
    public function resume(string $artworkId, ?string $versionId, ?string $note, Context $context): void
    {
        $context->scope(Context::SYSTEM_SCOPE, function (Context $scoped) use ($artworkId, $versionId, $note): void {
            $this->resumeScoped($artworkId, $versionId, $note, $scoped);
        });
    }

    private function resumeScoped(string $artworkId, ?string $versionId, ?string $note, Context $context): void
    {
        $artwork = $this->guard($artworkId, $versionId, 'resume', $context);
        if ($note !== null && trim($note) !== '') {
            $this->addNote($artwork, $note, $context);
        }
        $target = $artwork->getCheckOption() === CheckOption::TAKEOVER ? ArtworkStatus::IN_WORK : ArtworkStatus::MANUAL_REVIEW;
        $this->setStatus($artwork, $target, $note !== null && trim($note) !== '' ? trim($note) : 'Bearbeitung fortgesetzt', $context);
    }

    /**
     * Druckfreigabe durch den Mitarbeiter (uebergabe.md 3.): `manual_review`/`in_work` → `approved`. Offene Fehler in
     * der Checkliste der aktuellen Version verhindern die Freigabe (409 PROBA__CHECKLIST_OPEN mit den Punkten).
     */
    public function approve(string $artworkId, ?string $versionId, ?string $note, Context $context): void
    {
        $context->scope(Context::SYSTEM_SCOPE, function (Context $scoped) use ($artworkId, $versionId, $note): void {
            $artwork = $this->guard($artworkId, $versionId, 'approve', $scoped);
            $open = [];
            foreach ($artwork->getCurrentFile()?->getCheckItems() ?? [] as $item) {
                /** @var ProbaCheckItemEntity $item */
                if ($item->getResult() === CheckResult::ERROR && !$item->getDone()) {
                    $open[] = ['id' => $item->getId(), 'ruleKey' => $item->getRuleKey(), 'message' => $item->getMessage()];
                }
            }
            if ($open !== []) {
                throw new WorkflowException(409, 'PROBA__CHECKLIST_OPEN', 'workflow.checklist_open', ['count' => \count($open)], ['artworkId' => $artworkId, 'items' => $open]);
            }
            if ($note !== null && trim($note) !== '') {
                $this->addNote($artwork, $note, $scoped);
            }
            $this->setStatus($artwork, ArtworkStatus::APPROVED, $note !== null && trim($note) !== '' ? 'Freigegeben: ' . trim($note) : 'Freigegeben durch Mitarbeiter', $scoped);
            $this->stampApproved($artwork, 'staff', $scoped);
            if ($artwork->getOrder() !== null) {
                $this->dispatch(new ArtworkApprovedEvent($artwork->getOrder(), $this->values($artwork, ArtworkStatus::APPROVED) + ['automatic' => false, 'source' => 'staff'], $scoped));
            }
        });
    }

    /**
     * Interne Notiz, ändert keinen Status.
     */
    public function note(string $artworkId, string $text, Context $context): string
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $scoped): string => $this->noteScoped($artworkId, $text, $scoped));
    }

    private function noteScoped(string $artworkId, string $text, Context $context): string
    {
        if (trim($text) === '') {
            throw new WorkflowException(422, 'PROBA__MESSAGE_EMPTY', 'workflow.message_empty');
        }

        return $this->addNote($this->load($artworkId, $context), $text, $context);
    }

    /**
     * Statuswechsel mit Protokoll und Ereignis `proba.artwork.status_changed` (nach dem Speichern). Einziger Weg,
     * einen Status zu ändern; öffentlich für andere Dienste der Prüfung (neue Version, Freigabe).
     *
     * @param string|null $customerId Kunde, wenn er den Wechsel ausgelöst hat (z. B. neue Daten über den Link)
     */
    public function setStatus(ProbaArtworkEntity $artwork, string $status, ?string $reason, Context $context, ?string $customerId = null, bool $silent = false): void
    {
        $previous = $artwork->getStatus();
        if (!StatusChange::isChange($previous, $status)) {
            return;
        }
        $this->artworkRepository->update([['id' => $artwork->getId(), 'status' => $status]], $context);
        $this->log($artwork, 'status', ['status' => $previous], ['status' => $status], $reason, $context);
        $artwork->setStatus($status);

        $order = $artwork->getOrder() ?? $this->artworkRepository->search((new Criteria([$artwork->getId()]))->addAssociation('order.orderCustomer'), $context)->getEntities()->first()?->getOrder();
        if ($order === null) {
            return;
        }
        $event = new ArtworkStatusChangedEvent($order, StatusChange::values(
            $artwork->getId(), $artwork->getOrderLineItemId(), $artwork->getOrderId(), $status, $previous, $reason,
            self::userId($context), $customerId, $artwork->getOrderLineItem()?->getLabel(),
        ), $context);
        // intern verschoben (Ordo 5.34.14): gleicher Name, aber ohne Flow Builder, damit keine Kundenmail entsteht
        if ($silent || ($this->freeze?->isFrozen($artwork->getOrderLineItemId()) ?? false)) {
            $this->dispatcher->dispatch(new SilentArtworkEvent($event), $event->getName());

            return;
        }
        $this->dispatch($event);
    }

    /**
     * Zeitpunkte der aktuellen Version (Admin-API 0.13, Store-API 0.9 (3)): freigegeben am/durch (customer, staff,
     * automatic); `checkedAt` bleibt, wenn die Tiefenprüfung schon fertig war, sonst gilt die Freigabe als Prüfende.
     */
    public function stampApproved(ProbaArtworkEntity $artwork, string $by, Context $context): void
    {
        $fileId = $artwork->getCurrentFileId();
        if ($fileId === null) {
            return;
        }
        $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $file = $artwork->getCurrentFile();
        $this->artworkFileRepository->update([['id' => $fileId, 'approvedAt' => $now, 'approvedBy' => $by]
            + ($file !== null && $file->getId() === $fileId && $file->getCheckedAt() !== null ? [] : ['checkedAt' => $now])], $context);
    }

    /**
     * Erster Status nach dem Anlegen (Bestellabschluss): dasselbe Ereignis wie setStatus(), previousStatus null.
     * Aufrufen, nachdem die Position gespeichert ist.
     */
    public function announceInitialStatus(OrderEntity $order, string $artworkId, string $lineItemId, ?string $lineItemLabel, string $status, ?string $reason, ?string $customerId, Context $context): void
    {
        $this->dispatch(new ArtworkStatusChangedEvent($order, StatusChange::values(
            $artworkId, $lineItemId, $order->getId(), $status, null, $reason, self::userId($context), $customerId, $lineItemLabel,
        ), $context));
    }

    public function load(string $artworkId, Context $context): ProbaArtworkEntity
    {
        if (!Uuid::isValid($artworkId)) {
            throw WorkflowException::notFound();
        }
        $criteria = new Criteria([$artworkId]);
        $criteria->addAssociation('currentFile.checkItems');
        $criteria->addAssociation('order.orderCustomer');
        $criteria->addAssociation('orderLineItem');
        $artwork = $this->artworkRepository->search($criteria, $context)->getEntities()->first();
        if (!$artwork instanceof ProbaArtworkEntity) {
            throw WorkflowException::notFound();
        }

        return $artwork;
    }

    /**
     * Version (W5) und Status prüfen.
     */
    public function guard(string $artworkId, ?string $versionId, string $action, Context $context): ProbaArtworkEntity
    {
        $artwork = $this->load($artworkId, $context);
        if ($versionId !== $artwork->getCurrentFileId()) {
            throw WorkflowException::versionOutdated($artworkId, $versionId, $artwork->getCurrentFileId());
        }
        if (isset(self::ALLOWED[$action]) && !\in_array($artwork->getStatus(), self::ALLOWED[$action], true)) {
            throw WorkflowException::statusNotAllowed($artworkId, $artwork->getStatus(), $action);
        }
        // Zahlungstor (Q51, Admin-API 0.12): solange die Bestellung auf die Zahlung wartet, nur Notiz und neue Daten
        if (!PaymentHoldRules::allows($artwork->getPaymentHold(), $action)) {
            throw WorkflowException::paymentHold($artworkId, $action);
        }

        return $artwork;
    }

    /**
     * Text aus Bausteinen (in der Sprache der Bestellung) und Freitext.
     *
     * @param list<string> $blockKeys
     */
    private function compose(array $blockKeys, ?string $text, ?OrderEntity $order, Context $context): string
    {
        $parts = [];
        if ($blockKeys !== []) {
            $languageId = $order?->getLanguageId() ?? Defaults::LANGUAGE_SYSTEM;
            $blockContext = new Context($context->getSource(), [], Defaults::CURRENCY, array_values(array_unique([$languageId, Defaults::LANGUAGE_SYSTEM])));
            $criteria = (new Criteria())->addFilter(new EqualsAnyFilter('key', array_values($blockKeys)))->addFilter(new EqualsFilter('active', true));
            $blocks = [];
            foreach ($this->messageBlockRepository->search($criteria, $blockContext)->getEntities() as $block) {
                /** @var ProbaMessageBlockEntity $block */
                $blocks[$block->getKey()] = $block->getTranslation('text') ?? $block->getText();
            }
            foreach ($blockKeys as $key) {
                if (!isset($blocks[$key])) {
                    throw new WorkflowException(422, 'PROBA__MESSAGE_BLOCK_UNKNOWN', 'workflow.block_unknown', ['key' => $key], ['key' => $key]);
                }
                $parts[] = trim((string) $blocks[$key]);
            }
        }
        if ($text !== null && trim($text) !== '') {
            $parts[] = trim(mb_substr($text, 0, 5000));
        }
        if ($parts === []) {
            throw new WorkflowException(422, 'PROBA__MESSAGE_EMPTY', 'workflow.message_empty');
        }

        return implode("\n\n", $parts);
    }

    private function addNote(ProbaArtworkEntity $artwork, string $text, Context $context): string
    {
        $id = Uuid::randomHex();
        $this->messageRepository->create([[
            'id' => $id, 'artworkId' => $artwork->getId(), 'artworkFileId' => $artwork->getCurrentFileId(),
            'direction' => MessageKind::DIRECTION_INTERNAL, 'kind' => MessageKind::NOTE, 'text' => trim(mb_substr($text, 0, 5000)),
            'userId' => self::userId($context), 'authorName' => $this->userName($context),
        ]], $context);

        return $id;
    }

    /**
     * Link „Neue Daten hochladen“: Domain des Verkaufskanals in der Sprache der Bestellung.
     */
    /**
     * Zufälliger Link-Token (256 Bit, URL-tauglich); gespeichert wird nur sein SHA-256.
     */
    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public function uploadUrl(OrderEntity $order, string $token, Context $context): ?string
    {
        return $this->shopUrl($order, self::LINK_PATH . $token, $context);
    }

    /**
     * Adresse im Shop der Bestellung (Domain des Verkaufskanals in der Sprache der Bestellung), z. B. für die
     * Freigabeseite des Korrekturabzugs.
     */
    public function shopUrl(OrderEntity $order, string $path, Context $context): ?string
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('salesChannelId', $order->getSalesChannelId()));
        $criteria->addSorting(new FieldSorting('createdAt'));
        $domains = $this->salesChannelDomainRepository->search($criteria, $context)->getEntities();
        $domain = null;
        foreach ($domains as $candidate) {
            if ($candidate->getLanguageId() === $order->getLanguageId()) {
                $domain = $candidate;
                break;
            }
        }
        $domain ??= $domains->first();

        return $domain !== null ? rtrim($domain->getUrl(), '/') . $path : null;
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

    private function dispatch(AbstractArtworkFlowEvent $event): void
    {
        $this->dispatcher->dispatch($event, $event->getName());
    }

    /**
     * @param array<string, mixed>|null $old
     * @param array<string, mixed>|null $new
     */
    private function log(ProbaArtworkEntity $artwork, string $action, ?array $old, ?array $new, ?string $reason, Context $context): void
    {
        $userId = self::userId($context);
        $this->logRepository->create([[
            'artworkId' => $artwork->getId(),
            'artworkFileId' => $artwork->getCurrentFileId(),
            'action' => $action,
            'oldValue' => $old,
            'newValue' => $new,
            'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : null,
            'actorType' => $userId !== null ? LogActor::USER : LogActor::SYSTEM,
            'userId' => $userId,
            'actorName' => $this->userName($context),
        ]], $context);
    }

    private static function userId(Context $context): ?string
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource ? $source->getUserId() : null;
    }

    private function userName(Context $context): ?string
    {
        $userId = self::userId($context);
        if ($userId === null) {
            return null;
        }
        $user = $this->userRepository->search(new Criteria([$userId]), $context)->getEntities()->first();

        return $user !== null ? trim($user->getFirstName() . ' ' . $user->getLastName()) ?: $user->getUsername() : null;
    }
}
