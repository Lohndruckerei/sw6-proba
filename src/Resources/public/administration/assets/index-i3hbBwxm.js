import{p as r,a}from"./api-Cz2NmP2M.js";const i={template:`
<sw-modal :title="$tc('ld-proba.action.' + mode + '.title')" variant="small" @modal-close="$emit('close')">
    <p>{{ $tc('ld-proba.action.' + mode + '.intro') }}</p>
    <mt-textarea
        v-model="text"
        :label="$tc('ld-proba.action.' + mode + '.label')"
        :help-text="$tc('ld-proba.action.' + mode + '.fieldHelp')"
        :placeholder="$tc('ld-proba.action.' + mode + '.placeholder')"
        :maxlength="mode === 'note' ? 5000 : 1000"
        :required="mode === 'note'"
    />
    <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="(mode === 'note' && !text.trim()) || saving" :is-loading="saving" @click="submit">
            {{ $tc('ld-proba.action.' + mode + '.submit') }}
        </mt-button>
    </template>
</sw-modal>`,emits:["close","done","conflict"],props:{artwork:{type:Object,required:!0},mode:{type:String,required:!0,validator:t=>["note","resume"].includes(t)}},data(){return{text:"",saving:!1,error:null}},methods:{async submit(){this.saving=!0,this.error=null;try{const t=this.mode==="note"?await r.note(this.artwork.artworkId,this.text.trim()):await r.resume(this.artwork.artworkId,{versionId:this.artwork.currentVersionId,note:this.text.trim()||null});this.$emit("done",t)}catch(t){const e=a(t);e.status===409&&e.meta.artwork?this.$emit("conflict",e):this.error=e.detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.saving=!1}}}};export{i as default};
