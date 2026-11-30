<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Extension;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityExtension;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Rückverweis ldProbaArtworks an der Bestellposition (nur lesend; höchstens ein Eintrag je Position).
 */
class OrderLineItemExtension extends EntityExtension
{
    public function getEntityName(): string
    {
        return 'order_line_item';
    }

    public function extendFields(FieldCollection $collection): void
    {
        $collection->add(new OneToManyAssociationField('ldProbaArtworks', ProbaArtworkDefinition::class, 'order_line_item_id'));
    }
}
