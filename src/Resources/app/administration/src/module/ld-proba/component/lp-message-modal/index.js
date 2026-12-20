import { apiError, errorText, isConflict, probaApi } from '../../api';

/**
 * Fehlermeldung bzw. Rückfrage an den Kunden (B4, Admin-API reject / question; KONZEPT 2.7 K1).
 *
 * Textbausteine (GET message-blocks) zum Ankreuzen, passende Bausteine zu offenen Fehlern der Checkliste
 * vorausgewählt, dazu Freitext. „Kunde per Mail informieren“ (aus = nur protokollieren, z. B. telefonisch geklärt).
 * Bei der Fehlermeldung zusätzlich die Gültigkeit des Links „Neue Daten hochladen“ (leer = Einstellung).
 * Sendet versionId der angezeigten Version mit; Antwort oder 409 geht als Ergebnis an die Akte.
 * Wurde ein angekreuzter Baustein inzwischen deaktiviert oder gelöscht (422 PROBA__MESSAGE_BLOCK_UNKNOWN, B8),
 * lädt der Dialog die Bausteine neu, nimmt fehlende aus der Auswahl und lässt den Mitarbeiter die Vorschau prüfen.
 */
export default {
    template: `
<sw-modal :title="$tc('ld-proba.action.' + mode + '.title')" variant="default" @modal-close="$emit('close')">
    <p class="lp-message-modal__intro">{{ $tc('ld-proba.action.' + mode + '.intro') }}</p>

    <mt-loader v-if="loadingBlocks" />
    <fieldset v-else-if="blocks.length" class="lp-message-modal__blocks">
        <legend>
            {{ $tc('ld-proba.action.blocks') }}
            <sw-help-text :text="$tc('ld-proba.action.blocksHelp')" />
        </legend>
        <mt-checkbox
            v-for="block in blocks"
            :key="block.key"
            :label="block.name"
            :help-text="block.text"
            :checked="selected.includes(block.key)"
            @update:checked="toggle(block.key, $event)"
        />
    </fieldset>

    <mt-textarea
        v-model="text"
        :label="$tc('ld-proba.action.text')"
        :help-text="$tc('ld-proba.action.textHelp')"
        :placeholder="$tc('ld-proba.action.' + mode + '.placeholder')"
        :maxlength="5000"
    />

    <mt-checkbox
        :label="$tc('ld-proba.action.notify')"
        :help-text="$tc('ld-proba.action.notifyHelp')"
        :checked="notify"
        @update:checked="notify = $event"
    />

    <mt-number-field
        v-if="mode === 'reject'"
        :model-value="validDays"
        number-type="int"
        :min="1"
        :max="365"
        :label="$tc('ld-proba.action.validDays')"
        :help-text="$tc('ld-proba.action.validDaysHelp')"
        :placeholder="$tc('ld-proba.action.validDaysPlaceholder')"
        @update:model-value="validDays = $event || null"
    />

    <div v-if="preview" class="lp-message-modal__preview">
        <strong>{{ $tc('ld-proba.action.preview') }}</strong>
        <p>{{ preview }}</p>
    </div>

    <mt-banner v-if="blocksChanged" variant="attention">{{ $tc('ld-proba.action.blocksChanged') }}</mt-banner>
    <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit || saving" :is-loading="saving" @click="submit">
            {{ $tc('ld-proba.action.' + mode + '.submit') }}
        </mt-button>
    </template>
</sw-modal>`,

    emits: ['close', 'done', 'conflict'],

    props: {
        artwork: { type: Object, required: true },
        /** reject (Fehlermeldung) oder question (Rückfrage) */
        mode: { type: String, required: true, validator: (value) => ['reject', 'question'].includes(value) },
    },

    data() {
        return { blocks: [], loadingBlocks: true, selected: [], text: '', notify: true, validDays: null, saving: false, error: null, blocksChanged: false };
    },

    computed: {
        canSubmit() {
            return this.selected.length > 0 || this.text.trim() !== '';
        },

        /** Text in Reihenfolge der Bausteine, wie ihn der Server zusammensetzt (Sprache des Benutzers) */
        preview() {
            const parts = this.blocks.filter((block) => this.selected.includes(block.key)).map((block) => block.text.trim());
            if (this.text.trim()) {
                parts.push(this.text.trim());
            }

            return parts.join('\n\n');
        },
    },

    async created() {
        try {
            await this.loadBlocks();
            // Bausteine zu offenen Fehlern der Checkliste vorauswählen (nur bei der Fehlermeldung)
            if (this.mode === 'reject') {
                const openRules = (this.artwork.checklist || []).filter((item) => !item.done && item.result === 'error').map((item) => item.ruleKey);
                this.selected = this.blocks.filter((block) => block.ruleKey && openRules.includes(block.ruleKey)).map((block) => block.key);
            }
        } catch (error) {
            this.error = errorText(error);
        } finally {
            this.loadingBlocks = false;
        }
    },

    methods: {
        async loadBlocks() {
            const { blocks } = await probaApi.messageBlocks();
            this.blocks = blocks || [];
        },

        toggle(key, checked) {
            this.selected = checked ? [...new Set([...this.selected, key])] : this.selected.filter((entry) => entry !== key);
        },

        async submit() {
            this.saving = true;
            this.error = null;
            this.blocksChanged = false;
            const body = {
                versionId: this.artwork.currentVersionId,
                blockKeys: this.blocks.filter((block) => this.selected.includes(block.key)).map((block) => block.key),
                text: this.text.trim() || undefined,
                notifyCustomer: this.notify,
            };
            if (this.mode === 'reject') {
                body.linkValidDays = this.validDays || null;
            }
            try {
                const artwork = await probaApi[this.mode](this.artwork.artworkId, body);
                // erst Zustand zurücksetzen, dann melden: Der Elternteil schließt den Dialog und lädt Akte und Liste neu;
                // ein späteres Setzen auf der schon abgebauten Komponente löste insertBefore-/emitsOptions-Fehler aus (Testtag 20.12., B2)
                this.saving = false;
                this.$emit('done', artwork);
            } catch (error) {
                this.saving = false;
                const failure = apiError(error);
                if (isConflict(failure)) {
                    this.$emit('conflict', failure);
                } else if (failure.code === 'PROBA__MESSAGE_BLOCK_UNKNOWN') {
                    await this.refreshBlocks();
                } else {
                    this.error = errorText(error, this.$tc('ld-proba.workspace.unknownError'));
                }
            }
        },

        /** Bausteine neu laden und nicht mehr vorhandene aus der Auswahl nehmen (Text bleibt) */
        async refreshBlocks() {
            try {
                await this.loadBlocks();
                const keys = this.blocks.map((block) => block.key);
                this.selected = this.selected.filter((key) => keys.includes(key));
                this.blocksChanged = true;
            } catch (error) {
                this.error = errorText(error, this.$tc('ld-proba.workspace.unknownError'));
            }
        },
    },
};
