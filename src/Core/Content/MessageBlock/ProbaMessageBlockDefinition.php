<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\MessageBlock;

use Lohndruckerei\Proba\Core\Content\MessageBlock\Aggregate\MessageBlockTranslation\ProbaMessageBlockTranslationDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslatedField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslationsAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Textbaustein für Fehlermeldungen und Rückfragen (W3), übersetzbar. ruleKey verknüpft ihn mit einer Prüfregel,
 * damit der Arbeitsplatz ihn bei diesem Fehler vorschlägt.
 */
class ProbaMessageBlockDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_proba_message_block';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProbaMessageBlockEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProbaMessageBlockCollection::class;
    }

    public function getDefaults(): array
    {
        return ['active' => true, 'position' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('key', 'key', 64))->addFlags(new Required()),
            new StringField('rule_key', 'ruleKey', 64),
            new IntField('position', 'position'),
            new BoolField('active', 'active'),
            new TranslatedField('name'),
            new TranslatedField('text'),
            (new TranslationsAssociationField(ProbaMessageBlockTranslationDefinition::class, 'ld_proba_message_block_id'))->addFlags(new Required()),
        ]);
    }
}
