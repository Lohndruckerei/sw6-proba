<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Approval;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProbaApprovalEntity>
 */
class ProbaApprovalCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProbaApprovalEntity::class;
    }
}
