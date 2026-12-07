<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Handover;

use Lohndruckerei\Proba\Service\Naming\ArtworkNaming;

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

    public const FILE_MODE_MERGED = 'merged';
    public const FILE_MODE_PARTS = 'parts';
    /** Einstellung „Übergabe als Einzeldateien“: Lieferanten-IDs (LieferLotse, lose), die die Teile einzeln bekommen */
    public const CONFIG_PARTS_SUPPLIERS = 'LdProba.config.handoverPartsSuppliers';

    /**
     * Übergabe 1.8 (p25-2 c): bei einer aus Teilen zusammengeführten Version `parts`, wenn der Lieferant in der
     * Einstellung steht, sonst `merged` (Vorgabe); null bei einer Datei.
     *
     * @param mixed $partsSuppliers Liste der IDs bzw. Text mit IDs (Komma, Leerzeichen, Zeilen)
     */
    public static function fileMode(bool $hasParts, ?string $supplierId, mixed $partsSuppliers): ?string
    {
        if (!$hasParts) {
            return null;
        }
        $ids = \is_array($partsSuppliers) ? $partsSuppliers : preg_split('/[\s,;]+/', (string) $partsSuppliers);
        $ids = array_map(static fn ($id): string => strtolower(trim((string) $id)), \is_array($ids) ? $ids : []);

        return $supplierId !== null && \in_array(strtolower($supplierId), $ids, true) ? self::FILE_MODE_PARTS : self::FILE_MODE_MERGED;
    }

    /**
     * `files[]` für `proba.artwork.released` (Übergabe 1.8): je Datei {name, kind, part, internalName, baseNumber,
     * version, …}; Druckdateien mit Seiten, Aufteilung und Antworten (bei Teilen nur die Zeilen des Teils).
     *
     * @param list<array<string, mixed>> $files Paket (package + Auftragsblatt)
     *
     * @param list<array<string, mixed>> $distribution Aufteilung der Version
     * @param list<array<string, mixed>> $answers Antworten der Version
     *
     * @return list<array<string, mixed>>
     */
    public static function eventFiles(array $files, int $version, ?int $pageCount, array $distribution, array $answers, string $baseNumber): array
    {
        return array_map(static function (array $f) use ($version, $pageCount, $distribution, $answers, $baseNumber): array {
            if (($f['kind'] ?? 'artwork') === 'job_sheet') {
                return ['name' => $f['name'], 'kind' => 'job_sheet', 'part' => null, 'internalName' => $baseNumber . ArtworkNaming::JOB_SHEET_SUFFIX,
                    'baseNumber' => $baseNumber, 'version' => $version,
                    'archiveFileId' => $f['archiveFileId'] ?? null, 'path' => $f['path'], 'sha256' => $f['sha256'], 'documentId' => $f['documentId'] ?? null];
            }
            $part = \is_string($f['part'] ?? null) ? $f['part'] : null;
            $uploadId = $f['uploadId'] ?? null;
            $rows = static fn (array $list): array => $part === null || $uploadId === null
                ? array_values($list)
                : array_values(array_filter($list, static fn ($row): bool => \is_array($row) && ($row['uploadId'] ?? null) === $uploadId));

            return [
                'name' => $f['name'], 'kind' => 'artwork', 'part' => $part,
                'internalName' => \is_string($f['internalName'] ?? null) ? $f['internalName'] : ArtworkNaming::internalName($baseNumber, $version, $part),
                'baseNumber' => $baseNumber, 'version' => $version,
                'archiveFileId' => $f['archiveFileId'] ?? null, 'path' => $f['path'], 'sha256' => $f['sha256'],
                'pageCount' => $part !== null ? ($f['pageCount'] ?? null) : $pageCount,
                'distribution' => $rows($distribution), 'answers' => $rows($answers),
                'preview' => null,
            ];
        }, $files);
    }

    /**
     * Name der Druckdatei im Paket (Übergabe 1.8, p24-2 a, p25-2 c): `<baseNumber>.<Endung>`, bei Einzeldateien
     * `<baseNumber>_<Teil>.<Endung>`; Version und Präfix stehen nicht im Namen (die Version steht im Auftragsblatt).
     * Bis 1.7: `{Bestellnummer}_{Position}_{Motiv}_{Stück}x_{Breite}x{Höhe}.{Endung}`.
     */
    public static function fileName(string $baseNumber, ?string $part, ?string $extension): string
    {
        return ArtworkNaming::handoverFileName($baseNumber !== '' ? $baseNumber : 'proba', $part, $extension);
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
}
