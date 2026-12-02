import{a as i,p as o}from"./api-COFxZPzj.js";const a={note:5e3,resume:1e3,approve:1e3,approval_request:5e3,approval_reminders_restart:1e3},l={template:`
<sw-modal :title="$tc('ld-proba.action.' + mode + '.title')" variant="small" @modal-close="$emit('close')">
    <p>{{ $tc('ld-proba.action.' + mode + '.intro') }}</p>
    <mt-textarea
        v-model="text"
        :label="$tc('ld-proba.action.' + mode + '.label')"
        :help-text="$tc('ld-proba.action.' + mode + '.fieldHelp')"
        :placeholder="$tc('ld-proba.action.' + mode + '.placeholder')"
        :maxlength="max"
        :required="mode === 'note'"
    />
    <mt-banner v-if="error" variant="critical">
        {{ error }}
        <ul v-if="openItems.length" class="lp-note-modal__items">
            <li v-for="item in openItems" :key="item.id">{{ itemLabel(item) }}</li>
        </ul>
    </mt-banner>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="(mode === 'note' && !text.trim()) || saving" :is-loading="saving" @click="submit">
            {{ $tc('ld-proba.action.' + mode + '.submit') }}
        </mt-button>
    </template>
</sw-modal>`,emits:["close","done","conflict"],props:{artwork:{type:Object,required:!0},mode:{type:String,required:!0,validator:e=>Object.keys(a).includes(e)}},data(){return{text:"",saving:!1,error:null,openItems:[]}},computed:{max(){return a[this.mode]}},methods:{request(){const e=this.artwork.artworkId,t=this.artwork.currentVersionId,r=this.text.trim()||null;return{note:()=>o.note(e,this.text.trim()),resume:()=>o.resume(e,{versionId:t,note:r}),approve:()=>o.approve(e,{versionId:t,note:r}),approval_request:()=>o.approvalRequest(e,{versionId:t,text:r}),approval_reminders_restart:()=>o.approvalRemindersRestart(e,{reason:r})}[this.mode]()},async submit(){this.saving=!0,this.error=null,this.openItems=[];try{this.$emit("done",await this.request())}catch(e){const t=i(e);t.code==="PROBA__CHECKLIST_OPEN"?(this.error=this.$tc("ld-proba.action.approve.blocked"),this.openItems=t.meta.items||[]):t.status===409&&t.meta.artwork?this.$emit("conflict",t):this.error=t.detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.saving=!1}},itemLabel(e){const t=(this.artwork.checklist||[]).find(r=>r.id===e.id);return[(t==null?void 0:t.label)||e.ruleKey,e.message].filter(Boolean).join(": ")}}};export{l as default};
