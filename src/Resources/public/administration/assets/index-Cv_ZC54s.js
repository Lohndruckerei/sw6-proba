import{S as u,p as l,a as c}from"./status-Dlz6AuoM.js";import{W as a,F as n,d as p,e as d,Q as m,f as h,g as f}from"./ld-proba-C5fPvfld.js";const k={template:`
<lp-workspace-frame
    class="lp-workspace-page"
    route="${a}"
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
            v-if="customerService"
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
        <mt-card v-else-if="artwork" class="lp-workspace-page__file" :title="$tc('ld-proba.workspace.file.summary')">
            <dl class="lp-workspace-page__facts">
                <dt>{{ $tc('ld-proba.workspace.file.status') }}</dt>
                <dd><lp-status :state="statusState(artwork.status)" :label="statusLabel(artwork.status)" /></dd>
                <dt>{{ $tc('ld-proba.workspace.file.customer') }}</dt>
                <dd>{{ artwork.customer.name }}<span v-if="artwork.customer.company"> · {{ artwork.customer.company }}</span></dd>
                <dt>{{ $tc('ld-proba.workspace.file.product') }}</dt>
                <dd>{{ artwork.lineItem.label }} · {{ $t('ld-proba.workspace.file.quantity', { quantity: artwork.lineItem.quantity }) }}</dd>
                <dt>{{ $tc('ld-proba.workspace.file.version') }}</dt>
                <dd>{{ currentFileLabel }}</dd>
            </dl>
        </mt-card>
    </template>

    <template v-else>
        <p v-if="counts && activeArea !== 'archiv'" class="lp-workspace-page__summary-line">
            <strong>{{ $tc('ld-proba.workspace.summary.total', areaCount.total, { count: areaCount.total }) }}</strong>
            <span v-if="areaCount.overdue"> · {{ $tc('ld-proba.workspace.summary.overdue', areaCount.overdue, { count: areaCount.overdue }) }}</span>
            <span v-if="areaCount.dueToday"> · {{ $tc('ld-proba.workspace.summary.dueToday', areaCount.dueToday, { count: areaCount.dueToday }) }}</span>
            <span v-if="areaCount.customerService"> · {{ $tc('ld-proba.workspace.summary.customerService', areaCount.customerService, { count: areaCount.customerService }) }}</span>
        </p>
        <lp-queue
            :key="activeArea"
            :area="activeArea"
            :query="listQuery"
            :refresh-key="refreshKey"
            @update-query="setListQuery"
            @open="openFile"
        />
    </template>
</lp-workspace-frame>`,props:{area:{type:String,required:!1,default:null},fileId:{type:String,required:!1,default:null}},data(){return{counts:null,countsLoading:!1,loadError:null,timer:null,artwork:null,fileLoading:!1,fileError:null,refreshKey:0}},computed:{activeArea(){return f.includes(this.area)?this.area:h},listQuery(){const e={};return m.forEach(r=>{const t=this.$route.query[r];typeof t=="string"&&t!==""&&(e[r]=t)}),e},areaItems(){return d.map(({name:e,icon:r})=>{var o,i;const t=((i=(o=this.counts)==null?void 0:o.areas)==null?void 0:i[e])||null,s=(t==null?void 0:t.overdue)||0;return{name:e,icon:r,label:this.$tc(`ld-proba.workspace.areas.${e}.title`),count:e==="archiv"||!t?null:t.total,urgent:(t==null?void 0:t.customerService)||0,urgentLabel:this.$tc("ld-proba.workspace.urgentLabel"),warn:s>0,warnText:s>0?this.$tc("ld-proba.workspace.overdueWarn",s,{count:s}):""}})},areaCount(){var e,r;return((r=(e=this.counts)==null?void 0:e.areas)==null?void 0:r[this.activeArea])||{total:0,overdue:0,dueToday:0,customerService:0}},customerService(){var e;return((e=this.counts)==null?void 0:e.customerService)||null},customerServiceLabel(){var r;const e=((r=this.customerService)==null?void 0:r.total)||0;return e?this.$tc("ld-proba.workspace.customerService.open",e,{count:e}):this.$tc("ld-proba.workspace.customerService.none")},customerServiceHelp(){const e=this.customerService||{};return this.$t("ld-proba.workspace.customerService.help",{missingData:e.missingData||0,approval:e.approval||0,approvalExpired:e.approvalExpired||0})},fileTitle(){return this.artwork?this.$t("ld-proba.workspace.file.title",{orderNumber:this.artwork.order.orderNumber,position:this.artwork.lineItem.position}):this.$tc("ld-proba.workspace.file.loading")},currentFileLabel(){var r;const e=(((r=this.artwork)==null?void 0:r.files)||[]).find(t=>t.id===this.artwork.currentVersionId);return e?this.$t("ld-proba.workspace.file.versionLabel",{number:e.versionNumber,name:e.fileName}):this.$tc("ld-proba.workspace.file.noVersion")}},watch:{fileId:{immediate:!0,handler(e){this.artwork=null,this.fileError=null,e&&this.loadArtwork(e)}},area(){this.normalizeArea()}},created(){this.normalizeArea(),this.loadCounts(),this.timer=window.setInterval(()=>{document.visibilityState==="visible"&&(this.loadCounts(),this.fileId||(this.refreshKey+=1))},p)},beforeUnmount(){window.clearInterval(this.timer)},methods:{async loadCounts(){this.countsLoading=!0;try{this.counts=await l.counts(),this.loadError=null}catch(e){this.loadError=c(e).detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.countsLoading=!1}},async loadArtwork(e){this.fileLoading=!0;try{const r=await l.artwork(e);this.fileId===e&&(this.artwork=r)}catch(r){this.fileError=c(r).detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.fileLoading=!1}},normalizeArea(){this.area!==this.activeArea&&!this.fileId&&this.$router.replace({name:a,params:{area:this.activeArea},query:this.listQuery})},selectArea(e){this.$router.push({name:a,params:{area:e}})},setListQuery(e){this.$router.replace({name:a,params:{area:this.activeArea},query:e})},closeFile(){this.$router.push({name:a,params:{area:this.activeArea},query:this.listQuery})},openFile(e,r=this.activeArea){this.$router.push({name:n,params:{area:r,id:e},query:this.listQuery})},openCustomerService(){var r;const e=(((r=this.customerService)==null?void 0:r.missingData)||0)>0?"eingang":"ausgang";this.$router.push({name:a,params:{area:e},query:{urgency:"customer_service"}})},statusState(e){return u[e]||"off"},statusLabel(e){return this.$tc(`ld-proba.status.${e}`)}}};export{k as default};
