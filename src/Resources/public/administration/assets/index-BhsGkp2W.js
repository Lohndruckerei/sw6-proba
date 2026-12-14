/* empty css              */import{m as i,F as p,p as s,q as m,l as f,e as n,r as $,s as I,Q as S,D as N,t as w}from"./ld-proba-CIrAZJvE.js";import{S as _,j as k,g as x,l as v,n as y,p as E,w as C,A as T,r as q}from"./status-D9BXiwBf.js";const b=["upload"],{Criteria:h}=Shopware.Data;function g(){try{return window.localStorage}catch{return null}}const R={template:`
<ldd-workspace-frame
    class="lp-workspace-page"
    route="${i}"
    icon="regular-file-text"
    :title="$tc('ld-proba.workspace.title')"
    :active="activeArea"
    :heading="$tc('ld-proba.workspace.areas.' + activeArea + '.title')"
    :info="$tc('ld-proba.workspace.areas.' + activeArea + '.info')"
    :file-title="fileId ? fileTitle : null"
    :side-title="$tc('ld-proba.file.orderPanel')"
    :back-label="$t('ld-proba.workspace.backToArea', { area: $tc('ld-proba.workspace.areas.' + activeArea + '.title') })"
    @close-file="closeFile"
>
    <template #search>
        <mt-text-field
            class="lp-workspace-page__search"
            :model-value="searchInput"
            :placeholder="$tc('ld-proba.queue.searchPlaceholder')"
            :aria-label="$tc('ld-proba.queue.search')"
            @update:model-value="onSearch"
        />
    </template>

    <template #actions>
        <button
            v-if="showCustomerService"
            type="button"
            class="lp-workspace-page__service"
            :title="customerServiceHelp"
            @click="openCustomerService"
        >
            <ldd-status :state="customerService.light === 'red' ? 'err' : 'ok'" :label="customerServiceLabel" />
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
            <span v-if="nextLoading" class="ldd-muted">{{ $tc('ld-proba.workspace.autoNext.loading') }}</span>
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
    <template v-if="hasOrderPanel" #side>
        <component
            :is="'lo-order-panel'"
            :order-id="artwork.order.id"
            :line-item-id="artwork.lineItem.id"
            :station-id="stationId"
            @changed="onPanelChanged"
        />
    </template>
</ldd-workspace-frame>`,mixins:[Shopware.Mixin.getByName("notification")],props:{area:{type:String,required:!1,default:null},fileId:{type:String,required:!1,default:null}},data(){var e,t;return{counts:null,searchInput:((t=(e=this.$route)==null?void 0:e.query)==null?void 0:t.term)||"",searchTimer:null,countsLoading:!1,loadError:null,timer:null,artwork:null,fileLoading:!1,fileError:null,refreshKey:0,staleNotice:null,fileTimer:null,initialAction:null,autoNext:!0,queueIds:[],nextLoading:!1,allDone:!1,jumping:!1,jumpMissing:!1}},computed:{hasOrderPanel(){try{return!!(this.fileId&&this.artwork&&this.artwork.order&&this.artwork.order.id&&Shopware.Component.getComponentRegistry().has("lo-order-panel"))}catch{return!1}},activeArea(){return m.includes(this.area)?this.area:N},stationId(){var t,r;const e=(r=(t=this.$route)==null?void 0:t.query)==null?void 0:r.station;return typeof e=="string"&&e!==""?e:null},canAutoNext(){var e;return!!((e=Shopware.Service("acl"))!=null&&e.can("ld_proba.editor"))},listQuery(){const e={};return S.forEach(t=>{const r=this.$route.query[t];typeof r=="string"&&r!==""&&(e[t]=r)}),e},areaCount(){var e,t;return((t=(e=this.counts)==null?void 0:e.areas)==null?void 0:t[this.activeArea])||{total:0,overdue:0,dueToday:0,customerService:0}},customerService(){var e;return((e=this.counts)==null?void 0:e.customerService)||null},paymentHoldCount(){var e,t,r;return((r=(t=(e=this.counts)==null?void 0:e.areas)==null?void 0:t.eingang)==null?void 0:r.paymentHold)||0},showCustomerService(){const e=this.customerService;return e?!e.handledByOrdo||(e.total||0)>0:!1},ordoHint(){var e;return!!((e=this.customerService)!=null&&e.handledByOrdo)&&["eingang","ausgang"].includes(this.activeArea)},customerServiceLabel(){var t;const e=((t=this.customerService)==null?void 0:t.total)||0;return e?this.$tc("ld-proba.workspace.customerService.open",e,{count:e}):this.$tc("ld-proba.workspace.customerService.none")},customerServiceHelp(){const e=this.customerService||{};return this.$t(e.handledByOrdo?"ld-proba.workspace.customerService.helpOrdo":"ld-proba.workspace.customerService.help",{missingData:e.missingData||0,approval:e.approval||0,approvalExpired:e.approvalExpired||0})},fileTitle(){return this.artwork?this.$t("ld-proba.workspace.file.title",{orderNumber:this.artwork.order.orderNumber,position:this.artwork.lineItem.position}):this.$tc("ld-proba.workspace.file.loading")},currentFileLabel(){var t;const e=(((t=this.artwork)==null?void 0:t.files)||[]).find(r=>r.id===this.artwork.currentVersionId);return e?this.$t("ld-proba.workspace.file.versionLabel",{number:e.versionNumber,name:e.fileName}):this.$tc("ld-proba.workspace.file.noVersion")}},watch:{"$route.query.term"(e){(e||"")!==this.searchInput.trim()&&(this.searchInput=e||"")},fileId:{immediate:!0,handler(e){this.artwork=null,this.fileError=null,this.staleNotice=null,this.allDone=!1,this.jumpMissing=!1,e&&this.loadArtwork(e)}},artwork(e){var t;w.current=(t=e==null?void 0:e.lineItem)!=null&&t.id?{lineItemId:e.lineItem.id,run:r=>this.startAction(r)}:null},area(){this.allDone=!1,this.jumpMissing=!1,this.normalizeArea()},"$route.query.order"(e){e?this.resolveJump():this.jumpMissing=!1}},created(){this.autoNext=q(g(),this.userId()),k(this.$route.query).orderId?this.resolveJump():this.normalizeArea(),this.loadCounts(),this.timer=window.setInterval(()=>{document.visibilityState==="visible"&&(this.loadCounts(),this.fileId||(this.refreshKey+=1))},$),this.fileTimer=window.setInterval(()=>{this.fileId&&this.artwork&&document.visibilityState==="visible"&&!document.querySelector(".sw-modal")&&this.refreshArtwork()},I)},beforeUnmount(){w.current=null,window.clearInterval(this.timer),window.clearInterval(this.fileTimer)},methods:{onSearch(e){this.searchInput=e||"",window.clearTimeout(this.searchTimer),this.searchTimer=window.setTimeout(()=>{const t=this.searchInput.trim().slice(0,100);t!==(this.listQuery.term||"")&&(this.fileId?this.$router.push({name:i,params:{area:this.activeArea},query:t?{term:t}:{}}):this.setListQuery({...this.listQuery,term:t||void 0,page:void 0}))},400)},async loadCounts(){var e,t;this.countsLoading=!0;try{this.counts=await s.counts(),this.loadError=null,(t=(e=window.ldAdminWorkspaces)==null?void 0:e.refresh)==null||t.call(e)}catch(r){this.loadError=n(r).detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.countsLoading=!1}},async loadArtwork(e){this.fileLoading=!0;try{const t=await s.artwork(e);this.fileId===e&&(this.artwork=t)}catch(t){this.fileError=n(t).detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.fileLoading=!1}},startAction(e){b.includes(e)&&(this.initialAction=null,this.$nextTick(()=>{this.initialAction=e}))},async onPanelChanged(e){if(!e||e.action==="select"||!this.fileId)return;const t=this.fileId;try{const r=await s.artwork(t);this.fileId===t&&(this.artwork=r,this.staleNotice=null)}catch{}this.loadCounts(),this.refreshKey+=1},onArtworkUpdate(e,t=null){this.artwork=e,this.staleNotice=null,this.loadCounts(),this.refreshKey+=1,t&&this.autoNext&&T.includes(t)&&this.openNext(e.artworkId)},userId(){var e,t;return((t=(e=Shopware.Store.get("session"))==null?void 0:e.currentUser)==null?void 0:t.id)||null},setAutoNext(e){this.autoNext=!!e,C(g(),this.userId(),this.autoNext)},async openNext(e){this.nextLoading=!0;try{let t=this.listQuery,r=await s.list(this.activeArea,v(this.activeArea,t,{dueDefault:!0})),a=y(r.items,e,this.queueIds);if(!a&&E(t)>1&&(t={...t},delete t.page,r=await s.list(this.activeArea,v(this.activeArea,t,{dueDefault:!0})),a=y(r.items,e,this.queueIds)),this.fileId!==e)return;if(!a){this.allDone=!0;return}this.queueIds=(r.items||[]).map(o=>o.artworkId),this.initialAction=null,this.$router.push({name:p,params:{area:this.activeArea,id:a},query:t})}catch(t){this.createNotificationError({message:this.$t("ld-proba.workspace.autoNext.error",{detail:n(t).detail||this.$tc("ld-proba.workspace.unknownError")})})}finally{this.nextLoading=!1}},async resolveJump(){const{orderId:e,lineItemId:t}=k(this.$route.query);if(e){this.jumping=!0,this.jumpMissing=!1;try{const r=Shopware.Service("repositoryFactory").create("ld_proba_artwork"),a=async u=>{const d=new h(1,50);return d.addFilter(h.equals("orderId",e)),u&&d.addFilter(h.equals("orderLineItemId",t)),(await r.searchIds(d,Shopware.Context.api)).data||[]},o=await a(!!t),A=t&&!o.length?await a(!1):[],c=x(o,A);if(c.kind==="none"){this.jumpMissing=!0;return}const l=await s.artwork(c.artworkId);if(c.kind==="file"){const u=m.includes(l.area)?l.area:f;this.initialAction=b.includes(this.$route.query.action)?this.$route.query.action:null,this.$router.replace({name:p,params:{area:u,id:l.artworkId}})}else this.$router.replace({name:i,params:{area:f},query:{term:l.order.orderNumber}})}catch(r){this.loadError=n(r).detail||this.$tc("ld-proba.workspace.unknownError"),this.leaveJump()}finally{this.jumping=!1}}},leaveJump(){this.jumpMissing=!1,this.$router.replace({name:i,params:{area:this.activeArea}})},async onConflict(e){var a;if(e.code==="PROBA__PAYMENT_HOLD"&&!((a=e.meta)!=null&&a.artwork)){this.staleNotice=this.$tc("ld-proba.paymentHold.conflict");try{const o=await s.artwork(this.fileId);this.artwork&&o.artworkId===this.artwork.artworkId&&(this.artwork=o)}catch{}this.loadCounts(),this.refreshKey+=1;return}const t=e.meta.artwork,r=this.artwork;this.artwork=t,this.staleNotice=e.code==="PROBA__VERSION_OUTDATED"?this.versionNotice(r,t):this.$t("ld-proba.workspace.stale.status",{status:this.$tc("ld-proba.status."+t.status)}),this.loadCounts()},async refreshArtwork(){try{const e=await s.artwork(this.fileId);if(!this.artwork||e.artworkId!==this.artwork.artworkId)return;e.currentVersionId!==this.artwork.currentVersionId?(this.staleNotice=this.versionNotice(this.artwork,e),this.artwork=e):e.status!==this.artwork.status?(this.staleNotice=this.$t("ld-proba.workspace.stale.changed",{status:this.$tc("ld-proba.status."+e.status)}),this.artwork=e):!!e.paymentHold!=!!this.artwork.paymentHold&&(this.staleNotice=this.$tc(e.paymentHold?"ld-proba.paymentHold.changedHold":"ld-proba.paymentHold.changedReleased"),this.artwork=e)}catch{}},versionNotice(e,t){const r=(t.files||[]).find(a=>a.id===t.currentVersionId);return r?this.$t("ld-proba.workspace.stale.version",{number:r.versionNumber,date:Shopware.Utils.format.date(r.createdAt),source:this.$tc("ld-proba.file.source."+r.source)}):this.$tc("ld-proba.workspace.stale.generic")},normalizeArea(){this.area!==this.activeArea&&!this.fileId&&this.$router.replace({name:i,params:{area:this.activeArea},query:this.listQuery})},setListQuery(e){this.$router.replace({name:i,params:{area:this.activeArea},query:e})},closeFile(){this.initialAction=null,this.allDone=!1,this.$router.push({name:i,params:{area:this.activeArea},query:this.listQuery})},openFile(e,t=null){this.initialAction=t,this.$router.push({name:p,params:{area:this.activeArea,id:e},query:this.listQuery})},openCustomerService(){var t;const e=(((t=this.customerService)==null?void 0:t.missingData)||0)>0?"eingang":"ausgang";this.$router.push({name:i,params:{area:e},query:{urgency:"customer_service"}})},statusState(e){return _[e]||"off"},statusLabel(e){return this.$tc(`ld-proba.status.${e}`)}}};export{R as default};
