<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Fehlermeldung an den Kunden: neue Daten nötig. artwork enthält message (Text) und uploadUrl (Link „Neue Daten hochladen“, signiert, linkExpiresAt) für die Mailvorlage.
 */
class ArtworkRejectedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.rejected';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
