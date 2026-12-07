<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\ArtworkFile;

use Lohndruckerei\Proba\Core\Content\Acknowledgement\ProbaAcknowledgementDefinition;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkDefinition;
use Lohndruckerei\Proba\Core\Content\CheckItem\ProbaCheckItemDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Version der Druckdaten einer Position. Nur die Version mit Status current lässt sich prüfen, freigeben oder übergeben.
 */
class ProbaArtworkFileDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_proba_artwork_file';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProbaArtworkFileEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProbaArtworkFileCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('artwork_id', 'artworkId', ProbaArtworkDefinition::class))->addFlags(new Required()),
            (new IntField('version_number', 'versionNumber', 0))->addFlags(new Required()), // fortlaufend ab 1
            (new StringField('status', 'status', 16))->addFlags(new Required()), // ArtworkFileStatus
            (new StringField('source', 'source', 16))->addFlags(new Required()), // ArtworkFileSource
            new IdField('upload_id', 'uploadId'), // ursprünglicher Upload
            new IdField('customer_id', 'customerId'),
            new IdField('user_id', 'userId'), // Mitarbeiter, der hochgeladen hat
            (new StringField('file_name', 'fileName', 255))->addFlags(new Required()),
            (new IntField('size', 'size', 0))->addFlags(new Required()), // Bytes
            new StringField('mime_type', 'mimeType', 255),
            new StringField('sha256', 'sha256', 64),
            new StringField('type', 'type', 16),
            new StringField('storage_path', 'storagePath', 500),
            new IntField('page_count', 'pageCount', 0),
            new StringField('color_space', 'colorSpace', 16),
            new JsonField('analysis', 'analysis'),
            new JsonField('quick_check', 'quickCheck'),
            new StringField('quick_check_status', 'quickCheckStatus', 16),
            new JsonField('report', 'report'), // Prüfbericht der Tiefenprüfung
            new JsonField('distribution', 'distribution'), // Stück je Seite
            new JsonField('answers', 'answers'), // Antworten auf Fragen zu den Seiten (z. B. pages.sides: back_same)
            new JsonField('parts', 'parts'), // Teile a, b … einer zusammengeführten Version (Store-API 0.9), null = eine Datei
            new StringField('note', 'note', 500), // z. B. „korrigiert in PitStop“
            new DateTimeField('superseded_at', 'supersededAt'),
            new DateTimeField('checked_at', 'checkedAt'), // Prüfung abgeschlossen (Admin-API 0.13)
            new DateTimeField('approved_at', 'approvedAt'), // zum Druck freigegeben
            new StringField('approved_by', 'approvedBy', 16), // customer, staff, automatic
            new DateTimeField('handed_over_at', 'handedOverAt'), // erste Übergabe
            new ManyToOneAssociationField('artwork', 'artwork_id', ProbaArtworkDefinition::class, 'id', false),
            (new OneToManyAssociationField('checkItems', ProbaCheckItemDefinition::class, 'artwork_file_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('acknowledgements', ProbaAcknowledgementDefinition::class, 'artwork_file_id'))->addFlags(new CascadeDelete()),
        ]);
    }
}
