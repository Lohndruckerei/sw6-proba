import { apiError, errorText, isConflict, probaApi } from '../../api';

/**
 * Datenservice vorschlagen (Ordo-Vertrag 1.26, admin-api.md 5.17.4, E20): Der Prüfer schlägt vor, Aufwand an den Druckdaten
 * nachzuberechnen. Notiz Pflicht, Minuten optional (1–1440). Proba berechnet nichts und ändert keinen Stand; Ordo legt eine
 * Aufgabe an, nachberechnet wird nur nach Absprache mit dem Kunden von Hand in Ordo. Nur intern, der Kunde sieht nichts davon.
 */
export default {
    // Admin-Design 4.4 (7.27): Dialog mit Grund der Vorlage, Minuten im Slot
    template: `
<ldd-reason-modal
    :title="$tc('ld-proba.action.data_service.title')"
    :text="$tc('ld-proba.action.data_service.intro')"
    :label="$tc('ld-proba.action.data_service.label')"
    :help-text="$tc('ld-proba.action.data_service.fieldHelp')"
    :placeholder="$tc('ld-proba.action.data_service.placeholder')"
    :confirm-label="$tc('ld-proba.action.data_service.submit')"
    :busy="saving"
    :error="error"
    @confirm="submit"
    @close="$emit('close')"
>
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
    <mt-banner variant="info">{{ $tc('ld-proba.action.data_service.notice') }}</mt-banner>
</ldd-reason-modal>`,

    emits: ['close', 'done', 'conflict'],

    props: {
        artwork: { type: Object, required: true },
    },

    data() {
        return { minutes: null, saving: false, error: null };
    },

    methods: {
        async submit({ reason }) {
            if (!reason || this.saving) {
                return;
            }
            this.saving = true;
            this.error = null;
            try {
                this.$emit('done', await probaApi.dataService(this.artwork.artworkId, { minutes: this.minutes || null, note: reason }));
            } catch (error) {
                const failure = apiError(error);
                if (isConflict(failure)) {
                    this.$emit('conflict', failure);
                } else {
                    this.error = errorText(error, this.$tc('ld-proba.workspace.unknownError'));
                }
            } finally {
                this.saving = false;
            }
        },
    },
};
