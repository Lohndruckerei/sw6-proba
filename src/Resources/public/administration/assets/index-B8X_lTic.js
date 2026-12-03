import{p as i,a as c}from"./api-COFxZPzj.js";import{W as s,F as n,d as u,e as p,f as d,Q as h,D as m,g as f}from"./ld-proba-DSXFQ-wK.js";import{S as w}from"./status-DRGHm7l_.js";const y={template:`
<lp-workspace-frame
    class="lp-workspace-page"
    route="${s}"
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

    <template v-if="fileId">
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
            @update-query="setListQuery"
            @open="openFile"
        />
    </template>
</lp-workspace-frame>`,props:{area:{type:String,required:!1,default:null},fileId:{type:String,required:!1,default:null}},data(){return{counts:null,countsLoading:!1,loadError:null,timer:null,artwork:null,fileLoading:!1,fileError:null,refreshKey:0,staleNotice:null,fileTimer:null,initialAction:null}},computed:{activeArea(){return f.includes(this.area)?this.area:m},listQuery(){const e={};return h.forEach(r=>{const t=this.$route.query[r];typeof t=="string"&&t!==""&&(e[r]=t)}),e},areaItems(){return d.map(({name:e,icon:r})=>{var o,l;const t=((l=(o=this.counts)==null?void 0:o.areas)==null?void 0:l[e])||null,a=(t==null?void 0:t.overdue)||0;return{name:e,icon:r,label:this.$tc(`ld-proba.workspace.areas.${e}.title`),count:e==="archiv"||!t?null:t.total,urgent:(t==null?void 0:t.customerService)||0,urgentLabel:this.$tc("ld-proba.workspace.urgentLabel"),warn:a>0,warnText:a>0?this.$tc("ld-proba.workspace.overdueWarn",a,{count:a}):""}})},areaCount(){var e,r;return((r=(e=this.counts)==null?void 0:e.areas)==null?void 0:r[this.activeArea])||{total:0,overdue:0,dueToday:0,customerService:0}},customerService(){var e;return((e=this.counts)==null?void 0:e.customerService)||null},showCustomerService(){const e=this.customerService;return e?!e.handledByOrdo||(e.total||0)>0:!1},ordoHint(){var e;return!!((e=this.customerService)!=null&&e.handledByOrdo)&&["eingang","ausgang"].includes(this.activeArea)},customerServiceLabel(){var r;const e=((r=this.customerService)==null?void 0:r.total)||0;return e?this.$tc("ld-proba.workspace.customerService.open",e,{count:e}):this.$tc("ld-proba.workspace.customerService.none")},customerServiceHelp(){const e=this.customerService||{};return this.$t(e.handledByOrdo?"ld-proba.workspace.customerService.helpOrdo":"ld-proba.workspace.customerService.help",{missingData:e.missingData||0,approval:e.approval||0,approvalExpired:e.approvalExpired||0})},fileTitle(){return this.artwork?this.$t("ld-proba.workspace.file.title",{orderNumber:this.artwork.order.orderNumber,position:this.artwork.lineItem.position}):this.$tc("ld-proba.workspace.file.loading")},currentFileLabel(){var r;const e=(((r=this.artwork)==null?void 0:r.files)||[]).find(t=>t.id===this.artwork.currentVersionId);return e?this.$t("ld-proba.workspace.file.versionLabel",{number:e.versionNumber,name:e.fileName}):this.$tc("ld-proba.workspace.file.noVersion")}},watch:{fileId:{immediate:!0,handler(e){this.artwork=null,this.fileError=null,this.staleNotice=null,e&&this.loadArtwork(e)}},area(){this.normalizeArea()}},created(){this.normalizeArea(),this.loadCounts(),this.timer=window.setInterval(()=>{document.visibilityState==="visible"&&(this.loadCounts(),this.fileId||(this.refreshKey+=1))},u),this.fileTimer=window.setInterval(()=>{this.fileId&&this.artwork&&document.visibilityState==="visible"&&!document.querySelector(".sw-modal")&&this.refreshArtwork()},p)},beforeUnmount(){window.clearInterval(this.timer),window.clearInterval(this.fileTimer)},methods:{async loadCounts(){this.countsLoading=!0;try{this.counts=await i.counts(),this.loadError=null}catch(e){this.loadError=c(e).detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.countsLoading=!1}},async loadArtwork(e){this.fileLoading=!0;try{const r=await i.artwork(e);this.fileId===e&&(this.artwork=r)}catch(r){this.fileError=c(r).detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.fileLoading=!1}},onArtworkUpdate(e){this.artwork=e,this.staleNotice=null,this.loadCounts(),this.refreshKey+=1},onConflict(e){const r=e.meta.artwork,t=this.artwork;this.artwork=r,this.staleNotice=e.code==="PROBA__VERSION_OUTDATED"?this.versionNotice(t,r):this.$t("ld-proba.workspace.stale.status",{status:this.$tc("ld-proba.status."+r.status)}),this.loadCounts()},async refreshArtwork(){try{const e=await i.artwork(this.fileId);if(!this.artwork||e.artworkId!==this.artwork.artworkId)return;e.currentVersionId!==this.artwork.currentVersionId?(this.staleNotice=this.versionNotice(this.artwork,e),this.artwork=e):e.status!==this.artwork.status&&(this.staleNotice=this.$t("ld-proba.workspace.stale.changed",{status:this.$tc("ld-proba.status."+e.status)}),this.artwork=e)}catch{}},versionNotice(e,r){const t=(r.files||[]).find(a=>a.id===r.currentVersionId);return t?this.$t("ld-proba.workspace.stale.version",{number:t.versionNumber,date:Shopware.Utils.format.date(t.createdAt),source:this.$tc("ld-proba.file.source."+t.source)}):this.$tc("ld-proba.workspace.stale.generic")},normalizeArea(){this.area!==this.activeArea&&!this.fileId&&this.$router.replace({name:s,params:{area:this.activeArea},query:this.listQuery})},selectArea(e){this.$router.push({name:s,params:{area:e}})},setListQuery(e){this.$router.replace({name:s,params:{area:this.activeArea},query:e})},closeFile(){this.initialAction=null,this.$router.push({name:s,params:{area:this.activeArea},query:this.listQuery})},openFile(e,r=null){this.initialAction=r,this.$router.push({name:n,params:{area:this.activeArea,id:e},query:this.listQuery})},openCustomerService(){var r;const e=(((r=this.customerService)==null?void 0:r.missingData)||0)>0?"eingang":"ausgang";this.$router.push({name:s,params:{area:e},query:{urgency:"customer_service"}})},statusState(e){return w[e]||"off"},statusLabel(e){return this.$tc(`ld-proba.status.${e}`)}}};export{y as default};
