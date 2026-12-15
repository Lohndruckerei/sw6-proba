import{p as l,g as s,P as u,h as o,j as n,U as a,k as d,l as c,m as p}from"./ld-proba-DIAdR25U.js";import{C as m,S as h,l as b,e as v,a as f,p as g}from"./status-WD0GOQ8Q.js";const $={template:`
<div class="lp-queue">
    <div class="lp-queue__tools">
        <div class="ldd-filters lp-queue__sort" role="group" :aria-label="$tc('ld-proba.queue.sortLabel')">
            <span class="lp-queue__group-label">{{ $tc('ld-proba.queue.sortLabel') }}</span>
            <button
                v-for="sort in sorts"
                :key="sort"
                type="button"
                class="ldd-filter"
                :class="{ 'is--active': activeSort === sort }"
                :aria-pressed="activeSort === sort ? 'true' : 'false'"
                @click="update({ sort: sort === 'urgency' ? null : sort })"
            >
                {{ $tc('ld-proba.queue.sort.' + sort) }}
            </button>
        </div>
    </div>

    <div class="lp-queue__filter-bar">
        <button
            type="button"
            class="ldd-filter lp-queue__filter-toggle"
            :class="{ 'is--active': activeFilterCount > 0 }"
            :aria-expanded="filtersOpen ? 'true' : 'false'"
            @click="filtersOpen = !filtersOpen"
        >
            {{ filtersOpen ? $tc('ld-proba.queue.filter.hide') : $tc('ld-proba.queue.filter.show') }}
            <b v-if="activeFilterCount">{{ activeFilterCount }}</b>
        </button>
        <button v-if="activeFilterCount" type="button" class="ldd-filter" @click="clearFilters">
            {{ $tc('ld-proba.queue.filter.clear') }}
        </button>
    </div>

    <div v-for="group in (filtersOpen ? filterGroups : [])" :key="group.name" class="ldd-filters" role="group" :aria-label="group.label">
        <span class="lp-queue__group-label">{{ group.label }}</span>
        <sw-help-text v-if="group.help" class="lp-queue__group-help" :text="group.help" />
        <button
            type="button"
            class="ldd-filter"
            :class="{ 'is--active': isAll(group.name) }"
            :aria-pressed="isAll(group.name) ? 'true' : 'false'"
            @click="update({ [group.name]: null })"
        >
            {{ $tc('ld-proba.queue.all') }}
        </button>
        <button
            v-for="value in group.values"
            :key="value"
            type="button"
            class="ldd-filter"
            :class="{ 'is--active': activeValue(group.name) === value }"
            :aria-pressed="activeValue(group.name) === value ? 'true' : 'false'"
            @click="update({ [group.name]: activeValue(group.name) === value ? null : value })"
        >
            {{ $tc(group.snippet + value) }}
            <b v-if="group.counts && group.counts[value]">{{ group.counts[value] }}</b>
        </button>
    </div>

    <mt-banner v-if="error" variant="critical" class="lp-queue__error">
        {{ $t('ld-proba.queue.loadError', { detail: error }) }}
    </mt-banner>

    <mt-empty-state
        v-if="needsSearch"
        icon="regular-search"
        :headline="$tc('ld-proba.workspace.areas.archiv.emptyTitle')"
        :description="$tc('ld-proba.workspace.areas.archiv.emptyText')"
    />

    <template v-else>
        <mt-loader v-if="loading && !items.length" />

        <div v-if="items.length" class="lp-queue__table-wrap">
            <table class="lp-queue__table" :class="{ 'is--loading': loading }">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-proba.queue.column.order') }}</th>
                        <th>{{ $tc('ld-proba.queue.column.product') }}</th>
                        <th>{{ $tc('ld-proba.queue.column.file') }}</th>
                        <th>{{ $tc('ld-proba.queue.column.status') }}</th>
                        <th>{{ $tc('ld-proba.queue.column.due') }}</th>
                        <th><span class="lp-queue__sr">{{ $tc('ld-proba.queue.column.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in items"
                        :key="item.artworkId"
                        :class="{ 'is--service': item.customerService, 'is--overdue': item.urgency === 'overdue', 'is--reorder': item.reuse && area === 'freigabe', 'is--return': item.productionReturn, 'is--hold': item.paymentHold || item.externalRequest }"
                    >
                        <td>
                            <div class="ldd-namecell">
                                <div>
                                    <a href="#" :title="$tc('ld-proba.queue.baseNumberHelp')" @click.prevent="$emit('open', item.artworkId)">
                                        {{ item.baseNumber || $t('ld-proba.queue.orderPosition', { orderNumber: item.order.orderNumber, position: item.lineItem.position || '–' }) }}
                                    </a>
                                    <small>{{ customerLine(item) }}</small>
                                    <small>{{ $t('ld-proba.queue.orderedAt', { date: formatDate(item.order.orderDate) }) }}</small>
                                </div>
                            </div>
                            <ldd-chip
                                v-if="item.reuse && item.reuse.sourceOrderNumber"
                                class="lp-queue__chip lp-reorder-chip"
                                color="c3"
                                icon="regular-copy"
                                :label="$t('ld-proba.reorder.chip', { orderNumber: item.reuse.sourceOrderNumber })"
                                :title="$tc(item.reuse.sameTarget === false ? 'ld-proba.reorder.chipChangedHelp' : 'ld-proba.reorder.chipHelp')"
                            />
                            <div v-if="item.paymentHold" class="lp-queue__hold">
                                <ldd-status state="warn" :label="$tc('ld-proba.paymentHold.chip')" :title="$tc('ld-proba.paymentHold.chipHelp')" />
                                <span class="ldd-muted">{{ holdText(item.paymentHold) }}</span>
                            </div>
                            <div v-if="item.externalRequest" class="lp-queue__request">
                                <ldd-status state="warn" :label="$tc('ld-proba.request.chip')" :title="$tc('ld-proba.request.chipHelp')" />
                                <span>{{ item.externalRequest.reason }}</span>
                            </div>
                            <div v-if="item.productionReturn" class="lp-queue__return">
                                <ldd-status state="warn" :label="$tc('ld-proba.productionReturn.chip')" :title="$tc('ld-proba.productionReturn.chipHelp')" />
                                <span>{{ returnText(item.productionReturn) }}</span>
                            </div>
                            <div v-if="item.reuse && area === 'freigabe'" class="lp-queue__reorder">
                                {{ $tc(item.reuse.sameTarget === false ? 'ld-proba.reorder.listChanged' : 'ld-proba.reorder.listReview') }}
                            </div>
                        </td>
                        <td>
                            <strong>{{ item.lineItem.label }}</strong>
                            <div class="ldd-muted">{{ $t('ld-proba.workspace.file.quantity', { quantity: item.lineItem.quantity }) }}</div>
                            <ldd-chip
                                v-if="item.checkOption"
                                class="lp-queue__chip"
                                color="c1"
                                icon="regular-sliders-v"
                                :label="$tc('ld-proba.queue.checkOption.' + item.checkOption)"
                            />
                        </td>
                        <td>
                            <template v-if="item.currentFile">
                                <div class="lp-queue__file">{{ item.currentFile.fileName }}</div>
                                <div class="ldd-muted">{{ $t('ld-proba.queue.version', { number: item.currentFile.versionNumber }) }}</div>
                                <ldd-status
                                    :state="checkState(item.currentFile.quickCheckStatus)"
                                    :label="$tc('ld-proba.queue.quickCheck.' + (item.currentFile.quickCheckStatus || 'not_checked'))"
                                />
                                <div v-if="item.checklist && item.checklist.open" class="ldd-muted">
                                    {{ checklistLine(item.checklist) }}
                                </div>
                            </template>
                            <span v-else class="ldd-muted">
                                {{ item.externalChannel
                                    ? $t('ld-proba.queue.external', { channel: $tc('ld-proba.queue.channel.' + item.externalChannel) })
                                    : $tc('ld-proba.workspace.file.noVersion') }}
                            </span>
                        </td>
                        <td>
                            <ldd-status :state="statusState(item.status)" :label="$tc('ld-proba.status.' + item.status)" />
                            <div v-if="item.nextAction" class="lp-queue__next">{{ item.nextAction }}</div>
                            <ldd-chip
                                v-if="item.customerService"
                                class="lp-queue__chip"
                                color="c2"
                                icon="regular-users"
                                :label="serviceLine(item.customerService)"
                            />
                            <div v-else-if="item.reminderCount" class="ldd-muted">
                                {{ $tc('ld-proba.queue.reminders', item.reminderCount, { count: item.reminderCount }) }}
                            </div>
                        </td>
                        <td class="lp-queue__due">
                            <div v-if="item.dueDate">{{ formatDate(item.dueDate) }}</div>
                            <div v-else class="ldd-muted">{{ $tc('ld-proba.queue.noDue') }}</div>
                            <ldd-status
                                v-if="item.urgency === 'overdue' || item.urgency === 'today'"
                                :state="item.urgency === 'overdue' ? 'err' : 'warn'"
                                :label="$tc('ld-proba.queue.urgency.' + item.urgency)"
                            />
                            <div class="ldd-muted">{{ waitingLine(item.waitingSince) }}</div>
                        </td>
                        <td class="lp-queue__actions">
                            <mt-button
                                v-if="area === 'eingang' && canUpload"
                                variant="primary"
                                size="small"
                                :title="$tc('ld-proba.queue.assignHelp')"
                                @click="$emit('open', item.artworkId, 'upload')"
                            >
                                {{ $tc('ld-proba.queue.assign') }}
                            </mt-button>
                            <mt-button variant="secondary" size="small" @click="$emit('open', item.artworkId)">
                                {{ $tc('ld-proba.queue.openFile') }}
                            </mt-button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <mt-empty-state
            v-if="!loading && !error && !items.length"
            :icon="filtered ? 'regular-filter' : 'regular-checkmark'"
            :headline="filtered ? $tc('ld-proba.queue.noMatchTitle') : $tc('ld-proba.workspace.areas.' + area + '.emptyTitle')"
            :description="filtered ? $tc('ld-proba.queue.noMatchText') : $tc('ld-proba.workspace.areas.' + area + '.emptyText')"
        />

        <div v-if="total > limit" class="lp-queue__pages">
            <mt-button variant="secondary" size="small" :disabled="page <= 1" @click="update({ page: page - 1 > 1 ? String(page - 1) : null })">
                {{ $tc('ld-proba.queue.previous') }}
            </mt-button>
            <span class="ldd-muted">{{ $t('ld-proba.queue.pageOf', { page, pages, total }) }}</span>
            <mt-button variant="secondary" size="small" :disabled="page >= pages" @click="update({ page: String(page + 1) })">
                {{ $tc('ld-proba.queue.next') }}
            </mt-button>
        </div>
    </template>
</div>`,emits:["open","update-query","loaded"],props:{area:{type:String,required:!0},query:{type:Object,required:!1,default:()=>({})},refreshKey:{type:Number,required:!1,default:0},customerService:{type:Boolean,required:!1,default:!0},paymentHoldCount:{type:Number,required:!1,default:0}},data(){return{items:[],total:0,loading:!1,error:null,requestId:0,filtersOpen:!1}},computed:{canUpload(){var e;return!!((e=Shopware.Service("acl"))!=null&&e.can("ld_proba.editor"))},limit(){return p},page(){return g(this.query)},pages(){return Math.max(1,Math.ceil(this.total/this.limit))},sorts(){return c},activeSort(){return f(this.query)},filterGroups(){const e=[],t=o[this.area]||[];t.length>1&&e.push({name:"status",label:this.$tc("ld-proba.queue.filter.status"),values:t,snippet:"ld-proba.status."}),e.push({name:"option",label:this.$tc("ld-proba.queue.filter.option"),values:n,snippet:"ld-proba.queue.checkOption."});const r=["due"].concat(this.customerService||this.query.urgency==="customer_service"?a:a.filter(i=>i!=="customer_service"));return e.push({name:"urgency",label:this.$tc("ld-proba.queue.filter.urgency"),values:r,snippet:"ld-proba.queue.urgency."}),this.paymentHoldFilter&&e.push({name:"paymentHold",label:this.$tc("ld-proba.queue.filter.paymentHold"),help:this.$tc("ld-proba.queue.filter.paymentHoldHelp"),values:d,snippet:"ld-proba.queue.paymentHold.",counts:this.area==="eingang"?{yes:this.paymentHoldCount}:null}),e},paymentHoldFilter(){return u.includes(this.area)?this.area!=="eingang"||this.paymentHoldCount>0||!!this.query.paymentHold:!1},activeFilterCount(){return[this.query.status,this.query.option,this.effectiveUrgency,this.paymentHoldFilter&&this.query.paymentHold].filter(Boolean).length},filtered(){return!!(this.query.status||this.query.option||this.effectiveUrgency||this.query.term||this.paymentHoldFilter&&this.query.paymentHold)},effectiveUrgency(){return v(this.area,this.query)},needsSearch(){return this.area==="archiv"&&!this.filtered},request(){return b(this.area,this.query)}},watch:{request:{deep:!0,handler(){this.load()}},area(){this.items=[],this.total=0},refreshKey(){this.load()}},created(){this.load()},methods:{returnText(e){const t=e.stationName||this.$tc("ld-proba.productionReturn.unknownStation");return e.reason?`${t}: ${e.reason}`:t},holdText(e){const t=this.$t("ld-proba.paymentHold.since",{date:this.formatDate(e.since)});return e.reason?`${t} · ${e.reason}`:t},async load(){if(this.needsSearch){this.items=[],this.total=0,this.error=null;return}const e=++this.requestId;this.loading=!0;try{const t=await l.list(this.area,this.request);if(e!==this.requestId)return;this.items=t.items||[],this.total=t.total||0,this.error=null,this.$emit("loaded",{total:this.total,ids:this.items.map(r=>r.artworkId)}),!this.items.length&&this.total>0&&this.page>1&&this.update({page:this.pages>1?String(this.pages):null})}catch(t){e===this.requestId&&(this.error=s(t).detail||this.$tc("ld-proba.workspace.unknownError"))}finally{e===this.requestId&&(this.loading=!1)}},update(e){const t={...this.query,...e};"page"in e||delete t.page,Object.keys(t).forEach(r=>{(t[r]===null||t[r]===void 0||t[r]==="")&&delete t[r]}),this.$emit("update-query",t)},clearFilters(){this.update({status:null,option:null,urgency:null,paymentHold:null})},activeValue(e){return e==="urgency"?this.effectiveUrgency:this.query[e]},isAll(e){return e==="urgency"?!this.effectiveUrgency:!this.query[e]},statusState(e){return h[e]||"off"},checkState(e){return m[e]||"off"},customerLine(e){return[e.customer.name,e.customer.company].filter(Boolean).join(" · ")},checklistLine(e){return this.$t("ld-proba.queue.checklist",{open:e.open,errors:e.errors||0})},serviceLine(e){const t=e.since?this.formatDate(e.since):"";return this.$t("ld-proba.queue.service."+e.reason,{since:t})},waitingLine(e){if(!e)return"";const t=Math.floor((Date.now()-new Date(e).getTime())/864e5);return t<1?this.$tc("ld-proba.queue.waitingToday"):this.$tc("ld-proba.queue.waitingDays",t,{count:t})},formatDate(e){return e?Shopware.Utils.format.date(e,{day:"2-digit",month:"2-digit",year:"numeric",hour:void 0,minute:void 0}):""}}};export{$ as default};
