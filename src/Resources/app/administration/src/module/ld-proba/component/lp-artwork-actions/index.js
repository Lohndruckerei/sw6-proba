/**
 * Aktionen der Akte (B4): nur was der Server in `allowedActions` erlaubt (Stand und Recht ld_proba.editor).
 * Eine Hauptaktion je Stand (primär), die übrigen als Nebenaktionen. B5: Datei hochladen bzw. zuordnen.
 * B6: Freigeben (Hauptaktion in der Prüfung), Korrekturabzug senden, Erinnerungen neu starten.
 * B7: Übergeben (Hauptaktion nach der Freigabe) und Datentausch entscheiden; erneut senden steht an der Übergabe.
 *
 * Q51: Wartet die Bestellung auf die Zahlung (paymentHold), liefert der Server nur note und upload; ein Hinweis sagt,
 * warum Prüfung, Fehlermeldung, Freigabe und Übergabe fehlen.
 *
 * Stationen Stufe 6 (Ordo 1.26, 5.17.4, E20): „Datenservice vorschlagen“ (Nebenaktion, lp-data-service-modal); Ordo legt eine
 * Aufgabe an, berechnet wird nie automatisch.
 *
 * Ereignisse: done(artwork, action) nach Erfolg (action z. B. approve, reject; P1 „Automatisch weiter“),
 * conflict(failure) bei 409 (veraltete Version bzw. Stand, W5).
 */
const PRIMARY = {
    question: 'resume',
    customer_action: 'resume',
    missing: 'upload',
    external_pending: 'upload',
    manual_review: 'approve',
    in_work: 'approve',
    approved: 'release',
    exchange_requested: 'exchange_decide',
};

/** Aktionen mit dem Übergabe-Dialog (lp-handover-modal) */
const HANDOVER_MODES = ['release', 'exchange_decide'];

/** Aktionen mit kleinem Textdialog (lp-note-modal) */
const NOTE_MODES = ['note', 'resume', 'approve', 'approval_request', 'approval_reminders_restart'];

export default {
    template: `
<div class="lp-artwork-actions">
    <template v-for="action in actions" :key="action">
        <mt-button
            :variant="action === primary ? 'primary' : 'secondary'"
            size="small"
            :title="$tc('ld-proba.action.' + action + '.help')"
            @click="open = action"
        >
            <mt-icon :name="icons[action]" size="14px" />
            {{ $tc('ld-proba.action.' + action + '.button') }}
        </mt-button>
    </template>
    <span v-if="artwork.paymentHold" class="lp-artwork-actions__hold ldd-muted">
        <mt-icon name="regular-lock" size="12px" />
        {{ $tc('ld-proba.paymentHold.actionsHint') }}
        <sw-help-text :text="$tc('ld-proba.paymentHold.actionsHelp')" />
    </span>
    <span v-else-if="!actions.length" class="ldd-muted">{{ $tc('ld-proba.action.none') }}</span>

    <lp-message-modal
        v-if="open === 'reject' || open === 'question'"
        :artwork="artwork"
        :mode="open"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
    <lp-note-modal
        v-if="noteModes.includes(open)"
        :artwork="artwork"
        :mode="open"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
    <lp-handover-modal
        v-if="handoverModes.includes(open)"
        :artwork="artwork"
        :mode="open"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
    <lp-data-service-modal
        v-if="open === 'data_service'"
        :artwork="artwork"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
    <lp-upload-modal
        v-if="open === 'upload'"
        :artwork="artwork"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
</div>`,

    mixins: [Shopware.Mixin.getByName('notification')],

    emits: ['done', 'conflict'],

    props: {
        artwork: { type: Object, required: true },
        /** Aktion beim Öffnen gleich starten (z. B. „Datei zuordnen“ aus dem Eingang), nur wenn erlaubt */
        initialAction: { type: String, required: false, default: null },
    },

    data() {
        return {
            open: null,
            noteModes: NOTE_MODES,
            handoverModes: HANDOVER_MODES,
            icons: {
                approve: 'regular-checkmark-s',
                release: 'regular-truck',
                exchange_decide: 'regular-exchange',
                upload: 'regular-upload',
                resume: 'regular-play',
                approval_request: 'regular-paper-plane',
                approval_reminders_restart: 'regular-sync',
                reject: 'regular-times-circle',
                question: 'regular-question-circle',
                note: 'regular-file-text',
                data_service: 'regular-clock',
            },
        };
    },

    created() {
        if (this.initialAction && this.actions.includes(this.initialAction)) {
            this.open = this.initialAction;
        }
    },

    watch: {
        // Ordos Leiste bzw. Einsprung (P4): Aktion in der schon offenen Akte starten
        initialAction(value) {
            if (value && this.actions.includes(value)) {
                this.open = value;
            } else if (value) {
                this.createNotificationInfo({ message: this.$tc('ld-proba.station.actionUnavailable') });
            }
        },
    },

    inject: { lddWorkspace: { from: 'lddWorkspace', default: null } },

    computed: {
        /** Reihenfolge: Hauptaktion zuerst, dann Datei, Fehlermeldung, Rückfrage, Notiz */
        actions() {
            // Nur ansehen (Vorlage 2.3.0): keine Aktionen, auch wenn der Server sie meldet
            if (this.lddWorkspace && this.lddWorkspace.canEdit === false) {
                return [];
            }
            const allowed = this.artwork.allowedActions || [];
            const order = ['approve', 'release', 'exchange_decide', 'upload', 'resume', 'approval_request', 'approval_reminders_restart', 'reject', 'question', 'note', 'data_service']
                .filter((action) => allowed.includes(action));
            const primary = this.primary;

            return primary && order.includes(primary) ? [primary, ...order.filter((action) => action !== primary)] : order;
        },

        primary() {
            return PRIMARY[this.artwork.status] || null;
        },
    },

    methods: {
        finish(artwork) {
            const action = this.open;
            this.open = null;
            if (action === 'exchange_decide') {
                this.createNotificationSuccess({ message: this.$tc(artwork.status === 'released' ? 'ld-proba.action.exchange_decide.successDecline' : 'ld-proba.action.exchange_decide.successAccept') });
                this.$emit('done', artwork, action);

                return;
            }
            const key = action === 'upload'
                ? (artwork.status === 'exchange_requested' ? 'ld-proba.upload.successExchange' : 'ld-proba.upload.success')
                : 'ld-proba.action.' + action + '.success';
            this.createNotificationSuccess({ message: this.$tc(key) });
            this.$emit('done', artwork, action);
        },

        fail(failure) {
            this.open = null;
            this.$emit('conflict', failure);
        },
    },
};
