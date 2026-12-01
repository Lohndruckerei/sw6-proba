import{p as i,a}from"./api-_tr06_wX.js";const r={template:`
<sw-modal :title="$tc('ld-proba.action.' + mode + '.title')" variant="default" @modal-close="$emit('close')">
    <p class="lp-message-modal__intro">{{ $tc('ld-proba.action.' + mode + '.intro') }}</p>

    <mt-loader v-if="loadingBlocks" />
    <fieldset v-else-if="blocks.length" class="lp-message-modal__blocks">
        <legend>
            {{ $tc('ld-proba.action.blocks') }}
            <sw-help-text :text="$tc('ld-proba.action.blocksHelp')" />
        </legend>
        <mt-checkbox
            v-for="block in blocks"
            :key="block.key"
            :label="block.name"
            :checked="selected.includes(block.key)"
            @update:checked="toggle(block.key, $event)"
        />
    </fieldset>

    <mt-textarea
        v-model="text"
        :label="$tc('ld-proba.action.text')"
        :help-text="$tc('ld-proba.action.textHelp')"
        :placeholder="$tc('ld-proba.action.' + mode + '.placeholder')"
        :maxlength="5000"
    />

    <mt-checkbox
        :label="$tc('ld-proba.action.notify')"
        :help-text="$tc('ld-proba.action.notifyHelp')"
        :checked="notify"
        @update:checked="notify = $event"
    />

    <mt-number-field
        v-if="mode === 'reject'"
        :model-value="validDays"
        number-type="int"
        :min="1"
        :max="365"
        :label="$tc('ld-proba.action.validDays')"
        :help-text="$tc('ld-proba.action.validDaysHelp')"
        :placeholder="$tc('ld-proba.action.validDaysPlaceholder')"
        @update:model-value="validDays = $event || null"
    />

    <div v-if="preview" class="lp-message-modal__preview">
        <strong>{{ $tc('ld-proba.action.preview') }}</strong>
        <p>{{ preview }}</p>
    </div>

    <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit || saving" :is-loading="saving" @click="submit">
            {{ $tc('ld-proba.action.' + mode + '.submit') }}
        </mt-button>
    </template>
</sw-modal>`,emits:["close","done","conflict"],props:{artwork:{type:Object,required:!0},mode:{type:String,required:!0,validator:l=>["reject","question"].includes(l)}},data(){return{blocks:[],loadingBlocks:!0,selected:[],text:"",notify:!0,validDays:null,saving:!1,error:null}},computed:{canSubmit(){return this.selected.length>0||this.text.trim()!==""},preview(){const l=this.blocks.filter(t=>this.selected.includes(t.key)).map(t=>t.text.trim());return this.text.trim()&&l.push(this.text.trim()),l.join(`

`)}},async created(){try{const{blocks:l}=await i.messageBlocks();if(this.blocks=l||[],this.mode==="reject"){const t=(this.artwork.checklist||[]).filter(e=>!e.done&&e.result==="error").map(e=>e.ruleKey);this.selected=this.blocks.filter(e=>e.ruleKey&&t.includes(e.ruleKey)).map(e=>e.key)}}catch(l){this.error=a(l).detail}finally{this.loadingBlocks=!1}},methods:{toggle(l,t){this.selected=t?[...new Set([...this.selected,l])]:this.selected.filter(e=>e!==l)},async submit(){this.saving=!0,this.error=null;const l={versionId:this.artwork.currentVersionId,blockKeys:this.blocks.filter(t=>this.selected.includes(t.key)).map(t=>t.key),text:this.text.trim()||void 0,notifyCustomer:this.notify};this.mode==="reject"&&(l.linkValidDays=this.validDays||null);try{const t=await i[this.mode](this.artwork.artworkId,l);this.$emit("done",t)}catch(t){const e=a(t);e.status===409&&e.meta.artwork?this.$emit("conflict",e):this.error=e.detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.saving=!1}}}};export{r as default};
