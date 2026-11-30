<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Message;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProbaMessageEntity>
 */
class ProbaMessageCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProbaMessageEntity::class;
    }
}
