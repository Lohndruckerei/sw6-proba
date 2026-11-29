<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\CheckProfile;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProbaCheckProfileEntity>
 */
class ProbaCheckProfileCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProbaCheckProfileEntity::class;
    }
}
