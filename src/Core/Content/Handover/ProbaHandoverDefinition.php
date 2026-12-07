<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Handover;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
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
 * Übergabe je Position und Version (uebergabe.md 6.): Ziel (opus/supplier), Lieferant (lose), Weg, Paket, Link,
 * Ergebnis des Versands, gesendet/abgerufen, ersetzt durch.
 */
class ProbaHandoverDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_proba_handover';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProbaHandoverEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProbaHandoverCollection::class;
    }

    public function getDefaults(): array
    {
        return ['downloadCount' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('artwork_id', 'artworkId', ProbaArtworkDefinition::class))->addFlags(new Required()),
            (new IdField('artwork_file_id', 'artworkFileId'))->addFlags(new Required()), // übergebene Version
            (new StringField('target', 'target', 16))->addFlags(new Required()), // HandoverRules::TARGET_*
            new IdField('supplier_id', 'supplierId'), // LieferLotse-Lieferant, lose
            new StringField('supplier_name', 'supplierName', 255),
            new StringField('target_source', 'targetSource', 16), // ordo, lieferlotse, staff, fallback
            new IdField('interface_id', 'interfaceId'), // Schnittstelle artwork_out im LieferLotse
            (new StringField('channel', 'channel', 32))->addFlags(new Required()), // event, mail, sftp, ftp, portal, manual
            new JsonField('files', 'files'), // [{name, path, sha256, size, mimeType, kind, archiveFileId, part, internalName, pageCount, uploadId}]
            new StringField('file_mode', 'fileMode', 8), // Übergabe 1.8: merged | parts | null (eine Datei)
            new JsonField('job_sheet', 'jobSheet'), // Auftragsblatt: {documentId, documentNumber, deepLinkCode, fileName, error}
            new StringField('link_token_hash', 'linkTokenHash', 64),
            new StringField('link_token', 'linkToken', 255), // verschlüsselt (TokenVault), für den Link in der Akte
            new DateTimeField('link_expires_at', 'linkExpiresAt'),
            (new StringField('status', 'status', 16))->addFlags(new Required()), // HandoverRules::STATUS_*
            new JsonField('result', 'result'), // TransportResult des LieferLotse bzw. Hinweis
            new DateTimeField('sent_at', 'sentAt'),
            new DateTimeField('downloaded_at', 'downloadedAt'),
            new IntField('download_count', 'downloadCount', 0),
            new DateTimeField('superseded_at', 'supersededAt'),
            new IdField('superseded_by_id', 'supersededById'),
            new IdField('user_id', 'userId'),
            new ManyToOneAssociationField('artwork', 'artwork_id', ProbaArtworkDefinition::class, 'id', false),
        ]);
    }
}
