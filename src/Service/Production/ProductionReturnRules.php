<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Production;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;

/**
 * Zurück aus der Produktion (KONZEPT Q50, Admin-API 0.11, Opus-Vertrag 0.8 „Umleiten“), rein funktional.
 *
 * Opus sendet `opus.step.rerouted`; nur mit `reroute.toDataCheck` = true geht es Proba an. Proba setzt die Position
 * `released` → `manual_review` (reason `production_data_error`), wenn die Version, mit der die Produktion gearbeitet hat
 * (`reroute.versionId`, null = unbekannt), noch die aktuelle ist. Je `eventId` nur einmal.
 */
final class ProductionReturnRules
{
    public const EVENT_NAME = 'opus.step.rerouted';
    public const REASON = 'production_data_error';
    public const MAX_EVENT_IDS = 20;

    public const DECIDE_RETURN = 'return';
    public const DECIDE_DUPLICATE = 'duplicate';
    public const DECIDE_NOT_RELEASED = 'not_released';
    public const DECIDE_VERSION_OUTDATED = 'version_outdated';

    private function __construct()
    {
    }

    /**
     * Werte des Opus-Ereignisses lesen (`getValues()['opus']`, events.schema 0.8). null = geht Proba nichts an.
     *
     * @param array<string, mixed> $values
     *
     * @return array{eventId: string|null, jobId: string|null, jobNumber: string|null, lineItemId: string, stationName: string|null, reasonCode: string|null, reason: string|null, actorName: string|null, actorUserId: string|null, versionId: string|null, occurredAt: string|null}|null
     */
    public static function parse(array $values): ?array
    {
        $reroute = \is_array($values['reroute'] ?? null) ? $values['reroute'] : [];
        if (($reroute['toDataCheck'] ?? false) !== true) {
            return null;
        }
        $lineItemId = self::id($values['lineItemId'] ?? null);
        if ($lineItemId === null) {
            return null;
        }
        $actor = \is_array($values['actor'] ?? null) ? $values['actor'] : [];
        $occurredAt = $values['occurredAt'] ?? null;

        return [
            'eventId' => self::text($values['eventId'] ?? null, 64),
            'jobId' => self::id($values['jobId'] ?? null),
            'jobNumber' => self::text($values['jobNumber'] ?? null, 64),
            'lineItemId' => $lineItemId,
            'stationName' => self::text($values['stationName'] ?? null, 255),
            'reasonCode' => self::text($reroute['reasonCode'] ?? null, 64),
            'reason' => self::text($reroute['reason'] ?? null, 1000) ?? self::text($values['note'] ?? null, 1000),
            'actorName' => self::text($actor['name'] ?? null, 255),
            'actorUserId' => ($actor['type'] ?? null) === 'user' ? self::id($actor['userId'] ?? null) : null,
            'versionId' => self::id($reroute['versionId'] ?? null),
            'occurredAt' => $occurredAt instanceof \DateTimeInterface ? $occurredAt->format(\DATE_ATOM) : self::text($occurredAt, 64),
        ];
    }

    /**
     * Was mit der Position geschieht.
     *
     * @param array<string, mixed>|null $previous bisheriges productionReturn
     */
    public static function decide(?string $status, ?string $currentFileId, ?string $versionId, ?string $eventId, ?array $previous): string
    {
        if ($eventId !== null && \in_array($eventId, self::eventIds($previous), true)) {
            return self::DECIDE_DUPLICATE;
        }
        if ($status !== ArtworkStatus::RELEASED) {
            return self::DECIDE_NOT_RELEASED;
        }
        if ($versionId !== null && $versionId !== $currentFileId) {
            return self::DECIDE_VERSION_OUTDATED;
        }

        return self::DECIDE_RETURN;
    }

    /**
     * Neuer Wert für die Spalte `production_return`. Bei `ignored` wird nur die eventId gemerkt (count bleibt).
     *
     * @param array<string, mixed>|null $previous
     * @param array<string, mixed>      $parsed   aus parse()
     *
     * @return array<string, mixed>
     */
    public static function record(?array $previous, array $parsed, ?int $versionNumber, string $now, bool $returned): array
    {
        $eventIds = self::eventIds($previous);
        if (\is_string($parsed['eventId'] ?? null)) {
            $eventIds[] = $parsed['eventId'];
        }
        $eventIds = \array_slice(array_values(array_unique($eventIds)), -self::MAX_EVENT_IDS);
        if (!$returned) {
            return array_merge($previous ?? [], ['eventIds' => $eventIds]);
        }

        return [
            'returnedAt' => $parsed['occurredAt'] ?? $now,
            'stationName' => $parsed['stationName'] ?? null,
            'jobId' => $parsed['jobId'] ?? null,
            'jobNumber' => $parsed['jobNumber'] ?? null,
            'reasonCode' => $parsed['reasonCode'] ?? null,
            'reason' => $parsed['reason'] ?? null,
            'actorName' => $parsed['actorName'] ?? null,
            'versionId' => $parsed['versionId'] ?? null,
            'versionNumber' => $versionNumber,
            'count' => (int) ($previous['count'] ?? 0) + 1,
            'eventIds' => $eventIds,
        ];
    }

    /**
     * Akte (admin-artwork.schema `productionReturn`): ohne interne eventIds; null, solange nie zurückgemeldet.
     *
     * @param array<string, mixed>|null $stored
     *
     * @return array<string, mixed>|null
     */
    public static function view(?array $stored): ?array
    {
        if (!\is_array($stored) || !isset($stored['returnedAt'])) {
            return null;
        }

        return [
            'returnedAt' => $stored['returnedAt'],
            'stationName' => $stored['stationName'] ?? null,
            'jobNumber' => $stored['jobNumber'] ?? null,
            'reasonCode' => $stored['reasonCode'] ?? null,
            'reason' => $stored['reason'] ?? null,
            'actorName' => $stored['actorName'] ?? null,
            'versionId' => $stored['versionId'] ?? null,
            'versionNumber' => isset($stored['versionNumber']) ? (int) $stored['versionNumber'] : null,
            'count' => max(1, (int) ($stored['count'] ?? 1)),
        ];
    }

    /**
     * Listen (admin-queue.schema `productionReturn`): nur solange die Position nicht wieder übergeben ist.
     *
     * @param array<string, mixed>|null $stored
     *
     * @return array{stationName: string|null, reason: string|null, returnedAt: string}|null
     */
    public static function queueView(?array $stored, ?string $status): ?array
    {
        $view = self::view($stored);
        if ($view === null || \in_array($status, ArtworkStatus::LOCKED, true)) {
            return null;
        }

        return ['stationName' => $view['stationName'], 'reason' => $view['reason'], 'returnedAt' => $view['returnedAt']];
    }

    /**
     * @param array<string, mixed>|null $stored
     *
     * @return list<string>
     */
    private static function eventIds(?array $stored): array
    {
        return array_values(array_filter(\is_array($stored['eventIds'] ?? null) ? $stored['eventIds'] : [], 'is_string'));
    }

    private static function id(mixed $value): ?string
    {
        return \is_string($value) && preg_match('/^[0-9a-f]{32}$/i', $value) === 1 ? strtolower($value) : null;
    }

    private static function text(mixed $value, int $length): ?string
    {
        return \is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $length) : null;
    }
}
