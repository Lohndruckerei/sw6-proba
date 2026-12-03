<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\QuickCheck;

/**
 * Feste Punkte der Checkliste aus dem Prüfprofil (`manualItems`, KONZEPT Q17/Q48), z. B. „Roll-up: Kassette prüfen“.
 *
 * Im Profil steht eine Liste von Texten (oder `{label: …}`); daraus werden Checklisten-Punkte mit Schlüssel
 * `manual.<Kurz-Hash des Texts>`, die immer der Mitarbeiter abhakt (`manual: true`). Der Schlüssel hängt nur am Text,
 * damit derselbe Punkt aus mehreren Profilen nur einmal kommt und beim Übernehmen in eine neue Version erkannt wird.
 * Die Punkte sind intern: Sie stehen in der Analyse des Uploads (nicht in der Schnellprüfung, die der Kunde sieht).
 */
final class ManualItems
{
    public const KEY_PREFIX = 'manual.';
    public const MAX_ITEMS = 20;
    public const MAX_LENGTH = 200;

    private function __construct()
    {
    }

    /**
     * @return list<string> bereinigte Texte, ohne leere und doppelte
     */
    public static function normalize(mixed $items): array
    {
        if (!\is_array($items)) {
            return [];
        }
        $list = [];
        $seen = [];
        foreach ($items as $item) {
            $label = \is_array($item) ? ($item['label'] ?? null) : $item;
            if (!\is_string($label)) {
                continue;
            }
            $label = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $label)), 0, self::MAX_LENGTH);
            if ($label === '' || isset($seen[mb_strtolower($label)])) {
                continue;
            }
            $seen[mb_strtolower($label)] = true;
            $list[] = $label;
            if (\count($list) >= self::MAX_ITEMS) {
                break;
            }
        }

        return $list;
    }

    /**
     * @param list<string> $first
     * @param list<string> $second
     *
     * @return list<string>
     */
    public static function merge(array $first, array $second): array
    {
        return self::normalize(array_merge($first, $second));
    }

    public static function key(string $label): string
    {
        return self::KEY_PREFIX . substr(sha1(mb_strtolower($label)), 0, 12);
    }

    public static function isManualKey(string $ruleKey): bool
    {
        return str_starts_with($ruleKey, self::KEY_PREFIX);
    }
}
