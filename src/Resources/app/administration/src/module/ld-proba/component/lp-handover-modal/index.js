import { apiError, probaApi } from '../../api';

/**
 * Dialoge der Übergabe (B7, Admin-API 0.2/0.6, Recht ld_proba.release):
 * - release: freigegebene Druckdaten an die Produktion (intern) bzw. den Lieferanten übergeben. Das Ziel kommt aus
 *   `destination` der Akte; einen Lieferanten wählen nur bei `destination.chooseable` (ohne Ordo), eine
 *   Schnittstelle nur, wenn der Lieferant welche hat. Ohne Ziel (Ordo offen bzw. keine Lieferanten) bleibt der
 *   Knopf gesperrt. 409 PROBA__TARGET_OPEN mit `meta.suppliers`: Wahl im Dialog nachholen.
 * - resend: eine Übergabe an den Lieferanten erneut senden bzw. den Link verlängern (prop handover)
 * - exchange_decide: Datentausch nach der Übergabe annehmen oder ablehnen (offene Anfrage in `exchange`)
 * Q49: Bei einer Nachbestellung (`artwork.reuse`) erinnert der Dialog, dass die Daten übernommen und nicht neu
 * hochgeladen wurden.
 */
const MODES = ['release', 'resend', 'exchange_decide'];

export default {
    template: `
<sw-modal :title="$tc('ld-proba.action.' + mode + '.title')" variant="small" @modal-close="$emit('close')">
    <p>{{ $tc('ld-proba.action.' + mode + '.intro') }}</p>

    <template v-if="mode === 'release'">
        <mt-banner v-if="artwork.reuse" :variant="artwork.reuse.sameTarget ? 'info' : 'attention'">
            {{ $t('ld-proba.reorder.releaseHint', { orderNumber: artwork.reuse.sourceOrderNumber, fileName: artwork.reuse.fileName }) }}
        </mt-banner>
        <mt-banner v-if="blockedText" variant="attention">{{ blockedText }}</mt-banner>
        <dl v-else class="lp-handover-modal__target">
            <dt>{{ $tc('ld-proba.file.destination') }}</dt>
            <dd>{{ targetLine }}</dd>
        </dl>
        <mt-select
            v-if="supplierOptions.length"
            :model-value="supplierId"
            :label="$tc('ld-proba.action.release.supplier')"
            :help-text="$tc('ld-proba.action.release.supplierHelp')"
            :options="supplierOptions"
            :disabled="saving"
            required
            @update:model-value="supplierId = $event"
        />
    </template>

    <template v-if="mode === 'resend'">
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
        <p class="lp-muted">{{ exchangeLine }}</p>
        <p v-if="artwork.exchange.note" class="lp-muted">„{{ artwork.exchange.note }}“</p>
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

    <mt-textarea
        v-if="mode !== 'resend'"
        v-model="note"
        :label="$tc('ld-proba.action.handoverNote')"
        :help-text="$tc('ld-proba.action.handoverNoteHelp')"
        :placeholder="$tc('ld-proba.action.handoverNotePlaceholder')"
        :maxlength="1000"
        :disabled="saving"
    />

    <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit || saving" :is-loading="saving" @click="submit">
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
        const destination = this.artwork.destination;
        const suppliers = destination?.chooseable ? destination.suppliers || [] : [];
        const preset = destination?.supplierId || suppliers.find((supplier) => supplier.isDefault)?.id || null;

        return {
            supplierId: suppliers.some((supplier) => supplier.id === preset) ? preset : null,
            /** Lieferanten aus 409 PROBA__TARGET_OPEN (meta.suppliers), falls die Akte keine mitbrachte */
            extraSuppliers: [],
            interfaceId: null,
            extendLinkDays: null,
            decision: 'accept',
            text: '',
            note: '',
            saving: false,
            error: null,
        };
    },

    computed: {
        destination() {
            return this.artwork.destination || null;
        },

        suppliers() {
            const listed = this.destination?.chooseable ? this.destination.suppliers || [] : [];

            return listed.length ? listed : this.extraSuppliers;
        },

        supplierOptions() {
            return this.suppliers.map((supplier) => ({
                value: supplier.id,
                label: supplier.name + (supplier.internal ? ` (${this.$tc('ld-proba.file.internal')})` : '')
                    + (supplier.isDefault ? ` · ${this.$tc('ld-proba.action.release.default')}` : ''),
            }));
        },

        /** Schnittstellen nur, wenn der Lieferant der Akte gilt (bei einer anderen Wahl nimmt der Server die erste aktive) */
        interfaces() {
            if (this.mode === 'release') {
                const sameSupplier = !this.supplierOptions.length || this.supplierId === this.destination?.supplierId;

                return sameSupplier ? (this.destination?.interfaces || []).filter((entry) => entry.active) : [];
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
            if (this.destination.target === null && this.destination.reason === 'no_supplier') {
                return this.$tc('ld-proba.file.destinationOpen.no_supplier');
            }
            if (this.destination.target === null && !this.supplierOptions.length) {
                return this.$tc('ld-proba.file.destinationOpen.no_default');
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
                date: Shopware.Utils.format.date(exchange.requestedAt),
                source: this.$tc('ld-proba.file.source.' + (exchange.source || 'staff')),
            });
        },

        decisionOptions() {
            return ['accept', 'decline'].map((value) => ({ value, label: this.$tc('ld-proba.action.exchange_decide.' + value) }));
        },

        canSubmit() {
            if (this.mode === 'release') {
                return !this.blockedText && (!this.supplierOptions.length || !!this.supplierId);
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
        request() {
            const id = this.artwork.artworkId;
            const note = this.note.trim() || null;

            if (this.mode === 'release') {
                const body = { versionId: this.artwork.currentVersionId, note };
                if (this.supplierOptions.length) {
                    body.supplierId = this.supplierId;
                }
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

        async submit() {
            this.saving = true;
            this.error = null;
            try {
                this.$emit('done', await this.request());
            } catch (error) {
                const failure = apiError(error);
                if (failure.code === 'PROBA__TARGET_OPEN' && (failure.meta.suppliers || []).length && !this.supplierOptions.length) {
                    // Ziel offen: Lieferanten zur Wahl nachreichen und im Dialog bleiben
                    this.extraSuppliers = failure.meta.suppliers;
                    this.error = this.$tc('ld-proba.action.release.chooseNow');
                } else if (failure.status === 409 && failure.meta.artwork) {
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
