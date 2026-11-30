<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Der Lieferant hat das Paket über den Download-Link abgerufen (L4): `artwork.handoverId`, `artwork.fileName`
 * (null = ZIP mit allen Dateien), `artwork.downloadCount`.
 */
class ArtworkHandoverDownloadedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.handover_downloaded';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
