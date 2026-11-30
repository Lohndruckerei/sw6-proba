<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Erinnerung an einen offenen Korrekturabzug (Q24, Mail per Flow): `artwork.reminderNumber`, `artwork.maxReminders`,
 * `artwork.approvalUrl` (derselbe Link wie in der ersten Mail), `artwork.approvalExpiresAt`, `artwork.message`.
 */
class ArtworkApprovalRemindedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.approval_reminded';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
