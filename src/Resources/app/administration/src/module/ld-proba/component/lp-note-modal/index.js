import { apiError, probaApi } from '../../api';

/**
 * Notiz (intern, ändert keinen Stand) bzw. Fortsetzen nach Rückfrage oder Fehlermeldung (zurück in die Prüfung),
 * B4, Admin-API note / resume. Beim Fortsetzen ist die Notiz optional, z. B. „telefonisch geklärt“.
 */
export default {
    template: `
<sw-modal :title="$tc('ld-proba.action.' + mode + '.title')" variant="small" @modal-close="$emit('close')">
    <p>{{ $tc('ld-proba.action.' + mode + '.intro') }}</p>
    <mt-textarea
        v-model="text"
        :label="$tc('ld-proba.action.' + mode + '.label')"
        :help-text="$tc('ld-proba.action.' + mode + '.fieldHelp')"
        :placeholder="$tc('ld-proba.action.' + mode + '.placeholder')"
        :maxlength="mode === 'note' ? 5000 : 1000"
        :required="mode === 'note'"
    />
    <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="(mode === 'note' && !text.trim()) || saving" :is-loading="saving" @click="submit">
            {{ $tc('ld-proba.action.' + mode + '.submit') }}
        </mt-button>
    </template>
</sw-modal>`,

    emits: ['close', 'done', 'conflict'],

    props: {
        artwork: { type: Object, required: true },
        mode: { type: String, required: true, validator: (value) => ['note', 'resume'].includes(value) },
    },

    data() {
        return { text: '', saving: false, error: null };
    },

    methods: {
        async submit() {
            this.saving = true;
            this.error = null;
            try {
                const artwork = this.mode === 'note'
                    ? await probaApi.note(this.artwork.artworkId, this.text.trim())
                    : await probaApi.resume(this.artwork.artworkId, { versionId: this.artwork.currentVersionId, note: this.text.trim() || null });
                this.$emit('done', artwork);
            } catch (error) {
                const failure = apiError(error);
                if (failure.status === 409 && failure.meta.artwork) {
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
