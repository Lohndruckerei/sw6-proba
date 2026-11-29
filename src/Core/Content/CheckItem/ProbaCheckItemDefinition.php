<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\CheckItem;

use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Punkt der Checkliste einer Version (PRUEFREGELN 4): Regel, Ergebnis, Herkunft, abgehakt von wem und wann.
 */
class ProbaCheckItemDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_proba_check_item';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProbaCheckItemEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProbaCheckItemCollection::class;
    }

    public function getDefaults(): array
    {
        return ['manual' => false, 'done' => false, 'position' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('artwork_file_id', 'artworkFileId', ProbaArtworkFileDefinition::class))->addFlags(new Required()),
            (new StringField('rule_key', 'ruleKey', 64))->addFlags(new Required()),
            (new StringField('result', 'result', 16))->addFlags(new Required()), // CheckResult
            (new StringField('origin', 'origin', 16))->addFlags(new Required()), // CheckOrigin
            new BoolField('manual', 'manual'), // manueller Punkt aus dem Profil
            new StringField('message', 'message', 1000),
            new JsonField('value', 'value'), // gemessener Wert; einzelne Werte als {"value": …}
            new JsonField('expected', 'expected'), // Sollwert; einzelne Werte als {"value": …}
            new BoolField('done', 'done'),
            new IdField('done_by_user_id', 'doneByUserId'),
            new DateTimeField('done_at', 'doneAt'),
            new StringField('note', 'note', 1000),
            new IntField('position', 'position', 0),
            new ManyToOneAssociationField('artworkFile', 'artwork_file_id', ProbaArtworkFileDefinition::class, 'id', false),
        ]);
    }
}
