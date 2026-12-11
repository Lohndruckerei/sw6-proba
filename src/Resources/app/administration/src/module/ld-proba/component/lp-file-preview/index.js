import { apiError, fileBlob } from '../../api';

/**
 * Vorschau einer Version im Browser (B3): PDF im eingebauten PDF-Betrachter des Browsers, Bilder als <img>.
 * Die Datei kommt mit Anmeldung über die Admin-API (GET artwork-file/{id}/file) und wird als Blob angezeigt.
 * Ohne Browser-Vorschau (preview.browser false: EPS, PSD, AI, ZIP) nur Hinweis und Download (Server-Vorschauen
 * folgen mit Stufe 4). Rahmen für Beschnitt, Sicherheitsabstand und Kontur folgen mit B8.
 */
const IMAGE_TYPES = ['jpg', 'png'];

export default {
    template: `
<div class="lp-file-preview">
    <mt-loader v-if="loading" />
    <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
    <template v-else-if="url">
        <img v-if="isImage" class="lp-file-preview__image" :src="url" :alt="file.fileName" />
        <iframe v-else class="lp-file-preview__pdf" :src="url" :title="file.fileName"></iframe>
    </template>
    <mt-empty-state
        v-else
        icon="regular-file-text"
        :headline="$tc('ld-proba.file.preview.noneTitle')"
        :description="$tc('ld-proba.file.preview.noneText')"
    />
    <div class="lp-file-preview__actions">
        <mt-button variant="secondary" size="small" :disabled="downloading" @click="download">
            <mt-icon name="regular-cloud-download" size="14px" />
            {{ $tc('ld-proba.file.preview.download') }}
        </mt-button>
        <span class="ldd-muted">{{ $tc('ld-proba.file.preview.downloadHelp') }}</span>
    </div>
</div>`,

    props: {
        file: { type: Object, required: true },
    },

    data() {
        return { url: null, loading: false, error: null, downloading: false };
    },

    computed: {
        isImage() {
            return IMAGE_TYPES.includes(this.file.type);
        },

        canPreview() {
            return !!this.file.preview?.browser && (this.isImage || this.file.type === 'pdf' || this.file.type === 'ai');
        },
    },

    watch: {
        'file.id': {
            immediate: true,
            handler() {
                this.load();
            },
        },
    },

    beforeUnmount() {
        this.release();
    },

    methods: {
        release() {
            if (this.url) {
                URL.revokeObjectURL(this.url);
                this.url = null;
            }
        },

        async load() {
            this.release();
            this.error = null;
            if (!this.canPreview) {
                return;
            }
            this.loading = true;
            try {
                const { blob } = await fileBlob(this.file.fileUrl);
                const typed = this.isImage ? blob : new Blob([blob], { type: 'application/pdf' });
                this.url = URL.createObjectURL(typed);
            } catch (error) {
                this.error = this.$t('ld-proba.file.preview.loadError', { detail: apiError(error).detail });
            } finally {
                this.loading = false;
            }
        },

        async download() {
            this.downloading = true;
            try {
                const { blob, fileName } = await fileBlob(this.file.fileUrl, true);
                const link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = fileName || this.file.fileName;
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.setTimeout(() => URL.revokeObjectURL(link.href), 10000);
            } catch (error) {
                this.error = this.$t('ld-proba.file.preview.loadError', { detail: apiError(error).detail });
            } finally {
                this.downloading = false;
            }
        },
    },
};
