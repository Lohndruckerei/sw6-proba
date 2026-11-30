<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Message;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Kommunikation je Position (W2, K1): Fehlermeldung, Rückfrage, Antwort, Notiz. Für den Link „Neue Daten hochladen“ wird nur der SHA-256 des Tokens gespeichert.
 */
class ProbaMessageDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_proba_message';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProbaMessageEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProbaMessageCollection::class;
    }

    public function getDefaults(): array
    {
        return ['notifyCustomer' => false];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('artwork_id', 'artworkId', ProbaArtworkDefinition::class))->addFlags(new Required()),
            new IdField('artwork_file_id', 'artworkFileId'), // Version, auf die sich die Nachricht bezieht
            (new StringField('direction', 'direction', 16))->addFlags(new Required()), // MessageDirection
            (new StringField('kind', 'kind', 32))->addFlags(new Required()), // MessageKind
            (new LongTextField('text', 'text'))->addFlags(new Required()),
            new JsonField('block_keys', 'blockKeys'), // verwendete Textbausteine
            new BoolField('notify_customer', 'notifyCustomer'), // per Mail an den Kunden
            new StringField('link_token_hash', 'linkTokenHash', 64), // SHA-256 des Link-Tokens
            new DateTimeField('link_expires_at', 'linkExpiresAt'),
            new DateTimeField('link_used_at', 'linkUsedAt'),
            new IdField('user_id', 'userId'),
            new IdField('customer_id', 'customerId'),
            new StringField('author_name', 'authorName', 255),
            new ManyToOneAssociationField('artwork', 'artwork_id', ProbaArtworkDefinition::class, 'id', false),
        ]);
    }
}
