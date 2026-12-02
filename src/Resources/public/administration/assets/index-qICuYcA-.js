const i={question:"resume",customer_action:"resume",missing:"upload",external_pending:"upload",manual_review:"approve",in_work:"approve",approved:"release",exchange_requested:"exchange_decide"},n=["release","exchange_decide"],r=["note","resume","approve","approval_request","approval_reminders_restart"],s={template:`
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
        v-if="noteModes.includes(open)"
        :artwork="artwork"
        :mode="open"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
    <lp-handover-modal
        v-if="handoverModes.includes(open)"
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
</div>`,mixins:[Shopware.Mixin.getByName("notification")],emits:["done","conflict"],props:{artwork:{type:Object,required:!0},initialAction:{type:String,required:!1,default:null}},data(){return{open:null,noteModes:r,handoverModes:n,icons:{approve:"regular-checkmark-s",release:"regular-truck",exchange_decide:"regular-exchange",upload:"regular-upload",resume:"regular-play",approval_request:"regular-paper-plane",approval_reminders_restart:"regular-sync",reject:"regular-times-circle",question:"regular-question-circle",note:"regular-file-text"}}},created(){this.initialAction&&this.actions.includes(this.initialAction)&&(this.open=this.initialAction)},computed:{actions(){const e=this.artwork.allowedActions||[],t=["approve","release","exchange_decide","upload","resume","approval_request","approval_reminders_restart","reject","question","note"].filter(a=>e.includes(a)),o=this.primary;return o&&t.includes(o)?[o,...t.filter(a=>a!==o)]:t},primary(){return i[this.artwork.status]||null}},methods:{finish(e){const t=this.open;if(this.open=null,t==="exchange_decide"){this.createNotificationSuccess({message:this.$tc(e.status==="released"?"ld-proba.action.exchange_decide.successDecline":"ld-proba.action.exchange_decide.successAccept")}),this.$emit("done",e);return}const o=t==="upload"?e.status==="exchange_requested"?"ld-proba.upload.successExchange":"ld-proba.upload.success":"ld-proba.action."+t+".success";this.createNotificationSuccess({message:this.$tc(o)}),this.$emit("done",e)},fail(e){this.open=null,this.$emit("conflict",e)}}};export{s as default};
