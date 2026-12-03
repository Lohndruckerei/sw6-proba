import{a as l,p as n}from"./api-COFxZPzj.js";const o=["release","resend","exchange_decide"],c={template:`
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
</sw-modal>`,emits:["close","done","conflict"],props:{artwork:{type:Object,required:!0},mode:{type:String,required:!0,validator:e=>o.includes(e)},handover:{type:Object,required:!1,default:null}},data(){var a;const e=this.artwork.destination,t=e!=null&&e.chooseable?e.suppliers||[]:[],i=(e==null?void 0:e.supplierId)||((a=t.find(r=>r.isDefault))==null?void 0:a.id)||null;return{supplierId:t.some(r=>r.id===i)?i:null,extraSuppliers:[],interfaceId:null,extendLinkDays:null,decision:"accept",text:"",note:"",saving:!1,error:null}},computed:{destination(){return this.artwork.destination||null},suppliers(){var t;const e=(t=this.destination)!=null&&t.chooseable?this.destination.suppliers||[]:[];return e.length?e:this.extraSuppliers},supplierOptions(){return this.suppliers.map(e=>({value:e.id,label:e.name+(e.internal?` (${this.$tc("ld-proba.file.internal")})`:"")+(e.isDefault?` · ${this.$tc("ld-proba.action.release.default")}`:"")}))},interfaces(){var e,t,i,a;return this.mode==="release"?!this.supplierOptions.length||this.supplierId===((e=this.destination)==null?void 0:e.supplierId)?(((t=this.destination)==null?void 0:t.interfaces)||[]).filter(s=>s.active):[]:this.mode==="resend"&&((i=this.handover)!=null&&i.supplierId)&&this.handover.supplierId===((a=this.destination)==null?void 0:a.supplierId)?(this.destination.interfaces||[]).filter(r=>r.active):[]},interfaceOptions(){return this.interfaces.map(e=>({value:e.id,label:`${e.name} (${this.$tc("ld-proba.action.release.transport."+e.artworkMode)})`}))},blockedText(){return this.mode!=="release"?null:this.destination?this.destination.target===null&&this.destination.reason==="no_supplier"?this.$tc("ld-proba.file.destinationOpen.no_supplier"):this.destination.target===null&&!this.supplierOptions.length?this.$tc("ld-proba.file.destinationOpen.no_default"):null:this.$tc("ld-proba.action.release.ordoOpen")},targetLine(){const e=this.destination;return!e||e.target===null?this.$tc("ld-proba.action.release.choose"):`${e.target==="opus"?this.$tc("ld-proba.file.internal"):e.supplierName||"–"} · ${this.$tc("ld-proba.file.destinationSource."+(e.source||"fallback"))}`},exchangeLine(){const e=this.artwork.exchange;return this.$t("ld-proba.file.exchangeLine",{number:e.versionNumber,date:Shopware.Utils.format.date(e.requestedAt),source:this.$tc("ld-proba.file.source."+(e.source||"staff"))})},decisionOptions(){return["accept","decline"].map(e=>({value:e,label:this.$tc("ld-proba.action.exchange_decide."+e)}))},canSubmit(){return this.mode==="release"?!this.blockedText&&(!this.supplierOptions.length||!!this.supplierId):this.mode==="exchange_decide"?!!this.decision:!!this.handover},submitLabel(){return this.mode==="exchange_decide"?this.$tc("ld-proba.action.exchange_decide.submit_"+this.decision):this.$tc("ld-proba.action."+this.mode+".submit")}},created(){var t;const e=this.interfaces.find(i=>i.isDefault)||this.interfaces[0];this.interfaceId=((t=this.handover)==null?void 0:t.interfaceId)||(e==null?void 0:e.id)||null},methods:{request(){const e=this.artwork.artworkId,t=this.note.trim()||null;if(this.mode==="release"){const i={versionId:this.artwork.currentVersionId,note:t};return this.supplierOptions.length&&(i.supplierId=this.supplierId),this.interfaceId&&this.interfaces.some(a=>a.id===this.interfaceId)&&(i.interfaceId=this.interfaceId),n.release(e,i)}return this.mode==="resend"?n.resend(this.handover.id,{interfaceId:this.interfaceId||null,extendLinkDays:this.extendLinkDays||null}):n.exchangeDecide(e,{versionId:this.artwork.exchange.versionId,decision:this.decision,note:t,text:this.decision==="decline"&&this.text.trim()||null})},async submit(){this.saving=!0,this.error=null;try{this.$emit("done",await this.request())}catch(e){const t=l(e);t.code==="PROBA__TARGET_OPEN"&&(t.meta.suppliers||[]).length&&!this.supplierOptions.length?(this.extraSuppliers=t.meta.suppliers,this.error=this.$tc("ld-proba.action.release.chooseNow")):t.status===409&&t.meta.artwork?this.$emit("conflict",t):this.error=t.detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.saving=!1}}}};export{c as default};
