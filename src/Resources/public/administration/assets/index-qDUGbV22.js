const n={question:"resume",customer_action:"resume",missing:"upload",external_pending:"upload",manual_review:"approve",in_work:"approve",approved:"release",exchange_requested:"exchange_decide"},i=["release","exchange_decide"],r=["note","resume","approve","approval_request","approval_reminders_restart"],s={template:`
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
    <span v-if="artwork.paymentHold" class="lp-artwork-actions__hold ldd-muted">
        <mt-icon name="regular-lock" size="12px" />
        {{ $tc('ld-proba.paymentHold.actionsHint') }}
        <sw-help-text :text="$tc('ld-proba.paymentHold.actionsHelp')" />
    </span>
    <span v-else-if="!actions.length" class="ldd-muted">{{ $tc('ld-proba.action.none') }}</span>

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
</div>`,mixins:[Shopware.Mixin.getByName("notification")],emits:["done","conflict"],props:{artwork:{type:Object,required:!0},initialAction:{type:String,required:!1,default:null}},data(){return{open:null,noteModes:r,handoverModes:i,icons:{approve:"regular-checkmark-s",release:"regular-truck",exchange_decide:"regular-exchange",upload:"regular-upload",resume:"regular-play",approval_request:"regular-paper-plane",approval_reminders_restart:"regular-sync",reject:"regular-times-circle",question:"regular-question-circle",note:"regular-file-text"}}},created(){this.initialAction&&this.actions.includes(this.initialAction)&&(this.open=this.initialAction)},inject:{lddWorkspace:{from:"lddWorkspace",default:null}},computed:{actions(){if(this.lddWorkspace&&this.lddWorkspace.canEdit===!1)return[];const t=this.artwork.allowedActions||[],e=["approve","release","exchange_decide","upload","resume","approval_request","approval_reminders_restart","reject","question","note"].filter(o=>t.includes(o)),a=this.primary;return a&&e.includes(a)?[a,...e.filter(o=>o!==a)]:e},primary(){return n[this.artwork.status]||null}},methods:{finish(t){const e=this.open;if(this.open=null,e==="exchange_decide"){this.createNotificationSuccess({message:this.$tc(t.status==="released"?"ld-proba.action.exchange_decide.successDecline":"ld-proba.action.exchange_decide.successAccept")}),this.$emit("done",t,e);return}const a=e==="upload"?t.status==="exchange_requested"?"ld-proba.upload.successExchange":"ld-proba.upload.success":"ld-proba.action."+e+".success";this.createNotificationSuccess({message:this.$tc(a)}),this.$emit("done",t,e)},fail(t){this.open=null,this.$emit("conflict",t)}}};export{s as default};
