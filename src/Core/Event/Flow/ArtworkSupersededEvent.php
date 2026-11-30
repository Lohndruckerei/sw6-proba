<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Eine neue Version hat die bisherige ersetzt (Kunde über Link/Portal oder Mitarbeiter). artwork enthält
 * versionNumber und previousVersionNumber. Opus/LieferLotse prüfen, ob die alte Version schon verwendet wird.
 */
class ArtworkSupersededEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.superseded';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
