<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Dritte Erinnerung an den Korrekturabzug gesendet, danach keine weiteren (Q24): Ordo legt für den Kundenservice die
 * Aufgabe „Kunden wegen Druckfreigabe kontaktieren“ an. Neustart über ApprovalReminderService::restart().
 */
class ArtworkApprovalRemindersExhaustedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.approval_reminders_exhausted';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
