<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkCollection;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileEntity;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;

/**
 * Stand der Druckdaten je Bestellposition für Ordo, Partnerportal und Opus (INTEGRATION.md Abschnitt 1).
 *
 * Gibt einfache Arrays zurück, damit andere Plugins keine Proba-Klassen brauchen. Aufbau je Position:
 *
 *     artworkId, orderId, lineItemId     string
 *     status                             ArtworkStatus (KONZEPT 3.3)
 *     delivery                           upload | later | external | null
 *     checkOption                        none | check | takeover | null
 *     receivedAt                         ATOM-Zeitpunkt des Dateneingangs | null
 *     customerAction                     upload | approve | answer | null (offene Aktion für den Kunden)
 *     currentFile                        null | {id, versionNumber, fileName, type, pageCount, quickCheckStatus, createdAt}
 *     checklist                          {total, done, open, errors, warnings, notChecked} der aktuellen Version
 *
 * Positionen ohne Proba-Eintrag fehlen in forOrder() bzw. ergeben null in forLineItem().
 */
class ArtworkStatusProvider
{
    /** Status, in denen der Kunde etwas tun muss, und was. */
    private const CUSTOMER_ACTION = [
        ArtworkStatus::MISSING => 'upload',
        ArtworkStatus::CUSTOMER_ACTION => 'upload',
        ArtworkStatus::AWAITING_APPROVAL => 'approve',
        ArtworkStatus::QUESTION => 'answer',
    ];

    /**
     * @param EntityRepository<ProbaArtworkCollection> $artworkRepository
     */
    public function __construct(private readonly EntityRepository $artworkRepository)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function forLineItem(string $lineItemId, Context $context): ?array
    {
        $criteria = $this->criteria()->addFilter(new EqualsFilter('orderLineItemId', $lineItemId))->setLimit(1);
        $artwork = $this->artworkRepository->search($criteria, $context)->getEntities()->first();

        return $artwork instanceof ProbaArtworkEntity ? self::toArray($artwork) : null;
    }

    /**
     * @return array<string, array<string, mixed>> Schlüssel: Bestellpositions-ID
     */
    public function forOrder(string $orderId, Context $context): array
    {
        return $this->forOrders([$orderId], $context);
    }

    /**
     * Mehrere Bestellungen auf einmal (Listen in Ordo und Partnerportal).
     *
     * @param list<string> $orderIds
     *
     * @return array<string, array<string, mixed>> Schlüssel: Bestellpositions-ID
     */
    public function forOrders(array $orderIds, Context $context): array
    {
        if ($orderIds === []) {
            return [];
        }

        $criteria = $this->criteria()->addFilter(new EqualsAnyFilter('orderId', array_values($orderIds)));
        $result = [];
        foreach ($this->artworkRepository->search($criteria, $context)->getEntities() as $artwork) {
            $result[$artwork->getOrderLineItemId()] = self::toArray($artwork);
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public static function toArray(ProbaArtworkEntity $artwork): array
    {
        $file = $artwork->getCurrentFile();

        return [
            'artworkId' => $artwork->getId(),
            'orderId' => $artwork->getOrderId(),
            'lineItemId' => $artwork->getOrderLineItemId(),
            'status' => $artwork->getStatus(),
            'delivery' => $artwork->getDelivery(),
            'checkOption' => $artwork->getCheckOption(),
            'receivedAt' => $artwork->getReceivedAt()?->format(\DATE_ATOM),
            'customerAction' => self::CUSTOMER_ACTION[$artwork->getStatus()] ?? null,
            'currentFile' => $file === null ? null : [
                'id' => $file->getId(),
                'versionNumber' => $file->getVersionNumber(),
                'fileName' => $file->getFileName(),
                'type' => $file->getType(),
                'pageCount' => $file->getPageCount(),
                'quickCheckStatus' => $file->getQuickCheckStatus(),
                'createdAt' => $file->getCreatedAt()?->format(\DATE_ATOM),
            ],
            'checklist' => self::checklist($file),
        ];
    }

    /**
     * @return array{total: int, done: int, open: int, errors: int, warnings: int, notChecked: int}
     */
    private static function checklist(?ProbaArtworkFileEntity $file): array
    {
        $summary = ['total' => 0, 'done' => 0, 'open' => 0, 'errors' => 0, 'warnings' => 0, 'notChecked' => 0];
        $items = $file?->getCheckItems();
        if ($items === null) {
            return $summary;
        }

        foreach ($items as $item) {
            if ($item->getResult() === CheckResult::SKIPPED) {
                continue;
            }
            ++$summary['total'];
            $item->getDone() ? ++$summary['done'] : ++$summary['open'];
            match ($item->getResult()) {
                CheckResult::ERROR => ++$summary['errors'],
                CheckResult::WARNING => ++$summary['warnings'],
                CheckResult::NOT_CHECKED => ++$summary['notChecked'],
                default => null,
            };
        }

        return $summary;
    }

    private function criteria(): Criteria
    {
        $criteria = new Criteria();
        $criteria->addAssociation('currentFile.checkItems');

        return $criteria;
    }
}
