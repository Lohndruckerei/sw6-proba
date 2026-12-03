<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Event\Flow;

/**
 * Nachbestellung: Proba hat die freigegebene Version der Quellposition übernommen (KONZEPT Q49, INTEGRATION.md).
 * `artwork`: id, status, lineItemId, lineItemLabel, orderId, versionId, versionNumber, fileName, archiveFileId (vorerst
 * null), `reuse` {sourceOrderId, sourceOrderNumber, sourceLineItemId, sourceArtworkId, sourceVersionId,
 * sourceVersionNumber, sameTarget, changed[]}, portalEventId, actorType, actor, occurredAt. Danach folgt
 * `proba.artwork.status_changed` mit reason `reorder_reused`.
 */
class ArtworkReusedEvent extends AbstractArtworkFlowEvent
{
    public const EVENT_NAME = 'proba.artwork.reused';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
