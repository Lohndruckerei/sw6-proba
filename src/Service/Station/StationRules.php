<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Station;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Service\Payment\PaymentHoldRules;

/**
 * Stationen Stufe 2 „Eine Akte, ein Weg“ (Ordo-Vertrag 1.22, admin-api.md 5.13, KONZEPT-STATIONEN 4.5/§11.4), rein funktional.
 *
 * Proba füllt im Auftragsweg den Abschnitt `artwork` mit vier Schritten (Eingang → Prüfen → Kundenfreigabe → Übergabe) und führt
 * Ordos Aktionen an diesen Schritten selbst aus (P1 c): Weiterleiten = Freigeben (Prüfen) bzw. Übergeben (Übergabe, Recht
 * `ld_proba.release`, P2); Zurück/Verschieben nur rückwärts in die Prüfung. Überspringen gibt es in der Datenprüfung nie.
 * Stationstypen: je Schritt einer (`proba.inbox`, `proba.check` mit Filter nach Prüfprofil bzw. Auffangstation (P3), `proba.customer`,
 * `proba.release`); dazu passen die Ordo-Stationen „Liste“ aus Probas Arbeitsplatz (`list:ld.proba.workspace/<bereich>`).
 */
final class StationRules
{
    public const PLUGIN = 'proba';
    public const SECTION = 'artwork';

    public const STEP_INBOX = 'proba:inbox';
    public const STEP_CHECK = 'proba:check';
    public const STEP_CUSTOMER = 'proba:customer';
    public const STEP_RELEASE = 'proba:release';

    /** Schritte in der Reihenfolge des Regelwegs: Schlüssel => [Stationstyp, Bereich im Proba-Arbeitsplatz, de, en] */
    public const STEPS = [
        self::STEP_INBOX => ['proba.inbox', 'eingang', 'Eingang', 'Inbox'],
        self::STEP_CHECK => ['proba.check', 'pruefung', 'Prüfen', 'Check'],
        self::STEP_CUSTOMER => ['proba.customer', 'ausgang', 'Kundenfreigabe', 'Customer approval'],
        self::STEP_RELEASE => ['proba.release', 'freigabe', 'Übergabe', 'Handover'],
    ];

    /** „Verschieben“ (Ordo 1.52, 5.34.10): nur hierhin; Kundenfreigabe und Übergabe entstehen nur durch Korrekturabzug bzw. Prüfung */
    public const MOVE_TARGETS = [self::STEP_INBOX, self::STEP_CHECK];

    public const NOT_A_TARGET = 'Nur Eingang und Prüfen nehmen verschobene Positionen an.';

    public const ALREADY_THERE = 'Die Position liegt schon in der Datenprüfung.';

    /** Status, in denen die Position in Eingang oder Prüfung liegt: dorthin zu verschieben änderte nichts */
    private const IN_CHECK = [
        ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING, ArtworkStatus::CHECKING, ArtworkStatus::MANUAL_REVIEW,
        ArtworkStatus::IN_WORK,
    ];

    /** Ordo-Stände, in denen die Position bei der Datenprüfung steht; angehalten oder weiter bleibt „Zurück“ möglich */
    private const CHECK_STATES = ['awaiting_artwork', 'artwork_check', 'awaiting_payment'];

    /** Ordo-Listen des Arbeitsplatzes, die nichts annehmen (Ordo bietet sie sonst als Ziel an) */
    private const CLOSED_LISTS = ['ausgang', 'freigabe', 'archiv'];

    /**
     * Listen des Arbeitsplatzes, die verschobene Positionen annehmen (Eingang, Prüfung).
     *
     * @return list<string>
     */
    public static function moveListTypes(): array
    {
        return array_map(static fn (string $key): string => 'list:' . self::WORKSPACE_ROUTE . '/' . self::STEPS[$key][1], self::MOVE_TARGETS);
    }

    /** Liegt die Position mit diesem Druckdaten-Status schon in Eingang bzw. Prüfung? */
    public static function inCheck(string $status): bool
    {
        return \in_array($status, self::IN_CHECK, true);
    }

    /**
     * Für Ordos Zielauswahl, die den Absender nicht nennt: Stand laut Ordo dazu.
     *
     * @param array<string, mixed> $position `state`, `onHold`
     */
    public static function liesInCheck(string $status, array $position): bool
    {
        return self::inCheck($status) && ($position['onHold'] ?? false) !== true
            && \in_array($position['state'] ?? null, self::CHECK_STATES, true);
    }

    /** Nimmt eine Station dieses Typs verschobene Positionen an? */
    public static function acceptsMoveType(string $typeKey): bool
    {
        foreach (self::MOVE_TARGETS as $key) {
            [$type, $area] = self::STEPS[$key];
            if ($typeKey === $type || $typeKey === 'list:' . self::WORKSPACE_ROUTE . '/' . $area) {
                return true;
            }
        }

        return false;
    }

    /**
     * Listen-Stationen, die bei „Verschieben“ gesperrt werden.
     *
     * @param \Closure(string): list<array<string, mixed>> $stations
     *
     * @return list<string>
     */
    public static function closedMoveStations(callable $stations): array
    {
        $ids = [];
        foreach (self::CLOSED_LISTS as $area) {
            foreach ($stations('list:' . self::WORKSPACE_ROUTE . '/' . $area) as $station) {
                $ids[] = (string) $station['id'];
            }
        }

        return $ids;
    }

    /** Ereignisse, die nach einer Verschiebung „begonnen“ bedeuten (5.34.4, addStartEvents) */
    public const START_EVENTS = [
        'proba.artwork.approved', 'proba.artwork.rejected', 'proba.artwork.question',
        'proba.artwork.approval_requested', 'proba.artwork.released',
    ];

    /** Arbeitsplatz-Route (Stationen „Liste“, Admin-Design 4.0) */
    public const WORKSPACE_ROUTE = 'ld.proba.workspace';

    /** Proba-Status => Schritt, an dem die Position gerade steht (released: alles erledigt) */
    private const STATUS_STEP = [
        ArtworkStatus::MISSING => self::STEP_INBOX,
        ArtworkStatus::EXTERNAL_PENDING => self::STEP_INBOX,
        ArtworkStatus::CHECKING => self::STEP_CHECK,
        ArtworkStatus::MANUAL_REVIEW => self::STEP_CHECK,
        ArtworkStatus::IN_WORK => self::STEP_CHECK,
        ArtworkStatus::CUSTOMER_ACTION => self::STEP_CUSTOMER,
        ArtworkStatus::QUESTION => self::STEP_CUSTOMER,
        ArtworkStatus::AWAITING_APPROVAL => self::STEP_CUSTOMER,
        ArtworkStatus::APPROVED => self::STEP_RELEASE,
        ArtworkStatus::EXCHANGE_REQUESTED => self::STEP_RELEASE,
    ];

    /** Fachaktionen (P4): Schlüssel => [Handler im Browser, de, en, Icon, Recht] */
    public const SPECIFIC = [
        'specific:upload' => ['proba.upload', 'Korrigierte Version hochladen', 'Upload corrected version', 'regular-upload', 'ld_proba.editor'],
        'specific:download' => ['proba.download', 'Herunterladen', 'Download', 'regular-download', 'ld_proba.viewer'],
    ];

    /** Anfragen von außen (5.13.5) */
    public const REQUEST_OPEN = 'open';
    public const REQUEST_ACCEPTED = 'accepted';
    public const REQUEST_DECLINED = 'declined';

    /** Ordo-Ereignis, Antwort von Proba */
    public const EVENT_REQUEST = 'ordo.artwork.request';
    public const EVENT_DECIDED = 'proba.artwork.request_decided';
    /** Datenservice vorschlagen (Ordo 1.26, 5.17.4, E20): Ordo legt nur eine Aufgabe an, Proba berechnet nichts */
    public const EVENT_DATA_SERVICE = 'proba.artwork.data_service_suggested';
    public const DATA_SERVICE_MAX_MINUTES = 1440;
    public const DATA_SERVICE_MAX_NOTE = 1000;

    /** Status, aus denen „Anfrage angenommen“ eine neue Prüfrunde startet (manual_review); in Eingang/Prüfung bleibt alles */
    private const REQUEST_REOPENS = [
        ArtworkStatus::CUSTOMER_ACTION, ArtworkStatus::QUESTION, ArtworkStatus::AWAITING_APPROVAL,
        ArtworkStatus::APPROVED, ArtworkStatus::RELEASED,
    ];

    private function __construct()
    {
    }

    /** Schritt, an dem eine Position mit diesem Status steht; null = Datenprüfung erledigt (übergeben) oder unbekannt */
    public static function currentStep(string $status): ?string
    {
        return self::STATUS_STEP[$status] ?? null;
    }

    /**
     * Die vier Schritte einer Position für `addSteps('proba', 'artwork', …)` (5.13.2).
     *
     * @param array<string, mixed> $artwork `status`, `paymentHold` (JSON), `externalRequest` (JSON), `checkProfileId`, `releasedAt`,
     *                                      `releasedBy`, `targetName`
     * @param array<string, list<string>> $stationIds Schritt => passende Ordo-Stationen (stationsFor())
     *
     * @return list<array<string, mixed>>
     */
    public static function steps(array $artwork, array $stationIds = []): array
    {
        $status = (string) ($artwork['status'] ?? '');
        $current = self::currentStep($status);
        $released = $status === ArtworkStatus::RELEASED;
        $held = PaymentHoldRules::active(\is_array($artwork['paymentHold'] ?? null) ? $artwork['paymentHold'] : null);
        $request = self::openRequest(\is_array($artwork['externalRequest'] ?? null) ? $artwork['externalRequest'] : null);
        $reached = false;
        $steps = [];
        foreach (self::STEPS as $key => [$type, , $de, $en]) {
            $isCurrent = $key === $current;
            if ($isCurrent) {
                $reached = true;
            }
            $state = $released ? 'done' : ($isCurrent ? 'current' : ($reached ? 'planned' : 'done'));
            $step = [
                'key' => $key,
                'label' => ['de-DE' => $de, 'en-GB' => $en],
                'state' => $state,
                'stationTypeKey' => $type,
                'stationIds' => array_values($stationIds[$key] ?? []),
                'skippable' => false, // Prüfung und Freigabe nie überspringen (P1 c)
                'actions' => [],
            ];
            if ($isCurrent) {
                $hint = self::hint($status, $held, $request);
                if ($hint !== null) {
                    $step['hint'] = $hint;
                }
                if ($held) {
                    $step['state'] = 'blocked';
                }
                [$step['actions'], $step['privileges']] = self::actions($key, $status, $held);
            } elseif ($released && $key === self::STEP_RELEASE) {
                if (isset($artwork['releasedAt'])) {
                    $step['at'] = (string) $artwork['releasedAt'];
                }
                if (isset($artwork['releasedBy'])) {
                    $step['by'] = (string) $artwork['releasedBy'];
                }
                if (isset($artwork['targetName']) && $artwork['targetName'] !== '') {
                    $step['hint'] = (string) $artwork['targetName'];
                }
                [$step['actions'], $step['privileges']] = [self::specific(['specific:download']), self::privileges([], ['specific:download'])];
            }
            $steps[] = $step;
        }

        return $steps;
    }

    /**
     * Knöpfe am aktuellen Schritt (Ordo bietet nur an, was hier steht, und prüft `privileges`):
     * - Eingang: nur Hochladen (die Daten kommen vom Kunden)
     * - Prüfen: Weiterleiten = Freigeben (nicht während der automatischen Prüfung), Hochladen, Herunterladen
     * - Kundenfreigabe: kein Weiterleiten (der Kunde gibt frei); Zurück in die Prüfung bei Fehlermeldung/Rückfrage
     * - Übergabe: Weiterleiten = Übergeben (`ld_proba.release`, P2), Zurück in die Prüfung („Neu prüfen“); Datentausch nicht
     * Wartet die Bestellung auf die Zahlung, gibt es nur Hochladen und Herunterladen (wie in Probas Akte).
     *
     * @return array{0: list<string|array<string, mixed>>, 1: array<string, list<string>>}
     */
    public static function actions(string $step, string $status, bool $held = false): array
    {
        $rule = [];
        $specific = ['specific:download'];
        switch ($step) {
            case self::STEP_INBOX:
                $specific = ['specific:upload'];
                break;
            case self::STEP_CHECK:
                if ($status !== ArtworkStatus::CHECKING) {
                    $rule[] = 'forward';
                }
                $specific = ['specific:upload', 'specific:download'];
                break;
            case self::STEP_CUSTOMER:
                if (\in_array($status, [ArtworkStatus::QUESTION, ArtworkStatus::CUSTOMER_ACTION], true)) {
                    array_push($rule, 'back', 'move');
                }
                break;
            case self::STEP_RELEASE:
                if ($status === ArtworkStatus::APPROVED) {
                    array_push($rule, 'forward', 'back', 'move');
                }
                break;
        }
        if ($held) {
            $rule = [];
        }

        return [[...$rule, ...self::specific($specific)], self::privileges($rule, $specific, $step)];
    }

    /**
     * @param list<string> $rule
     * @param list<string> $specific
     *
     * @return array<string, list<string>>
     */
    private static function privileges(array $rule, array $specific, ?string $step = null): array
    {
        $privileges = [];
        foreach ($rule as $action) {
            $privileges[$action] = $action === 'forward' && $step === self::STEP_RELEASE ? ['ld_proba.release'] : ['ld_proba.editor'];
        }
        foreach ($specific as $key) {
            $privileges[$key] = [self::SPECIFIC[$key][4]];
        }

        return $privileges;
    }

    /**
     * @param list<string> $keys
     *
     * @return list<array<string, mixed>>
     */
    private static function specific(array $keys): array
    {
        $result = [];
        foreach ($keys as $index => $key) {
            [$handler, $de, $en, $icon] = self::SPECIFIC[$key];
            $result[] = ['key' => $key, 'label' => ['de-DE' => $de, 'en-GB' => $en], 'icon' => $icon, 'handler' => $handler,
                'primary' => $index === 0 && $key === 'specific:upload'];
        }

        return $result;
    }

    /** Kurzer Zusatz am aktuellen Schritt: Zahlung, Anfrage von außen, wartet auf Kunde, Datentausch */
    public static function hint(string $status, bool $held, ?array $request): ?string
    {
        $parts = [];
        if ($held) {
            $parts[] = 'wartet auf Zahlung';
        }
        if ($request !== null) {
            $parts[] = 'Anfrage von außen offen';
        }
        $parts[] = match ($status) {
            ArtworkStatus::EXTERNAL_PENDING => 'Daten angekündigt',
            ArtworkStatus::CHECKING => 'automatische Prüfung läuft',
            ArtworkStatus::CUSTOMER_ACTION => 'Fehlermeldung, wartet auf Kunde',
            ArtworkStatus::QUESTION => 'Rückfrage, wartet auf Kunde',
            ArtworkStatus::AWAITING_APPROVAL => 'Korrekturabzug, wartet auf Kunde',
            ArtworkStatus::EXCHANGE_REQUESTED => 'Datentausch angefragt',
            default => '',
        };
        $parts = array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * Alle Stationen, die eine Verschiebung in die Datenprüfung erreichen kann (Eingang und jede Prüfstation samt Listen).
     *
     * @param callable(string): list<array<string, mixed>> $stations Stationen je Typ
     *
     * @return list<string>
     */
    public static function moveStations(callable $stations): array
    {
        $ids = [];
        foreach (self::MOVE_TARGETS as $key) {
            [$type, $area] = self::STEPS[$key];
            foreach ([...$stations($type), ...$stations('list:' . self::WORKSPACE_ROUTE . '/' . $area)] as $station) {
                $ids[] = (string) $station['id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Passende Ordo-Stationen je Schritt: eigene Typen und die Stationen „Liste“ des Proba-Arbeitsplatzes. Prüfen (P3): Stationen mit
     * Filter `config.checkProfileIds`, die das Prüfprofil der Position nennen; passt keine, die Auffangstation(en) `config.catchAll`
     * (bzw. ohne Filter). Die Liste „Prüfung“ passt immer.
     *
     * @param \Closure(string): list<array<string, mixed>> $stations Typ => Stationen `{id, name, config}` (getStations())
     *
     * @return array<string, list<string>>
     */
    public static function stationsFor(?string $checkProfileId, \Closure $stations): array
    {
        $result = [];
        foreach (self::STEPS as $key => [$type, $area]) {
            $ids = [];
            if ($key === self::STEP_CHECK) {
                $ids = self::checkStations($checkProfileId, $stations($type));
            } else {
                foreach ($stations($type) as $station) {
                    $ids[] = (string) $station['id'];
                }
            }
            foreach ($stations('list:' . self::WORKSPACE_ROUTE . '/' . $area) as $station) {
                $ids[] = (string) $station['id'];
            }
            $result[$key] = array_values(array_unique($ids));
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $stations Stationen vom Typ `proba.check`
     *
     * @return list<string>
     */
    public static function checkStations(?string $checkProfileId, array $stations): array
    {
        $matching = [];
        $fallback = [];
        foreach ($stations as $station) {
            $profiles = self::profileFilter($station['config'] ?? []);
            if ($profiles === []) {
                $fallback[] = (string) $station['id'];
            } elseif ($checkProfileId !== null && \in_array(strtolower($checkProfileId), $profiles, true)) {
                $matching[] = (string) $station['id'];
            }
        }

        return $matching !== [] ? $matching : $fallback;
    }

    /**
     * Filter einer Prüfstation: Liste der Prüfprofile (klein geschrieben); leer = Auffangstation (`catchAll` oder ohne Filter).
     *
     * @return list<string>
     */
    public static function profileFilter(mixed $config): array
    {
        if (!\is_array($config) || !empty($config['catchAll'])) {
            return [];
        }
        $ids = [];
        foreach ((array) ($config['checkProfileIds'] ?? []) as $id) {
            if (\is_string($id) && preg_match('/^[0-9a-f]{32}$/i', $id)) {
                $ids[] = strtolower($id);
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Ausführen (5.13.4): was Proba tut. `approve` (Freigeben), `release` (Übergeben), `review` (zurück in die Prüfung) bzw.
     * eine Fehlermeldung für den Benutzer.
     *
     * @return array{do: string|null, error: string|null}
     */
    public static function plan(string $action, string $stepKey, ?string $targetKey, string $status, bool $held = false): array
    {
        $fail = static fn (string $message): array => ['do' => null, 'error' => $message];
        if (self::currentStep($status) !== $stepKey) {
            return $fail('Die Druckdaten haben sich inzwischen geändert. Bitte die Seite neu laden.');
        }
        if ($held) {
            return $fail('Die Bestellung wartet auf die Zahlung; die Datenprüfung beginnt erst danach.');
        }
        [$offered] = self::actions($stepKey, $status);
        if (!\in_array($action, $offered, true)) {
            return $fail($action === 'skip'
                ? 'Die Datenprüfung und die Kundenfreigabe lassen sich nicht überspringen.'
                : 'Diese Aktion ist in der Datenprüfung gerade nicht möglich.');
        }
        if ($action === 'forward') {
            return ['do' => $stepKey === self::STEP_RELEASE ? 'release' : 'approve', 'error' => null];
        }
        // back/move: nur rückwärts in die Prüfung (die Kundenfreigabe erreicht man nur über einen Korrekturabzug)
        $target = $targetKey !== null && str_starts_with($targetKey, 'step:') ? substr($targetKey, 5) : $targetKey;
        if ($target !== self::STEP_CHECK) {
            return $fail('Zurück geht es in der Datenprüfung nur in die Prüfung.');
        }

        return ['do' => 'review', 'error' => null];
    }

    /**
     * Anfrage aus `ordo.artwork.request` lesen (`getValues()['request']`); null = unbrauchbar.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>|null
     */
    public static function parseRequest(array $values, string $now): ?array
    {
        $requestId = self::id($values['requestId'] ?? null);
        $lineItemId = self::id($values['lineItemId'] ?? null);
        if ($requestId === null || $lineItemId === null) {
            return null;
        }
        $actor = $values['actor'] ?? null;
        $actorName = \is_array($actor) ? ($actor['name'] ?? $actor['userName'] ?? null) : $actor;

        return [
            'requestId' => $requestId,
            'lineItemId' => $lineItemId,
            'positionId' => self::id($values['positionId'] ?? null),
            'orderId' => self::id($values['orderId'] ?? null),
            'reason' => self::text($values['reason'] ?? null, 1000) ?? '',
            'fromStep' => self::text($values['fromStep'] ?? null, 120),
            'actor' => self::text(\is_scalar($actorName) ? (string) $actorName : null, 255),
            'eventId' => self::text($values['eventId'] ?? null, 64),
            'receivedAt' => $now,
            'state' => self::REQUEST_OPEN,
        ];
    }

    /**
     * Neue Anfrage an der Position speichern? Dieselbe requestId oder eventId ändert nichts; eine offene wird nicht überschrieben
     * (Ordo erlaubt nur eine offene je Position).
     *
     * @param array<string, mixed>|null $stored
     * @param array<string, mixed>      $request
     */
    public static function accepts(?array $stored, array $request): bool
    {
        if ($stored === null) {
            return true;
        }
        if (($stored['requestId'] ?? null) === $request['requestId']
            || ($request['eventId'] !== null && ($stored['eventId'] ?? null) === $request['eventId'])) {
            return false;
        }

        return ($stored['state'] ?? null) !== self::REQUEST_OPEN;
    }

    /** @param array<string, mixed>|null $stored */
    public static function openRequest(?array $stored): ?array
    {
        return $stored !== null && ($stored['state'] ?? null) === self::REQUEST_OPEN ? $stored : null;
    }

    /**
     * Entscheidung prüfen: `accepted` oder `declined` (dann mit Begründung), nur für eine offene Anfrage. null = in Ordnung,
     * sonst Text-Schlüssel des Fehlers.
     *
     * @param array<string, mixed>|null $stored
     */
    public static function decisionError(?array $stored, string $decision, ?string $note): ?string
    {
        if (self::openRequest($stored) === null) {
            return 'request.not_open';
        }
        if (!\in_array($decision, [self::REQUEST_ACCEPTED, self::REQUEST_DECLINED], true)) {
            return 'request.decision_invalid';
        }
        if ($decision === self::REQUEST_DECLINED && ($note === null || trim($note) === '')) {
            return 'request.note_required';
        }

        return null;
    }

    /** Neuer Proba-Status nach „angenommen“: neue Prüfrunde, wenn die Position schon weiter war; sonst null (bleibt) */
    public static function statusAfterAccept(string $status): ?string
    {
        return \in_array($status, self::REQUEST_REOPENS, true) ? ArtworkStatus::MANUAL_REVIEW : null;
    }

    /**
     * Gespeicherte Anfrage nach der Entscheidung.
     *
     * @param array<string, mixed> $stored
     *
     * @return array<string, mixed>
     */
    public static function decided(array $stored, string $decision, ?string $note, ?string $by, string $now, string $eventId): array
    {
        return ['state' => $decision, 'note' => $note !== null && trim($note) !== '' ? trim(mb_substr($note, 0, 1000)) : null,
            'decidedAt' => $now, 'decidedBy' => $by, 'decisionEventId' => $eventId] + $stored;
    }

    /**
     * Anzeige in Akte und Liste.
     *
     * @param array<string, mixed>|null $stored
     *
     * @return array<string, mixed>|null
     */
    public static function view(?array $stored): ?array
    {
        if ($stored === null || !isset($stored['requestId'])) {
            return null;
        }

        return array_intersect_key($stored, array_flip(['requestId', 'state', 'reason', 'fromStep', 'actor', 'receivedAt', 'note', 'decidedAt', 'decidedBy']))
            + ['state' => self::REQUEST_OPEN];
    }

    /**
     * Eingaben „Datenservice vorschlagen“ prüfen: `note` Pflicht (höchstens 1000 Zeichen), `minutes` optional, ganze Zahl 1–1440.
     * Fehler als Schlüssel (`data_service.note_required`, `data_service.minutes_invalid`), sonst null.
     */
    public static function dataServiceError(mixed $minutes, mixed $note): ?string
    {
        if (!\is_string($note) || trim($note) === '') {
            return 'data_service.note_required';
        }
        if ($minutes !== null && $minutes !== '' && self::minutes($minutes) === null) {
            return 'data_service.minutes_invalid';
        }

        return null;
    }

    /**
     * Werte des Ereignisses `proba.artwork.data_service_suggested` (Vertrag Ordo 1.26, 5.17.4) aus den geprüften Eingaben.
     *
     * @param array{type: string, userId: ?string, name: ?string} $actor
     *
     * @return array<string, mixed>
     */
    public static function dataServiceValues(string $artworkId, string $status, ?string $orderId, ?string $lineItemId, ?string $lineItemLabel,
        mixed $minutes, string $note, array $actor, string $eventId, string $now): array
    {
        return [
            'id' => $artworkId,
            'status' => $status,
            'orderId' => $orderId,
            'lineItemId' => $lineItemId,
            'lineItemLabel' => $lineItemLabel,
            'minutes' => $minutes === null || $minutes === '' ? null : self::minutes($minutes),
            'note' => trim(mb_substr(trim($note), 0, self::DATA_SERVICE_MAX_NOTE)),
            'actor' => $actor,
            'eventId' => $eventId,
            'occurredAt' => $now,
        ];
    }

    private static function minutes(mixed $value): ?int
    {
        if (\is_int($value)) {
            $minutes = $value;
        } elseif (\is_string($value) && preg_match('/^\s*\d+\s*$/', $value)) {
            $minutes = (int) trim($value);
        } elseif (\is_float($value) && floor($value) === $value) {
            $minutes = (int) $value;
        } else {
            return null;
        }

        return $minutes >= 1 && $minutes <= self::DATA_SERVICE_MAX_MINUTES ? $minutes : null;
    }

    private static function id(mixed $value): ?string
    {
        return \is_string($value) && preg_match('/^[0-9a-f]{32}$/i', $value) ? strtolower($value) : null;
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }

        return mb_substr(trim($value), 0, $max);
    }
}
