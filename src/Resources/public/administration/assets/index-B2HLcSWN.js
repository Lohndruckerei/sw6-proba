import{j as a,a as l,n as d,M as n,k as o}from"./check-profiles-B6BSg2_D.js";const p={template:`
<div class="lp-check-profile-items">
    <div v-if="!texts.length" class="lp-check-profile-items__empty">
        <mt-icon name="regular-check-square" size="32px" />
        <strong>{{ $tc('ld-proba.profiles.items.emptyTitle') }}</strong>
        <span class="ldd-muted">{{ $tc('ld-proba.profiles.items.emptyText') }}</span>
    </div>
    <ol v-else class="lp-check-profile-items__list">
        <li
            v-for="(text, index) in texts"
            :key="index"
            class="lp-check-profile-items__row"
            :class="{ 'is--duplicate': duplicateIndexes.includes(index) }"
        >
            <span class="lp-check-profile-items__number">{{ index + 1 }}</span>
            <!-- hilfetext: nein (Zeile der Liste, Hilfe steht am Feld „Neuer Punkt“) -->
            <mt-text-field
                :model-value="text"
                :maxlength="maxLength"
                :disabled="disabled"
                :error="rowError(index)"
                :hint="lengthHint(text)"
                @update:model-value="setText(index, $event)"
            />
            <div class="lp-check-profile-items__actions">
                <mt-button
                    v-tooltip="$tc('ld-proba.profiles.items.up')"
                    variant="secondary"
                    size="small"
                    square
                    :disabled="disabled || index === 0"
                    @click="move(index, -1)"
                >
                    <mt-icon name="regular-chevron-up-xs" size="12px" />
                </mt-button>
                <mt-button
                    v-tooltip="$tc('ld-proba.profiles.items.down')"
                    variant="secondary"
                    size="small"
                    square
                    :disabled="disabled || index === texts.length - 1"
                    @click="move(index, 1)"
                >
                    <mt-icon name="regular-chevron-down-xs" size="12px" />
                </mt-button>
                <mt-button
                    v-tooltip="$tc('ld-proba.profiles.items.remove')"
                    variant="secondary"
                    size="small"
                    square
                    :disabled="disabled"
                    @click="remove(index)"
                >
                    <mt-icon name="regular-trash" size="12px" />
                </mt-button>
            </div>
        </li>
    </ol>

    <div v-if="!disabled" class="lp-check-profile-items__add">
        <mt-text-field
            v-model="draft"
            :label="$tc('ld-proba.profiles.items.new')"
            :help-text="$tc('ld-proba.profiles.items.newHelp')"
            :placeholder="$tc('ld-proba.profiles.items.newPlaceholder')"
            :maxlength="maxLength"
            :disabled="full"
            :hint="full ? $tc('ld-proba.profiles.items.full', { max }, 0) : lengthHint(draft)"
            @keydown.enter.prevent="add"
        />
        <mt-button variant="secondary" size="small" :disabled="!canAdd" @click="add">
            <mt-icon name="regular-plus-xs" size="16px" />
            {{ $tc('ld-proba.profiles.items.add') }}
        </mt-button>
    </div>
    <p class="ldd-muted lp-check-profile-items__count">
        {{ $tc('ld-proba.profiles.items.count', { count: filledCount, max }, 0) }}
        <template v-if="inheritedTexts.length">
            · {{ $tc('ld-proba.profiles.items.inherited', { count: inheritedTexts.length, items: inheritedTexts.join(' · ') }, inheritedTexts.length) }}
        </template>
    </p>
</div>`,emits:["update:value"],props:{value:{type:Array,required:!1,default:null},inherited:{type:Array,required:!1,default:null},disabled:{type:Boolean,required:!1,default:!1}},data(){return{draft:""}},computed:{max(){return n},maxLength(){return a},texts(){return o(this.value)},filledCount(){return this.texts.filter(e=>l(e)!=="").length},full(){return this.texts.length>=n},canAdd(){return!this.disabled&&!this.full&&l(this.draft)!==""},inheritedTexts(){return d(this.inherited)},duplicateIndexes(){const e=new Set(this.inheritedTexts.map(l)),i=[];return this.texts.forEach((t,s)=>{const r=l(t);r&&(e.has(r)&&i.push(s),e.add(r))}),i}},methods:{emitTexts(e){this.$emit("update:value",e.length?e:null)},setText(e,i){const t=[...this.texts];t[e]=String(i??""),this.emitTexts(t)},add(){this.canAdd&&(this.emitTexts([...this.texts,this.draft.trim()]),this.draft="")},remove(e){this.emitTexts(this.texts.filter((i,t)=>t!==e))},move(e,i){const t=e+i;if(t<0||t>=this.texts.length)return;const s=[...this.texts];[s[e],s[t]]=[s[t],s[e]],this.emitTexts(s)},rowError(e){if(!this.duplicateIndexes.includes(e))return null;const i=this.inheritedTexts.some(t=>l(t)===l(this.texts[e]));return{detail:this.$tc(i?"ld-proba.profiles.items.duplicateStandard":"ld-proba.profiles.items.duplicate")}},lengthHint(e){const i=String(e||"").length;return i>a-40?this.$tc("ld-proba.profiles.items.length",{length:i,max:a},0):""}}};export{p as default};
