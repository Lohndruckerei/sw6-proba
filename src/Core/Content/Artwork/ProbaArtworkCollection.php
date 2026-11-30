<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Artwork;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProbaArtworkEntity>
 */
class ProbaArtworkCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProbaArtworkEntity::class;
    }
}
