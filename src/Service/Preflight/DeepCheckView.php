<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

/**
 * Prüfbericht der Tiefenprüfung für die Akte (Admin-API 0.8 `files[].deepCheck`), ohne Shopware.
 * Nur die Felder des Vertrags; Werkzeuge mit Verfügbarkeit und Version, nie mit Serverpfad. Nie in die Store-API.
 */
final class DeepCheckView
{
    private const STATUSES = [PreflightReport::QUEUED, PreflightReport::DONE, PreflightReport::FAILED, PreflightReport::SKIPPED];
    private const REASONS = ['superseded', 'type', 'not_found'];

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed>|null $report ld_proba_artwork_file.report
     *
     * @return array<string, mixed>|null
     */
    public static function fromReport(?array $report): ?array
    {
        if ($report === null || !\in_array($report['status'] ?? null, self::STATUSES, true)) {
            return null;
        }
        $status = $report['status'];
        $view = ['status' => $status];
        if (\is_string($report['engine'] ?? null)) {
            $view['engine'] = $report['engine'];
        }
        if ($status === PreflightReport::DONE && \is_string($report['summary'] ?? null)) {
            $view['summary'] = $report['summary'];
        }
        if (\is_array($report['tools'] ?? null)) {
            $tools = [];
            foreach ($report['tools'] as $name => $tool) {
                if (\is_string($name) && \is_array($tool)) {
                    $tools[$name] = ['available' => (bool) ($tool['available'] ?? false), 'version' => \is_string($tool['version'] ?? null) ? $tool['version'] : null];
                }
            }
            $view['tools'] = $tools;
        }
        if (\is_array($report['results'] ?? null)) {
            $view['results'] = array_values(array_filter($report['results'], static fn ($r): bool => \is_array($r) && isset($r['key'], $r['status'], $r['message'])));
        }
        if ($status === PreflightReport::SKIPPED && \in_array($report['reason'] ?? null, self::REASONS, true)) {
            $view['reason'] = $report['reason'];
            if (\is_string($report['type'] ?? null)) {
                $view['type'] = $report['type'];
            }
        }
        if ($status === PreflightReport::FAILED && \is_string($report['error'] ?? null)) {
            $view['error'] = mb_substr($report['error'], 0, 500);
        }
        foreach (['startedAt', 'finishedAt'] as $key) {
            if (\is_string($report[$key] ?? null)) {
                $view[$key] = $report[$key];
            }
        }
        if (\is_int($report['durationMs'] ?? null) && $report['durationMs'] >= 0) {
            $view['durationMs'] = $report['durationMs'];
        }

        return $view;
    }
}
