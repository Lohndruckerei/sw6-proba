<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Rückfrage an den Kunden ohne neue Daten. artwork enthält message (Text) für die Mailvorlage.
 */
class ArtworkQuestionEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.question';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
