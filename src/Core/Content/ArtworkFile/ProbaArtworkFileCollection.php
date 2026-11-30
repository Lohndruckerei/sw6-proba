<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\ArtworkFile;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProbaArtworkFileEntity>
 */
class ProbaArtworkFileCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProbaArtworkFileEntity::class;
    }
}
