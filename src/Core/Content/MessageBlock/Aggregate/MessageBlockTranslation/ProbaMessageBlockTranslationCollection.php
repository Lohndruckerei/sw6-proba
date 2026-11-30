<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\MessageBlock\Aggregate\MessageBlockTranslation;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProbaMessageBlockTranslationEntity>
 */
class ProbaMessageBlockTranslationCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProbaMessageBlockTranslationEntity::class;
    }
}
