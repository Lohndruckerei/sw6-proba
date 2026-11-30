<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Acknowledgement;

use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Kundenfreigabe eines Hinweises (KONZEPT S9): Version bzw. Upload, Regel, Wortlaut, Zeitpunkt, IP, Quelle.
 */
class ProbaAcknowledgementDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_proba_acknowledgement';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProbaAcknowledgementEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProbaAcknowledgementCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            new IdField('upload_id', 'uploadId'), // vor der Bestellung
            new FkField('artwork_file_id', 'artworkFileId', ProbaArtworkFileDefinition::class), // nach der Bestellung bzw. übernommen
            (new StringField('rule_key', 'ruleKey', 64))->addFlags(new Required()), // z. B. color.space
            (new LongTextField('wording', 'wording'))->addFlags(new Required()), // Wortlaut, den der Kunde bestätigt hat
            (new StringField('source', 'source', 16))->addFlags(new Required()), // AcknowledgementSource
            new IdField('customer_id', 'customerId'),
            new StringField('ip_address', 'ipAddress', 45),
            (new DateTimeField('acknowledged_at', 'acknowledgedAt'))->addFlags(new Required()),
            new ManyToOneAssociationField('artworkFile', 'artwork_file_id', ProbaArtworkFileDefinition::class, 'id', false),
        ]);
    }
}
