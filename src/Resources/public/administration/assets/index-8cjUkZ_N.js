import{a,p as i}from"./api-COFxZPzj.js";const s={template:`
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
            :help-text="block.text"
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

    <mt-banner v-if="blocksChanged" variant="attention">{{ $tc('ld-proba.action.blocksChanged') }}</mt-banner>
    <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit || saving" :is-loading="saving" @click="submit">
            {{ $tc('ld-proba.action.' + mode + '.submit') }}
        </mt-button>
    </template>
</sw-modal>`,emits:["close","done","conflict"],props:{artwork:{type:Object,required:!0},mode:{type:String,required:!0,validator:t=>["reject","question"].includes(t)}},data(){return{blocks:[],loadingBlocks:!0,selected:[],text:"",notify:!0,validDays:null,saving:!1,error:null,blocksChanged:!1}},computed:{canSubmit(){return this.selected.length>0||this.text.trim()!==""},preview(){const t=this.blocks.filter(e=>this.selected.includes(e.key)).map(e=>e.text.trim());return this.text.trim()&&t.push(this.text.trim()),t.join(`

`)}},async created(){try{if(await this.loadBlocks(),this.mode==="reject"){const t=(this.artwork.checklist||[]).filter(e=>!e.done&&e.result==="error").map(e=>e.ruleKey);this.selected=this.blocks.filter(e=>e.ruleKey&&t.includes(e.ruleKey)).map(e=>e.key)}}catch(t){this.error=a(t).detail}finally{this.loadingBlocks=!1}},methods:{async loadBlocks(){const{blocks:t}=await i.messageBlocks();this.blocks=t||[]},toggle(t,e){this.selected=e?[...new Set([...this.selected,t])]:this.selected.filter(l=>l!==t)},async submit(){this.saving=!0,this.error=null,this.blocksChanged=!1;const t={versionId:this.artwork.currentVersionId,blockKeys:this.blocks.filter(e=>this.selected.includes(e.key)).map(e=>e.key),text:this.text.trim()||void 0,notifyCustomer:this.notify};this.mode==="reject"&&(t.linkValidDays=this.validDays||null);try{const e=await i[this.mode](this.artwork.artworkId,t);this.$emit("done",e)}catch(e){const l=a(e);l.status===409&&l.meta.artwork?this.$emit("conflict",l):l.code==="PROBA__MESSAGE_BLOCK_UNKNOWN"?await this.refreshBlocks():this.error=l.detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.saving=!1}},async refreshBlocks(){try{await this.loadBlocks();const t=this.blocks.map(e=>e.key);this.selected=this.selected.filter(e=>t.includes(e)),this.blocksChanged=!0}catch(t){this.error=a(t).detail||this.$tc("ld-proba.workspace.unknownError")}}}};export{s as default};
