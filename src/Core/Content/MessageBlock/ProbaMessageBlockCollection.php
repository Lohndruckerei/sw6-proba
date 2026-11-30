<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\MessageBlock;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProbaMessageBlockEntity>
 */
class ProbaMessageBlockCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProbaMessageBlockEntity::class;
    }
}
