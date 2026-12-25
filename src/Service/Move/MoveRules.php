<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Move;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;

/**
 * „Verschieben“ in die Datenprüfung (Ordo-Vertrag 1.52, 5.34.6/5.34.10), ohne Datenbank: Die Position liegt ohne Annahme
 * im Eingang. Eine Kundenfreigabe bleibt gültig; Rückgängig stellt den Status davor nur her, solange nichts begonnen wurde.
 */
final class MoveRules
{
    public const REASON = 'In die Datenprüfung verschoben';

    /** Status, aus denen die Verschiebung eine neue Prüfrunde beginnt; fehlende Daten und Prüfung bleiben, wie sie sind */
    private const REOPENS = [
        ArtworkStatus::CUSTOMER_ACTION, ArtworkStatus::QUESTION, ArtworkStatus::AWAITING_APPROVAL,
        ArtworkStatus::APPROVED, ArtworkStatus::RELEASED,
    ];

    private function __construct()
    {
    }

    public static function statusAfterMove(string $status, ?string $checkOption): string
    {
        if (!\in_array($status, self::REOPENS, true)) {
            return $status;
        }

        return $checkOption === CheckOption::TAKEOVER ? ArtworkStatus::IN_WORK : ArtworkStatus::MANUAL_REVIEW;
    }

    /**
     * @param array<string, mixed> $info `moveId`, `fromWorkspaceName`, `fromStationName`, `userName`, `reason`, `text`
     *
     * @return array<string, mixed> gespeichert als `moveState`
     */
    public static function record(array $info, string $previousStatus, string $newStatus, ?string $versionId, string $at): array
    {
        $string = static fn (string $key): ?string => \is_string($info[$key] ?? null) && trim($info[$key]) !== '' ? mb_substr(trim($info[$key]), 0, 1000) : null;

        return [
            'moveId' => (string) ($info['moveId'] ?? ''),
            'fromWorkspaceName' => $string('fromWorkspaceName'),
            'fromStationName' => $string('fromStationName'),
            'userName' => $string('userName'),
            'reason' => $string('reason'),
            'text' => $string('text'),
            'at' => $at,
            'previousStatus' => $previousStatus,
            'status' => $newStatus,
            'versionId' => $versionId,
            'undoneAt' => null,
        ];
    }

    /**
     * Rückgängig: null = möglich, sonst Text für Ordos Antwort.
     *
     * @param array<string, mixed>|null $state
     */
    public static function undoError(?array $state, string $moveId, string $status, ?string $versionId): ?string
    {
        if ($state === null || ($state['moveId'] ?? null) !== $moveId || ($state['undoneAt'] ?? null) !== null) {
            return 'Diese Verschiebung kennt die Datenprüfung nicht.';
        }
        if ($status !== ($state['status'] ?? null) || $versionId !== ($state['versionId'] ?? null)) {
            return 'In der Datenprüfung wurde schon weitergearbeitet.';
        }

        return null;
    }

    /**
     * Kennzeichen „von <Arbeitsplatz>, <Name>: <Grund>“; der Grund ist freiwillig.
     *
     * @param array<string, mixed>|null $state
     */
    public static function label(?array $state): ?string
    {
        if ($state === null || ($state['undoneAt'] ?? null) !== null) {
            return null;
        }
        $from = implode(', ', array_filter([$state['fromWorkspaceName'] ?? $state['fromStationName'] ?? null, $state['userName'] ?? null]));
        if ($from === '') {
            return null;
        }
        $why = implode(' – ', array_filter([$state['reason'] ?? null, $state['text'] ?? null]));

        return 'von ' . $from . ($why !== '' ? ': ' . $why : '');
    }
}
