<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Versand an den Lieferanten fehlgeschlagen oder nicht möglich: `artwork.handoverId`, `artwork.message` (Text des
 * LieferLotse), `artwork.downloadUrl`. Aufgabe im Arbeitsplatz (L8): erneut senden oder von Hand übergeben.
 */
class ArtworkHandoverFailedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.handover_failed';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
