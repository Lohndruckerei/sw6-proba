const i={question:"resume",customer_action:"resume",missing:"upload",external_pending:"upload",manual_review:"approve",in_work:"approve",approved:"release",exchange_requested:"exchange_decide"},n=["release","exchange_decide"],s=["note","resume","approve","approval_request","approval_reminders_restart"],r={template:`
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
    <lp-data-service-modal
        v-if="open === 'data_service'"
        :artwork="artwork"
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
</div>`,mixins:[Shopware.Mixin.getByName("notification")],emits:["done","conflict"],props:{artwork:{type:Object,required:!0},initialAction:{type:String,required:!1,default:null}},data(){return{open:null,noteModes:s,handoverModes:n,icons:{approve:"regular-checkmark-s",release:"regular-truck",exchange_decide:"regular-exchange",upload:"regular-upload",resume:"regular-play",approval_request:"regular-paper-plane",approval_reminders_restart:"regular-sync",reject:"regular-times-circle",question:"regular-question-circle",note:"regular-file-text",data_service:"regular-clock"}}},created(){this.initialAction&&this.actions.includes(this.initialAction)&&(this.open=this.initialAction)},watch:{initialAction(e){e&&this.actions.includes(e)?this.open=e:e&&this.createNotificationInfo({message:this.$tc("ld-proba.station.actionUnavailable")})}},inject:{lddWorkspace:{from:"lddWorkspace",default:null}},computed:{actions(){if(this.lddWorkspace&&this.lddWorkspace.canEdit===!1)return[];const e=this.artwork.allowedActions||[],t=["approve","release","exchange_decide","upload","resume","approval_request","approval_reminders_restart","reject","question","note","data_service"].filter(o=>e.includes(o)),a=this.primary;return a&&t.includes(a)?[a,...t.filter(o=>o!==a)]:t},primary(){return i[this.artwork.status]||null}},methods:{finish(e){const t=this.open;if(this.open=null,t==="exchange_decide"){this.createNotificationSuccess({message:this.$tc(e.status==="released"?"ld-proba.action.exchange_decide.successDecline":"ld-proba.action.exchange_decide.successAccept")}),this.$emit("done",e,t);return}const a=t==="upload"?e.status==="exchange_requested"?"ld-proba.upload.successExchange":"ld-proba.upload.success":"ld-proba.action."+t+".success";this.createNotificationSuccess({message:this.$tc(a)}),this.$emit("done",e,t)},fail(e){this.open=null,this.$emit("conflict",e)}}};export{r as default};
