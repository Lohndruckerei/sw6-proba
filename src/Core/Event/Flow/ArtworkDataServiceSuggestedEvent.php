<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Datenservice vorschlagen (Ordo-Vertrag 1.26, admin-api.md 5.17.4, E20): Der Prüfer schlägt vor, Aufwand an den Druckdaten
 * nachzuberechnen. `artwork`: id, status, orderId, lineItemId, lineItemLabel, minutes (optional), note (Pflicht),
 * actor {type, userId, name}, eventId, occurredAt. Ordo legt daraus die Aufgabe `data_service_suggested` an; berechnet wird
 * nur nach Absprache mit dem Kunden und von Hand in Ordo. Proba berechnet und ändert nichts.
 *
 * Bewusst **nicht** im Flow Builder auswählbar (nicht in FlowEventCollectorSubscriber): nie im Kundenbereich, in keiner
 * Kundenmail und keiner Store-API. Ordo liest die Werte lose nach dem Namen.
 */
class ArtworkDataServiceSuggestedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.data_service_suggested';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
