import { apiError, probaApi, uploadChunk } from '../../api';

/**
 * Datei hochladen bzw. zuordnen durch einen Mitarbeiter (B5, Admin-API upload; KONZEPT 2.6 W3).
 *
 * Anmelden (POST artwork/{id}/upload) → Teilstücke (PUT upload/{id}/chunk/{n}, je chunkSize) mit Fortschritt →
 * abschließen (POST upload/{id}/complete) mit Grund, Notiz und „erledigte Punkte übernehmen“. Die Schnellprüfung
 * läuft gegen die Sollwerte der Position. Nach der Übergabe (released) wird daraus eine Datentausch-Anfrage bzw.
 * intern vor Produktionsstart ein direkter Ersatz (Admin-API 0.6). Abbrechen während der Übertragung ist möglich;
 * ein angefangener Upload verfällt nach zwei Tagen von selbst.
 */
const REASONS = ['external_received', 'customer_by_mail', 'staff_correction'];

export default {
    template: `
<sw-modal :title="$tc('ld-proba.upload.title')" variant="default" @modal-close="close">
    <p class="lp-upload-modal__intro">{{ introText }}</p>

    <div class="lp-upload-modal__file">
        <label class="lp-upload-modal__label" :for="inputId">
            {{ $tc('ld-proba.upload.file') }}
            <sw-help-text :text="$tc('ld-proba.upload.fileHelp')" />
        </label>
        <input :id="inputId" ref="input" type="file" :disabled="busy" @change="onFile" />
        <p v-if="file" class="lp-muted">{{ file.name }} · {{ size(file.size) }}</p>
    </div>

    <mt-select
        :model-value="reason"
        :label="$tc('ld-proba.upload.reason')"
        :help-text="$tc('ld-proba.upload.reasonHelp')"
        :options="reasonOptions"
        :disabled="busy"
        required
        @update:model-value="reason = $event"
    />

    <mt-textarea
        v-model="note"
        :label="$tc('ld-proba.upload.note')"
        :help-text="$tc('ld-proba.upload.noteHelp')"
        :placeholder="$tc('ld-proba.upload.notePlaceholder')"
        :maxlength="500"
        :disabled="busy"
    />

    <mt-checkbox
        :label="$tc('ld-proba.upload.keep')"
        :help-text="$tc('ld-proba.upload.keepHelp')"
        :checked="keep"
        :disabled="busy"
        @update:checked="keep = $event"
    />

    <div v-if="busy || progress === 100" class="lp-upload-modal__progress" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100">
        <div class="lp-upload-modal__bar"><span :style="{ width: progress + '%' }"></span></div>
        <span class="lp-muted">{{ stepText }}</span>
    </div>

    <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="close">{{ busy ? $tc('ld-proba.upload.abort') : $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!file || !reason || busy" :is-loading="busy" @click="submit">
            {{ released ? $tc('ld-proba.upload.submitExchange') : $tc('ld-proba.upload.submit') }}
        </mt-button>
    </template>
</sw-modal>`,

    emits: ['close', 'done', 'conflict'],

    props: {
        artwork: { type: Object, required: true },
    },

    data() {
        return {
            file: null,
            reason: this.defaultReason(),
            note: '',
            keep: true,
            busy: false,
            progress: 0,
            step: null,
            error: null,
            aborted: false,
            inputId: `lp-upload-${Math.random().toString(36).slice(2, 8)}`,
        };
    },

    computed: {
        released() {
            return ['released', 'exchange_requested'].includes(this.artwork.status);
        },

        introText() {
            if (this.released) {
                return this.$tc('ld-proba.upload.introReleased');
            }

            return this.artwork.currentVersionId ? this.$tc('ld-proba.upload.introReplace') : this.$tc('ld-proba.upload.introFirst');
        },

        reasonOptions() {
            return REASONS.map((value) => ({ value, label: this.$tc(`ld-proba.upload.reasons.${value}`) }));
        },

        stepText() {
            return this.step ? this.$t(`ld-proba.upload.step.${this.step.name}`, this.step) : '';
        },
    },

    methods: {
        defaultReason() {
            if (['missing', 'external_pending'].includes(this.artwork.status)) {
                return this.artwork.external ? 'external_received' : 'customer_by_mail';
            }

            return 'staff_correction';
        },

        onFile(event) {
            this.file = event.target.files?.[0] || null;
            this.error = null;
            this.progress = 0;
        },

        close() {
            this.aborted = true;
            this.$emit('close');
        },

        async submit() {
            this.busy = true;
            this.error = null;
            this.aborted = false;
            this.progress = 0;
            try {
                this.step = { name: 'start' };
                const start = await probaApi.uploadStart(this.artwork.artworkId, { fileName: this.file.name, size: this.file.size });
                const { uploadId, chunkSize, chunks } = start;
                for (let index = 0; index < chunks; index += 1) {
                    if (this.aborted) {
                        return;
                    }
                    const from = index * chunkSize;
                    const part = this.file.slice(from, Math.min(from + chunkSize, this.file.size));
                    this.step = { name: 'chunk', current: index + 1, total: chunks };
                    // eslint-disable-next-line no-await-in-loop
                    await uploadChunk(uploadId, index, part, (loaded) => {
                        this.progress = Math.min(99, Math.round(((from + loaded) / this.file.size) * 100));
                    });
                }
                this.step = { name: 'check' };
                const artwork = await probaApi.uploadComplete(uploadId, {
                    artworkId: this.artwork.artworkId,
                    versionId: this.artwork.currentVersionId,
                    reason: this.reason,
                    note: this.note.trim() || null,
                    keepDoneManualItems: this.keep,
                });
                this.progress = 100;
                this.$emit('done', artwork);
            } catch (error) {
                const failure = apiError(error);
                if (failure.status === 409 && failure.meta.artwork) {
                    this.$emit('conflict', failure);
                } else {
                    this.error = failure.detail || this.$tc('ld-proba.workspace.unknownError');
                }
            } finally {
                this.busy = false;
            }
        },

        size(bytes) {
            const mb = bytes / 1048576;

            return mb >= 1 ? `${mb.toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
        },
    },
};
