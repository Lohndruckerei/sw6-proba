<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Log;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Protokoll aller Status- und Datenänderungen (wer bzw. Automatik, wann, Grund).
 */
class ProbaLogDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_proba_log';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProbaLogEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProbaLogCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            new FkField('artwork_id', 'artworkId', ProbaArtworkDefinition::class),
            new IdField('artwork_file_id', 'artworkFileId'),
            new IdField('upload_id', 'uploadId'),
            (new StringField('action', 'action', 64))->addFlags(new Required()), // z. B. status, delivery, file.added
            new JsonField('old_value', 'oldValue'),
            new JsonField('new_value', 'newValue'),
            new StringField('reason', 'reason', 1000),
            (new StringField('actor_type', 'actorType', 16))->addFlags(new Required()), // LogActor
            new IdField('user_id', 'userId'),
            new IdField('customer_id', 'customerId'),
            new StringField('actor_name', 'actorName', 255),
            new ManyToOneAssociationField('artwork', 'artwork_id', ProbaArtworkDefinition::class, 'id', false),
        ]);
    }
}
