<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Anfrage zum Datentausch nach der Übergabe (uebergabe.md 5.1): `artwork.versionId`/`versionNumber` (angefragt),
 * `artwork.currentVersionId`, `artwork.source`, `artwork.note`, `artwork.target`, `artwork.supplierId`,
 * `artwork.supplierName`. Opus hält den laufenden bzw. nächsten Schritt an („Klärung Datentausch“).
 */
class ArtworkExchangeRequestedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.exchange_requested';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
