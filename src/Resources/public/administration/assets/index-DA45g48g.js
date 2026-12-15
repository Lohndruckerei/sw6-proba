const n={question:"resume",customer_action:"resume",missing:"upload",external_pending:"upload",manual_review:"approve",in_work:"approve",approved:"release",exchange_requested:"exchange_decide"},o="proba:",s=["release","exchange_decide"],r=["note","resume","approve","approval_request","approval_reminders_restart"],c={template:`
<div class="lp-artwork-actions">
    <!-- Welle 5 (DESIGN 7.20/7.30): gemeinsame Aktionsleiste, Hauptschritt zuerst (main), Fachaktionen danach -->
    <ldd-station-actions v-if="stationActions.length" :actions="stationActions" @action="onAction" />
    <span v-if="artwork.paymentHold" class="lp-artwork-actions__hold ldd-muted">
        <mt-icon name="regular-lock" size="12px" />
        {{ $tc('ld-proba.paymentHold.actionsHint') }}
        <sw-help-text :text="$tc('ld-proba.paymentHold.actionsHelp')" />
    </span>
    <span v-else-if="!actions.length && canEdit" class="ldd-muted">{{ $tc('ld-proba.action.none') }}</span>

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
</div>`,mixins:[Shopware.Mixin.getByName("notification")],emits:["done","conflict"],props:{artwork:{type:Object,required:!0},initialAction:{type:String,required:!1,default:null}},data(){return{open:null,noteModes:r,handoverModes:s,icons:{approve:"regular-checkmark-s",release:"regular-truck",exchange_decide:"regular-exchange",upload:"regular-upload",resume:"regular-play",approval_request:"regular-paper-plane",approval_reminders_restart:"regular-sync",reject:"regular-times-circle",question:"regular-question-circle",note:"regular-file-text",data_service:"regular-clock"}}},created(){this.initialAction&&this.actions.includes(this.initialAction)&&(this.open=this.initialAction)},watch:{initialAction(e){e&&this.actions.includes(e)?this.open=e:e&&this.createNotificationInfo({message:this.$tc("ld-proba.station.actionUnavailable")})}},inject:{lddWorkspace:{from:"lddWorkspace",default:null}},computed:{actions(){if(this.lddWorkspace&&this.lddWorkspace.canEdit===!1)return[];const e=this.artwork.allowedActions||[],t=["approve","release","exchange_decide","upload","resume","approval_request","approval_reminders_restart","reject","question","note","data_service"].filter(a=>e.includes(a)),i=this.primary;return i&&t.includes(i)?[i,...t.filter(a=>a!==i)]:t},primary(){return n[this.artwork.status]||null},canEdit(){return!(this.lddWorkspace&&this.lddWorkspace.canEdit===!1)},stationActions(){return this.actions.map(e=>({key:o+e,label:this.$tc("ld-proba.action."+e+".button"),icon:this.icons[e],main:e===this.primary,tooltip:this.$tc("ld-proba.action."+e+".help"),reason:!1}))}},methods:{onAction({key:e}){const t=String(e||"").replace(o,"");this.actions.includes(t)&&(this.open=t)},finish(e){const t=this.open;if(this.open=null,t==="exchange_decide"){this.createNotificationSuccess({message:this.$tc(e.status==="released"?"ld-proba.action.exchange_decide.successDecline":"ld-proba.action.exchange_decide.successAccept")}),this.$emit("done",e,t);return}const i=t==="upload"?e.status==="exchange_requested"?"ld-proba.upload.successExchange":"ld-proba.upload.success":"ld-proba.action."+t+".success";this.createNotificationSuccess({message:this.$tc(i)}),this.$emit("done",e,t)},fail(e){this.open=null,this.$emit("conflict",e)}}};export{c as default};
