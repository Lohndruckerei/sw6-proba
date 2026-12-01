import { apiError, probaApi } from '../../api';

/**
 * Kleine Aktionsdialoge mit einem Textfeld (B4, B6):
 * - note: interne Notiz (Pflicht), ändert keinen Stand
 * - resume: nach Rückfrage bzw. Fehlermeldung zurück in die Prüfung, Notiz optional
 * - approve: Druckdaten freigeben (manual_review/in_work → approved), Notiz optional; offene Fehler der Checkliste
 *   verhindern das (409 PROBA__CHECKLIST_OPEN): der Dialog bleibt offen und nennt die Punkte
 * - approval_request: Korrekturabzug an den Kunden senden bzw. neu senden, Begleittext optional
 * - approval_reminders_restart: Erinnerungen an den offenen Korrekturabzug neu starten, Grund optional
 */
const MAX = { note: 5000, resume: 1000, approve: 1000, approval_request: 5000, approval_reminders_restart: 1000 };

export default {
    template: `
<sw-modal :title="$tc('ld-proba.action.' + mode + '.title')" variant="small" @modal-close="$emit('close')">
    <p>{{ $tc('ld-proba.action.' + mode + '.intro') }}</p>
    <mt-textarea
        v-model="text"
        :label="$tc('ld-proba.action.' + mode + '.label')"
        :help-text="$tc('ld-proba.action.' + mode + '.fieldHelp')"
        :placeholder="$tc('ld-proba.action.' + mode + '.placeholder')"
        :maxlength="max"
        :required="mode === 'note'"
    />
    <mt-banner v-if="error" variant="critical">
        {{ error }}
        <ul v-if="openItems.length" class="lp-note-modal__items">
            <li v-for="item in openItems" :key="item.id">{{ itemLabel(item) }}</li>
        </ul>
    </mt-banner>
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
        mode: { type: String, required: true, validator: (value) => Object.keys(MAX).includes(value) },
    },

    data() {
        return { text: '', saving: false, error: null, openItems: [] };
    },

    computed: {
        max() {
            return MAX[this.mode];
        },
    },

    methods: {
        request() {
            const id = this.artwork.artworkId;
            const versionId = this.artwork.currentVersionId;
            const text = this.text.trim() || null;

            return {
                note: () => probaApi.note(id, this.text.trim()),
                resume: () => probaApi.resume(id, { versionId, note: text }),
                approve: () => probaApi.approve(id, { versionId, note: text }),
                approval_request: () => probaApi.approvalRequest(id, { versionId, text }),
                approval_reminders_restart: () => probaApi.approvalRemindersRestart(id, { reason: text }),
            }[this.mode]();
        },

        async submit() {
            this.saving = true;
            this.error = null;
            this.openItems = [];
            try {
                this.$emit('done', await this.request());
            } catch (error) {
                const failure = apiError(error);
                if (failure.code === 'PROBA__CHECKLIST_OPEN') {
                    // Freigabe gesperrt: im Dialog bleiben und die offenen Fehler nennen (kein veralteter Stand)
                    this.error = this.$tc('ld-proba.action.approve.blocked');
                    this.openItems = failure.meta.items || [];
                } else if (failure.status === 409 && failure.meta.artwork) {
                    this.$emit('conflict', failure);
                } else {
                    this.error = failure.detail || this.$tc('ld-proba.workspace.unknownError');
                }
            } finally {
                this.saving = false;
            }
        },

        itemLabel(item) {
            const checkItem = (this.artwork.checklist || []).find((entry) => entry.id === item.id);

            return [checkItem?.label || item.ruleKey, item.message].filter(Boolean).join(': ');
        },
    },
};
