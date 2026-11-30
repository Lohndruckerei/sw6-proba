<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;

/**
 * Fälle für den Kundenservice (Admin-API 0.5, Benutzer 2026-11-30), bis Ordo eine Aufgabenliste hat:
 * - fehlende Daten nach drei Erinnerungen (`reminders_exhausted`), bis Daten eingehen oder neu gestartet wird
 * - offene Druckfreigabe nach drei Erinnerungen (`approval_reminders_exhausted`), bis entschieden, neu gestartet oder
 *   ein neuer Korrekturabzug gesendet wird
 * - Freigabe-Link abgelaufen (`approval_expired`), bis ein neuer Link rausgeht oder entschieden wird
 *
 * Reines PHP; Listen und Zähler nutzen dieselbe Regel.
 */
final class CustomerServiceRules
{
    public const REMINDERS_EXHAUSTED = 'reminders_exhausted';
    public const APPROVAL_REMINDERS_EXHAUSTED = 'approval_reminders_exhausted';
    public const APPROVAL_EXPIRED = 'approval_expired';

    public const URGENCY = 'customer_service';

    private function __construct()
    {
    }

    /**
     * @param string|null              $approvalState    ApprovalRules::state() des letzten Korrekturabzugs (null = keiner)
     *
     * @return array{reason: string, since: string|null}|null
     */
    public static function reason(
        string $status,
        ?\DateTimeInterface $remindersStoppedAt,
        ?string $approvalState,
        ?\DateTimeInterface $approvalRemindersStoppedAt,
        ?\DateTimeInterface $approvalExpiresAt,
    ): ?array {
        if (\in_array($status, [ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING], true) && $remindersStoppedAt !== null) {
            return ['reason' => self::REMINDERS_EXHAUSTED, 'since' => $remindersStoppedAt->format(\DATE_ATOM)];
        }
        if ($status !== ArtworkStatus::AWAITING_APPROVAL) {
            return null;
        }
        if ($approvalState === ApprovalRules::STATE_EXPIRED) {
            return ['reason' => self::APPROVAL_EXPIRED, 'since' => $approvalExpiresAt?->format(\DATE_ATOM)];
        }
        if ($approvalState === ApprovalRules::STATE_OPEN && $approvalRemindersStoppedAt !== null) {
            return ['reason' => self::APPROVAL_REMINDERS_EXHAUSTED, 'since' => $approvalRemindersStoppedAt->format(\DATE_ATOM)];
        }

        return null;
    }

    /**
     * Textschlüssel der nächsten Aktion (ProbaTexts).
     */
    public static function nextActionKey(string $reason): string
    {
        return 'next.cs.' . $reason;
    }

    /**
     * Zähler `customerService` aus den Gründen der offenen Fälle.
     *
     * @param list<string> $reasons
     *
     * @return array{total: int, missingData: int, approval: int, approvalExpired: int, light: string}
     */
    public static function counts(array $reasons): array
    {
        $count = array_count_values($reasons);
        $total = \count($reasons);

        return [
            'total' => $total,
            'missingData' => $count[self::REMINDERS_EXHAUSTED] ?? 0,
            'approval' => $count[self::APPROVAL_REMINDERS_EXHAUSTED] ?? 0,
            'approvalExpired' => $count[self::APPROVAL_EXPIRED] ?? 0,
            'light' => $total > 0 ? 'red' : 'green',
        ];
    }
}
