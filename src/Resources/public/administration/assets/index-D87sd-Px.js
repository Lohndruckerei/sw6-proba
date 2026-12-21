import{p as o,F as p,z as u,E as c,k as h}from"./ld-proba-CHomyfFQ.js";import{g as m}from"./format-BwsvVuBK.js";const b=["external_received","customer_by_mail","staff_correction"],$={template:`
<sw-modal :title="$tc('ld-proba.upload.title')" variant="default" @modal-close="close">
    <p class="lp-upload-modal__intro">{{ introText }}</p>

    <div class="lp-upload-modal__file">
        <label class="lp-upload-modal__label" :for="inputId">
            {{ $tc('ld-proba.upload.file') }}
            <sw-help-text :text="$tc('ld-proba.upload.fileHelp')" />
        </label>
        <input :id="inputId" ref="input" type="file" :disabled="busy" @change="onFile" />
        <p v-if="file" class="ldd-muted">{{ file.name }} · {{ size(file.size) }}</p>
    </div>

    <mt-select
        :model-value="reason"
        :label="$tc('ld-proba.upload.reason')"
        :help-text="$tc('ld-proba.upload.reasonHelp')"
        :options="reasonOptions"
        :disabled="busy"
        required
        @update:model-value="reason = $event"
    />

    <mt-textarea
        v-model="note"
        :label="$tc('ld-proba.upload.note')"
        :help-text="$tc('ld-proba.upload.noteHelp')"
        :placeholder="$tc('ld-proba.upload.notePlaceholder')"
        :maxlength="500"
        :disabled="busy"
    />

    <mt-checkbox
        :label="$tc('ld-proba.upload.keep')"
        :help-text="$tc('ld-proba.upload.keepHelp')"
        :checked="keep"
        :disabled="busy"
        @update:checked="keep = $event"
    />

    <div v-if="busy || progress === 100" class="lp-upload-modal__progress" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100">
        <div class="lp-upload-modal__bar"><span :style="{ width: progress + '%' }"></span></div>
        <span class="ldd-muted">{{ stepText }}</span>
    </div>

    <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="close">{{ busy ? $tc('ld-proba.upload.abort') : $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!file || !reason || busy" :is-loading="busy" @click="submit">
            {{ released ? $tc('ld-proba.upload.submitExchange') : $tc('ld-proba.upload.submit') }}
        </mt-button>
    </template>
</sw-modal>`,emits:["close","done","conflict"],props:{artwork:{type:Object,required:!0}},data(){return{file:null,reason:this.defaultReason(),note:"",keep:!0,busy:!1,progress:0,step:null,error:null,aborted:!1,inputId:`lp-upload-${Math.random().toString(36).slice(2,8)}`}},computed:{released(){return["released","exchange_requested"].includes(this.artwork.status)},introText(){return this.released?this.$tc("ld-proba.upload.introReleased"):this.artwork.currentVersionId?this.$tc("ld-proba.upload.introReplace"):this.$tc("ld-proba.upload.introFirst")},reasonOptions(){return b.map(e=>({value:e,label:this.$tc(`ld-proba.upload.reasons.${e}`)}))},stepText(){return this.step?this.$t(`ld-proba.upload.step.${this.step.name}`,this.step):""}},methods:{defaultReason(){return["missing","external_pending"].includes(this.artwork.status)?this.artwork.external?"external_received":"customer_by_mail":"staff_correction"},onFile(e){var t;this.file=((t=e.target.files)==null?void 0:t[0])||null,this.error=null,this.progress=0},close(){this.aborted=!0,this.$emit("close")},async submit(){this.busy=!0,this.error=null,this.aborted=!1,this.progress=0;try{this.step={name:"start"};const e=await o.uploadStart(this.artwork.artworkId,{fileName:this.file.name,size:this.file.size}),{uploadId:t,chunkSize:s,chunks:l}=e;for(let a=0;a<l;a+=1){if(this.aborted)return;const r=a*s,n=this.file.slice(r,Math.min(r+s,this.file.size));this.step={name:"chunk",current:a+1,total:l},await p(t,a,n,d=>{this.progress=Math.min(99,Math.round((r+d)/this.file.size*100))})}this.step={name:"check"};const i=await o.uploadComplete(t,{artworkId:this.artwork.artworkId,versionId:this.artwork.currentVersionId,reason:this.reason,note:this.note.trim()||null,keepDoneManualItems:this.keep});this.progress=100,this.$emit("done",i)}catch(e){const t=u(e);c(t)?this.$emit("conflict",t):this.error=h(e,this.$tc("ld-proba.workspace.unknownError"))}finally{this.busy=!1}},size(e){return m(e)}}};export{$ as default};
