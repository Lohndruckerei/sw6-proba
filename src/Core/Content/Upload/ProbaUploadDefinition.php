<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Upload;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Upload vor der Bestellung (KONZEPT 3.1). Gehört zum Kontext-Token bzw. Kunden, bis er beim Bestellabschluss als Version übernommen wird.
 */
class ProbaUploadDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_proba_upload';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProbaUploadEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProbaUploadCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            new IdField('sales_channel_id', 'salesChannelId'), // Verkaufskanal (lose)
            new StringField('context_token', 'contextToken', 255), // Kontext-Token des Warenkorbs
            new IdField('customer_id', 'customerId'), // Kunde (lose), wenn angemeldet
            (new StringField('file_name', 'fileName', 255))->addFlags(new Required()),
            (new IntField('size', 'size', 0))->addFlags(new Required()), // Bytes
            new StringField('mime_type', 'mimeType', 255),
            new StringField('sha256', 'sha256', 64),
            new StringField('type', 'type', 16), // am Inhalt erkannt: pdf, ai, eps, jpg, png, tiff, psd, other
            (new StringField('state', 'state', 16))->addFlags(new Required()), // UploadState
            (new IntField('chunk_size', 'chunkSize', 0))->addFlags(new Required()), // Bytes je Teilstück
            (new IntField('chunk_count', 'chunkCount', 0))->addFlags(new Required()),
            new JsonField('chunks_received', 'chunksReceived'), // Liste empfangener Indizes
            new StringField('storage_path', 'storagePath', 500), // Pfad im privaten Dateisystem
            new StringField('check_option', 'checkOption', 16), // CheckOption
            new IntField('page_count', 'pageCount', 0),
            new StringField('color_space', 'colorSpace', 16), // cmyk, rgb, gray, mixed, unknown
            new JsonField('analysis', 'analysis'), // Kopfdaten: pageList, spotColors, cutContour, preview, pages
            new JsonField('quick_check', 'quickCheck'), // Schnellprüfung: status, results (Vertrag upload.schema.json)
            new StringField('quick_check_status', 'quickCheckStatus', 16), // schlechtestes Einzelergebnis
            new IdField('artwork_file_id', 'artworkFileId'), // Version, in die der Upload übernommen wurde
            new DateTimeField('expires_at', 'expiresAt'), // nicht bestellte Uploads werden danach gelöscht
        ]);
    }
}
