import{p as r,z as i,E as l,k as o}from"./ld-proba-CSGjy6dE.js";const s={template:`
<ldd-reason-modal
    :title="$tc('ld-proba.action.data_service.title')"
    :text="$tc('ld-proba.action.data_service.intro')"
    :label="$tc('ld-proba.action.data_service.label')"
    :help-text="$tc('ld-proba.action.data_service.fieldHelp')"
    :placeholder="$tc('ld-proba.action.data_service.placeholder')"
    :confirm-label="$tc('ld-proba.action.data_service.submit')"
    :busy="saving"
    :error="error"
    @confirm="submit"
    @close="$emit('close')"
>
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
    <mt-banner variant="info">{{ $tc('ld-proba.action.data_service.notice') }}</mt-banner>
</ldd-reason-modal>`,emits:["close","done","conflict"],props:{artwork:{type:Object,required:!0}},data(){return{minutes:null,saving:!1,error:null}},methods:{async submit({reason:e}){if(!(!e||this.saving)){this.saving=!0,this.error=null;try{this.$emit("done",await r.dataService(this.artwork.artworkId,{minutes:this.minutes||null,note:e}))}catch(t){const a=i(t);l(a)?this.$emit("conflict",a):this.error=o(t,this.$tc("ld-proba.workspace.unknownError"))}finally{this.saving=!1}}}}};export{s as default};
