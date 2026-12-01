/**
 * Aktionen der Akte (B4): nur was der Server in `allowedActions` erlaubt (Stand und Recht ld_proba.editor).
 * Eine Hauptaktion je Stand (primär), die übrigen als Nebenaktionen. Freigeben, Korrekturabzug, Upload,
 * Übergeben und Datentausch folgen mit B5–B7.
 *
 * Ereignisse: done(artwork) nach Erfolg, conflict(failure) bei 409 (veraltete Version bzw. Stand, W5).
 */
const PRIMARY = {
    question: 'resume',
    customer_action: 'resume',
};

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
    <span v-if="!actions.length" class="lp-muted">{{ $tc('ld-proba.action.none') }}</span>

    <lp-message-modal
        v-if="open === 'reject' || open === 'question'"
        :artwork="artwork"
        :mode="open"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
    <lp-note-modal
        v-if="open === 'note' || open === 'resume'"
        :artwork="artwork"
        :mode="open"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
</div>`,

    mixins: [Shopware.Mixin.getByName('notification')],

    emits: ['done', 'conflict'],

    props: {
        artwork: { type: Object, required: true },
    },

    data() {
        return {
            open: null,
            icons: { resume: 'regular-play', reject: 'regular-times-circle', question: 'regular-question-circle', note: 'regular-file-text' },
        };
    },

    computed: {
        /** Reihenfolge: Hauptaktion zuerst, dann Fehlermeldung, Rückfrage, Notiz */
        actions() {
            const allowed = this.artwork.allowedActions || [];
            const order = ['resume', 'reject', 'question', 'note'].filter((action) => allowed.includes(action));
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
            this.createNotificationSuccess({ message: this.$tc('ld-proba.action.' + action + '.success') });
            this.$emit('done', artwork);
        },

        fail(failure) {
            this.open = null;
            this.$emit('conflict', failure);
        },
    },
};
