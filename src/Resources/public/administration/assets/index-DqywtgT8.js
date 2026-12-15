import{p as a,g as i,s as r}from"./ld-proba-DDGGoXQ8.js";const o={template:`
<sw-modal :title="$tc('ld-proba.action.data_service.title')" variant="small" @modal-close="$emit('close')">
    <p>{{ $tc('ld-proba.action.data_service.intro') }}</p>
    <mt-number-field
        :model-value="minutes"
        number-type="int"
        :min="1"
        :max="1440"
        :label="$tc('ld-proba.action.data_service.minutes')"
        :help-text="$tc('ld-proba.action.data_service.minutesHelp')"
        :placeholder="$tc('ld-proba.action.data_service.minutesPlaceholder')"
        @update:model-value="minutes = $event || null"
    />
    <mt-textarea
        v-model="note"
        :label="$tc('ld-proba.action.data_service.label')"
        :help-text="$tc('ld-proba.action.data_service.fieldHelp')"
        :placeholder="$tc('ld-proba.action.data_service.placeholder')"
        :maxlength="1000"
        required
    />
    <mt-banner variant="info">{{ $tc('ld-proba.action.data_service.notice') }}</mt-banner>
    <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!note.trim() || saving" :is-loading="saving" @click="submit">
            {{ $tc('ld-proba.action.data_service.submit') }}
        </mt-button>
    </template>
</sw-modal>`,emits:["close","done","conflict"],props:{artwork:{type:Object,required:!0}},data(){return{minutes:null,note:"",saving:!1,error:null}},methods:{async submit(){if(!(!this.note.trim()||this.saving)){this.saving=!0,this.error=null;try{this.$emit("done",await a.dataService(this.artwork.artworkId,{minutes:this.minutes||null,note:this.note.trim()}))}catch(e){const t=i(e);r(t)?this.$emit("conflict",t):this.error=t.detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.saving=!1}}}}};export{o as default};
