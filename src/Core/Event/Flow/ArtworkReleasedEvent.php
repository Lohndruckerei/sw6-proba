<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Druckdaten an die Produktion (Opus) bzw. den Lieferanten übergeben (uebergabe.md 5.): `artwork.target` (opus|supplier),
 * `artwork.supplierId`/`supplierName`, `artwork.handoverId`, `artwork.versionId`/`versionNumber`, `artwork.files[]`
 * {name, archiveFileId, path (privates Dateisystem), sha256, pageCount, distribution, answers, preview},
 * `artwork.downloadUrl` (nur Lieferant). Opus legt darauf den Job an (Q28).
 */
class ArtworkReleasedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.released';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
