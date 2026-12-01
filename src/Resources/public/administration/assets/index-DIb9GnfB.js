import{W as s,F as m,b as w,A as h,c as v,d as f}from"./ld-proba-DjgIShkh.js";const u="/_action/ld-proba";function p(){return Shopware.Application.getContainer("init").httpClient}function d(){return{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`,"sw-language-id":Shopware.Context.api.languageId}}function l(e){var r,o;const t=e==null?void 0:e.response,a=((o=(r=t==null?void 0:t.data)==null?void 0:r.errors)==null?void 0:o[0])||{};return{status:(t==null?void 0:t.status)??0,code:a.code||null,detail:a.detail||(e==null?void 0:e.message)||"",meta:a.meta||{}}}async function c(e){const{data:t}=await p().get(u+e,{headers:d()});return t}async function k(e,t={}){const{data:a}=await p().post(u+e,t,{headers:d()});return a}const n={counts:()=>c("/workspace/counts"),list:(e,t={})=>k(`/workspace/${e}`,t),artwork:e=>c(`/artwork/${e}`)},b={missing:"warn",external_pending:"warn",checking:"off",manual_review:"warn",in_work:"warn",customer_action:"err",question:"warn",awaiting_approval:"warn",approved:"ok",released:"ok",exchange_requested:"warn"},$={template:`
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
        <mt-loader v-if="countsLoading && !counts" />
        <mt-empty-state
            v-else-if="activeArea === 'archiv'"
            icon="regular-archive"
            :headline="$tc('ld-proba.workspace.areas.archiv.emptyTitle')"
            :description="$tc('ld-proba.workspace.areas.archiv.emptyText')"
        />
        <mt-empty-state
            v-else-if="counts && !areaCount.total"
            icon="regular-checkmark"
            :headline="$tc('ld-proba.workspace.areas.' + activeArea + '.emptyTitle')"
            :description="$tc('ld-proba.workspace.areas.' + activeArea + '.emptyText')"
        />
        <mt-card v-else-if="counts" class="lp-workspace-page__summary">
            <p class="lp-workspace-page__summary-line">
                <strong>{{ $tc('ld-proba.workspace.summary.total', areaCount.total, { count: areaCount.total }) }}</strong>
                <span v-if="areaCount.overdue"> · {{ $tc('ld-proba.workspace.summary.overdue', areaCount.overdue, { count: areaCount.overdue }) }}</span>
                <span v-if="areaCount.dueToday"> · {{ $tc('ld-proba.workspace.summary.dueToday', areaCount.dueToday, { count: areaCount.dueToday }) }}</span>
                <span v-if="areaCount.customerService"> · {{ $tc('ld-proba.workspace.summary.customerService', areaCount.customerService, { count: areaCount.customerService }) }}</span>
            </p>
        </mt-card>
    </template>
</lp-workspace-frame>`,props:{area:{type:String,required:!1,default:null},fileId:{type:String,required:!1,default:null}},data(){return{counts:null,countsLoading:!1,loadError:null,timer:null,artwork:null,fileLoading:!1,fileError:null}},computed:{activeArea(){return f.includes(this.area)?this.area:v},areaItems(){return h.map(({name:e,icon:t})=>{var o,i;const a=((i=(o=this.counts)==null?void 0:o.areas)==null?void 0:i[e])||null,r=(a==null?void 0:a.overdue)||0;return{name:e,icon:t,label:this.$tc(`ld-proba.workspace.areas.${e}.title`),count:e==="archiv"||!a?null:a.total,urgent:(a==null?void 0:a.customerService)||0,urgentLabel:this.$tc("ld-proba.workspace.urgentLabel"),warn:r>0,warnText:r>0?this.$tc("ld-proba.workspace.overdueWarn",r,{count:r}):""}})},areaCount(){var e,t;return((t=(e=this.counts)==null?void 0:e.areas)==null?void 0:t[this.activeArea])||{total:0,overdue:0,dueToday:0,customerService:0}},customerService(){var e;return((e=this.counts)==null?void 0:e.customerService)||null},customerServiceLabel(){var t;const e=((t=this.customerService)==null?void 0:t.total)||0;return e?this.$tc("ld-proba.workspace.customerService.open",e,{count:e}):this.$tc("ld-proba.workspace.customerService.none")},customerServiceHelp(){const e=this.customerService||{};return this.$t("ld-proba.workspace.customerService.help",{missingData:e.missingData||0,approval:e.approval||0,approvalExpired:e.approvalExpired||0})},fileTitle(){return this.artwork?this.$t("ld-proba.workspace.file.title",{orderNumber:this.artwork.order.orderNumber,position:this.artwork.lineItem.position}):this.$tc("ld-proba.workspace.file.loading")},currentFileLabel(){var t;const e=(((t=this.artwork)==null?void 0:t.files)||[]).find(a=>a.id===this.artwork.currentVersionId);return e?this.$t("ld-proba.workspace.file.versionLabel",{number:e.versionNumber,name:e.fileName}):this.$tc("ld-proba.workspace.file.noVersion")}},watch:{fileId:{immediate:!0,handler(e){this.artwork=null,this.fileError=null,e&&this.loadArtwork(e)}}},created(){this.area!==this.activeArea&&!this.fileId&&this.$router.replace({name:s,params:{area:this.activeArea}}),this.loadCounts(),this.timer=window.setInterval(()=>{document.visibilityState==="visible"&&this.loadCounts()},w)},beforeUnmount(){window.clearInterval(this.timer)},methods:{async loadCounts(){this.countsLoading=!0;try{this.counts=await n.counts(),this.loadError=null}catch(e){this.loadError=l(e).detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.countsLoading=!1}},async loadArtwork(e){this.fileLoading=!0;try{const t=await n.artwork(e);this.fileId===e&&(this.artwork=t)}catch(t){this.fileError=l(t).detail||this.$tc("ld-proba.workspace.unknownError")}finally{this.fileLoading=!1}},selectArea(e){this.$router.push({name:s,params:{area:e}})},closeFile(){this.$router.push({name:s,params:{area:this.activeArea}})},openFile(e,t=this.activeArea){this.$router.push({name:m,params:{area:t,id:e}})},openCustomerService(){var t;const e=(((t=this.customerService)==null?void 0:t.missingData)||0)>0?"eingang":"ausgang";this.$router.push({name:s,params:{area:e},query:{urgency:"customer_service"}})},statusState(e){return b[e]||"off"},statusLabel(e){return this.$tc(`ld-proba.status.${e}`)}}};export{$ as default};
