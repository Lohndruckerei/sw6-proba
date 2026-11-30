<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Erinnerung an fehlende Druckdaten (täglich an Werktagen). artwork enthält reminderNumber, maxReminders, message und uploadUrl (Link „Neue Daten hochladen“) für die Mailvorlage.
 */
class ArtworkRemindedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.reminded';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
