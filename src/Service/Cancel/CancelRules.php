<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Cancel;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;

/**
 * Storno (Testtag 15.12., Befund B19): Wird eine Position in Ordo (`ordo.position.state_changed` mit `to: cancelled`) oder die
 * ganze Bestellung in Shopware (`state_enter.order.state.cancelled`) storniert, schließt Proba die Akte: Status `cancelled`,
 * nur noch im Archiv, keine Aktionen, keine Mails. Reines PHP, damit die Regeln ohne Shopware testbar sind.
 */
final class CancelRules
{
    public const EVENT_POSITION = 'ordo.position.state_changed';
    public const EVENT_ORDER = 'state_enter.order.state.cancelled';
    public const REASON_POSITION = 'position_cancelled';
    public const REASON_ORDER = 'order_cancelled';

    private function __construct()
    {
    }

    /**
     * Position aus dem Ordo-Ereignis (`getValues()['position']`): lineItemId, wenn die Position storniert wurde, sonst null.
     *
     * @param array<string, mixed> $values
     */
    public static function cancelledLineItem(array $values): ?string
    {
        $position = $values['position'] ?? null;
        if (!\is_array($position) || ($position['to'] ?? null) !== 'cancelled') {
            return null;
        }
        $id = $position['lineItemId'] ?? null;

        return \is_string($id) && preg_match('/^[0-9a-f]{32}$/i', $id) === 1 ? strtolower($id) : null;
    }

    /** Kann die Akte noch storniert werden? (Schon stornierte bleiben unverändert, das macht den Ablauf wiederholbar.) */
    public static function applies(string $status): bool
    {
        return $status !== ArtworkStatus::CANCELLED;
    }
}
