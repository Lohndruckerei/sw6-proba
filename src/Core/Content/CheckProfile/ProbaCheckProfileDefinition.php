<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\CheckProfile;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Prüfprofil: alle Druckdaten-Vorgaben an einer Stelle (PRUEFREGELN 1). Das spezifischere Profil gewinnt: Kalkulation + Material vor Material vor Standard.
 */
class ProbaCheckProfileDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_proba_check_profile';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProbaCheckProfileEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProbaCheckProfileCollection::class;
    }

    public function getDefaults(): array
    {
        return ['active' => true, 'isDefault' => false, 'alwaysManual' => false];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('name', 'name', 255))->addFlags(new Required()),
            new LongTextField('description', 'description'),
            new BoolField('active', 'active'),
            new BoolField('is_default', 'isDefault'), // Standardprofil, wenn nichts zugeordnet ist
            new IdField('calculation_id', 'calculationId'), // Mensura-Kalkulation (lose)
            new IdField('material_id', 'materialId'), // Mensura-Material (lose)
            new StringField('check_option', 'checkOption', 16), // CheckOption, null = alle
            new FloatField('bleed_mm', 'bleedMm'), // Beschnitt je Seite in mm, null = vom Standardprofil
            new FloatField('safety_mm', 'safetyMm'), // Sicherheitsabstand vom Endformat nach innen in mm (Store-API 0.4)
            new BoolField('always_manual', 'alwaysManual'), // immer manuell prüfen (z. B. Roll-up, Q17)
            new IntField('min_dpi', 'minDpi', 0), // darunter Hinweis mit Kundenfreigabe
            new IntField('warn_dpi', 'warnDpi', 0), // darunter Hinweis
            new JsonField('contour_names', 'contourNames'), // Namen der Schneidkontur
            new JsonField('rules', 'rules'), // je Regel-Schlüssel: enabled, severity, threshold
            new JsonField('manual_items', 'manualItems'), // manuelle Punkte der Checkliste
        ]);
    }
}
