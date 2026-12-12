import{I as s,i as o,r as d}from"./check-profiles-B6BSg2_D.js";const a={template:`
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
</div>`,emits:["update:value"],props:{value:{type:Object,required:!1,default:null},inherited:{type:Object,required:!1,default:null},isDefault:{type:Boolean,required:!1,default:!1},disabled:{type:Boolean,required:!1,default:!1}},computed:{inkKey(){return"color.total_ink"},inkFields(){return["threshold","errorThreshold"]},rows(){return o.map(e=>{var i;const l=((i=this.value)==null?void 0:i[e])??null;let r="inherit";return l&&(r=l.enabled===!1?"off":"on"),{key:e,snippet:d(e),entry:l,mode:r}})},modeOptions(){return[{value:"inherit",label:this.$tc(this.isDefault?"ld-proba.profiles.rules.mode.core":"ld-proba.profiles.rules.mode.inherit")},{value:"on",label:this.$tc("ld-proba.profiles.rules.mode.on")},{value:"off",label:this.$tc("ld-proba.profiles.rules.mode.off")}]},limitsHint(){const e=this.inheritedLimit("threshold"),l=this.inheritedLimit("errorThreshold"),r=e.fromProfile||l.fromProfile;return this.$tc(r?"ld-proba.profiles.rules.limitsInherited":"ld-proba.profiles.rules.limitsCore",{threshold:e.value,errorThreshold:l.value},0)},severityOptions(){return[{value:"",label:this.$tc("ld-proba.profiles.rules.severity.rule")},{value:"warning",label:this.$tc("ld-proba.profiles.rules.severity.warning")},{value:"error",label:this.$tc("ld-proba.profiles.rules.severity.error")}]}},methods:{emitRules(e){this.$emit("update:value",Object.keys(e).length?e:null)},setMode(e,l){const r={...this.value||{}};if(l==="inherit")delete r[e];else if(l==="off")r[e]={enabled:!1};else{const{enabled:i,...t}=r[e]||{};r[e]={enabled:!0,...t}}this.emitRules(r)},setField(e,l,r){var t;const i={enabled:!0,...((t=this.value)==null?void 0:t[e])||{}};r===null?delete i[l]:i[l]=r,this.emitRules({...this.value||{},[e]:i})},inheritedText(e){var i;if(this.isDefault)return this.$tc("ld-proba.profiles.rules.coreDefault");const l=(i=this.inherited)==null?void 0:i[e];if(!l)return this.$tc("ld-proba.profiles.rules.inheritedCore");if(l.enabled===!1)return this.$tc("ld-proba.profiles.rules.inheritedOff");const r=l.severity?this.$tc("ld-proba.profiles.rules.severity."+l.severity):this.$tc("ld-proba.profiles.rules.severity.rule");return this.$tc("ld-proba.profiles.rules.inheritedOn",{severity:r},0)},inheritedLimit(e){var r,i;const l=this.isDefault?null:(i=(r=this.inherited)==null?void 0:r[this.inkKey])==null?void 0:i[e];return{value:l??s[e],fromProfile:l!=null}},limitPlaceholder(e){return String(this.inheritedLimit(e).value)}}};export{a as default};
