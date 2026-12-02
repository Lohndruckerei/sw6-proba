<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Account;

use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;

/**
 * Die eine Kundenprüfung in Proba (INTEGRATION.md 3.1): Eine Bestellung gehört dem Aufrufer, wenn ihr
 * `orderCustomer.customerId` in den übergebenen Kunden liegt. Kundenkonto (ein Kunde) und Partnerportal (Kunden
 * eines Firmenkontos) nutzen beide diesen Filter.
 */
final class CustomerScope
{
    private function __construct()
    {
    }

    /**
     * Gültige Kunden-IDs (32 Hexzeichen, klein, ohne Doppelte).
     *
     * @param array<mixed> $customerIds
     *
     * @return list<string>
     */
    public static function ids(array $customerIds): array
    {
        $ids = [];
        foreach ($customerIds as $id) {
            if (\is_string($id) && preg_match('/^[0-9a-fA-F]{32}$/', $id) === 1) {
                $ids[strtolower($id)] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * DAL-Filter auf den Besteller; $orderPath ist der Weg zur Bestellung (leer = Bestellung selbst).
     *
     * @param list<string> $customerIds aus ids()
     */
    public static function filter(array $customerIds, string $orderPath = ''): EqualsAnyFilter
    {
        return new EqualsAnyFilter(($orderPath === '' ? '' : $orderPath . '.') . 'orderCustomer.customerId', $customerIds);
    }
}
