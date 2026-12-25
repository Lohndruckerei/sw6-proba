<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Artwork;

use Lohndruckerei\Proba\Core\Content\Approval\ProbaApprovalDefinition;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileDefinition;
use Lohndruckerei\Proba\Core\Content\Handover\ProbaHandoverDefinition;
use Lohndruckerei\Proba\Core\Content\Log\ProbaLogDefinition;
use Lohndruckerei\Proba\Core\Content\Message\ProbaMessageDefinition;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemDefinition;
use Shopware\Core\Checkout\Order\OrderDefinition;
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
use Shopware\Core\Framework\DataAbstractionLayer\Field\ReferenceVersionField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Druckdaten je Bestellposition (KONZEPT 3.3).
 */
class ProbaArtworkDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_proba_artwork';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProbaArtworkEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProbaArtworkCollection::class;
    }

    public function getDefaults(): array
    {
        return ['reminderCount' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('order_id', 'orderId', OrderDefinition::class))->addFlags(new Required()),
            (new ReferenceVersionField(OrderDefinition::class))->addFlags(new Required()),
            (new FkField('order_line_item_id', 'orderLineItemId', OrderLineItemDefinition::class))->addFlags(new Required()),
            (new ReferenceVersionField(OrderLineItemDefinition::class))->addFlags(new Required()),
            new StringField('base_number', 'baseNumber', 64), // Grundnummer „270001 - 1“ (Nummernschema, Store-API 0.9)
            (new StringField('status', 'status', 32))->addFlags(new Required()), // ArtworkStatus
            new StringField('delivery', 'delivery', 16), // DeliveryType
            new StringField('external_channel', 'externalChannel', 16), // wetransfer, mail, link, other
            new StringField('external_note', 'externalNote', 500),
            new StringField('check_option', 'checkOption', 16), // CheckOption
            new IdField('check_profile_id', 'checkProfileId'), // Prüfprofil (ab Schritt 2)
            new FkField('current_file_id', 'currentFileId', ProbaArtworkFileDefinition::class), // aktuelle Version
            new StringField('cut_contour_color', 'cutContourColor', 255),
            new JsonField('target', 'target'), // Sollwerte aus der Konfiguration (Schnappschuss)
            new JsonField('reuse', 'reuse'), // Nachbestellung: Herkunft übernommener Druckdaten bzw. withoutData (Q49)
            new JsonField('production_return', 'productionReturn'), // Zurück aus der Produktion (Q50, Opus 0.8)
            new JsonField('external_request', 'externalRequest'), // Anfrage an die Datenprüfung von außen (Ordo 1.22, 5.13.5)
            new JsonField('move_state', 'moveState'), // In die Datenprüfung verschoben (Ordo 1.52, 5.34)
            new JsonField('payment_hold', 'paymentHold'), // Zahlungstor (Q51, Admin-API 0.12, Ordo E30)
            new DateTimeField('received_at', 'receivedAt'), // Daten eingegangen am
            new IntField('reminder_count', 'reminderCount', 0),
            new DateTimeField('last_reminder_at', 'lastReminderAt'),
            new DateTimeField('reminders_stopped_at', 'remindersStoppedAt'), // nach drei Erinnerungen an den Kundenservice übergeben
            new ManyToOneAssociationField('order', 'order_id', OrderDefinition::class, 'id', false),
            new ManyToOneAssociationField('orderLineItem', 'order_line_item_id', OrderLineItemDefinition::class, 'id', false),
            new ManyToOneAssociationField('currentFile', 'current_file_id', ProbaArtworkFileDefinition::class, 'id', false),
            (new OneToManyAssociationField('files', ProbaArtworkFileDefinition::class, 'artwork_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('logs', ProbaLogDefinition::class, 'artwork_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('messages', ProbaMessageDefinition::class, 'artwork_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('approvals', ProbaApprovalDefinition::class, 'artwork_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('handovers', ProbaHandoverDefinition::class, 'artwork_id'))->addFlags(new CascadeDelete()),
        ]);
    }
}
