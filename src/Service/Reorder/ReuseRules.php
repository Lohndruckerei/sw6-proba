<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Reorder;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;

/**
 * Nachbestellung mit übernommenen Druckdaten (KONZEPT Q49), ohne Shopware: welche Quelle übernommen wird, ob die
 * Sollwerte gleich sind und welcher Status daraus folgt.
 */
final class ReuseRules
{
    public const REUSE = 'reuse';

    /** Quelle gilt als freigegeben: druckfertig, übergeben oder (nach der Übergabe) Datentausch angefragt */
    public const SOURCE_STATUSES = [ArtworkStatus::APPROVED, ArtworkStatus::RELEASED, ArtworkStatus::EXCHANGE_REQUESTED];

    /** Sollwerte, die zählen; Menge darf sich ändern */
    public const TARGET_KEYS = ['widthMm', 'heightMm', 'sides', 'cutType', 'materialId', 'calculationId', 'motifs'];

    /** Übernehmen nur an einer neuen Position, die noch keine Daten hat */
    public const TARGET_STATUSES = [ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING];

    public const REASON = 'reorder_reused';

    private function __construct()
    {
    }

    public static function sourceUsable(string $status, ?string $currentFileId): bool
    {
        return $currentFileId !== null && \in_array($status, self::SOURCE_STATUSES, true);
    }

    public static function targetOpen(string $status): bool
    {
        return \in_array($status, self::TARGET_STATUSES, true);
    }

    /**
     * @param array<string, mixed>|null $source Sollwerte der Quellposition
     * @param array<string, mixed>|null $target Sollwerte der neuen Position
     *
     * @return list<string> geänderte Sollwerte (Reihenfolge wie TARGET_KEYS)
     */
    public static function changed(?array $source, ?array $target): array
    {
        $changed = [];
        foreach (self::TARGET_KEYS as $key) {
            if (self::normalize($source[$key] ?? null) !== self::normalize($target[$key] ?? null)) {
                $changed[] = $key;
            }
        }

        return $changed;
    }

    /**
     * @param list<string> $changed
     */
    public static function status(array $changed): string
    {
        return $changed === [] ? ArtworkStatus::APPROVED : ArtworkStatus::MANUAL_REVIEW;
    }

    /**
     * Zuordnung neu → alt aus dem Ereignis des Partnerportals, nur Positionen mit Wahl `reuse`.
     *
     * @return array<string, string>
     */
    public static function reuseMapping(mixed $mapping, mixed $choices): array
    {
        if (!\is_array($mapping) || !\is_array($choices)) {
            return [];
        }
        $result = [];
        foreach ($mapping as $new => $old) {
            if (\is_string($new) && \is_string($old) && ($choices[$new] ?? null) === self::REUSE
                && preg_match('/^[0-9a-f]{32}$/', $new) === 1 && preg_match('/^[0-9a-f]{32}$/', $old) === 1) {
                $result[$new] = $old;
            }
        }

        return $result;
    }

    /**
     * Nachbestellung mit übernommenen Druckdaten (Admin-API 0.10, Q49); null ohne Übernahme.
     *
     * @param array<string, mixed>|null $reuse
     *
     * @return array<string, mixed>|null
     */
    public static function view(?array $reuse): ?array
    {
        if ($reuse === null || ($reuse['withoutData'] ?? false) === true || !isset($reuse['sourceOrderId'])) {
            return null;
        }

        return [
            'sourceOrderId' => $reuse['sourceOrderId'],
            'sourceOrderNumber' => (string) ($reuse['sourceOrderNumber'] ?? ''),
            'sourceLineItemId' => $reuse['sourceLineItemId'] ?? null,
            'sourcePosition' => $reuse['sourcePosition'] ?? null,
            'sourceVersionNumber' => (int) ($reuse['sourceVersionNumber'] ?? 1),
            'fileName' => (string) ($reuse['fileName'] ?? ''),
            'sameTarget' => (bool) ($reuse['sameTarget'] ?? false),
            'changed' => array_values((array) ($reuse['changed'] ?? [])),
            'reusedAt' => $reuse['reusedAt'] ?? null,
        ];
    }

    private static function normalize(mixed $value): mixed
    {
        if (\is_int($value) || \is_float($value) || (\is_string($value) && is_numeric($value))) {
            return round((float) $value, 1);
        }

        return $value === '' ? null : $value;
    }
}
