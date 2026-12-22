import { apiError, errorText, isConflict, probaApi } from '../../api';
import { formatDateTime } from '../../../../ld-admin-design/format';

/**
 * Dialoge der Übergabe (B7, Admin-API 0.2/0.6, Recht ld_proba.release):
 * - release: freigegebene Druckdaten an die Produktion (intern) bzw. den Lieferanten übergeben. Das Ziel kommt aus
 *   `destination` der Akte; eine Schnittstelle nur, wenn der Lieferant welche hat. Ohne Ziel (Ordo hat es
 *   noch nicht festgelegt) bleibt der Knopf gesperrt. 409 PROBA__TARGET_OPEN: das Ziel legt allein Ordo fest.
 * - resend: eine Übergabe an den Lieferanten erneut senden bzw. den Link verlängern (prop handover)
 * - exchange_decide: Datentausch nach der Übergabe annehmen oder ablehnen (offene Anfrage in `exchange`)
 * Q49: Bei einer Nachbestellung (`artwork.reuse`) erinnert der Dialog, dass die Daten übernommen und nicht neu
 * hochgeladen wurden.
 */
const MODES = ['release', 'resend', 'exchange_decide'];

export default {
    // Admin-Design 4.4 (7.27): Übergabe und Datentausch über den Dialog mit Grund der Vorlage (Feld = Übergabe-Notiz, optional;
    // Ziel, Lieferant, Schnittstelle und Entscheidung im Slot). „Erneut senden“ hat am Server keine Notiz und bleibt ein
    // schlichter Dialog ohne Textfeld.
    template: `
<ldd-reason-modal
    v-if="mode !== 'resend'"
    :title="$tc('ld-proba.action.' + mode + '.title')"
    :text="$tc('ld-proba.action.' + mode + '.intro')"
    :label="$tc('ld-proba.action.handoverNote')"
    :help-text="$tc('ld-proba.action.handoverNoteHelp')"
    :placeholder="$tc('ld-proba.action.handoverNotePlaceholder')"
    :confirm-label="submitLabel"
    :required="false"
    :maxlength="1000"
    :busy="saving"
    :error="error"
    :can-confirm="canSubmit"
    @confirm="submit"
    @close="$emit('close')"
>
    <template v-if="mode === 'release'">
        <mt-banner v-if="artwork.reuse" :variant="artwork.reuse.sameTarget ? 'info' : 'attention'">
            {{ $t('ld-proba.reorder.releaseHint', { orderNumber: artwork.reuse.sourceOrderNumber, fileName: artwork.reuse.fileName }) }}
        </mt-banner>
        <mt-banner v-if="blockedText" variant="attention">{{ blockedText }}</mt-banner>
        <dl v-else class="lp-handover-modal__target">
            <dt>{{ $tc('ld-proba.file.destination') }}</dt>
            <dd>{{ targetLine }}</dd>
        </dl>
    </template>

    <mt-select
        v-if="interfaceOptions.length > 1"
        :model-value="interfaceId"
        :label="$tc('ld-proba.action.release.interface')"
        :help-text="$tc('ld-proba.action.release.interfaceHelp')"
        :options="interfaceOptions"
        :disabled="saving"
        @update:model-value="interfaceId = $event"
    />

    <template v-if="mode === 'exchange_decide'">
        <p class="ldd-muted">{{ exchangeLine }}</p>
        <p v-if="artwork.exchange.note" class="ldd-muted">„{{ artwork.exchange.note }}“</p>
        <mt-select
            :model-value="decision"
            :label="$tc('ld-proba.action.exchange_decide.decision')"
            :help-text="$tc('ld-proba.action.exchange_decide.decisionHelp')"
            :options="decisionOptions"
            :disabled="saving"
            required
            @update:model-value="decision = $event"
        />
        <mt-textarea
            v-if="decision === 'decline'"
            v-model="text"
            :label="$tc('ld-proba.action.exchange_decide.text')"
            :help-text="$tc('ld-proba.action.exchange_decide.textHelp')"
            :placeholder="$tc('ld-proba.action.exchange_decide.textPlaceholder')"
            :maxlength="5000"
            :disabled="saving"
        />
    </template>
</ldd-reason-modal>

<sw-modal v-else :title="$tc('ld-proba.action.resend.title')" variant="small" @modal-close="$emit('close')">
    <p>{{ $tc('ld-proba.action.resend.intro') }}</p>
    <dl class="lp-handover-modal__target">
        <dt>{{ $tc('ld-proba.file.destination') }}</dt>
        <dd>{{ handover.supplierName || '–' }} · {{ $t('ld-proba.queue.version', { number: handover.versionNumber || '–' }) }}</dd>
    </dl>
    <mt-number-field
        :model-value="extendLinkDays"
        number-type="int"
        :min="1"
        :max="365"
        :label="$tc('ld-proba.action.resend.days')"
        :help-text="$tc('ld-proba.action.resend.daysHelp')"
        :placeholder="$tc('ld-proba.action.resend.daysPlaceholder')"
        :disabled="saving"
        @update:model-value="extendLinkDays = $event"
    />
    <mt-select
        v-if="interfaceOptions.length > 1"
        :model-value="interfaceId"
        :label="$tc('ld-proba.action.release.interface')"
        :help-text="$tc('ld-proba.action.release.interfaceHelp')"
        :options="interfaceOptions"
        :disabled="saving"
        @update:model-value="interfaceId = $event"
    />
    <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" :disabled="saving" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit || saving" :is-loading="saving" @click="submit()">
            {{ submitLabel }}
        </mt-button>
    </template>
</sw-modal>`,

    emits: ['close', 'done', 'conflict'],

    props: {
        artwork: { type: Object, required: true },
        mode: { type: String, required: true, validator: (value) => MODES.includes(value) },
        /** nur bei resend: die Übergabe aus artwork.handovers */
        handover: { type: Object, required: false, default: null },
    },

    data() {
        return {
            interfaceId: null,
            extendLinkDays: null,
            decision: 'accept',
            text: '',
            saving: false,
            error: null,
        };
    },

    computed: {
        destination() {
            return this.artwork.destination || null;
        },

        /** Schnittstellen nur, wenn der Lieferant der Akte gilt (bei einer anderen Wahl nimmt der Server die erste aktive) */
        interfaces() {
            if (this.mode === 'release') {
                return (this.destination?.interfaces || []).filter((entry) => entry.active);
            }
            if (this.mode === 'resend' && this.handover?.supplierId && this.handover.supplierId === this.destination?.supplierId) {
                return (this.destination.interfaces || []).filter((entry) => entry.active);
            }

            return [];
        },

        interfaceOptions() {
            return this.interfaces.map((entry) => ({
                value: entry.id,
                label: `${entry.name} (${this.$tc('ld-proba.action.release.transport.' + entry.artworkMode)})`,
            }));
        },

        /** Grund, warum nicht übergeben werden kann (null = möglich) */
        blockedText() {
            if (this.mode !== 'release') {
                return null;
            }
            if (!this.destination) {
                return this.$tc('ld-proba.action.release.ordoOpen');
            }
            if (this.destination.target === null) {
                return this.$tc('ld-proba.action.release.ordoOpen');
            }

            return null;
        },

        targetLine() {
            const d = this.destination;
            if (!d || d.target === null) {
                return this.$tc('ld-proba.action.release.choose');
            }
            const name = d.target === 'opus' ? this.$tc('ld-proba.file.internal') : (d.supplierName || '–');

            return `${name} · ${this.$tc('ld-proba.file.destinationSource.' + (d.source || 'fallback'))}`;
        },

        exchangeLine() {
            const exchange = this.artwork.exchange;

            return this.$t('ld-proba.file.exchangeLine', {
                number: exchange.versionNumber,
                date: formatDateTime(exchange.requestedAt),
                source: this.$tc('ld-proba.file.source.' + (exchange.source || 'staff')),
            });
        },

        decisionOptions() {
            return ['accept', 'decline'].map((value) => ({ value, label: this.$tc('ld-proba.action.exchange_decide.' + value) }));
        },

        canSubmit() {
            if (this.mode === 'release') {
                return !this.blockedText;
            }
            if (this.mode === 'exchange_decide') {
                return !!this.decision;
            }

            return !!this.handover;
        },

        submitLabel() {
            return this.mode === 'exchange_decide'
                ? this.$tc('ld-proba.action.exchange_decide.submit_' + this.decision)
                : this.$tc('ld-proba.action.' + this.mode + '.submit');
        },
    },

    created() {
        const preset = this.interfaces.find((entry) => entry.isDefault) || this.interfaces[0];
        this.interfaceId = this.handover?.interfaceId || preset?.id || null;
    },

    methods: {
        request(reason) {
            const id = this.artwork.artworkId;
            const note = reason || null;

            if (this.mode === 'release') {
                const body = { versionId: this.artwork.currentVersionId, note };
                if (this.interfaceId && this.interfaces.some((entry) => entry.id === this.interfaceId)) {
                    body.interfaceId = this.interfaceId;
                }

                return probaApi.release(id, body);
            }
            if (this.mode === 'resend') {
                return probaApi.resend(this.handover.id, {
                    interfaceId: this.interfaceId || null,
                    extendLinkDays: this.extendLinkDays || null,
                });
            }

            return probaApi.exchangeDecide(id, {
                versionId: this.artwork.exchange.versionId,
                decision: this.decision,
                note,
                text: this.decision === 'decline' ? (this.text.trim() || null) : null,
            });
        },

        async submit({ reason = '' } = {}) {
            this.saving = true;
            this.error = null;
            try {
                this.$emit('done', await this.request(reason));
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
