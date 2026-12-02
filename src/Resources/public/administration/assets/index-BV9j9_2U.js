import{f as d,a as s,p as n}from"./api-COFxZPzj.js";import{C as p,S as c}from"./status-DRGHm7l_.js";const o={ok:"ok",warning:"warn",error:"err",not_checked:"off"},u={queued:"off",done:null,failed:"err",skipped:"off"},f={sent:"ok",downloaded:"ok",prepared:"warn",failed:"err",superseded:"off"},m={open:"warn",approved:"ok",rejected:"err",expired:"err",superseded:"off"},v={template:`
<div class="lp-artwork-file">
    <div class="lp-header">
        <div class="lp-header__icon"><mt-icon name="regular-file-text" size="24px" /></div>
        <div class="lp-header__main">
            <p class="lp-header__title">
                {{ artwork.lineItem.label }}
                <lp-status :state="statusState(artwork.status)" :label="$tc('ld-proba.status.' + artwork.status)" />
            </p>
            <div class="lp-header__meta">
                <span>{{ customerLine }}</span>
                <span v-if="artwork.customer.customerNumber">{{ $t('ld-proba.file.customerNumber', { number: artwork.customer.customerNumber }) }}</span>
                <span>{{ $t('ld-proba.queue.orderedAt', { date: date(artwork.order.orderDate) }) }}</span>
                <span v-if="artwork.checkOption">{{ $tc('ld-proba.queue.checkOption.' + artwork.checkOption) }}</span>
                <span v-if="artwork.delivery">{{ $tc('ld-proba.file.delivery.' + artwork.delivery) }}</span>
                <a v-if="artwork.order.adminUrl && canOpenOrder" :href="artwork.order.adminUrl" target="_blank" rel="noopener">
                    {{ $tc('ld-proba.file.openOrder') }}
                </a>
            </div>
        </div>
        <div class="lp-header__stats">
            <div class="lp-header__stat"><span>{{ $tc('ld-proba.file.stat.version') }}</span><b>{{ currentFile ? currentFile.versionNumber : '–' }}</b></div>
            <div class="lp-header__stat" :class="{ 'is--warn': summary.open }">
                <span>{{ $tc('ld-proba.file.stat.open') }}</span><b>{{ summary.open || 0 }}</b>
            </div>
            <div class="lp-header__stat" :class="{ 'is--warn': summary.errors }">
                <span>{{ $tc('ld-proba.file.stat.errors') }}</span><b>{{ summary.errors || 0 }}</b>
            </div>
            <div class="lp-header__stat" :class="{ 'is--warn': dueWarn }">
                <span>{{ $tc('ld-proba.file.stat.due') }}</span><b>{{ artwork.dueDate ? date(artwork.dueDate) : '–' }}</b>
            </div>
        </div>
    </div>

    <lp-artwork-actions
        class="lp-artwork-file__actions"
        :artwork="artwork"
        :initial-action="initialAction"
        @done="$emit('update', $event)"
        @conflict="$emit('conflict', $event)"
    />

    <mt-banner v-if="artwork.external" variant="info" class="lp-artwork-file__banner">
        {{ $t('ld-proba.queue.external', { channel: $tc('ld-proba.queue.channel.' + artwork.external.channel) }) }}<span v-if="artwork.external.note"> – „{{ artwork.external.note }}“</span>
    </mt-banner>
    <mt-banner v-if="artwork.reminders && artwork.reminders.stoppedAt" variant="attention" class="lp-artwork-file__banner">
        {{ $t('ld-proba.file.remindersStopped', { count: artwork.reminders.count, date: date(artwork.reminders.stoppedAt) }) }}
    </mt-banner>

    <div class="lp-artwork-file__columns">
        <div class="lp-artwork-file__column">
            <mt-card :title="currentFile ? $t('ld-proba.file.previewTitle', { number: currentFile.versionNumber, name: currentFile.fileName }) : $tc('ld-proba.file.previewTitleEmpty')">
                <lp-file-preview v-if="currentFile" :file="currentFile" />
                <mt-empty-state
                    v-else
                    icon="regular-inbox"
                    :headline="$tc('ld-proba.workspace.file.noVersion')"
                    :description="$tc('ld-proba.file.noVersionText')"
                />
            </mt-card>

            <mt-card :title="$tc('ld-proba.file.targetTitle')">
                <dl class="lp-artwork-file__facts">
                    <template v-if="artwork.target">
                        <dt>{{ $tc('ld-proba.file.target.format') }}</dt>
                        <dd>{{ $t('ld-proba.file.target.formatValue', { width: artwork.target.widthMm, height: artwork.target.heightMm }) }}</dd>
                        <dt>{{ $tc('ld-proba.file.target.quantity') }}</dt>
                        <dd>{{ $t('ld-proba.file.target.quantityValue', { motifs: artwork.target.motifs || 1, perMotif: artwork.target.perMotif || artwork.target.quantity, quantity: artwork.target.quantity }) }}</dd>
                        <dt v-if="artwork.target.sides">{{ $tc('ld-proba.file.target.sides') }}</dt>
                        <dd v-if="artwork.target.sides">{{ artwork.target.sides === 2 ? '4/4' : '4/0' }}</dd>
                        <dt v-if="artwork.target.cutType">{{ $tc('ld-proba.file.target.cut') }}</dt>
                        <dd v-if="artwork.target.cutType">{{ known('ld-proba.file.cutType.' + artwork.target.cutType, artwork.target.cutType) }}<span v-if="artwork.cutContourColor"> · {{ $t('ld-proba.file.target.contour', { color: artwork.cutContourColor }) }}</span></dd>
                    </template>
                    <template v-for="option in artwork.lineItem.options || []" :key="option.group">
                        <dt>{{ option.group }}</dt>
                        <dd>{{ option.value }}</dd>
                    </template>
                </dl>
                <div v-if="currentFile && currentFile.distribution && currentFile.distribution.length" class="lp-artwork-file__sub">
                    <strong>{{ $tc('ld-proba.file.distribution') }}</strong>
                    <span v-for="part in currentFile.distribution" :key="part.page" class="lp-muted">
                        · {{ $t('ld-proba.file.distributionPart', { page: part.page, quantity: part.quantity }) }}
                    </span>
                </div>
                <div v-if="currentFile && currentFile.answers && currentFile.answers.length" class="lp-artwork-file__sub">
                    <strong>{{ $tc('ld-proba.file.answers') }}</strong>
                    <span v-for="answer in currentFile.answers" :key="answer.key" class="lp-muted"> · {{ answerLine(answer) }}</span>
                </div>
            </mt-card>

            <mt-card v-if="currentFile" :title="$tc('ld-proba.file.checkTitle')">
                <h4 class="lp-artwork-file__h">
                    {{ $tc('ld-proba.file.quickCheck') }}
                    <lp-status :state="summaryState(currentFile.quickCheck.status)" :label="$tc('ld-proba.queue.quickCheck.' + currentFile.quickCheck.status)" />
                </h4>
                <ul class="lp-artwork-file__results">
                    <li v-for="result in currentFile.quickCheck.results" :key="'q' + result.key">
                        <lp-status :state="resultState(result.status)" :label="$tc('ld-proba.file.result.' + result.status)" />
                        <span>{{ result.message }}</span>
                        <span v-if="result.customerApproval" class="lp-muted"> · {{ $tc('ld-proba.file.customerApproval') }}</span>
                    </li>
                </ul>
                <dl class="lp-artwork-file__facts lp-artwork-file__facts--small">
                    <dt>{{ $tc('ld-proba.file.pages') }}</dt><dd>{{ currentFile.pageCount ?? '–' }}</dd>
                    <dt>{{ $tc('ld-proba.file.colorSpace') }}</dt><dd>{{ currentFile.colorSpace || '–' }}</dd>
                    <dt v-if="currentFile.spotColors.length">{{ $tc('ld-proba.file.spotColors') }}</dt>
                    <dd v-if="currentFile.spotColors.length">{{ spotColors }}</dd>
                    <template v-for="page in currentFile.pageList" :key="'p' + page.page">
                        <dt>{{ $t('ld-proba.file.page', { page: page.page }) }}</dt>
                        <dd>{{ pageLine(page) }}</dd>
                    </template>
                </dl>

                <h4 class="lp-artwork-file__h">
                    {{ $tc('ld-proba.file.deepCheck') }}
                    <lp-status v-if="deep" :state="deepState" :label="deepLabel" />
                </h4>
                <p v-if="!deep" class="lp-muted">{{ $tc('ld-proba.file.deepNone') }}</p>
                <template v-else>
                    <p v-if="deep.status === 'skipped'" class="lp-muted">{{ $tc('ld-proba.file.deepSkipped.' + (deep.reason || 'type')) }}</p>
                    <mt-banner v-if="deep.status === 'failed'" variant="critical">{{ deep.error }}</mt-banner>
                    <ul v-if="deep.results && deep.results.length" class="lp-artwork-file__results">
                        <li v-for="result in deep.results" :key="'d' + result.key">
                            <lp-status :state="resultState(result.status)" :label="$tc('ld-proba.file.result.' + result.status)" />
                            <span>{{ result.message }}</span>
                        </li>
                    </ul>
                    <p v-if="deep.status === 'done'" class="lp-muted lp-artwork-file__small">
                        {{ deepTools }}<span v-if="deep.durationMs !== undefined"> · {{ $t('ld-proba.file.deepDuration', { seconds: (deep.durationMs / 1000).toFixed(1), date: dateTime(deep.finishedAt) }) }}</span>
                    </p>
                </template>
            </mt-card>

            <mt-card :title="$tc('ld-proba.file.versionsTitle')">
                <p v-if="!artwork.files.length" class="lp-muted">{{ $tc('ld-proba.workspace.file.noVersion') }}</p>
                <ul class="lp-artwork-file__list">
                    <li v-for="file in artwork.files" :key="file.id" :class="{ 'is--current': file.id === artwork.currentVersionId }">
                        <strong>{{ $t('ld-proba.queue.version', { number: file.versionNumber }) }}</strong>
                        <lp-status :state="versionState(file.status)" :label="$tc('ld-proba.file.versionStatus.' + file.status)" />
                        <div>{{ file.fileName }} <span class="lp-muted">· {{ size(file.size) }}</span></div>
                        <div class="lp-muted">
                            {{ $t('ld-proba.file.versionBy', { source: $tc('ld-proba.file.source.' + file.source), who: file.uploadedBy || '–', date: dateTime(file.createdAt) }) }}
                        </div>
                        <div v-if="file.note" class="lp-muted">„{{ file.note }}“</div>
                    </li>
                </ul>
            </mt-card>
        </div>

        <div class="lp-artwork-file__column">
            <mt-card :title="$t('ld-proba.file.checklistTitle', { done: summary.done || 0, total: summary.total || 0 })">
                <p v-if="!artwork.checklist.length" class="lp-muted">{{ $tc('ld-proba.file.checklistEmpty') }}</p>
                <ul class="lp-artwork-file__list">
                    <li v-for="item in artwork.checklist" :key="item.id" :class="{ 'is--done': item.done }">
                        <div class="lp-artwork-file__check">
                            <input
                                v-if="canCheck"
                                type="checkbox"
                                class="lp-artwork-file__checkbox"
                                :checked="item.done"
                                :disabled="checking === item.id"
                                :aria-label="$t('ld-proba.file.checkAria', { label: item.label })"
                                @change="toggleItem(item, $event.target)"
                            />
                            <mt-icon v-else :name="item.done ? 'regular-checkmark-s' : 'regular-circle-s'" size="14px" />
                            <strong>{{ item.label }}</strong>
                            <lp-status :state="resultState(item.result)" :label="$tc('ld-proba.file.result.' + item.result)" />
                        </div>
                        <div v-if="item.message">{{ item.message }}</div>
                        <div class="lp-muted">
                            {{ $tc('ld-proba.file.origin.' + (item.origin || 'user')) }}
                            <span v-if="item.done"> · {{ $t('ld-proba.file.doneBy', { who: item.doneBy || '–', date: dateTime(item.doneAt) }) }}</span>
                        </div>
                        <div v-if="item.note" class="lp-muted">„{{ item.note }}“</div>
                    </li>
                </ul>
                <p class="lp-muted lp-artwork-file__small">
                    {{ canCheck ? $tc('ld-proba.file.checklistHintEdit') : $tc('ld-proba.file.checklistHintRead') }}
                </p>
            </mt-card>

            <mt-card v-if="artwork.acknowledgements.length" :title="$tc('ld-proba.file.acknowledgementsTitle')">
                <ul class="lp-artwork-file__list">
                    <li v-for="ack in artwork.acknowledgements" :key="ack.versionId + ack.ruleKey">
                        <strong>{{ ack.ruleKey }}</strong> <span class="lp-muted">· {{ dateTime(ack.acknowledgedAt) }} · {{ ack.source }}<span v-if="ack.ipAddress"> · {{ ack.ipAddress }}</span></span>
                        <div>„{{ ack.wording }}“</div>
                    </li>
                </ul>
            </mt-card>

            <mt-card v-if="artwork.approval" :title="$tc('ld-proba.file.approvalTitle')">
                <lp-status :state="approvalState(artwork.approval.state)" :label="$tc('ld-proba.file.approvalState.' + artwork.approval.state)" />
                <dl class="lp-artwork-file__facts lp-artwork-file__facts--small">
                    <dt>{{ $tc('ld-proba.file.approval.version') }}</dt><dd>{{ artwork.approval.versionNumber }}</dd>
                    <dt>{{ $tc('ld-proba.file.approval.sent') }}</dt><dd>{{ dateTime(artwork.approval.sentAt) }}</dd>
                    <dt>{{ $tc('ld-proba.file.approval.expires') }}</dt><dd>{{ dateTime(artwork.approval.expiresAt) }}</dd>
                    <dt>{{ $tc('ld-proba.file.approval.reminders') }}</dt>
                    <dd>{{ artwork.approval.reminderCount }} / 3<span v-if="artwork.approval.remindersStoppedAt"> · {{ $t('ld-proba.file.approval.stopped', { date: date(artwork.approval.remindersStoppedAt) }) }}</span></dd>
                    <dt v-if="artwork.approval.decidedAt">{{ $tc('ld-proba.file.approval.decided') }}</dt>
                    <dd v-if="artwork.approval.decidedAt">{{ dateTime(artwork.approval.decidedAt) }}</dd>
                </dl>
            </mt-card>

            <mt-card v-if="artwork.destination || (artwork.handovers && artwork.handovers.length)" :title="$tc('ld-proba.file.handoverTitle')">
                <p v-if="artwork.destination">
                    <strong>{{ $tc('ld-proba.file.destination') }}:</strong>
                    {{ destinationLine }}
                    <span class="lp-muted"> · {{ $tc('ld-proba.file.destinationSource.' + (artwork.destination.source || 'fallback')) }}</span>
                </p>
                <ul class="lp-artwork-file__list">
                    <li v-for="handover in artwork.handovers || []" :key="handover.id">
                        <strong>{{ handover.target === 'opus' ? $tc('ld-proba.file.internal') : (handover.supplierName || '–') }}</strong>
                        <lp-status :state="handoverState(handover.status)" :label="$tc('ld-proba.file.handoverStatus.' + handover.status)" />
                        <div class="lp-muted">
                            {{ $t('ld-proba.queue.version', { number: handover.versionNumber || '–' }) }} · {{ dateTime(handover.createdAt) }}<span v-if="handover.user"> · {{ handover.user }}</span>
                            <span v-if="handover.linkExpiresAt"> · {{ $t('ld-proba.file.linkUntil', { date: date(handover.linkExpiresAt) }) }}</span>
                        </div>
                        <div v-if="handover.message">{{ handover.message }}</div>
                        <div v-if="handover.orderAttachment" class="lp-muted">
                            {{ $t('ld-proba.file.orderAttachment', { number: handover.orderAttachment.supplierOrderNumber, date: dateTime(handover.orderAttachment.sentAt) }) }}
                        </div>
                        <div v-if="handover.jobSheet && handover.jobSheet.error" class="lp-muted">
                            {{ $t('ld-proba.file.jobSheetError', { error: handover.jobSheet.error }) }}
                        </div>
                        <div v-if="canResend(handover) || hasJobSheet(handover)" class="lp-artwork-file__handover-actions">
                            <mt-button v-if="hasJobSheet(handover)" variant="secondary" size="x-small" :is-loading="openingSheet === handover.id" :title="$tc('ld-proba.file.jobSheetHelp')" @click="openJobSheet(handover)">
                                <mt-icon name="regular-external-link" size="12px" />
                                {{ $t('ld-proba.file.jobSheet', { number: handover.jobSheet.documentNumber || '' }) }}
                            </mt-button>
                            <mt-button v-if="canResend(handover)" variant="secondary" size="x-small" :title="$tc('ld-proba.action.resend.help')" @click="resendHandover = handover">
                                <mt-icon name="regular-sync" size="12px" />
                                {{ $tc('ld-proba.action.resend.button') }}
                            </mt-button>
                        </div>
                    </li>
                </ul>
            </mt-card>

            <mt-card v-if="artwork.exchange" :title="$tc('ld-proba.file.exchangeTitle')">
                <p>{{ $t('ld-proba.file.exchangeLine', { number: artwork.exchange.versionNumber, date: dateTime(artwork.exchange.requestedAt), source: $tc('ld-proba.file.source.' + (artwork.exchange.source || 'staff')) }) }}</p>
                <p v-if="artwork.exchange.note" class="lp-muted">„{{ artwork.exchange.note }}“</p>
            </mt-card>

            <mt-card :title="$tc('ld-proba.file.messagesTitle')">
                <p v-if="!artwork.messages.length" class="lp-muted">{{ $tc('ld-proba.file.messagesEmpty') }}</p>
                <ul class="lp-artwork-file__list">
                    <li v-for="message in artwork.messages" :key="message.id">
                        <strong>{{ $tc('ld-proba.file.messageKind.' + message.kind) }}</strong>
                        <span class="lp-muted"> · {{ message.author }} · {{ dateTime(message.createdAt) }}</span>
                        <div class="lp-artwork-file__text">{{ message.text }}</div>
                        <div v-if="message.link" class="lp-muted">
                            {{ message.link.usedAt
                                ? $t('ld-proba.file.linkUsed', { date: dateTime(message.link.usedAt) })
                                : $t('ld-proba.file.linkUntil', { date: date(message.link.expiresAt) }) }}
                        </div>
                    </li>
                </ul>
            </mt-card>

            <mt-card :title="$tc('ld-proba.file.logTitle')">
                <details class="lp-artwork-file__log">
                    <summary>{{ $tc('ld-proba.file.logShow', artwork.log.length, { count: artwork.log.length }) }}</summary>
                    <ul class="lp-artwork-file__list">
                        <li v-for="(entry, index) in artwork.log" :key="index">
                            <strong>{{ logAction(entry) }}</strong>
                            <span class="lp-muted"> · {{ entry.actor }} · {{ dateTime(entry.createdAt) }}</span>
                            <div v-if="entry.reason">{{ entry.reason }}</div>
                        </li>
                    </ul>
                </details>
            </mt-card>
        </div>
    </div>

    <lp-handover-modal
        v-if="resendHandover"
        :artwork="artwork"
        mode="resend"
        :handover="resendHandover"
        @close="resendHandover = null"
        @done="onResent"
        @conflict="resendHandover = null; $emit('conflict', $event)"
    />
</div>`,mixins:[Shopware.Mixin.getByName("notification")],emits:["update","conflict"],props:{artwork:{type:Object,required:!0},initialAction:{type:String,required:!1,default:null}},data(){return{checking:null,resendHandover:null,openingSheet:null}},computed:{canCheck(){return(this.artwork.allowedActions||[]).includes("check_item")},currentFile(){return this.artwork.files.find(e=>e.id===this.artwork.currentVersionId)||null},summary(){return this.artwork.checklistSummary||{}},customerLine(){const e=this.artwork.customer;return[e.name,e.company,e.email].filter(Boolean).join(" · ")},canOpenOrder(){var e;return!!((e=Shopware.Service("acl"))!=null&&e.can("order.viewer"))},dueWarn(){const e=this.artwork.dueDate;return!!e&&e<=new Date().toISOString().slice(0,10)},deep(){var e;return((e=this.currentFile)==null?void 0:e.deepCheck)||null},deepState(){return this.deep?u[this.deep.status]??o[this.deep.summary]??"off":"off"},deepLabel(){return this.deep.status==="done"?this.$tc("ld-proba.queue.quickCheck."+(this.deep.summary||"not_checked")):this.$tc("ld-proba.file.deepStatus."+this.deep.status)},deepTools(){var t;const e=Object.entries(((t=this.deep)==null?void 0:t.tools)||{}).map(([r,a])=>a.available?`${r} ${a.version||""}`.trim():this.$t("ld-proba.file.toolMissing",{name:r}));return e.length?this.$t("ld-proba.file.deepTools",{tools:e.join(", ")}):""},spotColors(){var e;return(((e=this.currentFile)==null?void 0:e.spotColors)||[]).map(t=>typeof t=="string"?t:t.name).join(", ")},destinationLine(){const e=this.artwork.destination;return e.target?e.target==="opus"||e.internal?this.$tc("ld-proba.file.internal"):e.supplierName||"–":this.$tc("ld-proba.file.destinationOpen."+(e.reason||"no_default"))}},methods:{async toggleItem(e,t){const r=t.checked;this.checking=e.id;try{const a=await n.checkItem(this.artwork.artworkId,e.id,{versionId:this.artwork.currentVersionId,done:r}),i=this.artwork.checklist.map(l=>l.id===e.id?a.item||{...l,done:r}:l);this.$emit("update",{...this.artwork,checklist:i,checklistSummary:a.checklist||this.artwork.checklistSummary})}catch(a){const i=s(a);i.status===409&&i.meta.artwork?this.$emit("conflict",i):(t.checked=e.done,this.createNotificationError({message:i.detail||this.$tc("ld-proba.workspace.unknownError")}))}finally{this.checking=null}},known(e,t){return this.$te(e)?this.$tc(e):t},answerLine(e){const t=this.known(`ld-proba.file.answer.${e.key}.question`,e.key),r=this.known(`ld-proba.file.answer.${e.key}.${e.answer}`,e.answer);return`${t}: ${r}`},statusState(e){return c[e]||"off"},resultState(e){return p[e]||"off"},summaryState(e){return o[e]||"off"},versionState(e){return{current:"ok",requested:"warn",rejected:"err"}[e]||"off"},handoverState(e){return f[e]||"off"},canResend(e){return(this.artwork.allowedActions||[]).includes("resend")&&e.target==="supplier"&&e.status!=="superseded"&&e.versionId===this.artwork.currentVersionId},hasJobSheet(e){return!!(e.jobSheet&&e.jobSheet.documentId&&e.jobSheet.deepLinkCode)},async openJobSheet(e){const t=window.open("","_blank");this.openingSheet=e.id;try{const{blob:r}=await d(`/api/_action/document/${e.jobSheet.documentId}/${e.jobSheet.deepLinkCode}`),a=URL.createObjectURL(r);t?t.location.href=a:window.open(a,"_blank"),setTimeout(()=>URL.revokeObjectURL(a),6e4)}catch(r){t==null||t.close(),this.createNotificationError({message:s(r).detail||this.$tc("ld-proba.workspace.unknownError")})}finally{this.openingSheet=null}},onResent(e){this.resendHandover=null,this.createNotificationSuccess({message:this.$tc("ld-proba.action.resend.success")}),this.$emit("update",e)},approvalState(e){return m[e]||"off"},pageLine(e){const t=[];if(e.trimMm&&t.push(this.$t("ld-proba.file.target.formatValue",{width:Math.round(e.trimMm.width),height:Math.round(e.trimMm.height)})),e.bleedMm){const r=e.bleedMm;t.push(this.$t("ld-proba.file.bleed",{mm:Math.min(r.top,r.right,r.bottom,r.left)}))}return e.effectiveDpi&&t.push(this.$t("ld-proba.file.dpi",{dpi:Math.round(e.effectiveDpi)})),t.join(" · ")||"–"},logAction(e){var t,r;return e.action==="status"&&((t=e.newValue)!=null&&t.status)?this.$t("ld-proba.file.logStatus",{from:(r=e.oldValue)!=null&&r.status?this.$tc("ld-proba.status."+e.oldValue.status):"–",to:this.$tc("ld-proba.status."+e.newValue.status)}):e.action},size(e){if(!e&&e!==0)return"–";const t=e/1048576;return t>=1?`${t.toFixed(1)} MB`:`${Math.max(1,Math.round(e/1024))} KB`},date(e){return e?Shopware.Utils.format.date(e,{day:"2-digit",month:"2-digit",year:"numeric",hour:void 0,minute:void 0}):"–"},dateTime(e){return e?Shopware.Utils.format.date(e,{day:"2-digit",month:"2-digit",year:"numeric",hour:"2-digit",minute:"2-digit"}):"–"}}};export{v as default};
