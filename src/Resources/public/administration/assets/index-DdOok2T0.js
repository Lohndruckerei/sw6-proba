import{z as o,E as d,k as l,p as r}from"./ld-proba-CJBXMoQA.js";import{f as s}from"./format-BwsvVuBK.js";const c=["release","resend","exchange_decide"],m={template:`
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
</sw-modal>`,emits:["close","done","conflict"],props:{artwork:{type:Object,required:!0},mode:{type:String,required:!0,validator:e=>c.includes(e)},handover:{type:Object,required:!1,default:null}},data(){return{interfaceId:null,extendLinkDays:null,decision:"accept",text:"",saving:!1,error:null}},computed:{destination(){return this.artwork.destination||null},interfaces(){var e,t,i;return this.mode==="release"?(((e=this.destination)==null?void 0:e.interfaces)||[]).filter(a=>a.active):this.mode==="resend"&&((t=this.handover)!=null&&t.supplierId)&&this.handover.supplierId===((i=this.destination)==null?void 0:i.supplierId)?(this.destination.interfaces||[]).filter(a=>a.active):[]},interfaceOptions(){return this.interfaces.map(e=>({value:e.id,label:`${e.name} (${this.$tc("ld-proba.action.release.transport."+e.artworkMode)})`}))},blockedText(){return this.mode!=="release"?null:this.destination?this.destination.target===null?this.$tc("ld-proba.action.release.ordoOpen"):null:this.$tc("ld-proba.action.release.ordoOpen")},targetLine(){const e=this.destination;return!e||e.target===null?this.$tc("ld-proba.action.release.choose"):`${e.target==="opus"?this.$tc("ld-proba.file.internal"):e.supplierName||"–"} · ${this.$tc("ld-proba.file.destinationSource."+(e.source||"fallback"))}`},exchangeLine(){const e=this.artwork.exchange;return this.$t("ld-proba.file.exchangeLine",{number:e.versionNumber,date:s(e.requestedAt),source:this.$tc("ld-proba.file.source."+(e.source||"staff"))})},decisionOptions(){return["accept","decline"].map(e=>({value:e,label:this.$tc("ld-proba.action.exchange_decide."+e)}))},canSubmit(){return this.mode==="release"?!this.blockedText:this.mode==="exchange_decide"?!!this.decision:!!this.handover},submitLabel(){return this.mode==="exchange_decide"?this.$tc("ld-proba.action.exchange_decide.submit_"+this.decision):this.$tc("ld-proba.action."+this.mode+".submit")}},created(){var t;const e=this.interfaces.find(i=>i.isDefault)||this.interfaces[0];this.interfaceId=((t=this.handover)==null?void 0:t.interfaceId)||(e==null?void 0:e.id)||null},methods:{request(e){const t=this.artwork.artworkId,i=e||null;if(this.mode==="release"){const a={versionId:this.artwork.currentVersionId,note:i};return this.interfaceId&&this.interfaces.some(n=>n.id===this.interfaceId)&&(a.interfaceId=this.interfaceId),r.release(t,a)}return this.mode==="resend"?r.resend(this.handover.id,{interfaceId:this.interfaceId||null,extendLinkDays:this.extendLinkDays||null}):r.exchangeDecide(t,{versionId:this.artwork.exchange.versionId,decision:this.decision,note:i,text:this.decision==="decline"&&this.text.trim()||null})},async submit({reason:e=""}={}){this.saving=!0,this.error=null;try{this.$emit("done",await this.request(e))}catch(t){const i=o(t);d(i)?this.$emit("conflict",i):this.error=l(t,this.$tc("ld-proba.workspace.unknownError"))}finally{this.saving=!1}}}};export{m as default};
