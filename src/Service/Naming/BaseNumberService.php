<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Naming;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Grundnummer „270001 - 1“ je Akte (ArtworkNaming, Ordo F27). Gespeichert an `ld_proba_artwork.base_number` (beim
 * Anlegen bzw. per Migration nachgetragen); fehlt sie, wird sie aus Bestellung und Bestellposition gebildet. Wirft nie.
 */
class BaseNumberService
{
    private const MAX_DEPTH = 5;

    public function __construct(private readonly Connection $connection)
    {
    }

    /** Beim Anlegen: Grundnummer aus der geladenen Bestellung (Positionen mit Eltern). */
    public static function fromOrder(OrderEntity $order, OrderLineItemEntity $lineItem): ?string
    {
        $rows = [];
        foreach ($order->getLineItems()?->getElements() ?? [] as $item) {
            $rows[$item->getId()] = ['parentId' => $item->getParentId(), 'position' => $item->getPosition()];
        }
        $rows[$lineItem->getId()] ??= ['parentId' => $lineItem->getParentId(), 'position' => $lineItem->getPosition()];

        return ArtworkNaming::baseNumber($order->getOrderNumber(), ArtworkNaming::topPosition($lineItem->getId(), $rows));
    }

    /** Grundnummer einer geladenen Akte: gespeichert, sonst aus Bestellung/Position, sonst per Abfrage. */
    public function forArtwork(ProbaArtworkEntity $artwork): string
    {
        if ($artwork->getBaseNumber() !== null && $artwork->getBaseNumber() !== '') {
            return $artwork->getBaseNumber();
        }
        $lineItem = $artwork->getOrderLineItem();
        if ($lineItem !== null && $lineItem->getParentId() === null && $artwork->getOrder() !== null) {
            return ArtworkNaming::baseNumber($artwork->getOrder()->getOrderNumber(), ArtworkNaming::positionIndex($lineItem->getPosition())) ?? 'proba';
        }

        return $this->forArtworkIds([$artwork->getId()])[$artwork->getId()] ?? ($artwork->getOrder()?->getOrderNumber() ?? 'proba');
    }

    /**
     * @param list<string> $artworkIds
     *
     * @return array<string, string> Grundnummer je Akte (fehlt bei unbekannten Akten)
     */
    public function forArtworkIds(array $artworkIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strtolower', $artworkIds), [Uuid::class, 'isValid'])));
        if ($ids === []) {
            return [];
        }
        try {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(a.`id`)) AS `id`, a.`base_number` AS `baseNumber`, o.`order_number` AS `orderNumber`,
                        li.`position` AS `position`, LOWER(HEX(li.`parent_id`)) AS `parentId`
                 FROM `ld_proba_artwork` a
                 LEFT JOIN `order` o ON o.`id` = a.`order_id` AND o.`version_id` = a.`order_version_id`
                 LEFT JOIN `order_line_item` li ON li.`id` = a.`order_line_item_id` AND li.`version_id` = a.`order_line_item_version_id`
                 WHERE a.`id` IN (:ids)',
                ['ids' => Uuid::fromHexToBytesList($ids)],
                ['ids' => ArrayParameterType::BINARY]
            );
        } catch (\Throwable) {
            return [];
        }
        $result = [];
        foreach ($rows as $row) {
            if ($row['baseNumber'] !== null && $row['baseNumber'] !== '') {
                $result[(string) $row['id']] = (string) $row['baseNumber'];
                continue;
            }
            $position = $row['parentId'] !== null ? $this->topPosition((string) $row['parentId']) : ArtworkNaming::positionIndex($row['position']);
            $base = ArtworkNaming::baseNumber($row['orderNumber'] !== null ? (string) $row['orderNumber'] : null, $position);
            if ($base !== null) {
                $result[(string) $row['id']] = $base;
            }
        }

        return $result;
    }

    private function topPosition(string $lineItemId): ?int
    {
        $id = $lineItemId;
        for ($depth = 0; $depth < self::MAX_DEPTH; ++$depth) {
            $row = $this->connection->fetchAssociative(
                'SELECT `position`, LOWER(HEX(`parent_id`)) AS `parentId` FROM `order_line_item` WHERE `id` = :id ORDER BY `version_id` = :live DESC LIMIT 1',
                ['id' => Uuid::fromHexToBytes($id), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
            );
            if ($row === false) {
                return null;
            }
            if ($row['parentId'] === null) {
                return ArtworkNaming::positionIndex($row['position']);
            }
            $id = (string) $row['parentId'];
        }

        return null;
    }
}
