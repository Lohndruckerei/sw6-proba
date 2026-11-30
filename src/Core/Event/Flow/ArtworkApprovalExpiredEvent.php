<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Der Freigabe-Link ist abgelaufen, ohne dass der Kunde entschieden hat (einmalig). Der Status bleibt
 * `awaiting_approval`; der Arbeitsplatz zeigt die Position dringend mit „Korrekturabzug neu senden“.
 */
class ArtworkApprovalExpiredEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.approval_expired';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
