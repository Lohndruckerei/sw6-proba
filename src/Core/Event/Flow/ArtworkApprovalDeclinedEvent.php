<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Der Kunde hat den Korrekturabzug abgelehnt („Ändern“, Q25): `artwork.comment` (Änderungswunsch, kann leer sein) und
 * `artwork.newVersion` (true, wenn neue Daten mitkamen). Die Position liegt wieder im Arbeitsplatz.
 */
class ArtworkApprovalDeclinedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.approval_declined';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
