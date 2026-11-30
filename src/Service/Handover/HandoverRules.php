<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Handover;

/**
 * Regeln der Übergabe (uebergabe.md 1.4) ohne Shopware: Ziel je Position aus Ordo bzw. LieferLotse, einheitliche
 * Dateinamen, Zustand des Download-Links.
 */
final class HandoverRules
{
    public const TARGET_OPUS = 'opus';
    public const TARGET_SUPPLIER = 'supplier';

    public const STATUS_PREPARED = 'prepared'; // Paket da, Versand von Hand (ohne LieferLotse)
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';
    public const STATUS_DOWNLOADED = 'downloaded';
    public const STATUS_SUPERSEDED = 'superseded';

    public const CHANNEL_EVENT = 'event'; // Opus hört auf proba.artwork.released
    public const CHANNEL_MANUAL = 'manual';

    public const SOURCE_ORDO = 'ordo';
    public const SOURCE_LIEFERLOTSE = 'lieferlotse';
    public const SOURCE_STAFF = 'manual'; // Wahl des Mitarbeiters ohne Ordo (Admin-API 0.2: source manual)
    public const SOURCE_FALLBACK = 'fallback';

    public const LINK_DAYS = 14; // Q21, Vorgabe

    private function __construct()
    {
    }

    /**
     * Ziel der Position (uebergabe.md 2.):
     * - Ordo vorhanden: dessen Ziel; null = Ziel noch offen → keine Übergabe
     * - ohne Ordo: Wahl des Mitarbeiters, sonst Standard-Lieferant des Materials aus dem LieferLotse
     *   (kein Standard gepflegt → keine Übergabe, kein stilles Ausweichen)
     * - ohne LieferLotse bzw. ohne Material (Proba ohne Mensura): interne Produktion
     *
     * @param bool                      $hasOrdo     Dienst PositionTargetProvider vorhanden
     * @param array<string, mixed>|null $ordo        PositionTargetProvider::forLineItem()
     * @param bool                      $hasSuppliers Dienst MaterialSupplierProvider vorhanden
     * @param array<string, mixed>|null $suppliers   MaterialSupplierProvider::forMaterial() (null ohne Material)
     * @param array<string, mixed>|null $manual      Wahl des Mitarbeiters ohne Ordo: {supplierId} bzw. {target: opus}
     *
     * @return array{available: bool, target: string|null, supplierId: string|null, supplierName: string|null, internal: bool|null, source: string|null, locked: bool, redirected: bool, reason: string|null, choices: list<array<string, mixed>>}
     */
    public static function target(bool $hasOrdo, ?array $ordo, bool $hasSuppliers, ?array $suppliers, ?array $manual = null): array
    {
        $choices = [];
        foreach ((array) ($suppliers['suppliers'] ?? []) as $row) {
            if (\is_array($row) && \is_string($row['id'] ?? null)) {
                $choices[] = ['id' => $row['id'], 'name' => (string) ($row['name'] ?? ''), 'internal' => (bool) ($row['internal'] ?? false), 'isDefault' => (bool) ($row['isDefault'] ?? false)];
            }
        }
        $none = static fn (string $reason): array => [
            'available' => false, 'target' => null, 'supplierId' => null, 'supplierName' => null, 'internal' => null,
            'source' => null, 'locked' => false, 'redirected' => false, 'reason' => $reason, 'choices' => $choices,
        ];
        $make = static fn (?string $id, ?string $name, bool $internal, string $source, bool $locked = false, bool $redirected = false): array => [
            'available' => true, 'target' => $internal ? self::TARGET_OPUS : self::TARGET_SUPPLIER, 'supplierId' => $id,
            'supplierName' => $name, 'internal' => $internal, 'source' => $source, 'locked' => $locked, 'redirected' => $redirected,
            'reason' => null, 'choices' => $choices,
        ];

        if ($hasOrdo) {
            if ($ordo === null || !\is_string($ordo['supplierId'] ?? null)) {
                return $none('ordo_open');
            }

            return $make($ordo['supplierId'], isset($ordo['supplierName']) ? (string) $ordo['supplierName'] : null, (bool) ($ordo['internal'] ?? false),
                self::SOURCE_ORDO, (bool) ($ordo['locked'] ?? false), (bool) ($ordo['redirected'] ?? false));
        }

        if ($manual !== null) {
            if (($manual['target'] ?? null) === self::TARGET_OPUS && !isset($manual['supplierId'])) {
                return $make(null, null, true, self::SOURCE_STAFF);
            }
            $id = \is_string($manual['supplierId'] ?? null) ? strtolower($manual['supplierId']) : null;
            foreach ($choices as $choice) {
                if ($choice['id'] === $id) {
                    return $make($choice['id'], $choice['name'], $choice['internal'], self::SOURCE_STAFF);
                }
            }

            return $none('supplier_unknown');
        }

        if (!$hasSuppliers || $suppliers === null) {
            return $make(null, null, true, self::SOURCE_FALLBACK);
        }
        $default = $suppliers['defaultSupplierId'] ?? null;
        foreach ($choices as $choice) {
            if ($choice['id'] === $default) {
                return $make($choice['id'], $choice['name'], $choice['internal'], self::SOURCE_LIEFERLOTSE);
            }
        }

        return $none($choices === [] ? 'no_supplier' : 'no_default');
    }

    /**
     * Einheitlicher Dateiname (uebergabe.md 4.): {Bestellnummer}_{Position}_{Motiv}_{Stück}x_{Breite}x{Höhe}.{Endung}
     * – Motiv = Anzahl Motive der Datei; ohne Format bleibt der Teil weg.
     */
    public static function fileName(string $orderNumber, int $position, int $motifs, int $quantity, ?int $widthMm, ?int $heightMm, string $extension): string
    {
        $parts = [self::safe($orderNumber !== '' ? $orderNumber : 'proba'), max(1, $position), max(1, $motifs), max(1, $quantity) . 'x'];
        if ($widthMm !== null && $heightMm !== null && $widthMm > 0 && $heightMm > 0) {
            $parts[] = $widthMm . 'x' . $heightMm;
        }
        $extension = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $extension) ?? '');

        return implode('_', $parts) . ($extension !== '' ? '.' . $extension : '');
    }

    /**
     * Ist der Download-Link nutzbar?
     */
    public static function linkUsable(string $status, ?\DateTimeInterface $expiresAt, ?\DateTimeInterface $now = null): bool
    {
        if ($status === self::STATUS_SUPERSEDED || $expiresAt === null) {
            return false;
        }

        return $expiresAt >= ($now ?? new \DateTimeImmutable());
    }

    /**
     * Status nach dem Versand über den LieferLotse.
     *
     * @param array{success: bool, details?: array<string, mixed>} $result
     */
    public static function statusAfterSend(array $result): string
    {
        return $result['success'] ? self::STATUS_SENT : self::STATUS_FAILED;
    }

    /**
     * Weg der Übergabe in den Begriffen der Admin-API 0.2 (event, order_attachment, mail, sftp, ftp, portal, manual)
     * aus dem Übertragungsweg des LieferLotse (email, ftp, sftp, portal_manual …).
     */
    public static function channel(?string $transport): string
    {
        return match (strtolower((string) $transport)) {
            'email', 'mail' => 'mail',
            'sftp' => 'sftp',
            'ftp' => 'ftp',
            'portal', 'portal_manual' => 'portal',
            'event' => self::CHANNEL_EVENT,
            'order_attachment' => 'order_attachment',
            default => self::CHANNEL_MANUAL,
        };
    }

    /**
     * Ziel für die Akte (Admin-API 0.2 `destination`): null nur, solange Ordo das Ziel noch nicht festgelegt hat.
     * Ohne Ordo und ohne Standard ist `target` null mit `reason` (no_default: Wahl aus `suppliers`; no_supplier: keine
     * Übergabe möglich, auch nicht an INTERN, Q33 – Lieferanten am Material im LieferLotse pflegen).
     *
     * @param array<string, mixed>       $target     self::target()
     * @param list<array<string, mixed>> $interfaces SupplierArtworkService::interfacesFor()
     *
     * @return array<string, mixed>|null
     */
    public static function destination(array $target, bool $chooseable, array $interfaces): ?array
    {
        $available = (bool) ($target['available'] ?? false);
        if (!$available && ($target['reason'] ?? null) === 'ordo_open') {
            return null;
        }
        $destination = [
            'target' => $available ? $target['target'] : null,
            'supplierId' => $available ? $target['supplierId'] : null,
            'supplierName' => $available ? $target['supplierName'] : null,
            'internal' => $available && (bool) $target['internal'],
            'source' => $available ? $target['source'] : self::SOURCE_LIEFERLOTSE,
            'reason' => $available ? null : (\in_array($target['reason'] ?? null, ['no_default', 'no_supplier'], true) ? $target['reason'] : 'no_default'),
            'redirected' => (bool) ($target['redirected'] ?? false),
            'locked' => (bool) ($target['locked'] ?? false),
            'chooseable' => $chooseable,
            'interfaces' => $available && $target['target'] === self::TARGET_SUPPLIER ? array_values($interfaces) : [],
        ];
        if ($chooseable) {
            $destination['suppliers'] = $target['choices'];
        }

        return $destination;
    }

    private static function safe(string $value): string
    {
        return preg_replace('/[^A-Za-z0-9-]/', '-', $value) ?? 'proba';
    }
}
