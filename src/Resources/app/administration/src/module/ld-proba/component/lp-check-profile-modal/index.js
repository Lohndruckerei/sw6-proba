import { CHECK_OPTIONS } from '../../constants';
import {
    DEFAULT_CONTOUR_NAMES, INK_DEFAULTS, MANUAL_ITEMS_MAX, MENSURA_ENTITIES, RESOLVER_DEFAULTS, defaultProfile,
    duplicateManualItems, hasAssignment, hasMensura, manualItemKey, mensuraCriteria, mensuraLabel, normalizeManualItems,
    profileRepository, sameAssignment,
} from '../../check-profiles';

/**
 * Prüfprofil anlegen bzw. bearbeiten (B9a): Grunddaten, Zuordnung (Kalkulation, Material aus Mensura, Daten-Option),
 * Druckdaten-Vorgaben. Leere Werte erben vom Standardprofil (Platzhalter zeigt den geerbten Wert).
 *
 * Standardprofil: Zuordnung gesperrt, nicht deaktivierbar. Warnungen vor dem Speichern („Trotzdem speichern“):
 * gleiche Zuordnung wie ein anderes aktives Profil, Profil ohne Zuordnung (greift nie), Hinweis-dpi unter Mindest-dpi.
 * Regeln je Prüfregel (B9b): lp-check-profile-rules; zusätzliche Warnung bei Fehler- unter Hinweisgrenze des Farbauftrags
 * und bei ausgeschalteter Lesbarkeitsprüfung.
 * Feste Punkte der Checkliste (Q48): lp-check-profile-items; Warnung bei doppelten Punkten und wenn zusammen mit dem
 * Standardprofil mehr als 20 Punkte wären. Gespeichert wird bereinigt (wie der Kern sie liest).
 */
export default {
    template: `
<sw-modal
    class="lp-check-profile-modal"
    :class="lddDesignClass"
    :title="$tc(isNew ? 'ld-proba.profiles.modal.titleCreate' : 'ld-proba.profiles.modal.titleEdit')"
    variant="large"
    @modal-close="$emit('close')"
>
    <mt-loader v-if="!profile" />
    <template v-else>
        <mt-banner v-if="profile.isDefault" variant="info">{{ $tc('ld-proba.profiles.modal.defaultHint') }}</mt-banner>

        <h3 class="lp-check-profile-modal__section">{{ $tc('ld-proba.profiles.modal.sectionBase') }}</h3>
        <mt-text-field
            v-model="profile.name"
            :label="$tc('ld-proba.profiles.field.name')"
            :help-text="$tc('ld-proba.profiles.field.nameHelp')"
            :placeholder="$tc('ld-proba.profiles.field.namePlaceholder')"
            :disabled="readOnly"
            :maxlength="255"
            required
        />
        <mt-textarea
            v-model="profile.description"
            :label="$tc('ld-proba.profiles.field.description')"
            :help-text="$tc('ld-proba.profiles.field.descriptionHelp')"
            :placeholder="$tc('ld-proba.profiles.field.descriptionPlaceholder')"
            :disabled="readOnly"
        />
        <mt-switch
            :model-value="profile.active !== false"
            :label="$tc('ld-proba.profiles.field.active')"
            :help-text="$tc(profile.isDefault ? 'ld-proba.profiles.field.activeDefaultHelp' : 'ld-proba.profiles.field.activeHelp')"
            :disabled="readOnly || profile.isDefault"
            @update:model-value="setValue('active', $event)"
        />

        <h3 class="lp-check-profile-modal__section">{{ $tc('ld-proba.profiles.modal.sectionAssignment') }}</h3>
        <p class="ldd-muted">{{ $tc(profile.isDefault ? 'ld-proba.profiles.modal.assignmentDefault' : 'ld-proba.profiles.modal.assignmentIntro') }}</p>
        <div class="lp-check-profile-modal__row">
            <template v-for="kind in ['calculation', 'material']" :key="kind">
                <sw-entity-single-select
                    v-if="mensura[kind]"
                    :entity="entities[kind]"
                    :value="profile[kind + 'Id'] || null"
                    :criteria="criteria[kind]"
                    :label-callback="label"
                    :label="$tc('ld-proba.profiles.field.' + kind)"
                    :help-text="$tc('ld-proba.profiles.field.' + kind + 'Help')"
                    :placeholder="$tc('ld-proba.profiles.field.anyPlaceholder')"
                    :disabled="readOnly || profile.isDefault || !canReadMensura[kind]"
                    show-clearable-button
                    @update:value="setValue(kind + 'Id', $event || null)"
                />
                <mt-text-field
                    v-else
                    :model-value="profile[kind + 'Id'] || ''"
                    :label="$tc('ld-proba.profiles.field.' + kind)"
                    :help-text="$tc('ld-proba.profiles.field.' + kind + 'IdHelp')"
                    :hint="$tc('ld-proba.profiles.mensuraMissing')"
                    :placeholder="$tc('ld-proba.profiles.field.idPlaceholder')"
                    :disabled="readOnly || profile.isDefault"
                    :error="idErrors[kind]"
                    @update:model-value="setId(kind, $event)"
                />
            </template>
            <sw-single-select
                :value="profile.checkOption || ''"
                :options="checkOptions"
                value-property="value"
                label-property="label"
                :label="$tc('ld-proba.profiles.field.checkOption')"
                :help-text="$tc('ld-proba.profiles.field.checkOptionHelp')"
                :disabled="readOnly || profile.isDefault"
                @update:value="setValue('checkOption', $event || null)"
            />
        </div>

        <h3 class="lp-check-profile-modal__section">{{ $tc('ld-proba.profiles.modal.sectionValues') }}</h3>
        <p class="ldd-muted">{{ $tc(profile.isDefault ? 'ld-proba.profiles.modal.valuesDefault' : 'ld-proba.profiles.modal.valuesIntro') }}</p>
        <div class="lp-check-profile-modal__row">
            <mt-number-field
                v-for="field in numberFields"
                :key="field.name"
                :model-value="profile[field.name] ?? null"
                :number-type="field.type"
                :step="field.step"
                :min="0"
                :max="field.max"
                :digits="field.type === 'float' ? 1 : 0"
                :label="$tc('ld-proba.profiles.field.' + field.name)"
                :help-text="$tc('ld-proba.profiles.field.' + field.name + 'Help')"
                :placeholder="inheritedPlaceholder(field.name)"
                :disabled="readOnly"
                @update:model-value="setValue(field.name, $event === '' || $event === undefined ? null : $event)"
            />
        </div>
        <mt-switch
            :model-value="!!profile.alwaysManual"
            :label="$tc('ld-proba.profiles.field.alwaysManual')"
            :help-text="$tc('ld-proba.profiles.field.alwaysManualHelp')"
            :disabled="readOnly"
            @update:model-value="setValue('alwaysManual', $event)"
        />
        <sw-multi-tag-select
            :value="profile.contourNames || []"
            :label="$tc('ld-proba.profiles.field.contourNames')"
            :help-text="$tc('ld-proba.profiles.field.contourNamesHelp')"
            :placeholder="$tc('ld-proba.profiles.field.contourNamesPlaceholder')"
            :disabled="readOnly"
            @update:value="setContourNames"
        />
        <p class="ldd-muted lp-check-profile-modal__hint">
            {{ $tc('ld-proba.profiles.field.contourNamesInherited', { names: inheritedContourNames }, 0) }}
        </p>

        <h3 class="lp-check-profile-modal__section">{{ $tc('ld-proba.profiles.modal.sectionItems') }}</h3>
        <p class="ldd-muted">{{ $tc(profile.isDefault ? 'ld-proba.profiles.modal.itemsDefault' : 'ld-proba.profiles.modal.itemsIntro') }}</p>
        <mt-banner variant="info" class="lp-check-profile-modal__items-hint">
            {{ $tc(profile.alwaysManual ? 'ld-proba.profiles.modal.itemsManualOn' : 'ld-proba.profiles.modal.itemsManualOff') }}
        </mt-banner>
        <lp-check-profile-items
            :value="profile.manualItems || null"
            :inherited="profile.isDefault ? null : (standard?.manualItems || null)"
            :disabled="readOnly"
            @update:value="setValue('manualItems', $event)"
        />

        <h3 class="lp-check-profile-modal__section">{{ $tc('ld-proba.profiles.modal.sectionRules') }}</h3>
        <p class="ldd-muted">{{ $tc(profile.isDefault ? 'ld-proba.profiles.modal.rulesDefault' : 'ld-proba.profiles.modal.rulesIntro') }}</p>
        <lp-check-profile-rules
            :value="profile.rules || null"
            :inherited="profile.isDefault ? null : (standard?.rules || null)"
            :is-default="!!profile.isDefault"
            :disabled="readOnly"
            @update:value="setValue('rules', $event)"
        />

        <mt-banner v-for="warning in warnings" :key="warning" variant="attention">{{ warning }}</mt-banner>
        <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>
    </template>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button
            v-if="!readOnly"
            variant="primary"
            size="small"
            :disabled="!canSave || saving"
            :is-loading="saving"
            @click="save"
        >
            {{ $tc(warnings.length ? 'ld-proba.profiles.modal.saveAnyway' : 'ld-proba.profiles.modal.save') }}
        </mt-button>
    </template>
</sw-modal>`,

    inject: ['acl'],

    mixins: [Shopware.Mixin.getByName('ldd-design'), Shopware.Mixin.getByName('notification')],

    emits: ['close', 'saved'],

    props: {
        /** null = neues Profil */
        profileId: { type: String, required: false, default: null },
    },

    data() {
        return {
            profile: null,
            standard: null,
            warnings: [],
            idErrors: { calculation: null, material: null },
            saving: false,
            error: null,
        };
    },

    computed: {
        isNew() {
            return !this.profileId;
        },

        readOnly() {
            return !this.acl.can('ld_proba.admin');
        },

        entities() {
            return MENSURA_ENTITIES;
        },

        mensura() {
            return { calculation: hasMensura('calculation'), material: hasMensura('material') };
        },

        canReadMensura() {
            return {
                calculation: this.acl.can(`${MENSURA_ENTITIES.calculation}:read`),
                material: this.acl.can(`${MENSURA_ENTITIES.material}:read`),
            };
        },

        criteria() {
            return { calculation: mensuraCriteria('calculation'), material: mensuraCriteria('material') };
        },

        checkOptions() {
            return [
                { value: '', label: this.$tc('ld-proba.profiles.checkOption.any') },
                ...CHECK_OPTIONS.map((value) => ({ value, label: this.$tc('ld-proba.queue.checkOption.' + value) })),
            ];
        },

        numberFields() {
            return [
                { name: 'bleedMm', type: 'float', step: 0.5, max: 100 },
                { name: 'safetyMm', type: 'float', step: 0.5, max: 100 },
                { name: 'minDpi', type: 'int', step: 1, max: 2400 },
                { name: 'warnDpi', type: 'int', step: 1, max: 2400 },
            ];
        },

        inheritedContourNames() {
            const names = this.standard && !this.profile?.isDefault && this.standard.contourNames?.length
                ? this.standard.contourNames
                : DEFAULT_CONTOUR_NAMES;

            return names.join(', ');
        },

        canSave() {
            return !!this.profile && (this.profile.name || '').trim() !== '' && !this.idErrors.calculation && !this.idErrors.material;
        },
    },

    async created() {
        try {
            this.standard = await defaultProfile();
            if (this.isNew) {
                const profile = profileRepository().create(Shopware.Context.api);
                Object.assign(profile, {
                    active: true, isDefault: false, alwaysManual: false, calculationId: null, materialId: null, checkOption: null,
                    bleedMm: null, safetyMm: null, minDpi: null, warnDpi: null, contourNames: null, rules: null, manualItems: null,
                });
                this.profile = profile;

                return;
            }
            this.profile = await profileRepository().get(this.profileId, Shopware.Context.api);
        } catch {
            this.error = this.$tc('ld-proba.profiles.loadError');
        }
    },

    methods: {
        label(item) {
            return mensuraLabel(item);
        },

        setValue(field, value) {
            this.profile[field] = value;
            this.warnings = [];
        },

        setId(kind, value) {
            const id = String(value || '').trim().toLowerCase().replace(/-/g, '');
            this.idErrors[kind] = id && !/^[0-9a-f]{32}$/.test(id) ? { detail: this.$tc('ld-proba.profiles.idInvalid') } : null;
            this.setValue(kind + 'Id', id || null);
        },

        setContourNames(names) {
            const clean = [...new Set((names || []).map((name) => String(name).trim().toLowerCase()).filter(Boolean))];
            this.setValue('contourNames', clean.length ? clean : null);
        },

        /** Platzhalter: geerbter Wert (Standardprofil, sonst Vorgabe des Kerns) */
        inheritedPlaceholder(field) {
            const inherited = !this.profile?.isDefault && this.standard?.[field] != null ? this.standard[field] : RESOLVER_DEFAULTS[field];
            const key = this.profile?.isDefault ? 'ld-proba.profiles.field.coreDefault' : 'ld-proba.profiles.field.inherited';

            return this.$tc(key, { value: inherited }, 0);
        },

        async collectWarnings() {
            const warnings = [];
            const p = this.profile;
            if (!p.isDefault && !hasAssignment(p)) {
                warnings.push(this.$tc('ld-proba.profiles.warn.noAssignment'));
            }
            if (!p.isDefault && p.active !== false && hasAssignment(p)) {
                const other = await sameAssignment(p);
                if (other) {
                    warnings.push(this.$tc('ld-proba.profiles.warn.sameAssignment', { name: other.name }, 0));
                }
            }
            const minDpi = p.minDpi ?? this.standard?.minDpi ?? RESOLVER_DEFAULTS.minDpi;
            const warnDpi = p.warnDpi ?? this.standard?.warnDpi ?? RESOLVER_DEFAULTS.warnDpi;
            if (warnDpi < minDpi) {
                warnings.push(this.$tc('ld-proba.profiles.warn.dpiOrder', { warnDpi, minDpi }, 0));
            }
            const ink = p.rules?.['color.total_ink'];
            if (ink && ink.enabled !== false) {
                const inherited = p.isDefault ? null : this.standard?.rules?.['color.total_ink'];
                const threshold = ink.threshold ?? inherited?.threshold ?? INK_DEFAULTS.threshold;
                const errorThreshold = ink.errorThreshold ?? inherited?.errorThreshold ?? INK_DEFAULTS.errorThreshold;
                if (errorThreshold < threshold) {
                    warnings.push(this.$tc('ld-proba.profiles.warn.inkOrder', { threshold, errorThreshold }, 0));
                }
            }
            if (p.rules?.['file.readable']?.enabled === false) {
                warnings.push(this.$tc('ld-proba.profiles.warn.readableOff'));
            }
            warnings.push(...this.itemWarnings());

            return warnings;
        },

        /** Doppelte feste Punkte (auch gegen das Standardprofil) und zu viele zusammen mit dem Standardprofil */
        itemWarnings() {
            const p = this.profile;
            const warnings = [];
            const duplicates = duplicateManualItems(p.manualItems);
            if (duplicates.length) {
                warnings.push(this.$tc('ld-proba.profiles.warn.itemsDuplicate', { items: duplicates.join(' · ') }, 0));
            }
            const own = normalizeManualItems(p.manualItems);
            const standard = p.isDefault ? [] : normalizeManualItems(this.standard?.manualItems);
            const standardKeys = new Set(standard.map(manualItemKey));
            const fromStandard = own.filter((text) => standardKeys.has(manualItemKey(text)));
            if (fromStandard.length) {
                warnings.push(this.$tc('ld-proba.profiles.warn.itemsInStandard', { items: fromStandard.join(' · ') }, 0));
            }
            const total = standard.length + own.length - fromStandard.length;
            if (standard.length && total > MANUAL_ITEMS_MAX) {
                warnings.push(this.$tc('ld-proba.profiles.warn.itemsTooMany', {
                    total, max: MANUAL_ITEMS_MAX, dropped: total - MANUAL_ITEMS_MAX,
                }, 0));
            }

            return warnings;
        },

        async save() {
            this.saving = true;
            this.error = null;
            try {
                if (!this.warnings.length) {
                    const warnings = await this.collectWarnings();
                    if (warnings.length) {
                        // erst zeigen, beim zweiten Klick („Trotzdem speichern“) speichern
                        this.warnings = warnings;

                        return;
                    }
                }
                if (this.profile.isDefault) {
                    this.profile.active = true;
                }
                // feste Punkte bereinigt speichern (wie der Kern sie liest)
                const items = normalizeManualItems(this.profile.manualItems);
                this.profile.manualItems = items.length ? items : null;
                await profileRepository().save(this.profile, Shopware.Context.api);
                this.createNotificationSuccess({ message: this.$tc('ld-proba.profiles.saved', { name: this.profile.name }, 0) });
                this.$emit('saved');
            } catch (error) {
                const first = error?.response?.data?.errors?.[0];
                this.error = first?.detail || this.$tc('ld-proba.profiles.saveError');
            } finally {
                this.saving = false;
            }
        },
    },
};
