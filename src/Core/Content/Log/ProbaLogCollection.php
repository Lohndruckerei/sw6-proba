<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Log;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProbaLogEntity>
 */
class ProbaLogCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProbaLogEntity::class;
    }
}
