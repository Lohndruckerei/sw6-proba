import { probaApi } from '../../api';
import { moveProps } from '../../move';

/**
 * Aktionen der Akte (B4): nur was der Server in `allowedActions` erlaubt (Stand und Recht ld_proba.editor).
 * Eine Hauptaktion je Stand (primär, `main` in ldd-station-actions), die übrigen als Fachaktionen dahinter (Welle 5). B5: Datei hochladen bzw. zuordnen.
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

/** Schlüssel der Fachaktionen in ldd-station-actions (nicht mit den gemeinsamen wie resume verwechseln) */
const ACTION_KEY_PREFIX = 'proba:';

/** Aktionen mit dem Übergabe-Dialog (lp-handover-modal) */
const HANDOVER_MODES = ['release', 'exchange_decide'];

/** Aktionen mit kleinem Textdialog (lp-note-modal) */
const NOTE_MODES = ['note', 'resume', 'approve', 'approval_request', 'approval_reminders_restart'];

export default {
    template: `
<div class="lp-artwork-actions">
    <!-- Welle 5 (DESIGN 7.20/7.30): gemeinsame Aktionsleiste, Hauptschritt zuerst (main), Fachaktionen danach -->
    <ldd-station-actions
        v-if="stationActions.length || move"
        :actions="stationActions"
        :move="move"
        :move-button="move ? artwork.ordo.moveButton : null"
        :return-button="move ? artwork.ordo.returnButton : null"
        :move-in="move ? artwork.ordo.moveIn : null"
        @action="onAction"
    />
    <span v-if="artwork.paymentHold" class="lp-artwork-actions__hold ldd-muted">
        <mt-icon name="regular-lock" size="12px" />
        {{ $tc('ld-proba.paymentHold.actionsHint') }}
        <sw-help-text :text="$tc('ld-proba.paymentHold.actionsHelp')" />
    </span>
    <span v-else-if="!actions.length && canEdit" class="ldd-muted">{{ $tc('ld-proba.action.none') }}</span>

    <!-- G-19: sw-modal hängt sich an body; die v-if-Hülle hält den Platzhalter hier, sonst fügt Vue beim Umbau der Leiste
         Elemente vor dem weggehängten Dialog ein (NotFoundError: insertBefore) -->
    <div v-if="open === 'reject' || open === 'question'">
        <lp-message-modal
            :artwork="artwork"
            :mode="open"
            @close="open = null"
            @done="finish"
            @conflict="fail"
        />
    </div>
    <div v-if="noteModes.includes(open)">
        <lp-note-modal
            :artwork="artwork"
            :mode="open"
            @close="open = null"
            @done="finish"
            @conflict="fail"
        />
    </div>
    <div v-if="handoverModes.includes(open)">
        <lp-handover-modal
            :artwork="artwork"
            :mode="open"
            @close="open = null"
            @done="finish"
            @conflict="fail"
        />
    </div>
    <div v-if="open === 'data_service'">
        <lp-data-service-modal
            :artwork="artwork"
            @close="open = null"
            @done="finish"
            @conflict="fail"
        />
    </div>
    <div v-if="open === 'upload'">
        <lp-upload-modal
            :artwork="artwork"
            @close="open = null"
            @done="finish"
            @conflict="fail"
        />
    </div>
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

        canEdit() {
            return !(this.lddWorkspace && this.lddWorkspace.canEdit === false);
        },

        /** „Verschieben“ (7.51): nur mit Ordo-Position; Recht und Ziele prüft der Baustein */
        move() {
            return moveProps(this.artwork.ordo, this.artwork.baseNumber, this.canEdit);
        },

        /** Knöpfe für ldd-station-actions: eigener Schlüssel je Fachaktion (proba:…), Hauptschritt des Stands als `main` */
        stationActions() {
            return this.actions.map((action) => ({
                key: ACTION_KEY_PREFIX + action,
                label: this.$tc('ld-proba.action.' + action + '.button'),
                icon: this.icons[action],
                main: action === this.primary,
                tooltip: this.$tc('ld-proba.action.' + action + '.help'),
                reason: false,
            }));
        },
    },

    methods: {
        /** Klick in der Aktionsleiste: Dialog der Aktion öffnen (Grund, Ziel usw. fragt der jeweilige Dialog) */
        onAction({ key }) {
            const action = String(key || '').replace(ACTION_KEY_PREFIX, '');
            if (this.actions.includes(action)) {
                this.open = action;
            }
        },

        /**
         * A1 „ein Schritt Weiter an Produktion“: Nach der Freigabe geht die Position gleich an die Produktion, wenn das Ziel
         * eindeutig ist (Ziel bestimmt, keine Lieferantenwahl, höchstens eine aktive Schnittstelle, keine Nachbestellung
         * mit Hinweis) und das Recht zum Übergeben da ist. Sonst öffnet sich der Übergabe-Dialog sofort von selbst.
         */
        directRelease(artwork) {
            const d = artwork.destination;
            const interfaces = (d?.interfaces || []).filter((entry) => entry.active);

            return !!d && d.target !== null && !d.chooseable && interfaces.length <= 1 && !artwork.reuse;
        },

        async finish(artwork) {
            const action = this.open;
            this.open = null;
            // G-19: Dialog erst abbauen lassen, bevor der Elternteil die Akte tauscht bzw. zur nächsten Akte springt;
            // sonst bricht Vue beim gleichzeitigen Umbau mit insertBefore-/emitsOptions-Fehlern ab
            await this.$nextTick();
            // sw-modal baut sich über einen Teleport ab; erst nach dem nächsten Zeichnen die Akte tauschen (G-19, Rest: insertBefore)
            await new Promise((resolve) => { window.requestAnimationFrame(() => window.setTimeout(resolve, 0)); });
            if (action === 'approve' && artwork.status === 'approved' && (artwork.allowedActions || []).includes('release')) {
                if (!this.directRelease(artwork)) {
                    this.createNotificationSuccess({ message: this.$tc('ld-proba.action.approve.success') });
                    this.open = 'release';
                    this.$emit('done', artwork, null);

                    return;
                }
                try {
                    const interfaceId = ((artwork.destination.interfaces || []).filter((entry) => entry.active)[0] || {}).id;
                    const released = await probaApi.release(artwork.artworkId, { versionId: artwork.currentVersionId, note: null, ...(interfaceId ? { interfaceId } : {}) });
                    this.createNotificationSuccess({ message: this.$tc('ld-proba.action.approve.successReleased') });
                    this.$emit('done', released, action);

                    return;
                } catch (error) {
                    // Übergabe nicht möglich (z. B. Ziel inzwischen offen): Freigabe steht, Dialog zur Übergabe öffnen
                    this.createNotificationSuccess({ message: this.$tc('ld-proba.action.approve.success') });
                    this.open = 'release';
                    this.$emit('done', artwork, null);

                    return;
                }
            }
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
