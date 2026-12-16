<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Account;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Service\Handover\ExchangeRules;
use Lohndruckerei\Proba\Service\Naming\ArtworkNaming;
use Lohndruckerei\Proba\Service\Naming\VersionParts;

/**
 * Druckdaten im Kundenkonto (Store-API 0.7, U8/U9), ohne Shopware: nächste Aktion, ob neue Daten möglich sind,
 * dringendste Aktion je Bestellung und Stand einer Anfrage zum Datentausch.
 */
final class AccountRules
{
    public const ACTION_UPLOAD = 'upload';
    public const ACTION_APPROVE = 'approve';
    public const ACTION_ANSWER = 'answer';

    public const BLOCKED_IN_WORK = 'in_work';
    public const BLOCKED_AWAITING_APPROVAL = 'awaiting_approval';
    public const BLOCKED_ORDER_CLOSED = 'order_closed';

    /** Bestellstatus (Shopware state_machine order.state), in denen keine neuen Daten mehr kommen (Q36) */
    public const CLOSED_ORDER_STATES = ['cancelled', 'completed'];

    /** Reihenfolge der dringendsten Aktion (Q39): Freigabe vor Daten vor Rückfrage */
    private const PRIORITY = [self::ACTION_APPROVE => 3, self::ACTION_UPLOAD => 2, self::ACTION_ANSWER => 1];

    private function __construct()
    {
    }

    public static function nextAction(string $status): ?string
    {
        return match ($status) {
            ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING, ArtworkStatus::CUSTOMER_ACTION => self::ACTION_UPLOAD,
            ArtworkStatus::AWAITING_APPROVAL => self::ACTION_APPROVE,
            ArtworkStatus::QUESTION => self::ACTION_ANSWER,
            default => null,
        };
    }

    public static function orderClosed(?string $orderState): bool
    {
        return \in_array($orderState, self::CLOSED_ORDER_STATES, true);
    }

    /**
     * Neue Daten aus dem Konto möglich? (feste Tabelle im Vertrag)
     *
     * @return array{canUpload: bool, uploadBlockedReason: string|null}
     */
    public static function upload(string $status, bool $orderClosed): array
    {
        $reason = match (true) {
            $orderClosed || $status === ArtworkStatus::CANCELLED => self::BLOCKED_ORDER_CLOSED,
            $status === ArtworkStatus::IN_WORK => self::BLOCKED_IN_WORK,
            $status === ArtworkStatus::AWAITING_APPROVAL => self::BLOCKED_AWAITING_APPROVAL,
            default => null,
        };

        return ['canUpload' => $reason === null, 'uploadBlockedReason' => $reason];
    }

    /**
     * Ein Upload wird zur Anfrage zum Datentausch (U9).
     */
    public static function exchange(string $status): bool
    {
        return \in_array($status, ExchangeRules::STATUSES, true);
    }

    /**
     * Stand ohne Handlungsbedarf (Store-API 0.7.1, F5/Q45): früheste Position zählt, dieselbe Reihenfolge wie im Ablauf.
     * Vorläufig, bis das übergreifende Statusmodell kommt.
     */
    private const STAGE = [
        ArtworkStatus::IN_WORK => 1,
        ArtworkStatus::CHECKING => 2,
        ArtworkStatus::MANUAL_REVIEW => 2,
        ArtworkStatus::APPROVED => 3,
        ArtworkStatus::EXCHANGE_REQUESTED => 4,
        ArtworkStatus::RELEASED => 5,
    ];

    /**
     * @param list<string|null> $actions  nächste Aktion je Position
     * @param list<string>      $statuses Status je Position (für `status`, wenn keine Aktion offen ist)
     *
     * @return array{open: int, nextAction: string|null, status: string|null}
     */
    public static function summary(array $actions, array $statuses = []): array
    {
        $open = 0;
        $best = null;
        foreach ($actions as $action) {
            if ($action === null) {
                continue;
            }
            ++$open;
            if ($best === null || (self::PRIORITY[$action] ?? 0) > (self::PRIORITY[$best] ?? 0)) {
                $best = $action;
            }
        }

        $status = null;
        if ($best === null) {
            foreach ($statuses as $candidate) {
                if (isset(self::STAGE[$candidate]) && ($status === null || self::STAGE[$candidate] < self::STAGE[$status])) {
                    $status = $candidate;
                }
            }
        }

        return ['open' => $open, 'nextAction' => $best, 'status' => $status];
    }

    /**
     * Stand der jüngsten Anfrage zum Datentausch aus Versionen und Protokoll.
     *
     * @param list<array{id: string, status: string, fileName: string, createdAt: string|null}> $requested Versionen, die angefragt waren (requested, rejected aus einer Anfrage, current nach Annahme)
     * @param list<array{action: string, fileId: string|null, createdAt: string|null, text: string|null}> $decisions Protokoll exchange.requested/declined/accepted, neueste zuerst
     *
     * @return array{status: string, requestedAt: string|null, decidedAt: string|null, fileName: string, text: string|null}|null
     */
    public static function exchangeRequest(array $requested, array $decisions): ?array
    {
        $byId = [];
        foreach ($requested as $file) {
            $byId[$file['id']] = $file;
        }
        // jüngste Anfrage laut Protokoll
        $request = null;
        foreach ($decisions as $entry) {
            if ($entry['action'] === 'exchange.requested' && $entry['fileId'] !== null && isset($byId[$entry['fileId']])) {
                $request = $entry;
                break;
            }
        }
        if ($request === null) {
            return null;
        }
        $file = $byId[$request['fileId']];
        $base = ['requestedAt' => $request['createdAt'] ?? $file['createdAt'], 'fileName' => $file['fileName']];
        foreach ($decisions as $entry) {
            if ($entry['fileId'] !== $request['fileId']) {
                continue;
            }
            if ($entry['action'] === 'exchange.declined') {
                return ['status' => 'declined'] + $base + ['decidedAt' => $entry['createdAt'], 'text' => $entry['text']];
            }
            if ($entry['action'] === 'exchange.accepted') {
                return ['status' => 'accepted'] + $base + ['decidedAt' => $entry['createdAt'], 'text' => null];
            }
        }

        // eine neuere Anfrage ersetzt eine ältere (rejected ohne eigene Entscheidung): dann zählt nur die neueste
        return ['status' => 'open'] + $base + ['decidedAt' => null, 'text' => null];
    }
    /**
     * Versionshistorie im Kundenkonto (Store-API 0.9 (3), p24-1 b), neueste zuerst. Ohne verworfene Zwischenstände aus
     * dem Arbeitsplatz: Mitarbeiter-Versionen, die nie aktuell beim Kunden waren (nicht aktuell, nicht freigegeben, ohne
     * Korrekturabzug). `fileName` bleibt der Name des Kunden bzw. der Mitarbeiter-Datei; `internalName` nach Schema.
     *
     * @param list<array{id: string, versionNumber: int, fileName: string, parts: ?array, uploadedAt: ?string, source: string, status: string, approvedAt: ?string, approvedBy: ?string, proof: bool}> $files
     * @param string|null $proofFileId Version des letzten Korrekturabzugs (Download über `$proofUrl`)
     *
     * @return list<array<string, mixed>>
     */
    public static function versions(array $files, ?string $currentId, string $baseNumber, ?string $proofFileId, ?string $proofUrl): array
    {
        $currentNumber = null;
        foreach ($files as $file) {
            if ($file['id'] === $currentId) {
                $currentNumber = $file['versionNumber'];
            }
        }
        $list = [];
        foreach ($files as $file) {
            $current = $file['id'] === $currentId;
            if (!$current && $file['source'] === 'staff' && $file['approvedAt'] === null && !$file['proof']) {
                continue;
            }
            $state = match (true) {
                $current => 'current',
                $file['status'] === 'requested' => 'requested',
                $file['status'] === 'rejected' && $currentNumber !== null && $file['versionNumber'] > $currentNumber => 'declined',
                default => 'replaced',
            };
            $list[] = [
                'versionId' => $file['id'],
                'versionNumber' => $file['versionNumber'],
                'fileName' => $file['fileName'],
                'internalName' => ArtworkNaming::internalName($baseNumber, $file['versionNumber']),
                'parts' => VersionParts::customerView($file['parts'], $baseNumber, $file['versionNumber']),
                'uploadedAt' => $file['uploadedAt'],
                'source' => \in_array($file['source'], ['customer', 'staff', 'link', 'portal', 'reorder'], true) ? $file['source'] : 'customer',
                'state' => $state,
                'approved' => $file['approvedAt'] !== null,
                'approvedAt' => $file['approvedAt'],
                'approvedBy' => \in_array($file['approvedBy'], ['customer', 'staff', 'automatic'], true) ? $file['approvedBy'] : null,
                'proofUrl' => $proofFileId !== null && $file['id'] === $proofFileId ? $proofUrl : null,
            ];
        }
        usort($list, static fn (array $a, array $b): int => $b['versionNumber'] <=> $a['versionNumber']);

        return $list;
    }
}
