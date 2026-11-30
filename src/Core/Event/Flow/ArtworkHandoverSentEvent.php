<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Paket an den Lieferanten gesendet (über den LieferLotse): `artwork.handoverId`, `artwork.channel`, `artwork.message`,
 * `artwork.downloadUrl`.
 */
class ArtworkHandoverSentEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.handover_sent';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
