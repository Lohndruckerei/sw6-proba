import { MANUAL_ITEMS_MAX, MANUAL_ITEM_LENGTH, manualItemKey, manualItemTexts, normalizeManualItems } from '../../check-profiles';

/**
 * Feste Punkte der Checkliste im Prüfprofil (Q48), gespeichert in `manualItems` als Liste von Texten.
 *
 * Der Kern sammelt die Punkte aller passenden Profile (Standardprofil zuerst), bereinigt sie (leere und doppelte
 * fallen weg, höchstens 20, je 200 Zeichen) und macht daraus in der Checkliste jeder neuen Version Punkte, die immer
 * ein Mitarbeiter abhakt. Hier wird nur roh bearbeitet; bereinigt wird beim Speichern (lp-check-profile-modal).
 */
export default {
    template: `
<div class="lp-check-profile-items">
    <div v-if="!texts.length" class="lp-check-profile-items__empty">
        <mt-icon name="regular-check-square" size="32px" />
        <strong>{{ $tc('ld-proba.profiles.items.emptyTitle') }}</strong>
        <span class="ldd-muted">{{ $tc('ld-proba.profiles.items.emptyText') }}</span>
    </div>
    <ol v-else class="lp-check-profile-items__list">
        <li
            v-for="(text, index) in texts"
            :key="index"
            class="lp-check-profile-items__row"
            :class="{ 'is--duplicate': duplicateIndexes.includes(index) }"
        >
            <span class="lp-check-profile-items__number">{{ index + 1 }}</span>
            <!-- hilfetext: nein (Zeile der Liste, Hilfe steht am Feld „Neuer Punkt“) -->
            <mt-text-field
                :model-value="text"
                :maxlength="maxLength"
                :disabled="disabled"
                :error="rowError(index)"
                :hint="lengthHint(text)"
                @update:model-value="setText(index, $event)"
            />
            <div class="lp-check-profile-items__actions">
                <mt-button
                    v-tooltip="$tc('ld-proba.profiles.items.up')"
                    variant="secondary"
                    size="small"
                    square
                    :disabled="disabled || index === 0"
                    @click="move(index, -1)"
                >
                    <mt-icon name="regular-chevron-up-xs" size="12px" />
                </mt-button>
                <mt-button
                    v-tooltip="$tc('ld-proba.profiles.items.down')"
                    variant="secondary"
                    size="small"
                    square
                    :disabled="disabled || index === texts.length - 1"
                    @click="move(index, 1)"
                >
                    <mt-icon name="regular-chevron-down-xs" size="12px" />
                </mt-button>
                <mt-button
                    v-tooltip="$tc('ld-proba.profiles.items.remove')"
                    variant="secondary"
                    size="small"
                    square
                    :disabled="disabled"
                    @click="remove(index)"
                >
                    <mt-icon name="regular-trash" size="12px" />
                </mt-button>
            </div>
        </li>
    </ol>

    <div v-if="!disabled" class="lp-check-profile-items__add">
        <mt-text-field
            v-model="draft"
            :label="$tc('ld-proba.profiles.items.new')"
            :help-text="$tc('ld-proba.profiles.items.newHelp')"
            :placeholder="$tc('ld-proba.profiles.items.newPlaceholder')"
            :maxlength="maxLength"
            :disabled="full"
            :hint="full ? $tc('ld-proba.profiles.items.full', { max }, 0) : lengthHint(draft)"
            @keydown.enter.prevent="add"
        />
        <mt-button variant="secondary" size="small" :disabled="!canAdd" @click="add">
            <mt-icon name="regular-plus-xs" size="16px" />
            {{ $tc('ld-proba.profiles.items.add') }}
        </mt-button>
    </div>
    <p class="ldd-muted lp-check-profile-items__count">
        {{ $tc('ld-proba.profiles.items.count', { count: filledCount, max }, 0) }}
        <template v-if="inheritedTexts.length">
            · {{ $tc('ld-proba.profiles.items.inherited', { count: inheritedTexts.length, items: inheritedTexts.join(' · ') }, inheritedTexts.length) }}
        </template>
    </p>
</div>`,

    emits: ['update:value'],

    props: {
        /** manualItems des Profils (null = keine eigenen Punkte) */
        value: { type: Array, required: false, default: null },
        /** manualItems des Standardprofils (kommen zusätzlich, null beim Standardprofil selbst) */
        inherited: { type: Array, required: false, default: null },
        disabled: { type: Boolean, required: false, default: false },
    },

    data() {
        return { draft: '' };
    },

    computed: {
        max() {
            return MANUAL_ITEMS_MAX;
        },

        maxLength() {
            return MANUAL_ITEM_LENGTH;
        },

        texts() {
            return manualItemTexts(this.value);
        },

        filledCount() {
            return this.texts.filter((text) => manualItemKey(text) !== '').length;
        },

        full() {
            return this.texts.length >= MANUAL_ITEMS_MAX;
        },

        canAdd() {
            return !this.disabled && !this.full && manualItemKey(this.draft) !== '';
        },

        inheritedTexts() {
            return normalizeManualItems(this.inherited);
        },

        /** Zeilen, deren Text schon weiter oben (oder im Standardprofil) steht */
        duplicateIndexes() {
            const seen = new Set(this.inheritedTexts.map(manualItemKey));
            const indexes = [];
            this.texts.forEach((text, index) => {
                const key = manualItemKey(text);
                if (!key) {
                    return;
                }
                if (seen.has(key)) {
                    indexes.push(index);
                }
                seen.add(key);
            });

            return indexes;
        },
    },

    methods: {
        emitTexts(texts) {
            this.$emit('update:value', texts.length ? texts : null);
        },

        setText(index, text) {
            const texts = [...this.texts];
            texts[index] = String(text ?? '');
            this.emitTexts(texts);
        },

        add() {
            if (!this.canAdd) {
                return;
            }
            this.emitTexts([...this.texts, this.draft.trim()]);
            this.draft = '';
        },

        remove(index) {
            this.emitTexts(this.texts.filter((_, i) => i !== index));
        },

        move(index, direction) {
            const target = index + direction;
            if (target < 0 || target >= this.texts.length) {
                return;
            }
            const texts = [...this.texts];
            [texts[index], texts[target]] = [texts[target], texts[index]];
            this.emitTexts(texts);
        },

        rowError(index) {
            if (!this.duplicateIndexes.includes(index)) {
                return null;
            }
            const inStandard = this.inheritedTexts.some((text) => manualItemKey(text) === manualItemKey(this.texts[index]));

            return { detail: this.$tc(inStandard ? 'ld-proba.profiles.items.duplicateStandard' : 'ld-proba.profiles.items.duplicate') };
        },

        /** Zeichenzähler erst kurz vor der Grenze, sonst nichts */
        lengthHint(text) {
            const length = String(text || '').length;

            return length > MANUAL_ITEM_LENGTH - 40
                ? this.$tc('ld-proba.profiles.items.length', { length, max: MANUAL_ITEM_LENGTH }, 0)
                : '';
        },
    },
};
