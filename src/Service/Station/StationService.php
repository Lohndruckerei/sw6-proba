<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Station;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkCollection;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkDataServiceSuggestedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkRequestDecidedEvent;
use Lohndruckerei\Proba\Service\Handover\HandoverService;
use Lohndruckerei\Proba\Service\LogWriter;
use Lohndruckerei\Proba\Service\Payment\PaymentHoldRules;
use Lohndruckerei\Proba\Service\Move\CustomerActionRules;
use Lohndruckerei\Proba\Service\Move\MoveService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkWorkflowService;
use Lohndruckerei\Proba\Service\Workflow\WorkflowException;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Stationen Stufe 2 (Ordo-Vertrag 1.22, admin-api.md 5.13.12): Probas Teil am Auftragsweg. Regeln in StationRules.
 * - `ordo.station_types.collect`: Stationstypen Eingang, Prüfen (Filter nach Prüfprofil, Auffangstation P3), Kundenfreigabe, Übergabe
 * - `ordo.position_path.collect`: die vier Schritte im Abschnitt `artwork`, eine Abfrage je Akte
 * - `ordo.position_path.execute`: Weiterleiten = Freigeben bzw. Übergeben, Zurück/Verschieben = zurück in die Prüfung
 * - `ordo.artwork.request` annehmen, entscheiden (Akte), Antwort `proba.artwork.request_decided`
 * Ordo hört lose nach Namen; Proba braucht keine Ordo-Klasse (Typ-Hinweis `object`). Fehler halten Ordo nie auf.
 */
class StationService
{
    /**
     * @param EntityRepository<ProbaArtworkCollection> $artworkRepository
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly EntityRepository $artworkRepository,
        private readonly EntityRepository $userRepository,
        private readonly EntityRepository $orderRepository,
        private readonly ArtworkWorkflowService $workflow,
        private readonly HandoverService $handovers,
        private readonly LogWriter $logs,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly MoveService $moves,
    ) {
    }

    /** Stationstypen und Vorschläge (A2): je Schritt ein Typ, Prüfen zusätzlich je aktivem Prüfprofil und „alle übrigen“ */
    public function collectTypes(object $event): void
    {
        if (!method_exists($event, 'addType')) {
            return;
        }
        foreach (StationRules::STEPS as $key => [$type, $area, $de, $en]) {
            $event->addType([
                'key' => $type,
                'plugin' => StationRules::PLUGIN,
                'kind' => 'flow',
                'label' => ['de-DE' => $de, 'en-GB' => $en],
                'icon' => self::ICONS[$type],
                'configSchema' => $type === 'proba.check'
                    ? [['name' => 'checkProfileIds', 'type' => 'ids'], ['name' => 'catchAll', 'type' => 'bool']]
                    : [],
                'section' => StationRules::SECTION,
                'acceptsMove' => \in_array($key, StationRules::MOVE_TARGETS, true),
                'privileges' => ['view' => ['ld_proba.viewer'], 'edit' => ['ld_proba.editor']],
                'orderStates' => ['awaiting_artwork', 'artwork_check', 'artwork_rejected', 'awaiting_approval'],
            ]);
        }
        // Ordo 1.53.1: Listen nehmen nur an, wenn ihr Plugin sie meldet
        if (method_exists($event, 'addMoveLists')) {
            $event->addMoveLists(['plugin' => StationRules::PLUGIN, 'typeKeys' => StationRules::moveListTypes()]);
        }
        if (method_exists($event, 'addStartEvents')) {
            $event->addStartEvents(['plugin' => StationRules::PLUGIN, 'events' => StationRules::START_EVENTS]);
        }
        if (method_exists($event, 'addCustomerEvents')) {
            $event->addCustomerEvents(['plugin' => StationRules::PLUGIN, 'events' => CustomerActionRules::CUSTOMER_EVENTS]);
        }
        if (!method_exists($event, 'addOffer')) {
            return;
        }
        foreach (StationRules::STEPS as $key => [$type, , $de]) {
            if ($type !== 'proba.check') {
                $event->addOffer(['key' => $type, 'typeKey' => $type, 'name' => $de, 'config' => []]);
            }
        }
        $event->addOffer(['key' => 'proba.check.catch_all', 'typeKey' => 'proba.check', 'name' => 'Prüfen (alle übrigen)',
            'config' => ['catchAll' => true], 'reason' => 'Auffangstation: alles, was keine andere Prüfstation nimmt']);
        foreach ($this->profiles() as $profile) {
            $event->addOffer(['key' => 'proba.check.' . $profile['id'], 'typeKey' => 'proba.check', 'name' => 'Prüfen ' . $profile['name'],
                'config' => ['checkProfileIds' => [$profile['id']]]]);
        }
    }

    /** Texte für Ordos Leiste (Ordo zeigt Fehler auf Deutsch) */
    private const LOCALE = 'de-DE';

    private const ICONS = [
        'proba.inbox' => 'regular-inbox',
        'proba.check' => 'regular-search',
        'proba.customer' => 'regular-user',
        'proba.release' => 'regular-upload',
    ];

    /** Schritte aller Positionen der Akte mit Proba-Druckdaten, eine Abfrage */
    public function collectSteps(object $event): void
    {
        if (!method_exists($event, 'getPositions') || !method_exists($event, 'addSteps') || !method_exists($event, 'getStations')) {
            return;
        }
        $byLine = [];
        foreach ($event->getPositions() as $position) {
            $lineItemId = \is_string($position['lineItemId'] ?? null) ? strtolower($position['lineItemId']) : null;
            if ($lineItemId !== null && Uuid::isValid($lineItemId)) {
                $byLine[$lineItemId][] = (string) $position['positionId'];
            }
        }
        if ($byLine === []) {
            return;
        }
        $cache = [];
        $stations = static function (string $type) use ($event, &$cache): array {
            return $cache[$type] ??= (array) $event->getStations($type);
        };
        $rows = $this->rows(array_keys($byLine));
        $this->moveHints($event, $byLine, $rows, StationRules::moveStations($stations), StationRules::closedMoveStations($stations));
        foreach ($rows as $row) {
            $steps = StationRules::steps($row, StationRules::stationsFor($row['checkProfileId'], $stations));
            foreach ($byLine[$row['lineItemId']] ?? [] as $positionId) {
                $event->addSteps(StationRules::PLUGIN, StationRules::SECTION, $positionId, $steps);
            }
        }
    }

    /**
     * „Verschieben“ (Ordo 1.52, 5.34.10): ohne Druckdaten (z. B. Handelsware) ist die Datenprüfung gesperrt; hat der
     * Lieferant die Dateien schon, warnt Proba. Fehlen nur noch die Daten, bleibt das Ziel frei (dort werden sie angefordert).
     *
     * @param array<string, list<string>> $byLine lineItemId => Ordo-Positions-IDs
     * @param list<array<string, mixed>> $rows Druckdaten je Position
     * @param list<string> $stationIds
     */
    private function moveHints(object $event, array $byLine, array $rows, array $stationIds, array $closedIds): void
    {
        if (!method_exists($event, 'blockTarget') || !method_exists($event, 'warnTarget')) {
            return;
        }
        $supplier = array_column($rows, 'supplier', 'lineItemId');
        $status = array_column($rows, 'status', 'lineItemId');
        $positions = array_column((array) $event->getPositions(), null, 'positionId');
        foreach ($byLine as $lineItemId => $positionIds) {
            foreach ($positionIds as $positionId) {
                foreach ($closedIds as $stationId) {
                    $event->blockTarget($positionId, $stationId, 'not_accepted', StationRules::NOT_A_TARGET);
                }
                foreach ($stationIds as $stationId) {
                    if (!\array_key_exists($lineItemId, $supplier)) {
                        $event->blockTarget($positionId, $stationId, 'no_artwork', 'Diese Position braucht keine Druckdaten.');
                    } elseif (StationRules::liesInCheck($status[$lineItemId], (array) ($positions[$positionId] ?? []))) {
                        $event->blockTarget($positionId, $stationId, 'already_there', StationRules::ALREADY_THERE);
                    } elseif ($supplier[$lineItemId]) {
                        $event->warnTarget($positionId, $stationId, 'supplier_has_files', 'Der Lieferant hat die Daten schon.');
                    }
                }
            }
        }
    }

    /** Aktion an einem Proba-Schritt ausführen (nur Schritte mit Plugin `proba`) */
    public function execute(object $event): void
    {
        if (!method_exists($event, 'getPlugin') || $event->getPlugin() !== StationRules::PLUGIN) {
            return;
        }
        $position = (array) $event->getPosition();
        $context = $event->getContext();
        $lineItemId = \is_string($position['lineItemId'] ?? null) ? strtolower($position['lineItemId']) : '';
        // „Verschieben“ (Ordo 1.52): eigener Weg ohne Proba-Recht und ohne Zahlungssperre, beides prüft Ordo
        $moveId = method_exists($event, 'getMoveId') ? $event->getMoveId() : null;
        if (\is_string($moveId) && $moveId !== '') {
            $this->executeMove($event, $lineItemId, $moveId);

            return;
        }
        $artwork = Uuid::isValid($lineItemId) ? $this->artworkByLine($lineItemId, $context) : null;
        if ($artwork === null) {
            $event->fail('Zu dieser Position gibt es keine Druckdaten in der Datenprüfung.');

            return;
        }
        $held = PaymentHoldRules::active($artwork->getPaymentHold());
        $plan = StationRules::plan((string) $event->getAction(), (string) $event->getStepKey(), $event->getTargetKey(), $artwork->getStatus(), $held);
        if ($plan['error'] !== null) {
            $event->fail($plan['error']);

            return;
        }
        $needs = $plan['do'] === 'release' ? 'ld_proba.release' : 'ld_proba.editor';
        if (!self::allowed($context, $needs)) {
            $event->fail($needs === 'ld_proba.release'
                ? 'Zum Übergeben an Produktion bzw. Lieferant fehlt das Recht „Proba: Übergeben“.'
                : 'Zum Bearbeiten der Datenprüfung fehlt das Recht „Proba: Bearbeiten“.');

            return;
        }
        $reason = $event->getReason();
        $actor = (array) $event->getActor();
        try {
            switch ($plan['do']) {
                case 'approve':
                    $this->workflow->approve($artwork->getId(), $artwork->getCurrentFileId(), $reason, $context);
                    break;
                case 'release':
                    $this->handovers->release($artwork->getId(), $artwork->getCurrentFileId(), null, null, $reason, $context);
                    break;
                case 'review':
                    $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($artwork, $reason): void {
                        $target = $artwork->getCheckOption() === CheckOption::TAKEOVER ? ArtworkStatus::IN_WORK : ArtworkStatus::MANUAL_REVIEW;
                        $this->workflow->setStatus($artwork, $target, 'Zurück in die Prüfung' . ($reason !== null ? ': ' . $reason : ''), $c);
                    });
                    break;
            }
        } catch (WorkflowException $e) {
            $event->fail($e->toError(self::LOCALE)['detail']);

            return;
        }
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->logs->write($c, [
            'artworkId' => $artwork->getId(),
            'artworkFileId' => $artwork->getCurrentFileId(),
            'action' => 'artwork.path_action',
            'newValue' => ['action' => $event->getAction(), 'step' => $event->getStepKey(), 'target' => $event->getTargetKey(),
                'do' => $plan['do'], 'eventId' => $event->getEventId(), 'channel' => 'ordo', 'actorName' => $actor['userName'] ?? null],
            'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : null,
            'actorType' => ($actor['userId'] ?? null) !== null ? LogActor::USER : LogActor::INTEGRATION,
            'userId' => $actor['userId'] ?? null,
        ]));
        $event->handled(['do' => $plan['do']]);
    }

    /** Position in die Datenprüfung übernehmen (`relocate`, `move`) bzw. rückgängig machen (`getUndoOfMoveId()`) */
    private function executeMove(object $event, string $lineItemId, string $moveId): void
    {
        $actor = (array) $event->getActor();
        $userId = \is_string($actor['userId'] ?? null) ? $actor['userId'] : null;
        $undoOf = method_exists($event, 'getUndoOfMoveId') ? $event->getUndoOfMoveId() : null;
        $from = method_exists($event, 'getFromStation') ? $event->getFromStation() : null;
        $target = method_exists($event, 'getTargetStation') ? $event->getTargetStation() : null;
        if (($undoOf === null || $undoOf === '') && \is_array($target) && !StationRules::acceptsMoveType((string) ($target['typeKey'] ?? ''))) {
            $event->fail(StationRules::NOT_A_TARGET);

            return;
        }
        if (!Uuid::isValid($lineItemId)) {
            $event->fail('Zu dieser Position gibt es keine Druckdaten in der Datenprüfung.');

            return;
        }
        // von Eingang oder Prüfung dorthin verschoben, ohne dass sich etwas ändern würde (auch Mehrfachauswahl, veraltete Liste)
        if (($undoOf === null || $undoOf === '') && \is_array($from) && StationRules::acceptsMoveType((string) ($from['typeKey'] ?? ''))) {
            $artwork = $this->artworkByLine($lineItemId, $event->getContext());
            if ($artwork !== null && StationRules::inCheck($artwork->getStatus())) {
                $event->fail(StationRules::ALREADY_THERE);

                return;
            }
        }
        $error = \is_string($undoOf) && $undoOf !== ''
            ? $this->moves->undo($lineItemId, $undoOf, $userId, $event->getContext())
            : $this->moves->accept($lineItemId, [
                'moveId' => $moveId,
                'fromStationName' => \is_array($from) ? ($from['name'] ?? null) : null,
                'fromWorkspaceName' => \is_array($from) ? ($from['workspaceName'] ?? null) : null,
                'userName' => $actor['userName'] ?? null,
                'reason' => $event->getReason(),
            ], $userId, $event->getContext());
        if ($error !== null) {
            $event->fail($error);

            return;
        }
        $event->handled(['do' => \is_string($undoOf) && $undoOf !== '' ? 'undo' : 'move']);
    }

    /**
     * Anfrage an die Datenprüfung (`ordo.artwork.request`, 5.13.5): an der Position merken, im Eingang zeigen. Ohne Proba-Position
     * (keine Druckdaten) gleich ablehnen, damit die Position bei Ordo nicht hängen bleibt.
     *
     * @param array<string, mixed> $values `getValues()['request']`
     */
    public function receiveRequest(array $values, Context $context): void
    {
        $request = StationRules::parseRequest($values, (new \DateTimeImmutable())->format(\DATE_ATOM));
        if ($request === null) {
            return;
        }
        $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($request): void {
            $artwork = $this->artworkByLine($request['lineItemId'], $c);
            if ($artwork === null) {
                $this->declineUnknown($request, $c);

                return;
            }
            if (!StationRules::accepts($artwork->getExternalRequest(), $request)) {
                return;
            }
            $this->artworkRepository->update([['id' => $artwork->getId(), 'externalRequest' => $request]], $c);
            $artwork->setExternalRequest($request);
            $this->logs->write($c, [
                'artworkId' => $artwork->getId(),
                'artworkFileId' => $artwork->getCurrentFileId(),
                'action' => 'artwork.request_received',
                'newValue' => ['requestId' => $request['requestId'], 'fromStep' => $request['fromStep'], 'eventId' => $request['eventId'],
                    'actorName' => $request['actor'], 'channel' => 'ordo', 'status' => $artwork->getStatus()],
                'reason' => $request['reason'] !== '' ? $request['reason'] : null,
                'actorType' => LogActor::INTEGRATION,
            ]);
        });
    }

    /**
     * Anfrage entscheiden (Akte, Recht `ld_proba.editor`). Angenommen: ist die Position schon weiter als die Prüfung, beginnt eine
     * neue Prüfrunde (`manual_review`, bzw. `in_work` bei Übernahme); Proba entscheidet allein, was weiter geschieht.
     */
    public function decide(string $artworkId, string $decision, ?string $note, Context $context): void
    {
        $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($artworkId, $decision, $note): void {
            $artwork = $this->workflow->load($artworkId, $c);
            $stored = $artwork->getExternalRequest();
            $error = StationRules::decisionError($stored, $decision, $note);
            if ($error !== null) {
                throw new WorkflowException($error === 'request.not_open' ? 409 : 422, 'PROBA__' . strtoupper(str_replace('.', '_', $error)), $error, [], ['artworkId' => $artworkId]);
            }
            $userId = self::userId($c);
            $userName = $this->userName($userId, $c);
            $eventId = Uuid::randomHex();
            $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
            $record = StationRules::decided((array) $stored, $decision, $note, $userName, $now, $eventId);
            $this->artworkRepository->update([['id' => $artworkId, 'externalRequest' => $record]], $c);
            $artwork->setExternalRequest($record);
            $this->logs->write($c, [
                'artworkId' => $artworkId,
                'artworkFileId' => $artwork->getCurrentFileId(),
                'action' => 'artwork.request_decided',
                'newValue' => ['requestId' => $record['requestId'], 'decision' => $decision, 'eventId' => $eventId, 'actorName' => $userName],
                'reason' => $record['note'],
                'actorType' => $userId !== null ? LogActor::USER : LogActor::SYSTEM,
                'userId' => $userId,
            ]);
            if ($decision === StationRules::REQUEST_ACCEPTED) {
                $next = StationRules::statusAfterAccept($artwork->getStatus());
                if ($next !== null) {
                    $next = $artwork->getCheckOption() === CheckOption::TAKEOVER ? ArtworkStatus::IN_WORK : $next;
                    $reason = 'Anfrage von außen angenommen' . (($record['reason'] ?? '') !== '' ? ': ' . $record['reason'] : '');
                    $this->workflow->setStatus($artwork, $next, $reason, $c);
                }
            }
            $order = $artwork->getOrder();
            if ($order instanceof OrderEntity) {
                $this->dispatcher->dispatch(new ArtworkRequestDecidedEvent($order, [
                    'id' => $artworkId,
                    'status' => $artwork->getStatus(),
                    'orderId' => $artwork->getOrderId(),
                    'lineItemId' => $artwork->getOrderLineItemId(),
                    'lineItemLabel' => $artwork->getOrderLineItem()?->getLabel(),
                    'requestId' => $record['requestId'],
                    'positionId' => $record['positionId'] ?? null,
                    'decision' => $decision,
                    'note' => $record['note'],
                    'actor' => ['type' => $userId !== null ? 'user' : 'system', 'userId' => $userId, 'name' => $userName],
                    'eventId' => $eventId,
                    'occurredAt' => $now,
                ], $c), ArtworkRequestDecidedEvent::EVENT_NAME);
            }
        });
    }

    /**
     * Datenservice vorschlagen (Ordo 1.26, 5.17.4, E20; Akte, Recht `ld_proba.editor`): Proba protokolliert den Vorschlag und meldet
     * `proba.artwork.data_service_suggested`; Ordo legt eine Aufgabe an. Nie automatisch berechnen: Proba ändert weder Bestellung
     * noch Stand, nachberechnet wird nur nach Absprache mit dem Kunden von Hand in Ordo.
     */
    public function suggestDataService(string $artworkId, mixed $minutes, mixed $note, Context $context): void
    {
        $error = StationRules::dataServiceError($minutes, $note);
        if ($error !== null) {
            throw new WorkflowException(422, 'PROBA__' . strtoupper(str_replace('.', '_', $error)), $error, [], ['artworkId' => $artworkId]);
        }
        $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($artworkId, $minutes, $note): void {
            $artwork = $this->workflow->load($artworkId, $c);
            $userId = self::userId($c);
            $userName = $this->userName($userId, $c);
            $actor = ['type' => $userId !== null ? 'user' : 'system', 'userId' => $userId, 'name' => $userName];
            $values = StationRules::dataServiceValues($artworkId, $artwork->getStatus(), $artwork->getOrderId(), $artwork->getOrderLineItemId(),
                $artwork->getOrderLineItem()?->getLabel(), $minutes, (string) $note, $actor, Uuid::randomHex(), (new \DateTimeImmutable())->format(\DATE_ATOM));
            $this->logs->write($c, [
                'artworkId' => $artworkId,
                'artworkFileId' => $artwork->getCurrentFileId(),
                'action' => 'artwork.data_service_suggested',
                'newValue' => ['minutes' => $values['minutes'], 'eventId' => $values['eventId'], 'actorName' => $userName],
                'reason' => $values['note'],
                'actorType' => $userId !== null ? LogActor::USER : LogActor::SYSTEM,
                'userId' => $userId,
            ]);
            $order = $artwork->getOrder();
            if ($order instanceof OrderEntity) {
                $this->dispatcher->dispatch(new ArtworkDataServiceSuggestedEvent($order, $values, $c), ArtworkDataServiceSuggestedEvent::EVENT_NAME);
            }
        });
    }

    /**
     * Keine Proba-Position (z. B. Handelsware ohne Druckdaten): sofort ablehnen, sonst bliebe die Position bei Ordo angehalten.
     *
     * @param array<string, mixed> $request
     */
    private function declineUnknown(array $request, Context $context): void
    {
        $order = $request['orderId'] !== null
            ? $this->orderRepository->search(new Criteria([$request['orderId']]), $context)->getEntities()->first() : null;
        if (!$order instanceof OrderEntity) {
            return;
        }
        $this->dispatcher->dispatch(new ArtworkRequestDecidedEvent($order, [
            'id' => null,
            'status' => null,
            'orderId' => $order->getId(),
            'lineItemId' => $request['lineItemId'],
            'requestId' => $request['requestId'],
            'positionId' => $request['positionId'],
            'decision' => StationRules::REQUEST_DECLINED,
            'note' => 'Für diese Position gibt es in der Datenprüfung keine Druckdaten (z. B. Handelsware). Bitte direkt klären.',
            'actor' => ['type' => 'system', 'userId' => null, 'name' => null],
            'eventId' => Uuid::randomHex(),
            'occurredAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
        ], $context), ArtworkRequestDecidedEvent::EVENT_NAME);
    }

    /**
     * @param list<string> $lineItemIds
     *
     * @return list<array<string, mixed>>
     */
    private function rows(array $lineItemIds): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(a.`order_line_item_id`)) AS lineItemId, a.`status`, a.`payment_hold`, a.`external_request`,
                    LOWER(HEX(a.`check_profile_id`)) AS checkProfileId,
                    (SELECT CONCAT_WS(\'|\', h.`created_at`, h.`target`, COALESCE(h.`supplier_name`, \'\'))
                       FROM `ld_proba_handover` h WHERE h.`artwork_id` = a.`id` ORDER BY h.`created_at` DESC LIMIT 1) AS handover
               FROM `ld_proba_artwork` a
              WHERE a.`order_line_item_id` IN (:ids)',
            ['ids' => array_map(static fn (string $id): string => (string) hex2bin($id), $lineItemIds)],
            ['ids' => ArrayParameterType::BINARY],
        );
        $result = [];
        foreach ($rows as $row) {
            $handover = \is_string($row['handover'] ?? null) ? explode('|', $row['handover'], 3) : null;
            $result[] = [
                'lineItemId' => (string) $row['lineItemId'],
                'status' => (string) $row['status'],
                'paymentHold' => self::json($row['payment_hold'] ?? null),
                'externalRequest' => self::json($row['external_request'] ?? null),
                'checkProfileId' => $row['checkProfileId'] !== null && $row['checkProfileId'] !== '' ? (string) $row['checkProfileId'] : null,
                'releasedAt' => $handover !== null ? (new \DateTimeImmutable($handover[0]))->format(\DATE_ATOM) : null,
                'supplier' => $handover !== null && $handover[1] === 'supplier',
                'targetName' => $handover !== null ? ($handover[1] === 'supplier' ? ($handover[2] !== '' ? $handover[2] : 'Lieferant') : 'Interne Produktion') : null,
            ];
        }

        return $result;
    }

    /** @return list<array{id: string, name: string}> aktive Prüfprofile außer dem Standardprofil (Vorschläge „Prüfen …“) */
    private function profiles(): array
    {
        try {
            return array_map(static fn (array $row): array => ['id' => (string) $row['id'], 'name' => (string) $row['name']], $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(`id`)) AS `id`, `name` FROM `ld_proba_check_profile` WHERE `active` = 1 AND `is_default` = 0 ORDER BY `name` LIMIT 50',
            ));
        } catch (\Throwable) {
            return [];
        }
    }

    private function artworkByLine(string $lineItemId, Context $context): ?ProbaArtworkEntity
    {
        return $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($lineItemId): ?ProbaArtworkEntity {
            $criteria = (new Criteria())->addFilter(new EqualsFilter('orderLineItemId', $lineItemId))->setLimit(1);
            $criteria->addAssociation('order.orderCustomer');
            $criteria->addAssociation('orderLineItem');
            $criteria->addAssociation('currentFile');
            $artwork = $this->artworkRepository->search($criteria, $c)->getEntities()->first();

            return $artwork instanceof ProbaArtworkEntity ? $artwork : null;
        });
    }

    private static function allowed(Context $context, string $privilege): bool
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource) {
            return true; // System/Integration (z. B. Automatik in Ordo)
        }

        return $source->isAdmin() || $source->isAllowed($privilege);
    }

    private static function userId(Context $context): ?string
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource ? $source->getUserId() : null;
    }

    private function userName(?string $userId, Context $context): ?string
    {
        if ($userId === null) {
            return null;
        }
        $user = $this->userRepository->search(new Criteria([$userId]), $context)->getEntities()->first();

        return $user !== null ? (trim($user->getFirstName() . ' ' . $user->getLastName()) ?: $user->getUsername()) : null;
    }

    /** @return array<string, mixed>|null */
    private static function json(mixed $value): ?array
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        $decoded = json_decode($value, true);

        return \is_array($decoded) ? $decoded : null;
    }
}
