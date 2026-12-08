/* empty css              */import{p as l,a as c}from"./api-Cezh_RAZ.js";import{g as o,F as h,h as w,f,j as g,k as $,l as A,Q as S,D as I}from"./ld-proba-bPq44ZYg.js";import{S as N,j as k,f as x,l as v,n as y,p as E,w as _,A as C,r as H}from"./status-BAxXEUvo.js";const{Criteria:m}=Shopware.Data;function b(){try{return window.localStorage}catch{return null}}const R={template:`
<lp-workspace-frame
    class="lp-workspace-page"
    route="${o}"
    icon="regular-file-text"
    :title="$tc('ld-proba.workspace.title')"
    :areas="areaItems"
    :active="activeArea"
    :heading="$tc('ld-proba.workspace.areas.' + activeArea + '.title')"
    :info="$tc('ld-proba.workspace.areas.' + activeArea + '.info')"
    :file-title="fileId ? fileTitle : null"
    :back-label="$t('ld-proba.workspace.backToArea', { area: $tc('ld-proba.workspace.areas.' + activeArea + '.title') })"
    @select="selectArea"
    @close-file="closeFile"
>
    <template #actions>
        <button
            v-if="showCustomerService"
            type="button"
            class="lp-workspace-page__service"
            :title="customerServiceHelp"
            @click="openCustomerService"
        >
            <lp-status :state="customerService.light === 'red' ? 'err' : 'ok'" :label="customerServiceLabel" />
        </button>
    </template>

    <mt-banner v-if="loadError" variant="critical" class="lp-workspace-page__error">
        {{ $tc('ld-proba.workspace.loadError', { detail: loadError }) }}
    </mt-banner>

    <template v-if="jumping">
        <mt-loader />
    </template>

    <mt-empty-state
        v-else-if="jumpMissing"
        class="lp-workspace-page__empty"
        icon="regular-search"
        :headline="$tc('ld-proba.workspace.jump.missingTitle')"
        :description="$tc('ld-proba.workspace.jump.missingText')"
        :button-text="$tc('ld-proba.workspace.jump.toList')"
        @button-click="leaveJump"
    />

    <mt-empty-state
        v-else-if="allDone"
        class="lp-workspace-page__empty"
        icon="regular-checkmark"
        :headline="$tc('ld-proba.workspace.autoNext.doneTitle')"
        :description="$t('ld-proba.workspace.autoNext.doneText', { area: $tc('ld-proba.workspace.areas.' + activeArea + '.title') })"
        :button-text="$tc('ld-proba.workspace.autoNext.toList')"
        @button-click="closeFile"
    />

    <template v-else-if="fileId">
        <div v-if="canAutoNext" class="lp-workspace-page__file-tools">
            <mt-switch
                class="lp-workspace-page__auto-next"
                :model-value="autoNext"
                :label="$tc('ld-proba.workspace.autoNext.label')"
                :help-text="$tc('ld-proba.workspace.autoNext.help')"
                @update:model-value="setAutoNext"
            />
            <span v-if="nextLoading" class="lp-muted">{{ $tc('ld-proba.workspace.autoNext.loading') }}</span>
        </div>
        <mt-loader v-if="fileLoading" />
        <mt-empty-state
            v-else-if="fileError"
            icon="regular-search"
            :headline="$tc('ld-proba.workspace.fileMissingTitle')"
            :description="fileError"
        />
        <template v-else-if="artwork">
            <mt-banner v-if="staleNotice" variant="attention" class="lp-workspace-page__stale" :title="$tc('ld-proba.workspace.stale.title')">
                {{ staleNotice }}
            </mt-banner>
            <lp-artwork-file
                :key="artwork.artworkId"
                :artwork="artwork"
                :initial-action="initialAction"
                @update="onArtworkUpdate"
                @conflict="onConflict"
            />
        </template>
    </template>

    <template v-else>
        <p v-if="counts && activeArea !== 'archiv'" class="lp-workspace-page__summary-line">
            <strong>{{ $tc('ld-proba.workspace.summary.total', areaCount.total, { count: areaCount.total }) }}</strong>
            <span v-if="areaCount.overdue"> · {{ $tc('ld-proba.workspace.summary.overdue', areaCount.overdue, { count: areaCount.overdue }) }}</span>
            <span v-if="areaCount.dueToday"> · {{ $tc('ld-proba.workspace.summary.dueToday', areaCount.dueToday, { count: areaCount.dueToday }) }}</span>
            <span v-if="areaCount.customerService"> · {{ $tc('ld-proba.workspace.summary.customerService', areaCount.customerService, { count: areaCount.customerService }) }}</span>
            <span v-if="areaCount.paymentHold" class="lp-workspace-page__hold">
                ·
                <a href="#" :title="$tc('ld-proba.paymentHold.summaryHelp')" @click.prevent="setListQuery({ paymentHold: 'yes' })">
                    {{ $tc('ld-proba.workspace.summary.paymentHold', areaCount.paymentHold, { count: areaCount.paymentHold }) }}
                </a>
            </span>
            <span v-if="ordoHint" class="lp-workspace-page__ordo-hint">
                · {{ $tc('ld-proba.workspace.customerService.ordoHint') }}
                <sw-help-text :text="$tc('ld-proba.workspace.customerService.ordoHintHelp')" />
            </span>
        </p>
        <lp-queue
            :key="activeArea"
            :area="activeArea"
            :query="listQuery"
            :refresh-key="refreshKey"
            :customer-service="showCustomerService"
            :payment-hold-count="paymentHoldCount"
            @update-query="setListQuery"
            @loaded="queueIds = $event.ids || []"
            @open="openFile"
        />
    </template>
</lp-workspace-frame>`,mixins:[Shopware.Mixin.getByName("notification")],props:{area:{type:String,required:!1,default:null},fileId:{type:String,required:!1,default:null}},data(){return{counts:null,countsLoading:!1,loadError:null,timer:null,artwork:null,fileLoading:!1,fileError:null,refreshKey:0,staleNotice:null,fileTimer:null,initialAction:null,autoNext:!0,queueIds:[],nextLoading:!1,allDone:!1,jumping:!1,jumpMissing:!1}},computed:{activeArea(){return w.includes(this.area)?this.area:I},canAutoNext(){var e;return!!((e=Shopware.Service("acl"))!=null&&e.can("ld_proba.editor"))},listQuery(){const e={};return S.forEach(t=>{const r=this.$route.query[t];typeof r=="string"&&r!==""&&(e[t]=r)}),e},areaItems(){return A.map(({name:e,icon:t})=>{var n,i;const r=((i=(n=this.counts)==null?void 0:n.areas)==null?void 0:i[e])||null,a=(r==null?void 0:r.overdue)||0,s=(r==null?void 0:r.paymentHold)||0,u=[a>0?this.$tc("ld-proba.workspace.overdueWarn",a,{count:a}):"",s>0?this.$tc("ld-proba.workspace.summary.paymentHold",s,{count:s}):""].filter(Boolean).join(" · ");return{name:e,icon:t,label:this.$tc(`ld-proba.workspace.areas.${e}.title`),count:e==="archiv"||!r?null:r.total,urgent:(r==null?void 0:r.customerService)||0,urgentLabel:this.$tc("ld-proba.workspace.urgentLabel"),warn:a>0||s>0,warnText:u}})},areaCount(){var e,t;return((t=(e=this.counts)==null?void 0:e.areas)==null?void 0:t[this.activeArea])||{total:0,overdue:0,dueToday:0,customerService:0}},customerService(){var e;return((e=this.counts)==null?void 0:e.customerService)||null},paymentHoldCount(){var e,t,r;return((r=(t=(e=this.counts)==null?void 0:e.areas)==null?void 0:t.eingang)==null?void 0:r.paymentHold)||0},showCustomerService(){const e=this.customerService;return e?!e.handledByOrdo||(e.total||0)>0:!1},ordoHint(){var e;return!!((e=this.customerService)!=null&&e.handledByOrdo)&&["eingang","ausgang"].includes(this.activeArea)},customerServiceLabel(){var t;const e=((t=this.customerService)==null?void 0:t.total)||0;return e?this.$tc("ld-proba.workspace.customerService.open",e,{count:e}):this.$tc("ld-proba.workspace.customerService.none")},customerServiceHelp(){const e=this.customerService||{};return this.$t(e.handledByOrdo?"ld-proba.workspace.customerService.helpOrdo":"ld-proba.workspace.customerService.help",{missingData:e.missingData||0,approval:e.approval||0,approvalExpired:e.approvalExpired||0})},fileTitle(){return this.artwork?this.$t("ld-proba.workspace.file.title",{orderNumber:this.artwork.order.orderNumber,position:this.artwork.lineItem.position}):this.$tc("ld-proba.workspace.file.loading")},currentFileLabel(){var t;const e=(((t=this.artwork)==null?void 0:t.files)||[]).find(r=>r.id===this.artwork.currentVersionId);return e?this.$t("ld-proba.workspace.file.versionLabel",{number:e.versionNumber,name:e.fileName}):this.$tc("ld-proba.workspace.file.noVersion")}},watch:{fileId:{immediate:!0,handler(e){this.artwork=null,this.fileError=null,this.staleNotice=null,this.allDone=!1,this.jumpMissing=!1,e&&this.loadArtwork(e)}},area(){this.allDone=!1,this.jumpMissing=!1,this.normalizeArea()},"$route.query.order"(e){e?this.resolveJump():this.jumpMissing=!1}},created(){this.autoNext=H(b(),this.userId()),k(this.$route.query).orderId?this.resolveJump():this.normalizeArea(),this.loadCounts(),this.timer=window.setInterval(()=>{document.visibilityState==="visible"&&(this.loadCounts(),this.fileId||(this.refreshKey+=1))},g),this.fileTimer=window.setInterval(()=>{this.fileId&&this.artwork&&document.visibilityState==="visible"&&!document.querySelector(".sw-modal")&&this.refreshArtwork()},$)},beforeUnmount(){window.clearInterval(this.timer),window.clearInterval(this.fileTimer)},methods:{async loadCounts(){this.countsLoading=!0;try{this.counts=await l.counts(),this.loadError=null}catch(e){this.loadError=c(e).detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.countsLoading=!1}},async loadArtwork(e){this.fileLoading=!0;try{const t=await l.artwork(e);this.fileId===e&&(this.artwork=t)}catch(t){this.fileError=c(t).detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.fileLoading=!1}},onArtworkUpdate(e,t=null){this.artwork=e,this.staleNotice=null,this.loadCounts(),this.refreshKey+=1,t&&this.autoNext&&C.includes(t)&&this.openNext(e.artworkId)},userId(){var e,t;return((t=(e=Shopware.Store.get("session"))==null?void 0:e.currentUser)==null?void 0:t.id)||null},setAutoNext(e){this.autoNext=!!e,_(b(),this.userId(),this.autoNext)},async openNext(e){this.nextLoading=!0;try{let t=this.listQuery,r=await l.list(this.activeArea,v(this.activeArea,t)),a=y(r.items,e,this.queueIds);if(!a&&E(t)>1&&(t={...t},delete t.page,r=await l.list(this.activeArea,v(this.activeArea,t)),a=y(r.items,e,this.queueIds)),this.fileId!==e)return;if(!a){this.allDone=!0;return}this.queueIds=(r.items||[]).map(s=>s.artworkId),this.initialAction=null,this.$router.push({name:h,params:{area:this.activeArea,id:a},query:t})}catch(t){this.createNotificationError({message:this.$t("ld-proba.workspace.autoNext.error",{detail:c(t).detail||this.$tc("ld-proba.workspace.unknownError")})})}finally{this.nextLoading=!1}},async resolveJump(){const{orderId:e,lineItemId:t}=k(this.$route.query);if(e){this.jumping=!0,this.jumpMissing=!1;try{const r=Shopware.Service("repositoryFactory").create("ld_proba_artwork"),a=async p=>{const d=new m(1,50);return d.addFilter(m.equals("orderId",e)),p&&d.addFilter(m.equals("orderLineItemId",t)),(await r.searchIds(d,Shopware.Context.api)).data||[]},s=await a(!!t),u=t&&!s.length?await a(!1):[],n=x(s,u);if(n.kind==="none"){this.jumpMissing=!0;return}const i=await l.artwork(n.artworkId);if(n.kind==="file"){const p=w.includes(i.area)?i.area:f;this.$router.replace({name:h,params:{area:p,id:i.artworkId}})}else this.$router.replace({name:o,params:{area:f},query:{term:i.order.orderNumber}})}catch(r){this.loadError=c(r).detail||this.$tc("ld-proba.workspace.unknownError"),this.leaveJump()}finally{this.jumping=!1}}},leaveJump(){this.jumpMissing=!1,this.$router.replace({name:o,params:{area:this.activeArea}})},async onConflict(e){var a;if(e.code==="PROBA__PAYMENT_HOLD"&&!((a=e.meta)!=null&&a.artwork)){this.staleNotice=this.$tc("ld-proba.paymentHold.conflict");try{const s=await l.artwork(this.fileId);this.artwork&&s.artworkId===this.artwork.artworkId&&(this.artwork=s)}catch{}this.loadCounts(),this.refreshKey+=1;return}const t=e.meta.artwork,r=this.artwork;this.artwork=t,this.staleNotice=e.code==="PROBA__VERSION_OUTDATED"?this.versionNotice(r,t):this.$t("ld-proba.workspace.stale.status",{status:this.$tc("ld-proba.status."+t.status)}),this.loadCounts()},async refreshArtwork(){try{const e=await l.artwork(this.fileId);if(!this.artwork||e.artworkId!==this.artwork.artworkId)return;e.currentVersionId!==this.artwork.currentVersionId?(this.staleNotice=this.versionNotice(this.artwork,e),this.artwork=e):e.status!==this.artwork.status?(this.staleNotice=this.$t("ld-proba.workspace.stale.changed",{status:this.$tc("ld-proba.status."+e.status)}),this.artwork=e):!!e.paymentHold!=!!this.artwork.paymentHold&&(this.staleNotice=this.$tc(e.paymentHold?"ld-proba.paymentHold.changedHold":"ld-proba.paymentHold.changedReleased"),this.artwork=e)}catch{}},versionNotice(e,t){const r=(t.files||[]).find(a=>a.id===t.currentVersionId);return r?this.$t("ld-proba.workspace.stale.version",{number:r.versionNumber,date:Shopware.Utils.format.date(r.createdAt),source:this.$tc("ld-proba.file.source."+r.source)}):this.$tc("ld-proba.workspace.stale.generic")},normalizeArea(){this.area!==this.activeArea&&!this.fileId&&this.$router.replace({name:o,params:{area:this.activeArea},query:this.listQuery})},selectArea(e){this.$router.push({name:o,params:{area:e}})},setListQuery(e){this.$router.replace({name:o,params:{area:this.activeArea},query:e})},closeFile(){this.initialAction=null,this.allDone=!1,this.$router.push({name:o,params:{area:this.activeArea},query:this.listQuery})},openFile(e,t=null){this.initialAction=t,this.$router.push({name:h,params:{area:this.activeArea,id:e},query:this.listQuery})},openCustomerService(){var t;const e=(((t=this.customerService)==null?void 0:t.missingData)||0)>0?"eingang":"ausgang";this.$router.push({name:o,params:{area:e},query:{urgency:"customer_service"}})},statusState(e){return N[e]||"off"},statusLabel(e){return this.$tc(`ld-proba.status.${e}`)}}};export{R as default};
