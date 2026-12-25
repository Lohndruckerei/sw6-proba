import{p as r}from"./ld-proba-C1-vGjPM.js";import{m as c}from"./move-CsVwbxXO.js";const l={question:"resume",customer_action:"resume",missing:"upload",external_pending:"upload",manual_review:"approve",in_work:"approve",approved:"release",exchange_requested:"exchange_decide"},s="proba:",d=["release","exchange_decide"],p=["note","resume","approve","approval_request","approval_reminders_restart"],m={template:`
<div class="lp-artwork-actions">
    <!-- Welle 5 (DESIGN 7.20/7.30): gemeinsame Aktionsleiste, Hauptschritt zuerst (main), Fachaktionen danach -->
    <ldd-station-actions
        v-if="stationActions.length || move"
        :actions="stationActions"
        :move="move"
        :move-button="move ? artwork.ordo.moveButton : null"
        :return-button="move ? artwork.ordo.returnButton : null"
        :move-in="move ? artwork.ordo.moveIn : null"
        @action="onAction"
    />
    <span v-if="artwork.paymentHold" class="lp-artwork-actions__hold ldd-muted">
        <mt-icon name="regular-lock" size="12px" />
        {{ $tc('ld-proba.paymentHold.actionsHint') }}
        <sw-help-text :text="$tc('ld-proba.paymentHold.actionsHelp')" />
    </span>
    <span v-else-if="!actions.length && canEdit" class="ldd-muted">{{ $tc('ld-proba.action.none') }}</span>

    <!-- G-19: sw-modal hängt sich an body; die v-if-Hülle hält den Platzhalter hier, sonst fügt Vue beim Umbau der Leiste
         Elemente vor dem weggehängten Dialog ein (NotFoundError: insertBefore) -->
    <div v-if="open === 'reject' || open === 'question'">
        <lp-message-modal
            :artwork="artwork"
            :mode="open"
            @close="open = null"
            @done="finish"
            @conflict="fail"
        />
    </div>
    <div v-if="noteModes.includes(open)">
        <lp-note-modal
            :artwork="artwork"
            :mode="open"
            @close="open = null"
            @done="finish"
            @conflict="fail"
        />
    </div>
    <div v-if="handoverModes.includes(open)">
        <lp-handover-modal
            :artwork="artwork"
            :mode="open"
            @close="open = null"
            @done="finish"
            @conflict="fail"
        />
    </div>
    <div v-if="open === 'data_service'">
        <lp-data-service-modal
            :artwork="artwork"
            @close="open = null"
            @done="finish"
            @conflict="fail"
        />
    </div>
    <div v-if="open === 'upload'">
        <lp-upload-modal
            :artwork="artwork"
            @close="open = null"
            @done="finish"
            @conflict="fail"
        />
    </div>
</div>`,mixins:[Shopware.Mixin.getByName("notification")],emits:["done","conflict"],props:{artwork:{type:Object,required:!0},initialAction:{type:String,required:!1,default:null}},data(){return{open:null,noteModes:p,handoverModes:d,icons:{approve:"regular-checkmark-s",release:"regular-truck",exchange_decide:"regular-exchange",upload:"regular-upload",resume:"regular-play",approval_request:"regular-paper-plane",approval_reminders_restart:"regular-sync",reject:"regular-times-circle",question:"regular-question-circle",note:"regular-file-text",data_service:"regular-clock"}}},created(){this.initialAction&&this.actions.includes(this.initialAction)&&(this.open=this.initialAction)},watch:{initialAction(e){e&&this.actions.includes(e)?this.open=e:e&&this.createNotificationInfo({message:this.$tc("ld-proba.station.actionUnavailable")})}},inject:{lddWorkspace:{from:"lddWorkspace",default:null}},computed:{actions(){if(this.lddWorkspace&&this.lddWorkspace.canEdit===!1)return[];const e=this.artwork.allowedActions||[],t=["approve","release","exchange_decide","upload","resume","approval_request","approval_reminders_restart","reject","question","note","data_service"].filter(i=>e.includes(i)),o=this.primary;return o&&t.includes(o)?[o,...t.filter(i=>i!==o)]:t},primary(){return l[this.artwork.status]||null},canEdit(){return!(this.lddWorkspace&&this.lddWorkspace.canEdit===!1)},move(){return c(this.artwork.ordo,this.artwork.baseNumber,this.canEdit)},stationActions(){return this.actions.map(e=>({key:s+e,label:this.$tc("ld-proba.action."+e+".button"),icon:this.icons[e],main:e===this.primary,tooltip:this.$tc("ld-proba.action."+e+".help"),reason:!1}))}},methods:{onAction({key:e}){const t=String(e||"").replace(s,"");this.actions.includes(t)&&(this.open=t)},directRelease(e){const t=e.destination,o=((t==null?void 0:t.interfaces)||[]).filter(i=>i.active);return!!t&&t.target!==null&&!t.chooseable&&o.length<=1&&!e.reuse},async finish(e){const t=this.open;if(this.open=null,await this.$nextTick(),await new Promise(i=>{window.requestAnimationFrame(()=>window.setTimeout(i,0))}),t==="approve"&&e.status==="approved"&&(e.allowedActions||[]).includes("release")){if(!this.directRelease(e)){this.createNotificationSuccess({message:this.$tc("ld-proba.action.approve.success")}),this.open="release",this.$emit("done",e,null);return}try{const i=((e.destination.interfaces||[]).filter(n=>n.active)[0]||{}).id,a=await r.release(e.artworkId,{versionId:e.currentVersionId,note:null,...i?{interfaceId:i}:{}});this.createNotificationSuccess({message:this.$tc("ld-proba.action.approve.successReleased")}),this.$emit("done",a,t);return}catch{this.createNotificationSuccess({message:this.$tc("ld-proba.action.approve.success")}),this.open="release",this.$emit("done",e,null);return}}if(t==="exchange_decide"){this.createNotificationSuccess({message:this.$tc(e.status==="released"?"ld-proba.action.exchange_decide.successDecline":"ld-proba.action.exchange_decide.successAccept")}),this.$emit("done",e,t);return}const o=t==="upload"?e.status==="exchange_requested"?"ld-proba.upload.successExchange":"ld-proba.upload.success":"ld-proba.action."+t+".success";this.createNotificationSuccess({message:this.$tc(o)}),this.$emit("done",e,t)},fail(e){this.open=null,this.$emit("conflict",e)}}};export{m as default};
