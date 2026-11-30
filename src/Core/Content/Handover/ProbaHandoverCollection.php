<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Handover;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProbaHandoverEntity>
 */
class ProbaHandoverCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProbaHandoverEntity::class;
    }
}
