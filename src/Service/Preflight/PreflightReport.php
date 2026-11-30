<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;

/**
 * Prüfbericht der Tiefenprüfung, gespeichert in `ld_proba_artwork_file.report`.
 *
 * Form: `{status, engine, tools: {gs: {available, version}, …}, results: [{key, status, message, value, expected}],
 * startedAt, finishedAt, durationMs, error?}`. `status` des Berichts: `queued`, `done`, `failed`, `skipped`.
 */
final class PreflightReport
{
    public const QUEUED = 'queued';
    public const DONE = 'done';
    public const FAILED = 'failed';
    public const SKIPPED = 'skipped';

    /**
     * @param list<array<string, mixed>>  $results
     * @param array<string, array<string, mixed>> $tools
     */
    public function __construct(
        public readonly string $engine,
        public readonly string $status = self::DONE,
        public readonly array $results = [],
        public readonly array $tools = [],
        public readonly ?string $error = null,
        public readonly ?\DateTimeImmutable $startedAt = null,
        public readonly ?\DateTimeImmutable $finishedAt = null,
    ) {
    }

    /**
     * Gesamtergebnis: schlechtestes Ergebnis der Regeln (error vor not_checked vor warning vor ok).
     */
    public function summary(): string
    {
        $statuses = array_column($this->results, 'status');
        foreach ([CheckResult::ERROR, CheckResult::NOT_CHECKED, CheckResult::WARNING] as $status) {
            if (\in_array($status, $statuses, true)) {
                return $status;
            }
        }

        return CheckResult::OK;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $started = $this->startedAt;
        $finished = $this->finishedAt;

        return array_filter([
            'status' => $this->status,
            'engine' => $this->engine,
            'summary' => $this->status === self::DONE ? $this->summary() : null,
            'tools' => $this->tools,
            'results' => $this->results,
            'error' => $this->error,
            'startedAt' => $started?->format(\DATE_ATOM),
            'finishedAt' => $finished?->format(\DATE_ATOM),
            'durationMs' => $started !== null && $finished !== null
                ? (int) round(((float) $finished->format('U.u') - (float) $started->format('U.u')) * 1000)
                : null,
        ], static fn ($v): bool => $v !== null);
    }

    /**
     * Ergebnis einer Regel in der Form der Schnellprüfung.
     *
     * @return array<string, mixed>
     */
    public static function result(string $key, string $status, string $message, mixed $value = null, mixed $expected = null): array
    {
        return array_filter(
            ['key' => $key, 'status' => $status, 'message' => $message, 'value' => $value, 'expected' => $expected],
            static fn ($v): bool => $v !== null,
        );
    }
}
