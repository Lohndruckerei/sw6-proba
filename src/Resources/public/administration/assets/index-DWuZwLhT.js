import{p,a as c}from"./api-DQ2FKOtk.js";import{A as i,b as s,U as a,P as l,c as u,d as o,e as d}from"./ld-proba-BjbJ1TlQ.js";import{C as m,S as h}from"./status-DRGHm7l_.js";const f={template:`
<div class="lp-queue">
    <div class="lp-queue__tools">
        <mt-text-field
            class="lp-queue__search"
            :model-value="termInput"
            :label="$tc('ld-proba.queue.search')"
            :placeholder="$tc('ld-proba.queue.searchPlaceholder')"
            :help-text="$tc('ld-proba.queue.searchHelp')"
            @update:model-value="onTerm"
        />
        <div class="lp-filters lp-queue__sort" role="group" :aria-label="$tc('ld-proba.queue.sortLabel')">
            <span class="lp-queue__group-label">{{ $tc('ld-proba.queue.sortLabel') }}</span>
            <button
                v-for="sort in sorts"
                :key="sort"
                type="button"
                class="lp-filter"
                :class="{ 'is--active': activeSort === sort }"
                :aria-pressed="activeSort === sort ? 'true' : 'false'"
                @click="update({ sort: sort === 'urgency' ? null : sort })"
            >
                {{ $tc('ld-proba.queue.sort.' + sort) }}
            </button>
        </div>
    </div>

    <div v-for="group in filterGroups" :key="group.name" class="lp-filters" role="group" :aria-label="group.label">
        <span class="lp-queue__group-label">{{ group.label }}</span>
        <sw-help-text v-if="group.help" class="lp-queue__group-help" :text="group.help" />
        <button
            type="button"
            class="lp-filter"
            :class="{ 'is--active': !query[group.name] }"
            :aria-pressed="!query[group.name] ? 'true' : 'false'"
            @click="update({ [group.name]: null })"
        >
            {{ $tc('ld-proba.queue.all') }}
        </button>
        <button
            v-for="value in group.values"
            :key="value"
            type="button"
            class="lp-filter"
            :class="{ 'is--active': query[group.name] === value }"
            :aria-pressed="query[group.name] === value ? 'true' : 'false'"
            @click="update({ [group.name]: query[group.name] === value ? null : value })"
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
                        :class="{ 'is--service': item.customerService, 'is--overdue': item.urgency === 'overdue', 'is--reorder': item.reuse && area === 'freigabe', 'is--return': item.productionReturn, 'is--hold': item.paymentHold }"
                    >
                        <td>
                            <div class="lp-namecell">
                                <div>
                                    <a href="#" @click.prevent="$emit('open', item.artworkId)">
                                        {{ $t('ld-proba.queue.orderPosition', { orderNumber: item.order.orderNumber, position: item.lineItem.position || '–' }) }}
                                    </a>
                                    <small>{{ customerLine(item) }}</small>
                                    <small>{{ $t('ld-proba.queue.orderedAt', { date: formatDate(item.order.orderDate) }) }}</small>
                                </div>
                            </div>
                            <lp-chip
                                v-if="item.reuse && item.reuse.sourceOrderNumber"
                                class="lp-queue__chip lp-reorder-chip"
                                color="c3"
                                icon="regular-copy"
                                :label="$t('ld-proba.reorder.chip', { orderNumber: item.reuse.sourceOrderNumber })"
                                :title="$tc(item.reuse.sameTarget === false ? 'ld-proba.reorder.chipChangedHelp' : 'ld-proba.reorder.chipHelp')"
                            />
                            <div v-if="item.paymentHold" class="lp-queue__hold">
                                <lp-status state="warn" :label="$tc('ld-proba.paymentHold.chip')" :title="$tc('ld-proba.paymentHold.chipHelp')" />
                                <span class="lp-muted">{{ holdText(item.paymentHold) }}</span>
                            </div>
                            <div v-if="item.productionReturn" class="lp-queue__return">
                                <lp-status state="warn" :label="$tc('ld-proba.productionReturn.chip')" :title="$tc('ld-proba.productionReturn.chipHelp')" />
                                <span>{{ returnText(item.productionReturn) }}</span>
                            </div>
                            <div v-if="item.reuse && area === 'freigabe'" class="lp-queue__reorder">
                                {{ $tc(item.reuse.sameTarget === false ? 'ld-proba.reorder.listChanged' : 'ld-proba.reorder.listReview') }}
                            </div>
                        </td>
                        <td>
                            <strong>{{ item.lineItem.label }}</strong>
                            <div class="lp-muted">{{ $t('ld-proba.workspace.file.quantity', { quantity: item.lineItem.quantity }) }}</div>
                            <lp-chip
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
                                <div class="lp-muted">{{ $t('ld-proba.queue.version', { number: item.currentFile.versionNumber }) }}</div>
                                <lp-status
                                    :state="checkState(item.currentFile.quickCheckStatus)"
                                    :label="$tc('ld-proba.queue.quickCheck.' + (item.currentFile.quickCheckStatus || 'not_checked'))"
                                />
                                <div v-if="item.checklist && item.checklist.open" class="lp-muted">
                                    {{ checklistLine(item.checklist) }}
                                </div>
                            </template>
                            <span v-else class="lp-muted">
                                {{ item.externalChannel
                                    ? $t('ld-proba.queue.external', { channel: $tc('ld-proba.queue.channel.' + item.externalChannel) })
                                    : $tc('ld-proba.workspace.file.noVersion') }}
                            </span>
                        </td>
                        <td>
                            <lp-status :state="statusState(item.status)" :label="$tc('ld-proba.status.' + item.status)" />
                            <div v-if="item.nextAction" class="lp-queue__next">{{ item.nextAction }}</div>
                            <lp-chip
                                v-if="item.customerService"
                                class="lp-queue__chip"
                                color="c2"
                                icon="regular-users"
                                :label="serviceLine(item.customerService)"
                            />
                            <div v-else-if="item.reminderCount" class="lp-muted">
                                {{ $tc('ld-proba.queue.reminders', item.reminderCount, { count: item.reminderCount }) }}
                            </div>
                        </td>
                        <td class="lp-queue__due">
                            <div v-if="item.dueDate">{{ formatDate(item.dueDate) }}</div>
                            <div v-else class="lp-muted">{{ $tc('ld-proba.queue.noDue') }}</div>
                            <lp-status
                                v-if="item.urgency === 'overdue' || item.urgency === 'today'"
                                :state="item.urgency === 'overdue' ? 'err' : 'warn'"
                                :label="$tc('ld-proba.queue.urgency.' + item.urgency)"
                            />
                            <div class="lp-muted">{{ waitingLine(item.waitingSince) }}</div>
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
            <span class="lp-muted">{{ $t('ld-proba.queue.pageOf', { page, pages, total }) }}</span>
            <mt-button variant="secondary" size="small" :disabled="page >= pages" @click="update({ page: String(page + 1) })">
                {{ $tc('ld-proba.queue.next') }}
            </mt-button>
        </div>
    </template>
</div>`,emits:["open","update-query","loaded"],props:{area:{type:String,required:!0},query:{type:Object,required:!1,default:()=>({})},refreshKey:{type:Number,required:!1,default:0},customerService:{type:Boolean,required:!1,default:!0},paymentHoldCount:{type:Number,required:!1,default:0}},data(){return{items:[],total:0,loading:!1,error:null,termInput:this.query.term||"",termTimer:null,requestId:0}},computed:{canUpload(){var e;return!!((e=Shopware.Service("acl"))!=null&&e.can("ld_proba.editor"))},limit(){return d},page(){return Math.max(1,parseInt(this.query.page||"1",10)||1)},pages(){return Math.max(1,Math.ceil(this.total/this.limit))},sorts(){return o},activeSort(){return o.includes(this.query.sort)?this.query.sort:"urgency"},filterGroups(){const e=[],t=i[this.area]||[];t.length>1&&e.push({name:"status",label:this.$tc("ld-proba.queue.filter.status"),values:t,snippet:"ld-proba.status."}),e.push({name:"option",label:this.$tc("ld-proba.queue.filter.option"),values:s,snippet:"ld-proba.queue.checkOption."});const r=this.customerService||this.query.urgency==="customer_service"?a:a.filter(n=>n!=="customer_service");return e.push({name:"urgency",label:this.$tc("ld-proba.queue.filter.urgency"),values:r,snippet:"ld-proba.queue.urgency."}),this.paymentHoldFilter&&e.push({name:"paymentHold",label:this.$tc("ld-proba.queue.filter.paymentHold"),help:this.$tc("ld-proba.queue.filter.paymentHoldHelp"),values:u,snippet:"ld-proba.queue.paymentHold.",counts:this.area==="eingang"?{yes:this.paymentHoldCount}:null}),e},paymentHoldFilter(){return l.includes(this.area)?this.area!=="eingang"||this.paymentHoldCount>0||!!this.query.paymentHold:!1},filtered(){return!!(this.query.status||this.query.option||this.query.urgency||this.query.term||this.paymentHoldFilter&&this.query.paymentHold)},needsSearch(){return this.area==="archiv"&&!this.filtered},request(){const e={};return this.query.status&&(i[this.area]||[]).includes(this.query.status)&&(e.status=[this.query.status]),s.includes(this.query.option)&&(e.checkOption=[this.query.option]),a.includes(this.query.urgency)&&(e.urgency=[this.query.urgency]),l.includes(this.area)&&u.includes(this.query.paymentHold)&&(e.paymentHold=this.query.paymentHold==="yes"),{page:this.page,limit:this.limit,term:this.query.term||void 0,sort:this.activeSort,filter:e}}},watch:{request:{deep:!0,handler(){this.load()}},area(){this.items=[],this.total=0},refreshKey(){this.load()},"query.term"(e){(e||"")!==this.termInput.trim()&&(this.termInput=e||"")}},created(){this.load()},beforeUnmount(){window.clearTimeout(this.termTimer)},methods:{returnText(e){const t=e.stationName||this.$tc("ld-proba.productionReturn.unknownStation");return e.reason?`${t}: ${e.reason}`:t},holdText(e){const t=this.$t("ld-proba.paymentHold.since",{date:this.formatDate(e.since)});return e.reason?`${t} · ${e.reason}`:t},async load(){if(this.needsSearch){this.items=[],this.total=0,this.error=null;return}const e=++this.requestId;this.loading=!0;try{const t=await p.list(this.area,this.request);if(e!==this.requestId)return;this.items=t.items||[],this.total=t.total||0,this.error=null,this.$emit("loaded",{total:this.total}),!this.items.length&&this.total>0&&this.page>1&&this.update({page:this.pages>1?String(this.pages):null})}catch(t){e===this.requestId&&(this.error=c(t).detail||this.$tc("ld-proba.workspace.unknownError"))}finally{e===this.requestId&&(this.loading=!1)}},update(e){const t={...this.query,...e};"page"in e||delete t.page,Object.keys(t).forEach(r=>{(t[r]===null||t[r]===void 0||t[r]==="")&&delete t[r]}),this.$emit("update-query",t)},onTerm(e){this.termInput=e||"",window.clearTimeout(this.termTimer),this.termTimer=window.setTimeout(()=>{const t=this.termInput.trim().slice(0,100);t!==(this.query.term||"")&&this.update({term:t||null})},400)},statusState(e){return h[e]||"off"},checkState(e){return m[e]||"off"},customerLine(e){return[e.customer.name,e.customer.company].filter(Boolean).join(" · ")},checklistLine(e){return this.$t("ld-proba.queue.checklist",{open:e.open,errors:e.errors||0})},serviceLine(e){const t=e.since?this.formatDate(e.since):"";return this.$t("ld-proba.queue.service."+e.reason,{since:t})},waitingLine(e){if(!e)return"";const t=Math.floor((Date.now()-new Date(e).getTime())/864e5);return t<1?this.$tc("ld-proba.queue.waitingToday"):this.$tc("ld-proba.queue.waitingDays",t,{count:t})},formatDate(e){return e?Shopware.Utils.format.date(e,{day:"2-digit",month:"2-digit",year:"numeric",hour:void 0,minute:void 0}):""}}};export{f as default};
