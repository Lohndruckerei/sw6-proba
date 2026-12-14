<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Service\Station\HomeTileRules;
use Lohndruckerei\Proba\Service\Station\HomeTileService;
use Lohndruckerei\Proba\Service\Station\StationRules;
use Lohndruckerei\Proba\Service\Station\StationService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Stationen Stufe 2 (Ordo-Vertrag 1.22, admin-api.md 5.13): Proba hört lose auf Ordos Ereignisse (nur der Name, Typ-Hinweis
 * `object`). Ohne Ordo kommen sie nie. Fehler beim Sammeln brechen Ordos Weg nicht ab (Ordo nimmt dann den Rückfall); Fehler beim
 * Ausführen meldet Proba über `fail()` als Text an den Benutzer.
 */
class StationSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly StationService $service,
        private readonly LoggerInterface $logger,
        private readonly HomeTileService $homeTiles,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'ordo.station_types.collect' => 'onStationTypes',
            'ordo.position_path.collect' => 'onCollect',
            'ordo.position_path.execute' => 'onExecute',
            StationRules::EVENT_REQUEST => 'onRequest',
            HomeTileRules::EVENT => 'onHomeTiles',
        ];
    }

    /** Stufe 5 (Ordo-Vertrag 1.25, 5.16.4): Kacheln der Startseiten; Fehler nur ins Log, Ordos übrige Kacheln bleiben */
    public function onHomeTiles(object $event): void
    {
        try {
            $this->homeTiles->collect($event);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Kacheln der Startseite nicht geliefert', ['exception' => $e->getMessage()]);
        }
    }

    public function onStationTypes(object $event): void
    {
        try {
            $this->service->collectTypes($event);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Stationstypen nicht gemeldet', ['exception' => $e->getMessage()]);
        }
    }

    public function onCollect(object $event): void
    {
        try {
            $this->service->collectSteps($event);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Schritte der Datenprüfung nicht gemeldet', ['exception' => $e->getMessage()]);
        }
    }

    public function onExecute(object $event): void
    {
        try {
            $this->service->execute($event);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Aktion im Auftragsweg fehlgeschlagen', ['exception' => $e->getMessage()]);
            if (method_exists($event, 'getPlugin') && $event->getPlugin() === StationRules::PLUGIN && method_exists($event, 'fail')) {
                $event->fail('Die Datenprüfung konnte die Aktion nicht ausführen. Bitte in der Proba-Akte erneut versuchen.');
            }
        }
    }

    public function onRequest(object $event): void
    {
        try {
            if (!method_exists($event, 'getValues')) {
                return;
            }
            $values = $event->getValues();
            $request = \is_array($values['request'] ?? null) ? $values['request'] : (\is_array($values) ? $values : []);
            $context = method_exists($event, 'getContext') ? $event->getContext() : null;
            $this->service->receiveRequest($request, $context instanceof Context ? $context : Context::createDefaultContext());
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Anfrage an die Datenprüfung nicht übernommen', ['exception' => $e->getMessage()]);
        }
    }
}
