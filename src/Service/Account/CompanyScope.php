<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Account;

/**
 * Kollegen im Firmenkonto (Partnerportal Stufe 4c, INTEGRATION.md 3): Die Kunden, deren Bestellungen der angemeldete Kunde
 * sehen und bearbeiten darf, liefert der lose gekoppelte Dienst `ld_partnerportal.customer_scope`
 * (`customerIds(string $customerId, string $permission): array`). Ohne Portal, bei einem Fehler oder einer ungültigen
 * Antwort bleibt es beim Besteller. Der eigene Kunde ist immer dabei.
 *
 * Nur für Ansehen, Upload und `attach`; Freigaben entscheidet das Portal selbst über `CustomerApprovalService`.
 */
final class CompanyScope
{
    public const READ = 'orders.read';

    /** Neue Daten hochladen (Upload-Start, attach): nicht für die Buchhaltung (Partnerportal-Vertrag 11.13, Benutzer 2026-12-10). */
    public const UPLOAD = 'approvals.read';

    public function __construct(private readonly ?object $portal = null)
    {
    }

    /**
     * @return list<string> Kunden-IDs (32 Hexzeichen, klein), der eigene Kunde zuerst
     */
    public function customerIds(string $customerId, string $permission = self::READ): array
    {
        $own = CustomerScope::ids([$customerId]);
        if ($this->portal === null || !method_exists($this->portal, 'customerIds')) {
            return $own;
        }
        try {
            $ids = $this->portal->customerIds($customerId, $permission);
        } catch (\Throwable) {
            return $own;
        }

        return \is_array($ids) ? CustomerScope::ids([...$own, ...$ids]) : $own;
    }
}
