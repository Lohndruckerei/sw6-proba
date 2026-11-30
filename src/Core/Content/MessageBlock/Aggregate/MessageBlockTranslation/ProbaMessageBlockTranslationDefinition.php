<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\MessageBlock\Aggregate\MessageBlockTranslation;

use Lohndruckerei\Proba\Core\Content\MessageBlock\ProbaMessageBlockDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityTranslationDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class ProbaMessageBlockTranslationDefinition extends EntityTranslationDefinition
{
    public const ENTITY_NAME = 'ld_proba_message_block_translation';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProbaMessageBlockTranslationEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProbaMessageBlockTranslationCollection::class;
    }

    protected function getParentDefinitionClass(): string
    {
        return ProbaMessageBlockDefinition::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new StringField('name', 'name'))->addFlags(new Required()),
            (new LongTextField('text', 'text'))->addFlags(new Required()),
        ]);
    }
}
