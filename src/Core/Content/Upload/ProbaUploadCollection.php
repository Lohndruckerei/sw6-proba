<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Upload;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProbaUploadEntity>
 */
class ProbaUploadCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProbaUploadEntity::class;
    }
}
