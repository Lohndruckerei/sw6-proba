<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Naming\VersionParts;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;

/**
 * Regeln der Druckfreigabe (K2, Store-API 0.5) ohne Shopware: Zustand eines Links, Wortlaut mit Hash, Hinweise zum
 * Bestätigen, Checkliste in Kundensprache, Status nach „Ändern“ (Q25).
 */
final class ApprovalRules
{
    public const STATE_OPEN = 'open';
    public const STATE_APPROVED = 'approved';
    public const STATE_REJECTED = 'rejected';
    public const STATE_EXPIRED = 'expired';
    public const STATE_SUPERSEDED = 'superseded';

    public const RESULT_APPROVED = 'approved';
    public const RESULT_REJECTED = 'rejected';

    public const VALID_DAYS = 14; // Q24

    /** Status, in denen ein Korrekturabzug gesendet werden kann */
    public const REQUEST_ALLOWED = [
        ArtworkStatus::CHECKING, ArtworkStatus::MANUAL_REVIEW, ArtworkStatus::IN_WORK,
        ArtworkStatus::AWAITING_APPROVAL, ArtworkStatus::APPROVED,
    ];

    /** Nach der Übergabe an Produktion/Lieferant keine neuen Daten über die Freigabeseite (nur Kommentar) */
    public const NO_UPLOAD = [ArtworkStatus::RELEASED, ArtworkStatus::EXCHANGE_REQUESTED];

    private function __construct()
    {
    }

    /**
     * Entschieden geht vor überholt (neuere Version, neuer Abzug oder Status geändert) geht vor abgelaufen.
     */
    public static function state(
        ?string $result,
        ?\DateTimeInterface $supersededAt,
        \DateTimeInterface $expiresAt,
        string $artworkStatus,
        ?string $currentFileId,
        string $approvalFileId,
        ?\DateTimeInterface $now = null,
    ): string {
        if ($result === self::RESULT_APPROVED) {
            return self::STATE_APPROVED;
        }
        if ($result === self::RESULT_REJECTED) {
            return self::STATE_REJECTED;
        }
        if ($supersededAt !== null || $currentFileId !== $approvalFileId || $artworkStatus !== ArtworkStatus::AWAITING_APPROVAL) {
            return self::STATE_SUPERSEDED;
        }
        if ($expiresAt < ($now ?? new \DateTimeImmutable())) {
            return self::STATE_EXPIRED;
        }

        return self::STATE_OPEN;
    }

    /**
     * Wortlaut der Freigabe in der Sprache der Bestellung und sein Hash (sha256 hex über den reinen Text, UTF-8).
     *
     * @return array{text: string, hash: string}
     */
    public static function approvalText(int $versionNumber, string $locale): array
    {
        $text = ProbaTexts::get('approval.text', $locale, ['version' => $versionNumber]);

        return ['text' => $text, 'hash' => hash('sha256', $text)];
    }

    /**
     * Hinweise mit Kundenfreigabe (S9) der Version, die noch nicht bestätigt sind.
     *
     * @param array<string, mixed>|null $quickCheck
     * @param list<string>              $acknowledged schon bestätigte Regeln dieser Version
     *
     * @return list<array{key: string, message: string, text: string}>
     */
    public static function acknowledgements(?array $quickCheck, array $acknowledged, string $locale): array
    {
        $list = [];
        $seen = [];
        foreach ($quickCheck['results'] ?? [] as $result) {
            $key = \is_array($result) ? (string) ($result['key'] ?? '') : '';
            if ($key === '' || !($result['customerApproval'] ?? false) || \in_array($key, $acknowledged, true) || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $specific = 'approval.ack.' . $key;
            $text = ProbaTexts::get($specific, $locale);
            if ($text === $specific) {
                $text = ProbaTexts::get('approval.ack', $locale, ['rule' => ProbaTexts::get('rule.' . $key, $locale)]);
            }
            $list[] = ['key' => $key, 'message' => (string) ($result['message'] ?? ''), 'text' => $text];
        }

        return $list;
    }

    /**
     * Checkliste in Kundensprache: nur Regeln mit Ergebnis, `ok` bzw. `warning`, sonst `info`.
     *
     * @param array<string, mixed>|null $quickCheck
     *
     * @return list<array{label: string, status: string, text: string|null}>
     */
    public static function checks(?array $quickCheck, string $locale): array
    {
        $checks = [];
        foreach ($quickCheck['results'] ?? [] as $result) {
            $key = \is_array($result) ? (string) ($result['key'] ?? '') : '';
            $status = (string) ($result['status'] ?? '');
            if ($key === '' || \in_array($status, [CheckResult::SKIPPED, CheckResult::NOT_CHECKED], true)) {
                continue;
            }
            $label = ProbaTexts::get('rule.' . $key, $locale);
            $checks[] = [
                'label' => $label === 'rule.' . $key ? $key : $label,
                'status' => match ($status) {
                    CheckResult::OK => 'ok',
                    CheckResult::WARNING, CheckResult::ERROR => 'warning',
                    default => 'info',
                },
                'text' => $status === CheckResult::OK ? null : (isset($result['message']) ? (string) $result['message'] : null),
            ];
        }

        return $checks;
    }

    public const MAX_REMINDERS = 3;

    /**
     * Ist heute eine Erinnerung fällig? (Q24: frühestens am Tag nach dem Senden, höchstens einmal am Tag, nicht nach
     * der dritten bzw. wenn entschieden, überholt oder abgelaufen; Werktag und Uhrzeit prüft der Dienst)
     */
    public static function reminderDue(
        ?string $result,
        ?\DateTimeInterface $supersededAt,
        ?\DateTimeInterface $stoppedAt,
        \DateTimeInterface $createdAt,
        ?\DateTimeInterface $lastReminderAt,
        \DateTimeInterface $expiresAt,
        int $reminderCount,
        \DateTimeInterface $todayStart,
        \DateTimeInterface $now,
    ): bool {
        return $result === null
            && $supersededAt === null
            && $stoppedAt === null
            && $reminderCount < self::MAX_REMINDERS
            && $createdAt < $todayStart
            && ($lastReminderAt === null || $lastReminderAt < $todayStart)
            && $expiresAt > $now;
    }

    /**
     * Soll „Link abgelaufen“ gemeldet werden? (einmalig, nur für offene, nicht überholte Abzüge)
     */
    public static function expiryDue(?string $result, ?\DateTimeInterface $supersededAt, ?\DateTimeInterface $notifiedAt, \DateTimeInterface $expiresAt, \DateTimeInterface $now): bool
    {
        return $result === null && $supersededAt === null && $notifiedAt === null && $expiresAt <= $now;
    }

    /**
     * Status nach „Ändern“ nur mit Kommentar (Q25): zurück in den Arbeitsplatz.
     */
    public static function statusAfterDecline(?string $checkOption): string
    {
        return $checkOption === CheckOption::TAKEOVER ? ArtworkStatus::IN_WORK : ArtworkStatus::MANUAL_REVIEW;
    }

    /**
     * Prüft die Entscheidung (ohne Datenbank). Gibt den Fehlercode zurück oder null.
     *
     * @param array<string, mixed> $body
     * @param list<string>         $requiredAcks
     *
     * @return array{0: int, 1: string, 2: string, 3?: array<string, mixed>}|null Status, Code, Textschlüssel, Meta
     */
    public static function validate(array $body, string $expectedHash, array $requiredAcks, bool $canUpload): ?array
    {
        $decision = $body['decision'] ?? null;
        if (!\in_array($decision, ['approve', 'reject'], true)) {
            return [422, 'PROBA__DECISION_INVALID', 'approval.decision_invalid'];
        }
        if ($decision === 'approve') {
            if (($body['approvalTextHash'] ?? null) !== $expectedHash) {
                return [409, 'PROBA__APPROVAL_TEXT_CHANGED', 'approval.text_changed'];
            }
            $given = [];
            foreach ((array) ($body['acknowledgements'] ?? []) as $ack) {
                if (\is_array($ack) && \is_string($ack['key'] ?? null)) {
                    $given[] = $ack['key'];
                }
            }
            $missing = array_values(array_diff($requiredAcks, $given));
            if ($missing !== []) {
                return [422, 'PROBA__APPROVAL_MISSING', 'link.approval_missing', ['keys' => $missing]];
            }

            return null;
        }
        $hasUpload = VersionParts::uploadIds($body) !== null; // ab 0.9 auch uploadIds[]
        if ($hasUpload && !$canUpload) {
            return [422, 'PROBA__UPLOAD_NOT_ALLOWED', 'approval.upload_not_allowed'];
        }
        $comment = \is_string($body['comment'] ?? null) ? trim($body['comment']) : '';
        if (!$hasUpload && $comment === '') {
            return [422, 'PROBA__COMMENT_REQUIRED', 'approval.comment_required'];
        }

        return null;
    }

    /**
     * Die zuletzt vom Kunden freigegebene Fassung, wenn die aktuelle Datei eine andere ist; sonst null.
     *
     * @param list<array{result: string|null, fileId: string, createdAt: string|null, decidedAt: string|null}> $approvals
     *
     * @return array{result: string|null, fileId: string, createdAt: string|null, decidedAt: string|null}|null
     */
    public static function changedSinceApproval(array $approvals, ?string $currentFileId): ?array
    {
        $last = null;
        foreach ($approvals as $approval) {
            if ($approval['result'] === self::RESULT_APPROVED && ($last === null || $approval['decidedAt'] > $last['decidedAt'])) {
                $last = $approval;
            }
        }

        return $last === null || $last['fileId'] === $currentFileId ? null : $last;
    }
}
