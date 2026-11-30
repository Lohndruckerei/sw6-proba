<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Datentausch entschieden (uebergabe.md 5.1): `artwork.decision` (accepted | declined), `artwork.versionId`,
 * `artwork.versionNumber`, `artwork.previousVersionId`, `artwork.target`, `artwork.supplierId`, `artwork.message`.
 * Bei accepted wird die neue Version neu geprüft und danach neu übergeben (released); Opus bleibt bis dahin angehalten.
 */
class ArtworkExchangeDecidedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.exchange_decided';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
