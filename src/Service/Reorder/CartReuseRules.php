<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Reorder;

/**
 * Nachbestellung „Dieselben Druckdaten“ im Warenkorb (Store-API 0.8.4), ohne Shopware: Payload des Partnerportals
 * lesen und entscheiden, ob die Quellposition übernommen werden kann. Gleiche Regeln wie beim Bestellabschluss
 * (`ReorderService`, Q49): Quelle mit aktueller Version und Status approved, released oder exchange_requested;
 * zusätzlich muss sie dem eingeloggten Kunden gehören.
 */
final class CartReuseRules
{
    /** Payload der Warenkorbposition, gesetzt vom Partnerportal (nach dem Namen gelesen, keine Abhängigkeit) */
    public const PAYLOAD_KEY = 'ldPartnerportalReorder';

    public const REASON_UNAVAILABLE = 'unavailable';
    public const REASON_NOT_APPROVED = 'not_approved';

    private function __construct()
    {
    }

    /**
     * Herkunft aus dem Payload; null ohne Nachbestellung oder bei ungültigen Werten.
     *
     * @return array{sourceOrderId: string, sourceLineItemId: string, artwork: string}|null
     */
    public static function origin(mixed $payload): ?array
    {
        if (!\is_array($payload)) {
            return null;
        }
        $orderId = $payload['sourceOrderId'] ?? null;
        $lineItemId = $payload['sourceLineItemId'] ?? null;
        $artwork = $payload['artwork'] ?? null;
        if (!\is_string($orderId) || !\is_string($lineItemId) || !\is_string($artwork)
            || preg_match('/^[0-9a-f]{32}$/', $orderId) !== 1 || preg_match('/^[0-9a-f]{32}$/', $lineItemId) !== 1) {
            return null;
        }

        return ['sourceOrderId' => $orderId, 'sourceLineItemId' => $lineItemId, 'artwork' => $artwork];
    }

    /**
     * @param array{sourceOrderId: string, sourceLineItemId: string, artwork: string} $origin
     * @param array{orderId: string, orderNumber: string, customerId: ?string, status: string, fileName: ?string, versionNumber: ?int}|null $source
     *        Druckdaten der Quellposition (null, wenn Proba dazu nichts hat)
     *
     * @return array{reuse: array{sourceOrderNumber: string, sourceLineItemId: string, fileName: string, versionNumber: int}|null, reason: ?string, orderNumber: ?string}
     *         reuse gesetzt = übernehmbar; sonst reason (unavailable, not_approved) und die Bestellnummer, sofern sie dem
     *         Kunden gezeigt werden darf. Bei artwork ≠ reuse alles null.
     */
    public static function decide(array $origin, ?array $source, ?string $customerId): array
    {
        $none = ['reuse' => null, 'reason' => null, 'orderNumber' => null];
        if ($origin['artwork'] !== ReuseRules::REUSE) {
            return $none;
        }
        // fremde oder unbekannte Quelle: nichts verraten, auch nicht die Bestellnummer
        if ($source === null || $customerId === null || $source['customerId'] !== $customerId || $source['orderId'] !== $origin['sourceOrderId']) {
            return ['reason' => self::REASON_UNAVAILABLE] + $none;
        }
        $fileName = $source['fileName'];
        $versionNumber = $source['versionNumber'];
        if ($fileName === null || $versionNumber === null || !\in_array($source['status'], ReuseRules::SOURCE_STATUSES, true)) {
            return ['reason' => self::REASON_NOT_APPROVED, 'orderNumber' => $source['orderNumber']] + $none;
        }

        return [
            'reuse' => [
                'sourceOrderNumber' => $source['orderNumber'],
                'sourceLineItemId' => $origin['sourceLineItemId'],
                'fileName' => $fileName,
                'versionNumber' => max(1, $versionNumber),
            ],
            'reason' => null,
            'orderNumber' => $source['orderNumber'],
        ];
    }
}
