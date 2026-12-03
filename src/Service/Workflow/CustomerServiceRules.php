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
 * Mit Ordo (Q47, Benutzer 2026-12-03): Für die beiden Fälle „nach drei Erinnerungen“ legt Ordo selbst eine Aufgabe an
 * (`ld_ordo_task` bei `proba.artwork.reminders_exhausted` bzw. `approval_reminders_exhausted`); Proba zeigt sie dann
 * nicht mehr als Kundenservice-Fall, damit nichts doppelt steht. Der abgelaufene Freigabe-Link bleibt ein Proba-Fall,
 * weil Ordo dafür keine Aufgabe anlegt.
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

    /** Gründe, für die Ordo eine eigene Aufgabe anlegt (Q47) */
    public const ORDO_TASK_REASONS = [self::REMINDERS_EXHAUSTED, self::APPROVAL_REMINDERS_EXHAUSTED];

    /**
     * @param string|null              $approvalState    ApprovalRules::state() des letzten Korrekturabzugs (null = keiner)
     * @param bool                     $ordoTasks        Ordo ist installiert und legt Aufgaben an (Q47)
     *
     * @return array{reason: string, since: string|null}|null
     */
    public static function reason(
        string $status,
        ?\DateTimeInterface $remindersStoppedAt,
        ?string $approvalState,
        ?\DateTimeInterface $approvalRemindersStoppedAt,
        ?\DateTimeInterface $approvalExpiresAt,
        bool $ordoTasks = false,
    ): ?array {
        $case = self::case($status, $remindersStoppedAt, $approvalState, $approvalRemindersStoppedAt, $approvalExpiresAt);
        if ($case !== null && $ordoTasks && \in_array($case['reason'], self::ORDO_TASK_REASONS, true)) {
            return null;
        }

        return $case;
    }

    /**
     * @return array{reason: string, since: string|null}|null
     */
    private static function case(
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
     * @return array{total: int, missingData: int, approval: int, approvalExpired: int, light: string, handledByOrdo: bool}
     */
    public static function counts(array $reasons, bool $ordoTasks = false): array
    {
        $count = array_count_values($reasons);
        $total = \count($reasons);

        return [
            'total' => $total,
            'missingData' => $count[self::REMINDERS_EXHAUSTED] ?? 0,
            'approval' => $count[self::APPROVAL_REMINDERS_EXHAUSTED] ?? 0,
            'approvalExpired' => $count[self::APPROVAL_EXPIRED] ?? 0,
            'light' => $total > 0 ? 'red' : 'green',
            // Q47: fehlende Daten und Freigaben nach drei Erinnerungen stehen als Aufgabe in Ordo
            'handledByOrdo' => $ordoTasks,
        ];
    }
}
