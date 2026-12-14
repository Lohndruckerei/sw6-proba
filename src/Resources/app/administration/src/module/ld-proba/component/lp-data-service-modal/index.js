import { apiError, isConflict, probaApi } from '../../api';

/**
 * Datenservice vorschlagen (Ordo-Vertrag 1.26, admin-api.md 5.17.4, E20): Der Prüfer schlägt vor, Aufwand an den Druckdaten
 * nachzuberechnen. Notiz Pflicht, Minuten optional (1–1440). Proba berechnet nichts und ändert keinen Stand; Ordo legt eine
 * Aufgabe an, nachberechnet wird nur nach Absprache mit dem Kunden von Hand in Ordo. Nur intern, der Kunde sieht nichts davon.
 */
export default {
    template: `
<sw-modal :title="$tc('ld-proba.action.data_service.title')" variant="small" @modal-close="$emit('close')">
    <p>{{ $tc('ld-proba.action.data_service.intro') }}</p>
    <mt-number-field
        :model-value="minutes"
        number-type="int"
        :min="1"
        :max="1440"
        :label="$tc('ld-proba.action.data_service.minutes')"
        :help-text="$tc('ld-proba.action.data_service.minutesHelp')"
        :placeholder="$tc('ld-proba.action.data_service.minutesPlaceholder')"
        @update:model-value="minutes = $event || null"
    />
    <mt-textarea
        v-model="note"
        :label="$tc('ld-proba.action.data_service.label')"
        :help-text="$tc('ld-proba.action.data_service.fieldHelp')"
        :placeholder="$tc('ld-proba.action.data_service.placeholder')"
        :maxlength="1000"
        required
    />
    <mt-banner variant="info">{{ $tc('ld-proba.action.data_service.notice') }}</mt-banner>
    <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!note.trim() || saving" :is-loading="saving" @click="submit">
            {{ $tc('ld-proba.action.data_service.submit') }}
        </mt-button>
    </template>
</sw-modal>`,

    emits: ['close', 'done', 'conflict'],

    props: {
        artwork: { type: Object, required: true },
    },

    data() {
        return { minutes: null, note: '', saving: false, error: null };
    },

    methods: {
        async submit() {
            if (!this.note.trim() || this.saving) {
                return;
            }
            this.saving = true;
            this.error = null;
            try {
                this.$emit('done', await probaApi.dataService(this.artwork.artworkId, { minutes: this.minutes || null, note: this.note.trim() }));
            } catch (error) {
                const failure = apiError(error);
                if (isConflict(failure)) {
                    this.$emit('conflict', failure);
                } else {
                    this.error = failure.detail || this.$tc('ld-proba.workspace.unknownError');
                }
            } finally {
                this.saving = false;
            }
        },
    },
};
