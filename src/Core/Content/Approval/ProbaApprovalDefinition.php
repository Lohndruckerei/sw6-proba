<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Approval;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Korrekturabzug zur Druckfreigabe (K2, Store-API 0.5): Link-Token (nur SHA-256), Version, Entscheidung mit
 * Zeitpunkt, IP, Wortlaut, Name und Kommentar.
 */
class ProbaApprovalDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_proba_approval';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProbaApprovalEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProbaApprovalCollection::class;
    }

    public function getDefaults(): array
    {
        return ['reminderCount' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('artwork_id', 'artworkId', ProbaArtworkDefinition::class))->addFlags(new Required()),
            (new IdField('artwork_file_id', 'artworkFileId'))->addFlags(new Required()), // Version des Korrekturabzugs
            new IdField('message_id', 'messageId'), // Begleittext (ld_proba_message, kind approval_request)
            (new StringField('token_hash', 'tokenHash', 64))->addFlags(new Required()),
            new StringField('link_token', 'linkToken', 255), // verschlüsselt (TokenVault), derselbe Link in der Erinnerung
            (new DateTimeField('expires_at', 'expiresAt'))->addFlags(new Required()),
            new IntField('reminder_count', 'reminderCount', 0),
            new DateTimeField('last_reminder_at', 'lastReminderAt'),
            new DateTimeField('reminders_stopped_at', 'remindersStoppedAt'), // nach der dritten Erinnerung (Kundenservice)
            new DateTimeField('expired_notified_at', 'expiredNotifiedAt'), // proba.artwork.approval_expired gesendet
            new StringField('result', 'result', 16), // ApprovalResult
            new DateTimeField('decided_at', 'decidedAt'),
            new DateTimeField('superseded_at', 'supersededAt'),
            new LongTextField('approval_text', 'approvalText'), // Wortlaut, den der Kunde bestätigt hat
            new StringField('approval_text_hash', 'approvalTextHash', 64),
            new StringField('name', 'name', 255),
            new LongTextField('comment', 'comment'),
            new StringField('ip_address', 'ipAddress', 45),
            new IdField('new_file_id', 'newFileId'), // neue Version, die mit der Ablehnung kam
            new IdField('customer_id', 'customerId'),
            new IdField('user_id', 'userId'), // Mitarbeiter, der den Korrekturabzug gesendet hat
            new ManyToOneAssociationField('artwork', 'artwork_id', ProbaArtworkDefinition::class, 'id', false),
        ]);
    }
}
