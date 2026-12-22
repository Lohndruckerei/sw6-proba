<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckOrigin;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;

/**
 * Ergebnisse der Tiefenprüfung in die Checkliste der Version übernehmen (PRUEFREGELN 4):
 * - neuer Schlüssel → neuer Punkt (Herkunft `deep_check`, `ok`/`skipped` schon abgehakt)
 * - Schlüssel schon da (z. B. `file.readable` aus der Schnellprüfung) → genauerer Wert ersetzt ihn
 * - hat ein Mitarbeiter den Punkt schon abgehakt oder ist er manuell, bleibt er unverändert
 */
final class CheckItemMerger
{
    private function __construct()
    {
    }

    /**
     * @param list<array{id: string, ruleKey: string, manual?: bool, doneByUserId?: string|null, position?: int}> $existing
     * @param list<array<string, mixed>>                                                                          $results
     * @param list<string>                                                                                        $acknowledged Bestätigungen der Datei (W-15)
     *
     * @return array{create: list<array<string, mixed>>, update: list<array<string, mixed>>, kept: list<string>}
     */
    public static function merge(array $existing, array $results, array $acknowledged = []): array
    {
        $byKey = [];
        $position = -1;
        foreach ($existing as $item) {
            $byKey[$item['ruleKey']] = $item;
            $position = max($position, (int) ($item['position'] ?? 0));
        }

        $create = [];
        $update = [];
        $kept = [];
        foreach ($results as $result) {
            $key = (string) ($result['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $status = \in_array($result['status'] ?? null, CheckResult::ALL, true) ? $result['status'] : CheckResult::NOT_CHECKED;
            $fields = [
                'result' => $status,
                'origin' => CheckOrigin::DEEP_CHECK,
                'message' => isset($result['message']) ? mb_substr((string) $result['message'], 0, 1000) : null,
                'value' => self::wrap($result['value'] ?? null),
                'expected' => self::wrap($result['expected'] ?? null),
                'done' => $status === CheckResult::OK || $status === CheckResult::SKIPPED || KeptFormat::covers($key, $status, $acknowledged),
            ];
            $item = $byKey[$key] ?? null;
            if ($item === null) {
                $create[] = ['ruleKey' => $key, 'manual' => false, 'position' => ++$position] + $fields;
                $byKey[$key] = ['id' => '', 'ruleKey' => $key];
                continue;
            }
            if (($item['manual'] ?? false) || ($item['doneByUserId'] ?? null) !== null || $item['id'] === '') {
                $kept[] = $key;
                continue;
            }
            $update[] = ['id' => $item['id']] + $fields;
        }

        return ['create' => $create, 'update' => $update, 'kept' => $kept];
    }

    /**
     * @return array<mixed>|null
     */
    private static function wrap(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        return \is_array($value) ? $value : ['value' => $value];
    }
}
