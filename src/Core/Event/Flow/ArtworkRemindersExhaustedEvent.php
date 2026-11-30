<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Dritte Erinnerung gesendet, Proba erinnert nicht mehr automatisch. Ordo legt für den Kundenservice die Aufgabe „Kunden wegen Druckdaten kontaktieren“ an (KONZEPT 3.9).
 */
class ArtworkRemindersExhaustedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.reminders_exhausted';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
