import { DEEP_RULES, INK_DEFAULTS, ruleSnippetKey } from '../../check-profiles';

/**
 * Regeln je Prüfregel im Prüfprofil (B9b). Gespeichert in `rules{key: {enabled, severity, threshold, errorThreshold}}`,
 * so wie OpenToolsEngine/PreflightRequest es lesen. Eine Regel ohne Eintrag erbt ganz vom weniger spezifischen Profil
 * (CheckProfileResolver: der Eintrag des spezifischeren Profils ersetzt den ganzen Eintrag der Regel).
 *
 * Nur Regeln der Tiefenprüfung (bei „Mit Datencheck“) werten das aus; die Schnellprüfung nicht. Deshalb stehen hier
 * nur diese Regeln, sonst wäre die Einstellung wirkungslos.
 */
export default {
    template: `
<div class="lp-check-profile-rules">
    <div v-for="rule in rows" :key="rule.key" class="lp-check-profile-rules__row" :class="{ 'is--inherited': rule.mode === 'inherit' }">
        <div class="lp-check-profile-rules__name">
            <strong>{{ $tc('ld-proba.profiles.rules.name.' + rule.snippet) }}</strong>
            <code class="ldd-muted">{{ rule.key }}</code>
            <small class="ldd-muted">{{ $tc('ld-proba.profiles.rules.help.' + rule.snippet) }}</small>
        </div>
        <sw-single-select
            :value="rule.mode"
            :options="modeOptions"
            value-property="value"
            label-property="label"
            :label="$tc('ld-proba.profiles.rules.column.mode')"
            :help-text="$tc('ld-proba.profiles.rules.modeHelp')"
            :disabled="disabled"
            @update:value="setMode(rule.key, $event)"
        />
        <sw-single-select
            :value="rule.entry?.severity || ''"
            :options="severityOptions"
            value-property="value"
            label-property="label"
            :label="$tc('ld-proba.profiles.rules.column.severity')"
            :help-text="$tc('ld-proba.profiles.rules.severityHelp')"
            :disabled="disabled || rule.mode !== 'on'"
            @update:value="setField(rule.key, 'severity', $event || null)"
        />
        <div class="lp-check-profile-rules__limits">
            <template v-if="rule.key === inkKey">
                <mt-number-field
                    v-for="field in inkFields"
                    :key="field"
                    :model-value="rule.entry?.[field] ?? null"
                    number-type="int"
                    :min="100"
                    :max="400"
                    :step="5"
                    :label="$tc('ld-proba.profiles.rules.field.' + field)"
                    :help-text="$tc('ld-proba.profiles.rules.field.' + field + 'Help')"
                    :placeholder="limitPlaceholder(field)"
                    :disabled="disabled || rule.mode !== 'on'"
                    @update:model-value="setField(rule.key, field, $event === '' || $event === undefined ? null : $event)"
                />
                <p class="ldd-muted lp-check-profile-rules__limits-hint">{{ limitsHint }}</p>
            </template>
            <span v-else class="ldd-muted">{{ $tc('ld-proba.profiles.rules.noLimits') }}</span>
        </div>
        <p v-if="rule.mode === 'inherit'" class="ldd-muted lp-check-profile-rules__inherited">{{ inheritedText(rule.key) }}</p>
    </div>
</div>`,

    emits: ['update:value'],

    props: {
        /** rules des Profils (null = alles erben) */
        value: { type: Object, required: false, default: null },
        /** rules des Standardprofils, für den Hinweis „erbt“ (null beim Standardprofil selbst) */
        inherited: { type: Object, required: false, default: null },
        isDefault: { type: Boolean, required: false, default: false },
        disabled: { type: Boolean, required: false, default: false },
    },

    computed: {
        inkKey() {
            return 'color.total_ink';
        },

        inkFields() {
            return ['threshold', 'errorThreshold'];
        },

        rows() {
            return DEEP_RULES.map((key) => {
                const entry = this.value?.[key] ?? null;
                let mode = 'inherit';
                if (entry) {
                    mode = entry.enabled === false ? 'off' : 'on';
                }

                return { key, snippet: ruleSnippetKey(key), entry, mode };
            });
        },

        modeOptions() {
            return [
                { value: 'inherit', label: this.$tc(this.isDefault ? 'ld-proba.profiles.rules.mode.core' : 'ld-proba.profiles.rules.mode.inherit') },
                { value: 'on', label: this.$tc('ld-proba.profiles.rules.mode.on') },
                { value: 'off', label: this.$tc('ld-proba.profiles.rules.mode.off') },
            ];
        },

        /** Hinweis unter den Grenzen: was leer gilt und woher */
        limitsHint() {
            const threshold = this.inheritedLimit('threshold');
            const errorThreshold = this.inheritedLimit('errorThreshold');
            const fromProfile = threshold.fromProfile || errorThreshold.fromProfile;

            return this.$tc(fromProfile ? 'ld-proba.profiles.rules.limitsInherited' : 'ld-proba.profiles.rules.limitsCore', {
                threshold: threshold.value,
                errorThreshold: errorThreshold.value,
            }, 0);
        },

        severityOptions() {
            return [
                { value: '', label: this.$tc('ld-proba.profiles.rules.severity.rule') },
                { value: 'warning', label: this.$tc('ld-proba.profiles.rules.severity.warning') },
                { value: 'error', label: this.$tc('ld-proba.profiles.rules.severity.error') },
            ];
        },
    },

    methods: {
        emitRules(rules) {
            this.$emit('update:value', Object.keys(rules).length ? rules : null);
        },

        setMode(key, mode) {
            const rules = { ...(this.value || {}) };
            if (mode === 'inherit') {
                delete rules[key];
            } else if (mode === 'off') {
                rules[key] = { enabled: false };
            } else {
                // eingeschaltet: Schwere und Grenzen bleiben, falls schon gesetzt
                const { enabled, ...rest } = rules[key] || {};
                rules[key] = { enabled: true, ...rest };
            }
            this.emitRules(rules);
        },

        setField(key, field, value) {
            const entry = { enabled: true, ...(this.value?.[key] || {}) };
            if (value === null) {
                delete entry[field];
            } else {
                entry[field] = value;
            }
            this.emitRules({ ...(this.value || {}), [key]: entry });
        },

        /** Was gilt, wenn die Regel erbt: Eintrag des Standardprofils, sonst Vorgabe von Proba */
        inheritedText(key) {
            if (this.isDefault) {
                return this.$tc('ld-proba.profiles.rules.coreDefault');
            }
            const entry = this.inherited?.[key];
            if (!entry) {
                return this.$tc('ld-proba.profiles.rules.inheritedCore');
            }
            if (entry.enabled === false) {
                return this.$tc('ld-proba.profiles.rules.inheritedOff');
            }
            const severity = entry.severity ? this.$tc('ld-proba.profiles.rules.severity.' + entry.severity) : this.$tc('ld-proba.profiles.rules.severity.rule');

            return this.$tc('ld-proba.profiles.rules.inheritedOn', { severity }, 0);
        },

        /** Geerbte Grenze des Farbauftrags: Standardprofil, sonst Vorgabe von Proba (300/340 %) */
        inheritedLimit(field) {
            const inherited = this.isDefault ? null : this.inherited?.[this.inkKey]?.[field];

            return { value: inherited ?? INK_DEFAULTS[field], fromProfile: inherited != null };
        },

        /** Platzhalter nur mit der Zahl (die Felder sind schmal); woher sie kommt, steht im Hinweis darunter */
        limitPlaceholder(field) {
            return String(this.inheritedLimit(field).value);
        },
    },
};
