<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Acknowledgement;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProbaAcknowledgementEntity>
 */
class ProbaAcknowledgementCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProbaAcknowledgementEntity::class;
    }
}
