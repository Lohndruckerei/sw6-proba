<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Korrekturabzug gesendet (K2): Mail „Druckfreigabe“ an den Kunden über den Flow Builder. `artwork.approvalUrl` ist der
 * Link zur Freigabeseite (`/ld-proba/freigabe/{token}`), `artwork.approvalExpiresAt` das Ablaufdatum, `artwork.message`
 * der Begleittext des Mitarbeiters.
 */
class ArtworkApprovalRequestedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.approval_requested';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
