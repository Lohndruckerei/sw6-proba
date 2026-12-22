import{z as s,E as l,k as n,p as o}from"./ld-proba-Bl-kldUI.js";const i={note:5e3,resume:1e3,approve:1e3,approval_request:5e3,approval_reminders_restart:1e3},p={template:`
<ldd-reason-modal
    :title="$tc('ld-proba.action.' + mode + '.title')"
    :text="$tc('ld-proba.action.' + mode + '.intro')"
    :label="$tc('ld-proba.action.' + mode + '.label')"
    :help-text="$tc('ld-proba.action.' + mode + '.fieldHelp')"
    :placeholder="$tc('ld-proba.action.' + mode + '.placeholder')"
    :confirm-label="$tc('ld-proba.action.' + mode + '.submit')"
    :maxlength="max"
    :required="mode === 'note'"
    :busy="saving"
    :error="openItems.length ? null : error"
    @confirm="submit"
    @close="$emit('close')"
>
    <mt-banner v-if="openItems.length" variant="critical">
        {{ error }}
        <ul class="lp-note-modal__items">
            <li v-for="item in openItems" :key="item.id">{{ itemLabel(item) }}</li>
        </ul>
    </mt-banner>
</ldd-reason-modal>`,emits:["close","done","conflict"],props:{artwork:{type:Object,required:!0},mode:{type:String,required:!0,validator:t=>Object.keys(i).includes(t)}},data(){return{saving:!1,error:null,openItems:[]}},computed:{max(){return i[this.mode]}},methods:{request(t){const e=this.artwork.artworkId,r=this.artwork.currentVersionId,a=t||null;return{note:()=>o.note(e,t),resume:()=>o.resume(e,{versionId:r,note:a}),approve:()=>o.approve(e,{versionId:r,note:a}),approval_request:()=>o.approvalRequest(e,{versionId:r,text:a}),approval_reminders_restart:()=>o.approvalRemindersRestart(e,{reason:a})}[this.mode]()},async submit({reason:t}){this.saving=!0,this.error=null,this.openItems=[];try{this.$emit("done",await this.request(t))}catch(e){const r=s(e);r.code==="PROBA__CHECKLIST_OPEN"?(this.error=this.$tc("ld-proba.action.approve.blocked"),this.openItems=r.meta.items||[]):l(r)?this.$emit("conflict",r):this.error=n(e,this.$tc("ld-proba.workspace.unknownError"))}finally{this.saving=!1}},itemLabel(t){const e=(this.artwork.checklist||[]).find(r=>r.id===t.id);return[(e==null?void 0:e.label)||t.ruleKey,t.message].filter(Boolean).join(": ")}}};export{p as default};
