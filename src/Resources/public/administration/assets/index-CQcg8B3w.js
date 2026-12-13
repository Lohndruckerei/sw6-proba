import{g as t,b as r}from"./ld-proba-1Gt4HI8y.js";const a=["jpg","png"],s={template:`
<div class="lp-file-preview">
    <mt-loader v-if="loading" />
    <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
    <template v-else-if="url">
        <img v-if="isImage" class="lp-file-preview__image" :src="url" :alt="file.fileName" />
        <iframe v-else class="lp-file-preview__pdf" :src="url" :title="file.fileName"></iframe>
    </template>
    <mt-empty-state
        v-else
        icon="regular-file-text"
        :headline="$tc('ld-proba.file.preview.noneTitle')"
        :description="$tc('ld-proba.file.preview.noneText')"
    />
    <div class="lp-file-preview__actions">
        <mt-button variant="secondary" size="small" :disabled="downloading" @click="download">
            <mt-icon name="regular-cloud-download" size="14px" />
            {{ $tc('ld-proba.file.preview.download') }}
        </mt-button>
        <span class="ldd-muted">{{ $tc('ld-proba.file.preview.downloadHelp') }}</span>
    </div>
</div>`,props:{file:{type:Object,required:!0}},data(){return{url:null,loading:!1,error:null,downloading:!1}},computed:{isImage(){return a.includes(this.file.type)},canPreview(){var e;return!!((e=this.file.preview)!=null&&e.browser)&&(this.isImage||this.file.type==="pdf"||this.file.type==="ai")}},watch:{"file.id":{immediate:!0,handler(){this.load()}}},beforeUnmount(){this.release()},methods:{release(){this.url&&(URL.revokeObjectURL(this.url),this.url=null)},async load(){if(this.release(),this.error=null,!!this.canPreview){this.loading=!0;try{const{blob:e}=await t(this.file.fileUrl),l=this.isImage?e:new Blob([e],{type:"application/pdf"});this.url=URL.createObjectURL(l)}catch(e){this.error=this.$t("ld-proba.file.preview.loadError",{detail:r(e).detail})}finally{this.loading=!1}}},async download(){this.downloading=!0;try{const{blob:e,fileName:l}=await t(this.file.fileUrl,!0),i=document.createElement("a");i.href=URL.createObjectURL(e),i.download=l||this.file.fileName,document.body.appendChild(i),i.click(),i.remove(),window.setTimeout(()=>URL.revokeObjectURL(i.href),1e4)}catch(e){this.error=this.$t("ld-proba.file.preview.loadError",{detail:r(e).detail})}finally{this.downloading=!1}}}};export{s as default};
