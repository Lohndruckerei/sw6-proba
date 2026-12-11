import { BLOCK_KEY_PATTERN, RULE_KEYS } from '../../constants';
import { blockRepository, keyFromName, keyTaken, otherActiveForRule } from '../../message-blocks';

/**
 * Textbaustein anlegen bzw. bearbeiten (B8). Name und Text sind übersetzbar und werden in der Inhaltssprache
 * gespeichert (Sprachumschalter der Seite); anlegen nur in der Standardsprache (Shopware-Regel für Übersetzungen).
 *
 * Der Schlüssel ist nach dem Anlegen fest: Der Arbeitsplatz sendet beim Absenden nur Schlüssel, und offene
 * Dialoge halten sie. Wer einen Baustein deaktiviert oder seine Regel ändert, wird gewarnt, wenn danach keine
 * aktive Vorauswahl für diese Regel mehr übrig bleibt („Trotzdem speichern“).
 */
export default {
    template: `
<sw-modal
    class="lp-message-block-modal"
    :class="lddDesignClass"
    :title="$tc(isNew ? 'ld-proba.blocks.modal.titleCreate' : 'ld-proba.blocks.modal.titleEdit')"
    variant="default"
    @modal-close="$emit('close')"
>
    <mt-loader v-if="!block" />
    <template v-else>
        <mt-banner v-if="!isSystemLanguage" variant="info">{{ $tc('ld-proba.blocks.modal.languageHint') }}</mt-banner>

        <mt-text-field
            v-model="block.name"
            :label="$tc('ld-proba.blocks.field.name')"
            :help-text="$tc('ld-proba.blocks.field.nameHelp')"
            :placeholder="block.translated?.name || $tc('ld-proba.blocks.field.namePlaceholder')"
            :disabled="readOnly"
            :maxlength="255"
            required
            @update:model-value="onNameChange"
        />

        <mt-textarea
            v-model="block.text"
            :label="$tc('ld-proba.blocks.field.text')"
            :help-text="$tc('ld-proba.blocks.field.textHelp')"
            :placeholder="block.translated?.text || $tc('ld-proba.blocks.field.textPlaceholder')"
            :disabled="readOnly"
            :maxlength="5000"
            required
        />

        <div class="lp-message-block-modal__row">
            <mt-text-field
                :model-value="block.key"
                :label="$tc('ld-proba.blocks.field.key')"
                :help-text="$tc(isNew ? 'ld-proba.blocks.field.keyHelp' : 'ld-proba.blocks.field.keyFixedHelp')"
                :placeholder="$tc('ld-proba.blocks.field.keyPlaceholder')"
                :disabled="!isNew || readOnly"
                :error="keyError"
                :maxlength="64"
                required
                @update:model-value="onKeyChange"
            />

            <sw-single-select
                :value="block.ruleKey || ''"
                :options="ruleOptions"
                value-property="value"
                label-property="label"
                :label="$tc('ld-proba.blocks.field.ruleKey')"
                :help-text="$tc('ld-proba.blocks.field.ruleKeyHelp')"
                :disabled="readOnly"
                @update:value="onRuleChange"
            />
        </div>

        <div class="lp-message-block-modal__row">
            <mt-number-field
                :model-value="block.position"
                number-type="int"
                :min="0"
                :max="100000"
                :label="$tc('ld-proba.blocks.field.position')"
                :help-text="$tc('ld-proba.blocks.field.positionHelp')"
                :disabled="readOnly"
                @update:model-value="block.position = $event ?? 0"
            />

            <mt-switch
                :model-value="block.active !== false"
                :label="$tc('ld-proba.blocks.field.active')"
                :help-text="$tc('ld-proba.blocks.field.activeHelp')"
                :disabled="readOnly"
                @update:model-value="onActiveChange"
            />
        </div>

        <mt-banner v-if="lastForRule" variant="attention">
            {{ $tc('ld-proba.blocks.lastForRuleSave', { rule: lastForRule }, 0) }}
        </mt-banner>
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
            {{ $tc(lastForRule ? 'ld-proba.blocks.modal.saveAnyway' : 'ld-proba.blocks.modal.save') }}
        </mt-button>
    </template>
</sw-modal>`,

    inject: ['acl'],

    mixins: [Shopware.Mixin.getByName('ldd-design'), Shopware.Mixin.getByName('notification')],

    emits: ['close', 'saved'],

    props: {
        /** null = neuen Baustein anlegen */
        blockId: { type: String, required: false, default: null },
    },

    data() {
        return {
            block: null,
            original: { active: true, ruleKey: null },
            keyEdited: false,
            keyError: null,
            lastForRule: null,
            saving: false,
            error: null,
        };
    },

    computed: {
        isNew() {
            return !this.blockId;
        },

        readOnly() {
            return !this.acl.can('ld_proba.admin');
        },

        isSystemLanguage() {
            return Shopware.Context.api.languageId === Shopware.Context.api.systemLanguageId;
        },

        ruleOptions() {
            const keys = [...RULE_KEYS];
            if (this.block?.ruleKey && !keys.includes(this.block.ruleKey)) {
                keys.push(this.block.ruleKey);
            }

            return [
                { value: '', label: this.$tc('ld-proba.blocks.noRule') },
                ...keys.map((key) => ({ value: key, label: key })),
            ];
        },

        canSave() {
            if (!this.block) {
                return false;
            }
            const name = (this.block.name || this.block.translated?.name || '').trim();
            const text = (this.block.text || this.block.translated?.text || '').trim();

            return name !== '' && text !== '' && BLOCK_KEY_PATTERN.test(this.block.key || '');
        },
    },

    async created() {
        const repository = blockRepository();
        if (this.isNew) {
            const block = repository.create(Shopware.Context.api);
            block.active = true;
            block.position = 100;
            block.ruleKey = null;
            this.block = block;

            return;
        }
        try {
            this.block = await repository.get(this.blockId, Shopware.Context.api);
            this.original = { active: this.block.active !== false, ruleKey: this.block.ruleKey || null };
        } catch {
            this.error = this.$tc('ld-proba.blocks.loadError');
        }
    },

    methods: {
        onNameChange(name) {
            if (this.isNew && !this.keyEdited) {
                this.block.key = keyFromName(name);
            }
        },

        onKeyChange(key) {
            this.keyEdited = true;
            this.block.key = String(key || '').trim().toLowerCase();
            this.keyError = null;
        },

        onRuleChange(value) {
            this.block.ruleKey = value || null;
            this.lastForRule = null;
        },

        onActiveChange(value) {
            this.block.active = value;
            this.lastForRule = null;
        },

        /** Bleibt nach dem Speichern für die bisherige Regel kein aktiver Baustein übrig? */
        async removesLastForRule() {
            const rule = this.original.ruleKey;
            if (this.isNew || !rule || !this.original.active) {
                return null;
            }
            const stillCovers = this.block.active !== false && (this.block.ruleKey || null) === rule;
            if (stillCovers) {
                return null;
            }

            return (await otherActiveForRule(rule, this.blockId)) === 0 ? rule : null;
        },

        async save() {
            this.saving = true;
            this.error = null;
            try {
                if (!BLOCK_KEY_PATTERN.test(this.block.key || '')) {
                    this.keyError = { detail: this.$tc('ld-proba.blocks.keyInvalid') };

                    return;
                }
                if (this.isNew && await keyTaken(this.block.key, null)) {
                    this.keyError = { detail: this.$tc('ld-proba.blocks.keyTaken') };

                    return;
                }
                if (!this.lastForRule) {
                    const rule = await this.removesLastForRule();
                    if (rule) {
                        // erst warnen, beim zweiten Klick („Trotzdem speichern“) speichern
                        this.lastForRule = rule;

                        return;
                    }
                }
                await blockRepository().save(this.block, Shopware.Context.api);
                this.createNotificationSuccess({ message: this.$tc('ld-proba.blocks.saved', { name: this.block.name || this.block.translated?.name }, 0) });
                this.$emit('saved');
            } catch (error) {
                const first = error?.response?.data?.errors?.[0];
                this.error = first?.detail || this.$tc('ld-proba.blocks.saveError');
            } finally {
                this.saving = false;
            }
        },
    },
};
