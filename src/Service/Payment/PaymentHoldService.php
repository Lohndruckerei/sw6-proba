<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Payment;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkCollection;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileSource;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileStatus;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Service\LogWriter;
use Lohndruckerei\Proba\Service\Preflight\DeepCheckService;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;

/**
 * Zahlungstor bei Vorkasse (KONZEPT Q51, Admin-API 0.12, INTEGRATION.md 5.): fragt beim Bestellabschluss den
 * optionalen Ordo-Lesedienst `ordo.payment_clearance` (nur über den Container, keine Ordo-Klasse) und verarbeitet die
 * Ordo-Ereignisse `ordo.order.payment_cleared` / `_withdrawn`. Läuft im System-Scope (der Ordo-Mitarbeiter braucht
 * keine Proba-Rechte), protokolliert aber mit seinem Namen. Ohne Ordo passiert nichts.
 */
class PaymentHoldService
{
    /**
     * @param EntityRepository<ProbaArtworkCollection> $artworkRepository
     */
    public function __construct(
        private readonly EntityRepository $artworkRepository,
        private readonly DeepCheckService $deepCheck,
        private readonly LogWriter $logs,
        private readonly LoggerInterface $logger,
        private readonly ContainerInterface $container,
    ) {
    }

    /**
     * Stand der Zahlung laut Ordo. Ohne Ordo, bei Fehlern oder unklarer Antwort: geklärt. Wirft nie.
     *
     * @return array{cleared: bool, reason: string|null, at: string|null}
     */
    public function clearance(string $orderId): array
    {
        try {
            if (!$this->container->has(PaymentHoldRules::SERVICE_ID)) {
                return PaymentHoldRules::clearance(null);
            }
            $service = $this->container->get(PaymentHoldRules::SERVICE_ID);
            if (!\is_object($service) || !method_exists($service, 'forOrder')) {
                return PaymentHoldRules::clearance(null);
            }

            return PaymentHoldRules::clearance($service->forOrder($orderId));
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Zahlungsstand aus Ordo nicht lesbar, gilt als geklärt', ['orderId' => $orderId, 'exception' => $e->getMessage()]);

            return PaymentHoldRules::clearance(null);
        }
    }

    /**
     * Ordo-Ereignis auf alle Positionen der Bestellung anwenden.
     *
     * @param array<string, mixed> $parsed aus PaymentHoldRules::parse()
     *
     * @return array<string, string> artworkId => Entscheidung (PaymentHoldRules::DECIDE_*)
     */
    public function handle(array $parsed, Context $context): array
    {
        return $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($parsed): array {
            $criteria = (new Criteria())->addFilter(new EqualsFilter('orderId', $parsed['orderId']));
            $criteria->addAssociation('files.checkItems');
            $decisions = [];
            foreach ($this->artworkRepository->search($criteria, $c)->getEntities() as $artwork) {
                try {
                    $decisions[$artwork->getId()] = $this->apply($artwork, $parsed, $c);
                } catch (\Throwable $e) {
                    $this->logger->error('Proba: Zahlungstor an der Position nicht angewendet', ['artworkId' => $artwork->getId(), 'exception' => $e->getMessage()]);
                }
            }

            return $decisions;
        });
    }

    /**
     * @param array<string, mixed> $parsed
     */
    private function apply(ProbaArtworkEntity $artwork, array $parsed, Context $context): string
    {
        $stored = $artwork->getPaymentHold();
        $started = PaymentHoldRules::started($artwork->getStatus(), $this->deepCheckStatuses($artwork), $this->staffWork($artwork));
        $decision = PaymentHoldRules::decide($parsed['cleared'], $stored, $parsed['eventId'], $started);
        if ($decision === PaymentHoldRules::DECIDE_DUPLICATE) {
            return $decision;
        }

        $hold = $decision === PaymentHoldRules::DECIDE_HOLD || $decision === PaymentHoldRules::DECIDE_ALREADY_HELD;
        $record = $decision === PaymentHoldRules::DECIDE_ALREADY_HELD
            ? array_merge($stored ?? [], ['eventIds' => PaymentHoldRules::record($stored, $parsed['eventId'], false)['eventIds']])
            : PaymentHoldRules::record($stored, $parsed['eventId'], $hold, $parsed['occurredAt'] ?? (new \DateTimeImmutable())->format(\DATE_ATOM), $parsed['reason']);
        $this->artworkRepository->update([['id' => $artwork->getId(), 'paymentHold' => $record]], $context);
        $artwork->setPaymentHold($record);

        $action = PaymentHoldRules::logAction($decision);
        if ($action !== null) {
            $this->log($artwork, $action, $decision, $stored, $record, $parsed, $context);
        }
        if ($decision === PaymentHoldRules::DECIDE_RELEASE) {
            // Tiefenprüfung für die vorhandenen Dateien nachholen (asynchron, wirft nie)
            $this->deepCheck->scheduleArtwork($artwork->getId(), $context);
        }

        return $decision;
    }

    /**
     * @return list<string|null>
     */
    private function deepCheckStatuses(ProbaArtworkEntity $artwork): array
    {
        $statuses = [];
        foreach ($artwork->getFiles() ?? [] as $file) {
            if ($file->getStatus() === ArtworkFileStatus::CURRENT) {
                $report = $file->getReport();
                $statuses[] = \is_array($report) && \is_string($report['status'] ?? null) ? $report['status'] : null;
            }
        }

        return $statuses;
    }

    /**
     * Hat ein Mitarbeiter schon gearbeitet (eigene Version, Punkt der Checkliste abgehakt)?
     */
    private function staffWork(ProbaArtworkEntity $artwork): bool
    {
        foreach ($artwork->getFiles() ?? [] as $file) {
            if ($file->getSource() === ArtworkFileSource::STAFF) {
                return true;
            }
            foreach ($file->getCheckItems() ?? [] as $item) {
                if ($item->getDoneByUserId() !== null) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed>|null $stored
     * @param array<string, mixed>      $record
     * @param array<string, mixed>      $parsed
     */
    private function log(ProbaArtworkEntity $artwork, string $action, string $decision, ?array $stored, array $record, array $parsed, Context $context): void
    {
        $reason = match ($decision) {
            PaymentHoldRules::DECIDE_RELEASE => 'Zahlung geklärt (Ordo)' . ($parsed['reason'] !== null ? ': ' . $parsed['reason'] : ''),
            PaymentHoldRules::DECIDE_HOLD => 'Zahlung nicht mehr geklärt (Ordo)',
            default => 'Zahlung nicht mehr geklärt (Ordo), Prüfung hat schon begonnen',
        };
        $this->logs->write($context, [
            'artworkId' => $artwork->getId(),
            'artworkFileId' => $artwork->getCurrentFileId(),
            'action' => $action,
            'oldValue' => ['paymentHold' => PaymentHoldRules::view($stored)],
            'newValue' => ['paymentHold' => PaymentHoldRules::view($record), 'eventId' => $parsed['eventId'], 'orderId' => $parsed['orderId'],
                'paymentReason' => $parsed['reason'], 'occurredAt' => $parsed['occurredAt'], 'actorName' => $parsed['actorName'], 'channel' => 'ordo']
                + ($decision === PaymentHoldRules::DECIDE_STARTED ? ['ignored' => $decision, 'status' => $artwork->getStatus()] : []),
            'reason' => $reason,
            'actorType' => $parsed['actorUserId'] !== null ? LogActor::USER : LogActor::INTEGRATION,
            'userId' => $parsed['actorUserId'],
            'actorName' => $parsed['actorName'],
        ]);
    }
}
