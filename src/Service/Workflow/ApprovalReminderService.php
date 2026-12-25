<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

use Lohndruckerei\Proba\Service\Move\MoveFreeze;
use Lohndruckerei\Proba\Core\Content\Approval\ProbaApprovalEntity;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Core\Content\Message\MessageKind;
use Lohndruckerei\Proba\Core\Event\Flow\AbstractArtworkFlowEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovalExpiredEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovalRemindedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovalRemindersExhaustedEvent;
use Lohndruckerei\Proba\Service\Handover\TokenVault;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Erinnerung an offene Druckfreigaben (Q24, contract/README): täglich an Werktagen ab 8 Uhr mit demselben Link, nach
 * der dritten an den Kundenservice (Ordo); Meldung, wenn der Link abläuft. Läuft mit der stündlichen Aufgabe
 * proba.artwork_reminder bzw. `proba:reminder:run`.
 */
class ApprovalReminderService
{
    public function __construct(
        private readonly EntityRepository $approvalRepository,
        private readonly EntityRepository $messageRepository,
        private readonly EntityRepository $logRepository,
        private readonly EntityRepository $languageRepository,
        private readonly ArtworkWorkflowService $workflow,
        private readonly SystemConfigService $config,
        private readonly TokenVault $vault,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        private readonly MoveFreeze $freeze,
    ) {
    }

    /**
     * @return array{sent: int, exhausted: int, expired: int, skipped: string|null}
     */
    public function run(Context $context, ?\DateTimeImmutable $now = null): array
    {
        $now = ($now ?? new \DateTimeImmutable())->setTimezone(new \DateTimeZone(ArtworkReminderService::TIMEZONE));
        // abgelaufene Links melden – jeden Tag, auch am Wochenende
        $expired = $this->expire($context, $now);

        if ((int) $now->format('N') > 5) {
            return ['sent' => 0, 'exhausted' => 0, 'expired' => $expired, 'skipped' => 'Wochenende'];
        }
        if (!(new WorkingDays($this->config->getString('LdProba.config.holidays')))->isWorkingDay($now)) {
            return ['sent' => 0, 'exhausted' => 0, 'expired' => $expired, 'skipped' => 'Feiertag'];
        }
        if ((int) $now->format('G') < ArtworkReminderService::START_HOUR) {
            return ['sent' => 0, 'exhausted' => 0, 'expired' => $expired, 'skipped' => 'vor ' . ArtworkReminderService::START_HOUR . ' Uhr'];
        }
        $todayStart = $now->setTime(0, 0);

        $sent = 0;
        $exhausted = 0;
        foreach ($this->open($context) as $approval) {
            if (!ApprovalRules::reminderDue($approval->getResult(), $approval->getSupersededAt(), $approval->getRemindersStoppedAt(),
                $approval->getCreatedAt() ?? $now, $approval->getLastReminderAt(), $approval->getExpiresAt(), $approval->getReminderCount(), $todayStart, $now)) {
                continue;
            }
            try {
                $artwork = $this->workflow->load($approval->getArtworkId(), $context);
                if ($this->freeze->isFrozen($artwork->getOrderLineItemId()) || $this->state($approval, $artwork, $now) !== ApprovalRules::STATE_OPEN) {
                    continue;
                }
                $last = $this->remind($approval, $artwork, $now, $context);
                ++$sent;
                $exhausted += $last ? 1 : 0;
            } catch (\Throwable $e) {
                $this->logger->error('Proba: Erinnerung an die Druckfreigabe fehlgeschlagen', ['approvalId' => $approval->getId(), 'error' => $e->getMessage()]);
            }
        }

        return ['sent' => $sent, 'exhausted' => $exhausted, 'expired' => $expired, 'skipped' => null];
    }

    /**
     * Erinnerungen neu starten (Kundenservice aus Ordo, Arbeitsplatz). Rechte prüft der Aufrufer.
     */
    public function restart(string $artworkId, ?string $reason, Context $context): void
    {
        $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($artworkId, $reason): void {
            $criteria = (new Criteria())->addFilter(new EqualsFilter('artworkId', $artworkId))
                ->addFilter(new EqualsFilter('result', null))->addFilter(new EqualsFilter('supersededAt', null))
                ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING))->setLimit(1);
            $approval = $this->approvalRepository->search($criteria, $c)->getEntities()->first();
            if (!$approval instanceof ProbaApprovalEntity) {
                throw new WorkflowException(409, 'PROBA__APPROVAL_NOT_OPEN', 'approval.not_open', [], ['artworkId' => $artworkId]);
            }
            $this->approvalRepository->update([['id' => $approval->getId(), 'reminderCount' => 0, 'lastReminderAt' => null, 'remindersStoppedAt' => null]], $c);
            $source = $c->getSource();
            $userId = $source instanceof AdminApiSource ? $source->getUserId() : null;
            $this->logRepository->create([[
                'artworkId' => $artworkId, 'action' => 'approval.reminders_restarted',
                'oldValue' => ['count' => $approval->getReminderCount(), 'stoppedAt' => $approval->getRemindersStoppedAt()?->format(\DATE_ATOM)],
                'newValue' => ['approvalId' => $approval->getId(), 'count' => 0],
                'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : 'Erinnerungen an die Druckfreigabe neu gestartet',
                'actorType' => $userId !== null ? LogActor::USER : LogActor::INTEGRATION, 'userId' => $userId,
            ]], $c);
        });
    }

    /**
     * @return true, wenn dies die letzte Erinnerung war (an den Kundenservice)
     */
    private function remind(ProbaApprovalEntity $approval, ProbaArtworkEntity $artwork, \DateTimeImmutable $now, Context $context): bool
    {
        $order = $artwork->getOrder();
        if ($order === null) {
            return false;
        }
        $number = $approval->getReminderCount() + 1;
        $last = $number >= ApprovalRules::MAX_REMINDERS;
        $locale = $this->locale($order->getLanguageId(), $context);

        // derselbe Link; ohne gespeicherten Token (z. B. ohne APP_SECRET) einen neuen erzeugen
        $token = $this->vault->decrypt($approval->getLinkToken());
        $tokenUpdate = [];
        if ($token === null) {
            $token = ArtworkWorkflowService::newToken();
            $tokenUpdate = ['tokenHash' => hash('sha256', $token), 'linkToken' => $this->vault->encrypt($token)];
        }
        $url = $this->workflow->shopUrl($order, ApprovalService::PAGE_PATH . $token, $context);
        $text = ProbaTexts::get('approval.reminder', $locale, [
            'order' => (string) $order->getOrderNumber(),
            'label' => (string) $artwork->getOrderLineItem()?->getLabel(),
        ]);
        $nowUtc = $now->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);

        $this->approvalRepository->update([['id' => $approval->getId(), 'reminderCount' => $number, 'lastReminderAt' => $nowUtc,
            'remindersStoppedAt' => $last ? $nowUtc : null] + $tokenUpdate], $context);
        $this->messageRepository->create([[
            'artworkId' => $artwork->getId(), 'artworkFileId' => $approval->getArtworkFileId(), 'direction' => MessageKind::DIRECTION_OUT,
            'kind' => MessageKind::REMINDER, 'text' => $text, 'notifyCustomer' => true, 'authorName' => ProbaTexts::get('actor.system', $locale),
        ]], $context);
        $this->logRepository->create([[
            'artworkId' => $artwork->getId(), 'artworkFileId' => $approval->getArtworkFileId(), 'action' => 'approval.reminder_sent',
            'newValue' => ['approvalId' => $approval->getId(), 'number' => $number, 'last' => $last],
            'reason' => $last ? 'Dritte Erinnerung an die Druckfreigabe – an den Kundenservice übergeben' : null, 'actorType' => LogActor::SYSTEM,
        ]], $context);

        $values = $this->values($artwork) + [
            'reminderNumber' => $number, 'maxReminders' => ApprovalRules::MAX_REMINDERS, 'message' => $text,
            'approvalUrl' => $url, 'approvalExpiresAt' => $approval->getExpiresAt()->format(\DATE_ATOM),
        ];
        $this->dispatch(new ArtworkApprovalRemindedEvent($order, $values, $context));
        if ($last) {
            $this->dispatch(new ArtworkApprovalRemindersExhaustedEvent($order, $values, $context));
        }

        return $last;
    }

    private function expire(Context $context, \DateTimeImmutable $now): int
    {
        $count = 0;
        foreach ($this->open($context) as $approval) {
            if (!ApprovalRules::expiryDue($approval->getResult(), $approval->getSupersededAt(), $approval->getExpiredNotifiedAt(), $approval->getExpiresAt(), $now)) {
                continue;
            }
            try {
                $artwork = $this->workflow->load($approval->getArtworkId(), $context);
                // eingefroren: nicht melden und nicht vormerken, die Meldung folgt nach dem Auftauen
                if ($this->freeze->isFrozen($artwork->getOrderLineItemId())) {
                    continue;
                }
                $nowUtc = $now->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
                $this->approvalRepository->update([['id' => $approval->getId(), 'expiredNotifiedAt' => $nowUtc]], $context);
                // nur melden, wenn der Abzug noch der aktuelle ist (sonst ist er überholt, nicht abgelaufen)
                if ($this->state($approval, $artwork, $now) !== ApprovalRules::STATE_EXPIRED || $artwork->getOrder() === null) {
                    continue;
                }
                $this->logRepository->create([[
                    'artworkId' => $artwork->getId(), 'artworkFileId' => $approval->getArtworkFileId(), 'action' => 'approval.expired',
                    'newValue' => ['approvalId' => $approval->getId(), 'expiresAt' => $approval->getExpiresAt()->format(\DATE_ATOM)],
                    'reason' => 'Freigabe-Link abgelaufen, ohne Entscheidung des Kunden', 'actorType' => LogActor::SYSTEM,
                ]], $context);
                $this->dispatch(new ArtworkApprovalExpiredEvent($artwork->getOrder(), $this->values($artwork) + [
                    'approvalExpiresAt' => $approval->getExpiresAt()->format(\DATE_ATOM),
                ], $context));
                ++$count;
            } catch (\Throwable $e) {
                $this->logger->error('Proba: Ablauf der Druckfreigabe nicht gemeldet', ['approvalId' => $approval->getId(), 'error' => $e->getMessage()]);
            }
        }

        return $count;
    }

    /**
     * @return list<ProbaApprovalEntity>
     */
    private function open(Context $context): array
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('result', null))->addFilter(new EqualsFilter('supersededAt', null))->setLimit(500);

        return array_values($this->approvalRepository->search($criteria, $context)->getEntities()->getElements());
    }

    private function state(ProbaApprovalEntity $approval, ProbaArtworkEntity $artwork, \DateTimeImmutable $now): string
    {
        return ApprovalRules::state($approval->getResult(), $approval->getSupersededAt(), $approval->getExpiresAt(),
            $artwork->getStatus(), $artwork->getCurrentFileId(), $approval->getArtworkFileId(), $now);
    }

    /**
     * @return array<string, mixed>
     */
    private function values(ProbaArtworkEntity $artwork): array
    {
        return [
            'id' => $artwork->getId(), 'status' => $artwork->getStatus(), 'delivery' => $artwork->getDelivery(),
            'lineItemId' => $artwork->getOrderLineItemId(), 'lineItemLabel' => $artwork->getOrderLineItem()?->getLabel(),
            'versionNumber' => $artwork->getCurrentFile()?->getVersionNumber(),
        ];
    }

    private function dispatch(AbstractArtworkFlowEvent $event): void
    {
        try {
            $this->dispatcher->dispatch($event, $event->getName());
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Ereignis der Freigabe-Erinnerung fehlgeschlagen', ['event' => $event->getName(), 'error' => $e->getMessage()]);
        }
    }

    /** @var array<string, string> */
    private array $locales = [];

    private function locale(string $languageId, Context $context): string
    {
        if (!isset($this->locales[$languageId])) {
            $language = $this->languageRepository->search((new Criteria([$languageId]))->addAssociation('locale'), $context)->getEntities()->first();
            $this->locales[$languageId] = $language?->getLocale()?->getCode() ?? 'de-DE';
        }

        return $this->locales[$languageId];
    }
}
