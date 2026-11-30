<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\CheckItem;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProbaCheckItemEntity>
 */
class ProbaCheckItemCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProbaCheckItemEntity::class;
    }
}
