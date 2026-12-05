<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Payment;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;

/**
 * Zahlungstor bei Vorkasse (KONZEPT Q51, Admin-API 0.12, INTEGRATION.md 5., Ordo E30), rein funktional.
 *
 * Kein eigener Status, sondern das Kennzeichen `paymentHold` an der Position. Gespeichert wird
 * `{since, reason, eventIds}`; gesperrt ist die Position nur, solange `since` gesetzt ist. Nach der Klärung bleibt
 * nur die Liste der verarbeiteten eventIds stehen (je eventId einmal, wie Q50).
 *
 * Ohne Ordo, bei Fehlern des Lesedienstes oder unklarer Antwort gilt die Zahlung als geklärt: Proba hält nie
 * ohne ausdrückliches `cleared: false` an.
 */
final class PaymentHoldRules
{
    /** öffentliche Service-ID des Ordo-Lesedienstes, Methode forOrder(orderId): {cleared, reason, at} */
    public const SERVICE_ID = 'ordo.payment_clearance';
    public const EVENT_CLEARED = 'ordo.order.payment_cleared';
    public const EVENT_WITHDRAWN = 'ordo.order.payment_withdrawn';
    public const MAX_EVENT_IDS = 20;

    /** Aktionen, die bei angehaltener Position erlaubt bleiben (allowedActions, Admin-API 0.12) */
    public const ALLOWED_ACTIONS = ['note', 'upload'];
    /** interne Aktion für eine neue Version (ArtworkVersionService::guard) = `upload` */
    public const VERSION_ACTION = 'version';

    /** Status, in denen die Prüfung noch nicht begonnen hat (nur hier hält `payment_withdrawn` wieder an) */
    public const NOT_STARTED = [
        ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING, ArtworkStatus::CHECKING, ArtworkStatus::MANUAL_REVIEW,
        ArtworkStatus::IN_WORK,
    ];
    /** Stand der Tiefenprüfung, ab dem sie als begonnen gilt (queued zählt nicht, sie wird beim Anhalten übersprungen) */
    public const DEEP_CHECK_STARTED = ['done', 'failed'];

    public const DECIDE_RELEASE = 'release';
    public const DECIDE_HOLD = 'hold';
    public const DECIDE_DUPLICATE = 'duplicate';
    public const DECIDE_NOT_HELD = 'not_held';
    public const DECIDE_ALREADY_HELD = 'already_held';
    public const DECIDE_STARTED = 'started';

    private function __construct()
    {
    }

    /**
     * Antwort des Lesedienstes lesen. Nur ein Array mit `cleared` === false hält an; alles andere gilt als geklärt.
     *
     * @return array{cleared: bool, reason: string|null, at: string|null}
     */
    public static function clearance(mixed $result): array
    {
        if (!\is_array($result) || ($result['cleared'] ?? null) !== false) {
            return ['cleared' => true, 'reason' => \is_array($result) ? self::text($result['reason'] ?? null, 255) : null, 'at' => null];
        }

        return ['cleared' => false, 'reason' => self::text($result['reason'] ?? null, 255), 'at' => self::text($result['at'] ?? null, 64)];
    }

    /**
     * Werte eines Ordo-Ereignisses (`getValues()['payment']`). null = unbrauchbar (keine Bestellung).
     *
     * @param array<string, mixed> $values
     *
     * @return array{orderId: string, eventId: string|null, occurredAt: string|null, cleared: bool, reason: string|null, actorType: string|null, actorUserId: string|null, actorName: string|null}|null
     */
    public static function parse(array $values, string $eventName): ?array
    {
        $orderId = self::id($values['orderId'] ?? null);
        if ($orderId === null || !\in_array($eventName, [self::EVENT_CLEARED, self::EVENT_WITHDRAWN], true)) {
            return null;
        }
        $actor = \is_array($values['actor'] ?? null) ? $values['actor'] : [];
        $actorType = \in_array($actor['type'] ?? null, ['user', 'system'], true) ? $actor['type'] : null;
        $occurredAt = $values['occurredAt'] ?? null;

        return [
            'orderId' => $orderId,
            'eventId' => self::text($values['eventId'] ?? null, 64),
            'occurredAt' => $occurredAt instanceof \DateTimeInterface ? $occurredAt->format(\DATE_ATOM) : self::text($occurredAt, 64),
            // maßgeblich ist der Name des Ereignisses, nicht das Feld
            'cleared' => $eventName === self::EVENT_CLEARED,
            'reason' => self::text($values['reason'] ?? null, 255),
            'actorType' => $actorType,
            'actorUserId' => $actorType === 'user' ? self::id($actor['userId'] ?? null) : null,
            'actorName' => self::text($actor['name'] ?? null, 255),
        ];
    }

    /**
     * Ist die Position angehalten?
     *
     * @param array<string, mixed>|null $stored
     */
    public static function active(?array $stored): bool
    {
        return \is_array($stored) && \is_string($stored['since'] ?? null) && $stored['since'] !== '';
    }

    /**
     * Darf die Aktion bei diesem Kennzeichen laufen? (guard der Workflow-Dienste)
     *
     * @param array<string, mixed>|null $stored
     */
    public static function allows(?array $stored, string $action): bool
    {
        return !self::active($stored) || \in_array($action, self::ALLOWED_ACTIONS, true) || $action === self::VERSION_ACTION;
    }

    /**
     * Akte und Listen (admin-artwork.schema `$defs/paymentHold`): {since, reason} oder null, ohne eventIds.
     *
     * @param array<string, mixed>|null $stored
     *
     * @return array{since: string, reason: string|null}|null
     */
    public static function view(?array $stored): ?array
    {
        if (!self::active($stored)) {
            return null;
        }

        return ['since' => (string) $stored['since'], 'reason' => \is_string($stored['reason'] ?? null) ? $stored['reason'] : null];
    }

    /**
     * Bereich im Arbeitsplatz: angehaltene Positionen stehen nur im Eingang.
     *
     * @param array<string, mixed>|null $stored
     */
    public static function area(string $statusArea, ?array $stored): string
    {
        return self::active($stored) ? 'eingang' : $statusArea;
    }

    /**
     * Allowed actions bei angehaltener Position: nur note und upload (falls vorher erlaubt).
     *
     * @param list<string>              $actions
     * @param array<string, mixed>|null $stored
     *
     * @return list<string>
     */
    public static function filterActions(array $actions, ?array $stored): array
    {
        if (!self::active($stored)) {
            return $actions;
        }

        return array_values(array_intersect($actions, self::ALLOWED_ACTIONS));
    }

    /**
     * Hat die Prüfung begonnen? Dann hält `payment_withdrawn` die Position nicht wieder an.
     *
     * @param list<string|null> $deepCheckStatuses Stand der Tiefenprüfung je aktueller Version
     * @param bool              $staffWork         Mitarbeiter hat schon gearbeitet (eigene Version, Punkt abgehakt)
     */
    public static function started(string $status, array $deepCheckStatuses, bool $staffWork): bool
    {
        if (!\in_array($status, self::NOT_STARTED, true) || $staffWork) {
            return true;
        }
        foreach ($deepCheckStatuses as $deepCheck) {
            if (\in_array($deepCheck, self::DEEP_CHECK_STARTED, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Was ein Ordo-Ereignis mit der Position macht.
     *
     * @param array<string, mixed>|null $stored
     */
    public static function decide(bool $cleared, ?array $stored, ?string $eventId, bool $started): string
    {
        if ($eventId !== null && \in_array($eventId, self::eventIds($stored), true)) {
            return self::DECIDE_DUPLICATE;
        }
        if ($cleared) {
            return self::active($stored) ? self::DECIDE_RELEASE : self::DECIDE_NOT_HELD;
        }
        if (self::active($stored)) {
            return self::DECIDE_ALREADY_HELD;
        }

        return $started ? self::DECIDE_STARTED : self::DECIDE_HOLD;
    }

    /**
     * Neuer Wert der Spalte `payment_hold`.
     *
     * @param array<string, mixed>|null $stored
     * @param bool                      $hold   true = anhalten (since, reason), false = Kennzeichen löschen bzw. lassen
     *
     * @return array<string, mixed>
     */
    public static function record(?array $stored, ?string $eventId, bool $hold, ?string $since = null, ?string $reason = null): array
    {
        $eventIds = self::eventIds($stored);
        if ($eventId !== null) {
            $eventIds[] = $eventId;
        }
        $eventIds = \array_slice(array_values(array_unique($eventIds)), -self::MAX_EVENT_IDS);
        if ($hold) {
            return ['since' => $since ?? (new \DateTimeImmutable())->format(\DATE_ATOM), 'reason' => $reason, 'eventIds' => $eventIds];
        }

        return ['eventIds' => $eventIds];
    }

    /**
     * Wert beim Bestellabschluss (createForOrder), wenn der Lesedienst `cleared: false` meldet.
     *
     * @param array{cleared: bool, reason: string|null, at: string|null} $clearance
     *
     * @return array<string, mixed>|null null = nicht anhalten
     */
    public static function onCreate(array $clearance, string $now): ?array
    {
        if ($clearance['cleared']) {
            return null;
        }

        return self::record(null, null, true, $now, $clearance['reason']);
    }

    /**
     * Protokoll-Aktion zur Entscheidung (null = nichts protokollieren).
     */
    public static function logAction(string $decision): ?string
    {
        return match ($decision) {
            self::DECIDE_RELEASE => 'artwork.payment_hold_released',
            self::DECIDE_HOLD => 'artwork.payment_hold_set',
            self::DECIDE_STARTED => 'artwork.payment_hold_ignored',
            default => null,
        };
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
