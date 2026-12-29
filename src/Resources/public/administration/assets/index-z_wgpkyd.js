import{p as s,m as o,P as l}from"./ld-proba-Dzqn35JE.js";import{m as d}from"./move-CsVwbxXO.js";import{o as n}from"./move-C2INotQa.js";import{a as u}from"./format-BwsvVuBK.js";import{C as c,S as p,l as m,e as h,p as b,a as v}from"./status-QhAqFqwc.js";const $={template:`
<div class="lp-queue">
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

        <!-- Mehrfachauswahl (7.51): ein Ziel für alle markierten Positionen -->
        <div v-if="picked.length" class="lp-queue__bulk">
            <span>{{ $tc('ld-proba.queue.picked', picked.length, { count: picked.length }) }}</span>
            <!-- Sammelleiste im Werkzeugkasten (7.53): feste Plätze, „Zurückgeben“ mit Fenster nur für Zielgruppe „back“ -->
            <ldd-position-tools :move="{ positionIds: picked, labels: numbers }" />
        </div>

        <div v-if="items.length" class="lp-queue__table-wrap">
            <table class="lp-queue__table" :class="{ 'is--loading': loading }">
                <thead>
                    <tr>
                        <th v-if="movable.length" class="lp-queue__pick">
                            <mt-checkbox
                                :checked="picked.length === movable.length"
                                :partial="picked.length > 0 && picked.length < movable.length"
                                :aria-label="$tc('ld-proba.queue.pickAll')"
                                @update:checked="pickAll"
                            />
                        </th>
                        <th>{{ $tc('ld-proba.queue.column.order') }}</th>
                        <th>{{ $tc('ld-proba.queue.column.product') }}</th>
                        <th>{{ $tc('ld-proba.queue.column.file') }}</th>
                        <th>{{ $tc('ld-proba.queue.column.status') }}</th>
                        <th>{{ $tc('ld-proba.queue.column.due') }}</th>
                        <th><span class="lp-queue__sr">{{ $tc('ld-proba.queue.column.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="item in rows" :key="item.divider ? 'history-divider' : item.artworkId">
                    <tr v-if="item.divider" class="lp-queue__history">
                        <td :colspan="movable.length ? 7 : 6">
                            <mt-button variant="secondary" size="small" @click="showHistory = !showHistory">
                                {{ showHistory ? $tc('ld-proba.queue.historyHide') : $t('ld-proba.queue.historyShow', { count: historyCount }) }}
                            </mt-button>
                            <span class="ldd-muted">{{ $tc('ld-proba.queue.historyHint') }}</span>
                        </td>
                    </tr>
                    <tr
                        v-else
                        :class="{ 'is--service': item.customerService, 'is--overdue': item.urgency === 'overdue', 'is--reorder': item.reuse && area === 'freigabe', 'is--return': item.productionReturn, 'is--hold': item.paymentHold || item.externalRequest }"
                    >
                        <td v-if="movable.length" class="lp-queue__pick">
                            <mt-checkbox
                                v-if="item.ordo"
                                :checked="picked.includes(item.ordo.positionId)"
                                :aria-label="$t('ld-proba.queue.pick', { number: item.baseNumber || item.order.orderNumber })"
                                @update:checked="pick(item.ordo.positionId, $event)"
                            />
                        </td>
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
                            <div class="ldd-muted">{{ item.status === 'released' && item.waitingSince ? $t('ld-proba.queue.handedOverOn', { date: formatDate(item.waitingSince) }) : waitingLine(item.waitingSince) }}</div>
                        </td>
                        <td class="lp-queue__actions">
                            <!-- Aktionsleiste je Eintrag (Welle 5, DESIGN 7.20): Hauptschritt zuerst, nur was die Rolle darf -->
                            <ldd-station-actions
                                v-if="rowActions(item).length || rowMove(item)"
                                compact
                                :actions="rowActions(item)"
                                :move="rowMove(item)"
                                :move-button="rowMove(item) ? item.ordo.moveButton : null"
                                :return-button="rowMove(item) ? item.ordo.returnButton : null"
                                :move-in="rowMove(item) ? item.ordo.moveIn : null"
                                @action="onRowAction(item, $event)"
                            />
                            <mt-button variant="secondary" size="small" @click="$emit('open', item.artworkId)">
                                {{ $tc('ld-proba.queue.openFile') }}
                            </mt-button>
                        </td>
                    </tr>
                    <!-- Kennzeichen „von …“ über die volle Breite: in der Spalte „Bestellung“ wäre es zu schmal -->
                    <tr v-if="!item.divider && item.ordo && item.ordo.moveIn" class="lp-queue__moved">
                        <td v-if="movable.length" />
                        <td colspan="6">
                            <ldd-move-note :move-in="item.ordo.moveIn" />
                        </td>
                    </tr>
                    </template>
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
</div>`,inject:{lddWorkspace:{from:"lddWorkspace",default:null}},emits:["open","update-query","loaded"],props:{area:{type:String,required:!0},query:{type:Object,required:!1,default:()=>({})},refreshKey:{type:Number,required:!1,default:0},customerService:{type:Boolean,required:!1,default:!0},paymentHoldCount:{type:Number,required:!1,default:0}},data(){return{items:[],picked:[],showHistory:!1,total:0,loading:!1,error:null,requestId:0}},computed:{movable(){var t;return this.lddWorkspace&&this.lddWorkspace.canEdit===!1||!((t=Shopware.Service("acl"))!=null&&t.can("ld_ordo.move"))?[]:this.items.filter(r=>r.ordo)},numbers(){return Object.fromEntries(this.movable.map(e=>[e.ordo.positionId,e.baseNumber||e.order.orderNumber]))},historyCount(){return this.area==="freigabe"?this.items.filter(e=>e.status==="released").length:0},rows(){if(this.historyCount===0)return this.items;const e=this.items.filter(r=>r.status!=="released"),t=this.items.filter(r=>r.status==="released");return[...e,{divider:!0},...this.showHistory?t:[]]},canUpload(){var e;return!!((e=Shopware.Service("acl"))!=null&&e.can("ld_proba.editor"))&&!(this.lddWorkspace&&this.lddWorkspace.canEdit===!1)},limit(){return l},page(){return v(this.query)},pages(){return Math.max(1,Math.ceil(this.total/this.limit))},filtered(){return!!(this.query.status||this.query.option||this.effectiveUrgency||this.query.term||b(this.area,this.query,this.paymentHoldCount)&&this.query.paymentHold)},effectiveUrgency(){return h(this.area,this.query)},needsSearch(){return this.area==="archiv"&&!this.filtered},request(){return m(this.area,this.query)}},watch:{request:{deep:!0,handler(){this.load()}},area(){this.items=[],this.total=0},refreshKey(){this.load()}},created(){this.load(),this.offMoved=n(()=>this.load())},beforeUnmount(){this.offMoved()},methods:{returnText(e){const t=e.stationName||this.$tc("ld-proba.productionReturn.unknownStation");return e.reason?`${t}: ${e.reason}`:t},holdText(e){const t=this.$t("ld-proba.paymentHold.since",{date:this.formatDate(e.since)});return e.reason?`${t} · ${e.reason}`:t},async load(){if(this.needsSearch){this.items=[],this.total=0,this.error=null;return}const e=++this.requestId;this.loading=!0;try{const t=await s.list(this.area,this.request);if(e!==this.requestId)return;this.items=t.items||[],this.picked=this.picked.filter(r=>this.items.some(a=>{var i;return((i=a.ordo)==null?void 0:i.positionId)===r})),this.total=t.total||0,this.error=null,this.$emit("loaded",{total:this.total,ids:this.items.map(r=>r.artworkId)}),!this.items.length&&this.total>0&&this.page>1&&this.update({page:this.pages>1?String(this.pages):null})}catch(t){e===this.requestId&&(this.error=o(t,this.$tc("ld-proba.workspace.unknownError")))}finally{e===this.requestId&&(this.loading=!1)}},update(e){const t={...this.query,...e};"page"in e||delete t.page,Object.keys(t).forEach(r=>{(t[r]===null||t[r]===void 0||t[r]==="")&&delete t[r]}),this.$emit("update-query",t)},rowMove(e){const t=this.lddWorkspace&&this.lddWorkspace.canEdit===!1;return d(e.ordo,e.baseNumber||e.order.orderNumber,!t)},pick(e,t){this.picked=t?[...this.picked,e]:this.picked.filter(r=>r!==e)},pickAll(e){this.picked=e?this.movable.map(t=>t.ordo.positionId):[]},rowActions(e){return this.area!=="eingang"||!this.canUpload||!["missing","external_pending"].includes(e.status)?[]:[{key:"proba:assign",label:this.$tc("ld-proba.queue.assign"),main:!0,tooltip:this.$tc("ld-proba.queue.assignHelp"),reason:!1}]},onRowAction(e,{key:t}){t==="proba:assign"&&this.$emit("open",e.artworkId,"upload")},statusState(e){return p[e]||"off"},checkState(e){return c[e]||"off"},customerLine(e){return[e.customer.name,e.customer.company].filter(Boolean).join(" · ")},checklistLine(e){return this.$t("ld-proba.queue.checklist",{open:e.open,errors:e.errors||0})},serviceLine(e){const t=e.since?this.formatDate(e.since):"";return this.$t("ld-proba.queue.service."+e.reason,{since:t})},waitingLine(e){if(!e)return"";const t=Math.floor((Date.now()-new Date(e).getTime())/864e5);return t<1?this.$tc("ld-proba.queue.waitingToday"):this.$tc("ld-proba.queue.waitingDays",t,{count:t})},formatDate(e){return e?u(e):""}}};export{$ as default};
