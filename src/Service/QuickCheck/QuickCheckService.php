<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\QuickCheck;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Service\Upload\FileTypeDetector;

/**
 * Schnellprüfung direkt nach dem Upload (PRUEFREGELN Abschnitt 2), reines PHP, nur Kopfdaten.
 *
 * Stand Schritt 3: Regeln ohne Sollwerte (file.type, file.readable). Format, Beschnitt, Farbraum, Seiten und
 * Kontur folgen in Schritt 4 zusammen mit dem Target aus der Konfiguration.
 */
class QuickCheckService
{
    public function __construct(private readonly FileTypeDetector $detector)
    {
    }

    /**
     * @param array<string, mixed>|null $target aufgelöste Sollwerte (aus Vertrag-Target bzw. Position, ab Schritt 4),
     *                                         z. B. checkOption; null = nur Regeln ohne Sollwerte
     *
     * @return array{type: string, analysis: array<string, mixed>, quickCheck: array<string, mixed>}
     */
    public function check(string $path, string $fileName, ?array $target, string $locale): array
    {
        $detected = $this->detector->detect($path, $fileName);
        $type = $detected['type'];
        $results = [];

        if ($detected['issue'] === FileTypeDetector::ISSUE_EMPTY) {
            $results[] = $this->result('file.readable', CheckResult::ERROR, 'file.readable.empty', $locale, 'file.readable.fix');

            return $this->finish('other', [], $results);
        }

        if ($type === null) {
            $results[] = $this->result('file.type', CheckResult::ERROR, 'file.type.unknown', $locale, 'file.type.unknown.fix');

            return $this->finish('other', [], $results);
        }

        if ($type === 'other') {
            // Offene Daten nur bei „Übernahme offener Daten“ (KONZEPT 3.8). Die Daten-Option kommt mit dem
            // Target (Schritt 4); bis dahin gelten offene Daten als nicht erlaubt.
            $takeover = ($target['checkOption'] ?? null) === 'takeover';
            $results[] = $takeover
                ? $this->result('file.type', CheckResult::OK, 'file.type.takeover', $locale, null, ['name' => $detected['takeoverName']])
                : $this->result('file.type', CheckResult::ERROR, 'file.type.takeover_only', $locale, 'file.type.takeover_only.fix', ['name' => $detected['takeoverName']]);

            return $this->finish('other', ['preview' => self::preview('other')], $results, $takeover);
        }

        $results[] = $this->result('file.type', CheckResult::OK, 'file.type.ok', $locale, null, [
            'type' => ProbaTexts::get('type.' . $type, $locale),
        ]);
        if ($detected['issue'] !== null) {
            $results[] = $this->result('file.readable', CheckResult::ERROR, 'file.readable.' . $detected['issue'], $locale, 'file.readable.fix');
        }

        return $this->finish($type, ['preview' => self::preview($type)], $results);
    }

    /**
     * Vorschau im Browser: PDF über pdf.js, JPG und PNG direkt. Server-Vorschauen kommen mit den freien Werkzeugen.
     *
     * @return array{browser: bool, server: bool}
     */
    public static function preview(string $type): array
    {
        return ['browser' => \in_array($type, ['pdf', 'jpg', 'png'], true), 'server' => false];
    }

    /**
     * @param list<array<string, mixed>> $results
     * @param array<string, mixed>       $analysis
     *
     * @return array{type: string, analysis: array<string, mixed>, quickCheck: array<string, mixed>}
     */
    private function finish(string $type, array $analysis, array $results, bool $skipped = false): array
    {
        $quickCheck = [
            'status' => $skipped ? CheckResult::SKIPPED : CheckResult::worst(array_column($results, 'status')),
            'results' => $results,
        ];
        if ($skipped) {
            $quickCheck['skipped'] = true;
        }

        return ['type' => $type, 'analysis' => $analysis, 'quickCheck' => $quickCheck];
    }

    /**
     * @param array<string, string|int|float|null> $params
     *
     * @return array<string, mixed>
     */
    private function result(string $key, string $status, string $messageKey, string $locale, ?string $fixKey = null, array $params = []): array
    {
        $params = array_map(static fn ($v): string => (string) $v, $params);
        $result = ['key' => $key, 'status' => $status, 'message' => ProbaTexts::get($messageKey, $locale, $params)];
        if ($fixKey !== null) {
            $result['fix'] = ProbaTexts::get($fixKey, $locale, $params);
        }

        return $result;
    }
}
