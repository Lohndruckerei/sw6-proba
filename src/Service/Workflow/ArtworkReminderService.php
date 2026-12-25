<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

use Lohndruckerei\Proba\Service\Move\MoveFreeze;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkCollection;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Core\Content\Message\MessageKind;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkRemindedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkRemindersExhaustedEvent;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\MultiFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Erinnerungen bei fehlenden Druckdaten (KONZEPT 3.9, U6, Q1, Q16): Positionen mit Lieferweg „später“ (missing) oder
 * „anderer Weg“ (external_pending) bzw. mit offener Fehlermeldung (customer_action, G-21; ab dem Werktag nach der
 * Fehlermeldung) bekommen an Werktagen (Mo–Fr) einmal täglich ab 8 Uhr eine Erinnerung, die
 * erste am Werktag nach der Bestellung. Jede Erinnerung ist eine Nachricht mit eigenem Link „Neue Daten hochladen“
 * und sendet proba.artwork.reminded (Mailvorlage über den Flow Builder). Nach der dritten Erinnerung ist Schluss:
 * proba.artwork.reminders_exhausted → Ordo legt für den Kundenservice eine Aufgabe an. Der Kundenservice kann die
 * Erinnerungen mit restart() neu starten.
 *
 * Werktage: Mo–Fr ohne die Feiertage aus der Proba-Einstellung LdProba.config.holidays (WorkingDays).
 */
class ArtworkReminderService
{
    public const MAX_REMINDERS = 3;
    public const START_HOUR = 8;
    public const TIMEZONE = 'Europe/Berlin';
    public const LINK_VALID_DAYS = 14;
    /** G-21: auch nach einer Fehlermeldung (customer_action) erinnern: Der Auftrag darf nicht unbemerkt liegen bleiben */
    public const STATUSES = [ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING, ArtworkStatus::CUSTOMER_ACTION];

    /**
     * @param EntityRepository<ProbaArtworkCollection> $artworkRepository
     */
    public function __construct(
        private readonly EntityRepository $artworkRepository,
        private readonly EntityRepository $messageRepository,
        private readonly EntityRepository $logRepository,
        private readonly EntityRepository $languageRepository,
        private readonly ArtworkWorkflowService $workflow,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        private readonly SystemConfigService $config,
        private readonly MoveFreeze $freeze,
    ) {
    }

    /**
     * Fällige Erinnerungen senden. $now nur für Tests bzw. den Befehl mit --at.
     *
     * @return array{sent: int, exhausted: int, skipped: string|null}
     */
    public function run(Context $context, ?\DateTimeImmutable $now = null): array
    {
        $now = ($now ?? new \DateTimeImmutable())->setTimezone(new \DateTimeZone(self::TIMEZONE));
        if ((int) $now->format('N') > 5) {
            return ['sent' => 0, 'exhausted' => 0, 'skipped' => 'Wochenende'];
        }
        $workingDays = new WorkingDays($this->config->getString('LdProba.config.holidays'));
        if (!$workingDays->isWorkingDay($now)) {
            return ['sent' => 0, 'exhausted' => 0, 'skipped' => 'Feiertag'];
        }
        if ((int) $now->format('G') < self::START_HOUR) {
            return ['sent' => 0, 'exhausted' => 0, 'skipped' => 'vor ' . self::START_HOUR . ' Uhr'];
        }
        $todayStart = $now->setTime(0, 0)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');

        $criteria = new Criteria();
        $criteria->addFilter(new EqualsAnyFilter('status', self::STATUSES));
        $criteria->addFilter(new EqualsFilter('remindersStoppedAt', null));
        // fehlende Daten: ab dem Werktag nach der Bestellung; Fehlermeldung: ab dem Werktag nach der Meldung (updatedAt)
        $criteria->addFilter(new MultiFilter(MultiFilter::CONNECTION_OR, [
            new MultiFilter(MultiFilter::CONNECTION_AND, [
                new EqualsAnyFilter('status', [ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING]),
                new RangeFilter('createdAt', [RangeFilter::LT => $todayStart]),
            ]),
            new MultiFilter(MultiFilter::CONNECTION_AND, [
                new EqualsFilter('status', ArtworkStatus::CUSTOMER_ACTION),
                new RangeFilter('updatedAt', [RangeFilter::LT => $todayStart]),
            ]),
        ]));
        $criteria->addFilter(new MultiFilter(MultiFilter::CONNECTION_OR, [
            new EqualsFilter('lastReminderAt', null),
            new RangeFilter('lastReminderAt', [RangeFilter::LT => $todayStart]),
        ]));
        $criteria->addAssociation('order.orderCustomer');
        $criteria->addAssociation('orderLineItem');
        $criteria->setLimit(500);

        $sent = 0;
        $exhausted = 0;
        foreach ($this->artworkRepository->search($criteria, $context)->getEntities() as $artwork) {
            if ($this->freeze->isFrozen($artwork->getOrderLineItemId())) {
                continue; // intern verschoben: der Kunde bekommt nichts (Ordo 5.34.14)
            }
            try {
                $result = $this->remind($artwork, $now, $context);
                ++$sent;
                $exhausted += $result ? 1 : 0;
            } catch (\Throwable $e) {
                $this->logger->error('Proba: Erinnerung fehlgeschlagen', ['artworkId' => $artwork->getId(), 'error' => $e->getMessage()]);
            }
        }

        return ['sent' => $sent, 'exhausted' => $exhausted, 'skipped' => null];
    }

    /**
     * Erinnerungen neu starten (Kundenservice, z. B. aus Ordo). Rechte prüft der Aufrufer.
     */
    public function restart(string $artworkId, ?string $reason, Context $context): void
    {
        $context->scope(Context::SYSTEM_SCOPE, function (Context $scoped) use ($artworkId, $reason): void {
            $artwork = $this->workflow->load($artworkId, $scoped);
            $this->artworkRepository->update([[
                'id' => $artworkId, 'reminderCount' => 0, 'lastReminderAt' => null, 'remindersStoppedAt' => null,
            ]], $scoped);
            $source = $scoped->getSource();
            $userId = $source instanceof AdminApiSource ? $source->getUserId() : null;
            $this->logRepository->create([[
                'artworkId' => $artworkId, 'action' => 'reminders.restarted',
                'oldValue' => ['count' => $artwork->getReminderCount(), 'stoppedAt' => $artwork->getRemindersStoppedAt()?->format(\DATE_ATOM)],
                'newValue' => ['count' => 0], 'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : 'Erinnerungen neu gestartet',
                'actorType' => $userId !== null ? LogActor::USER : LogActor::INTEGRATION, 'userId' => $userId,
            ]], $scoped);
        });
    }

    /**
     * @return bool true, wenn dies die letzte Erinnerung war (an den Kundenservice übergeben)
     */
    private function remind(ProbaArtworkEntity $artwork, \DateTimeImmutable $now, Context $context): bool
    {
        $order = $artwork->getOrder();
        if ($order === null) {
            return false;
        }
        $number = $artwork->getReminderCount() + 1;
        $last = $number >= self::MAX_REMINDERS;
        $locale = $this->locale($order->getLanguageId(), $context);
        $text = ProbaTexts::get(match ($artwork->getStatus()) {
            ArtworkStatus::EXTERNAL_PENDING => 'reminder.external',
            ArtworkStatus::CUSTOMER_ACTION => 'reminder.customer_action',
            default => 'reminder.missing',
        }, $locale, [
            'order' => (string) $order->getOrderNumber(),
            'label' => (string) $artwork->getOrderLineItem()?->getLabel(),
        ]);

        $token = ArtworkWorkflowService::newToken();
        $expires = $now->modify('+' . $this->workflow->customerLinkDays() . ' days');
        $nowUtc = $now->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
        $this->messageRepository->create([[
            'id' => Uuid::randomHex(), 'artworkId' => $artwork->getId(), 'direction' => MessageKind::DIRECTION_OUT,
            'kind' => MessageKind::REMINDER, 'text' => $text, 'notifyCustomer' => true,
            'linkTokenHash' => hash('sha256', $token), 'linkExpiresAt' => $expires->format(\DATE_ATOM),
            'authorName' => ProbaTexts::get('actor.system', $locale),
        ]], $context);
        $this->artworkRepository->update([[
            'id' => $artwork->getId(), 'reminderCount' => $number, 'lastReminderAt' => $nowUtc,
            'remindersStoppedAt' => $last ? $nowUtc : null,
        ]], $context);
        $this->logRepository->create([[
            'artworkId' => $artwork->getId(), 'action' => 'reminder.sent', 'newValue' => ['number' => $number, 'last' => $last],
            'reason' => $last ? 'Dritte Erinnerung – an den Kundenservice übergeben' : null, 'actorType' => LogActor::SYSTEM,
        ]], $context);

        $values = [
            'id' => $artwork->getId(), 'status' => $artwork->getStatus(), 'delivery' => $artwork->getDelivery(),
            'lineItemId' => $artwork->getOrderLineItemId(), 'lineItemLabel' => $artwork->getOrderLineItem()?->getLabel(),
            'externalChannel' => $artwork->getExternalChannel(), 'reminderNumber' => $number, 'maxReminders' => self::MAX_REMINDERS,
            'message' => $text, 'uploadUrl' => $this->workflow->uploadUrl($order, $token, $context), 'linkExpiresAt' => $expires->format(\DATE_ATOM),
        ];
        $event = new ArtworkRemindedEvent($order, $values, $context);
        $this->dispatcher->dispatch($event, $event->getName());
        if ($last) {
            $event = new ArtworkRemindersExhaustedEvent($order, $values, $context);
            $this->dispatcher->dispatch($event, $event->getName());
        }

        return $last;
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
