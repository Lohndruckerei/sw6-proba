<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Naming;

/**
 * Mehrere Dateien je Position (Store-API 0.9 (1), p25-1 a): Teile a, b … in der Reihenfolge von `ldProba.uploadIds`,
 * Seiten fortlaufend (`pageOffset` = Seiten der Teile davor). Nach der Bestellung werden die Teile zu einer Version
 * zusammengeführt; `ld_proba_artwork_file.parts` hält die Originale:
 * [{key, uploadId, fileName, size, sha256, mimeType, type, storagePath, pageCount, pageOffset}].
 *
 * Reines PHP: Aufbau, Suche und die Sichten für Warenkorb, Kundenkonto und Arbeitsplatz.
 */
final class VersionParts
{
    /** Vorgabe der Einstellung `maxFiles` (options.schema.json ab 0.9) */
    public const DEFAULT_MAX_FILES = 4;
    /** Obergrenze (Teile a … z) */
    public const LIMIT = 26;

    /**
     * Teile aus den Dateien in Reihenfolge; null bei höchstens einer Datei.
     *
     * @param list<array<string, mixed>> $files je Datei {uploadId, fileName, size, sha256, mimeType, type, storagePath, pageCount}
     *
     * @return list<array<string, mixed>>|null
     */
    public static function build(array $files): ?array
    {
        if (\count($files) < 2) {
            return null;
        }
        $parts = [];
        $offset = 0;
        foreach (array_values($files) as $index => $file) {
            $pages = isset($file['pageCount']) && is_numeric($file['pageCount']) && (int) $file['pageCount'] > 0 ? (int) $file['pageCount'] : null;
            $parts[] = [
                'key' => ArtworkNaming::partKey($index),
                'uploadId' => $file['uploadId'] ?? null,
                'fileName' => (string) ($file['fileName'] ?? ''),
                'size' => (int) ($file['size'] ?? 0),
                'sha256' => $file['sha256'] ?? null,
                'mimeType' => $file['mimeType'] ?? null,
                'type' => $file['type'] ?? null,
                'storagePath' => $file['storagePath'] ?? null,
                'pageCount' => $pages,
                'pageOffset' => $offset,
            ];
            $offset += $pages ?? 1;
        }

        return $parts;
    }

    /**
     * @param list<array<string, mixed>>|null $parts
     *
     * @return array<string, mixed>|null
     */
    public static function find(?array $parts, string $key): ?array
    {
        foreach ($parts ?? [] as $part) {
            if (\is_array($part) && ($part['key'] ?? null) === $key) {
                return $part;
            }
        }

        return null;
    }

    /**
     * Teil zu einer fortlaufenden Seite (1-basiert) bzw. null, wenn es keine Teile gibt.
     *
     * @param list<array<string, mixed>>|null $parts
     *
     * @return array{key: string, page: int}|null Teil und Seite im Teil
     */
    public static function partOfPage(?array $parts, int $page): ?array
    {
        $found = null;
        foreach ($parts ?? [] as $part) {
            if (\is_array($part) && $page > (int) ($part['pageOffset'] ?? 0)) {
                $found = ['key' => (string) $part['key'], 'page' => $page - (int) ($part['pageOffset'] ?? 0)];
            }
        }

        return $found;
    }

    /**
     * Kundenkonto (account-artwork.schema.json `$defs/part`): {key, fileName, internalName, pageCount}.
     *
     * @param list<array<string, mixed>>|null $parts
     *
     * @return list<array<string, mixed>>|null
     */
    public static function customerView(?array $parts, string $baseNumber, int $version): ?array
    {
        if ($parts === null || \count($parts) < 2) {
            return null;
        }

        return array_values(array_map(static fn (array $p): array => [
            'key' => (string) $p['key'],
            'fileName' => (string) ($p['fileName'] ?? ''),
            'internalName' => ArtworkNaming::internalName($baseNumber, $version, (string) $p['key']),
            'pageCount' => isset($p['pageCount']) ? (int) $p['pageCount'] : null,
        ], array_filter($parts, 'is_array')));
    }

    /**
     * Arbeitsplatz (admin-artwork.schema.json `files[].parts`): dazu pageOffset, size, sha256 und fileUrl `?part=`.
     *
     * @param list<array<string, mixed>>|null $parts
     *
     * @return list<array<string, mixed>>|null
     */
    public static function adminView(?array $parts, string $baseNumber, int $version, string $fileUrl): ?array
    {
        if ($parts === null || \count($parts) < 2) {
            return null;
        }

        return array_values(array_map(static fn (array $p): array => [
            'key' => (string) $p['key'],
            'fileName' => (string) ($p['fileName'] ?? ''),
            'internalName' => ArtworkNaming::internalName($baseNumber, $version, (string) $p['key']),
            'pageCount' => isset($p['pageCount']) ? (int) $p['pageCount'] : null,
            'pageOffset' => (int) ($p['pageOffset'] ?? 0),
            'size' => (int) ($p['size'] ?? 0),
            'sha256' => (string) ($p['sha256'] ?? ''),
            'fileUrl' => $fileUrl . '?part=' . $p['key'],
        ], array_filter($parts, 'is_array')));
    }

    /**
     * Warenkorb (cart-artwork.schema.json `items[].parts`): {uploadId, key, fileName, pageCount, pageOffset}; null bei
     * höchstens einer Datei.
     *
     * @param list<array{uploadId: string, fileName: string, pageCount: ?int}> $uploads in Reihenfolge
     *
     * @return list<array<string, mixed>>|null
     */
    public static function cartView(array $uploads): ?array
    {
        $parts = self::build(array_values($uploads));
        if ($parts === null) {
            return null;
        }

        return array_map(static fn (array $p): array => [
            'uploadId' => (string) $p['uploadId'], 'key' => $p['key'], 'fileName' => $p['fileName'],
            'pageCount' => $p['pageCount'], 'pageOffset' => $p['pageOffset'],
        ], $parts);
    }

    /**
     * Dateien aus dem Body der attach-Routen (artwork-link, Konto, Freigabe „Ändern“): ab 0.9 `uploadIds[]` (Teile in
     * Reihenfolge) statt `uploadId`. null = keine Datei angegeben; ungültige Einträge → leere Liste (422 beim Aufrufer).
     *
     * @param array<string, mixed> $body
     *
     * @return list<string>|null
     */
    public static function uploadIds(array $body): ?array
    {
        if (\array_key_exists('uploadIds', $body) && $body['uploadIds'] !== null) {
            if (!\is_array($body['uploadIds'])) {
                return [];
            }
            $ids = [];
            foreach ($body['uploadIds'] as $id) {
                if (!\is_string($id) || preg_match('/^[0-9a-f]{32}$/', $id) !== 1) {
                    return [];
                }
                $ids[] = $id;
            }

            return array_values(array_unique($ids));
        }
        if (\is_string($body['uploadId'] ?? null) && $body['uploadId'] !== '') {
            return preg_match('/^[0-9a-f]{32}$/', $body['uploadId']) === 1 ? [$body['uploadId']] : [];
        }

        return null;
    }

    /** Einstellung `maxFiles` lesen: fehlt bzw. ungültig → Vorgabe 4; 1 … 26. */
    public static function maxFiles(mixed $configured): int
    {
        if ($configured === null || $configured === '' || !is_numeric($configured)) {
            return self::DEFAULT_MAX_FILES;
        }

        return max(1, min(self::LIMIT, (int) $configured));
    }
}
