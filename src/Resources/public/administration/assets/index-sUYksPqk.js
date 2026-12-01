const n={question:"resume",customer_action:"resume",missing:"upload",external_pending:"upload"},a={template:`
<div class="lp-artwork-actions">
    <template v-for="action in actions" :key="action">
        <mt-button
            :variant="action === primary ? 'primary' : 'secondary'"
            size="small"
            :title="$tc('ld-proba.action.' + action + '.help')"
            @click="open = action"
        >
            <mt-icon :name="icons[action]" size="14px" />
            {{ $tc('ld-proba.action.' + action + '.button') }}
        </mt-button>
    </template>
    <span v-if="!actions.length" class="lp-muted">{{ $tc('ld-proba.action.none') }}</span>

    <lp-message-modal
        v-if="open === 'reject' || open === 'question'"
        :artwork="artwork"
        :mode="open"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
    <lp-note-modal
        v-if="open === 'note' || open === 'resume'"
        :artwork="artwork"
        :mode="open"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
    <lp-upload-modal
        v-if="open === 'upload'"
        :artwork="artwork"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
</div>`,mixins:[Shopware.Mixin.getByName("notification")],emits:["done","conflict"],props:{artwork:{type:Object,required:!0},initialAction:{type:String,required:!1,default:null}},data(){return{open:null,icons:{upload:"regular-upload",resume:"regular-play",reject:"regular-times-circle",question:"regular-question-circle",note:"regular-file-text"}}},created(){this.initialAction&&this.actions.includes(this.initialAction)&&(this.open=this.initialAction)},computed:{actions(){const t=this.artwork.allowedActions||[],e=["upload","resume","reject","question","note"].filter(o=>t.includes(o)),i=this.primary;return i&&e.includes(i)?[i,...e.filter(o=>o!==i)]:e},primary(){return n[this.artwork.status]||null}},methods:{finish(t){const e=this.open;this.open=null;const i=e==="upload"?t.status==="exchange_requested"?"ld-proba.upload.successExchange":"ld-proba.upload.success":"ld-proba.action."+e+".success";this.createNotificationSuccess({message:this.$tc(i)}),this.$emit("done",t)},fail(t){this.open=null,this.$emit("conflict",t)}}};export{a as default};
