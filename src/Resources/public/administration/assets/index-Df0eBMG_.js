import{z as v,E as b,y as p,m as i,p as u,F as m,G as f}from"./ld-proba-CS1zlMkx.js";import{f as h,a as w,g}from"./format-BwsvVuBK.js";import{C as $,S as _,h as y,b as S,c as q,d as A,f as x}from"./status-Ddx3se-G.js";const k={ok:"ok",warning:"warn",error:"err",not_checked:"off"},N={queued:"off",done:null,failed:"err",skipped:"off"},T={sent:"ok",downloaded:"ok",prepared:"warn",failed:"err",superseded:"off"},O={open:"warn",approved:"ok",rejected:"err",expired:"err",superseded:"off"},F={template:`
<div class="lp-artwork-file">
    <div class="ldd-header">
        <div class="ldd-header__icon"><mt-icon name="regular-file-text" size="24px" /></div>
        <div class="ldd-header__main">
            <p class="ldd-header__title">
                {{ artwork.lineItem.label }}
                <ldd-status :state="statusState(artwork.status)" :label="$tc('ld-proba.status.' + artwork.status)" />
                <ldd-chip
                    v-if="reorderNumber"
                    class="lp-reorder-chip"
                    color="c3"
                    icon="regular-copy"
                    :label="$t('ld-proba.reorder.chip', { orderNumber: reorderNumber })"
                    :title="$tc('ld-proba.reorder.chipHelp')"
                />
                <ldd-status
                    v-if="artwork.paymentHold"
                    class="lp-return-status"
                    state="warn"
                    :label="$tc('ld-proba.paymentHold.chip')"
                    :title="$tc('ld-proba.paymentHold.chipHelp')"
                />
                <ldd-status
                    v-if="requestOpen"
                    class="lp-return-status"
                    state="warn"
                    :label="$tc('ld-proba.request.chip')"
                    :title="$tc('ld-proba.request.chipHelp')"
                />
                <ldd-status
                    v-if="returnOpen"
                    class="lp-return-status"
                    state="warn"
                    :label="$tc('ld-proba.productionReturn.chip')"
                    :title="$tc('ld-proba.productionReturn.chipHelp')"
                />
            </p>
            <div class="ldd-header__meta">
                <span v-if="artwork.baseNumber" class="lp-artwork-file__base" :title="$tc('ld-proba.file.baseNumberHelp')">
                    {{ $t('ld-proba.file.baseNumber', { number: artwork.baseNumber }) }}
                </span>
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
        <div class="lp-artwork-file__head-side">
        <div class="ldd-header__stats">
            <div class="ldd-header__stat"><span>{{ $tc('ld-proba.file.stat.version') }}</span><b>{{ currentFile ? currentFile.versionNumber : '–' }}</b></div>
            <div class="ldd-header__stat" :class="{ 'is--warn': summary.open }">
                <span>{{ $tc('ld-proba.file.stat.open') }}</span><b>{{ summary.open || 0 }}</b>
            </div>
            <div class="ldd-header__stat" :class="{ 'is--warn': summary.errors }">
                <span>{{ $tc('ld-proba.file.stat.errors') }}</span><b>{{ summary.errors || 0 }}</b>
            </div>
            <div class="ldd-header__stat" :class="{ 'is--warn': dueWarn }">
                <span>{{ $tc('ld-proba.file.stat.due') }}</span><b>{{ artwork.dueDate ? date(artwork.dueDate) : '–' }}</b>
            </div>
        </div>
        <ldd-workplace-jump
            :order-id="artwork.order.id"
            :order-number="artwork.order.orderNumber"
            :line-item-id="artwork.lineItem.id"
            :position-number="artwork.lineItem.position"
        />
        </div>
    </div>

    <div v-if="artwork.paymentHold" class="lp-reorder-card lp-hold-card is--changed" role="status">
        <mt-icon name="regular-clock" size="20px" class="lp-reorder-card__icon" />
        <div class="lp-reorder-card__main">
            <p class="lp-reorder-card__title">{{ holdLine }}</p>
            <p v-if="artwork.paymentHold.reason">{{ $t('ld-proba.paymentHold.reason', { reason: artwork.paymentHold.reason }) }}</p>
            <p>{{ $tc('ld-proba.paymentHold.text') }}</p>
            <p class="ldd-muted">{{ $tc('ld-proba.paymentHold.release') }}</p>
        </div>
    </div>

    <div v-if="artwork.externalRequest" class="lp-reorder-card lp-request-card" :class="{ 'is--changed': requestOpen }">
        <mt-icon name="regular-exclamation-triangle" size="20px" class="lp-reorder-card__icon" />
        <div class="lp-reorder-card__main">
            <p class="lp-reorder-card__title">{{ requestOpen ? $tc('ld-proba.request.title') : requestDecidedLine }}</p>
            <p v-if="artwork.externalRequest.reason">„{{ artwork.externalRequest.reason }}“</p>
            <p class="ldd-muted">{{ requestMeta }}</p>
            <p v-if="!requestOpen && artwork.externalRequest.note">{{ $t('ld-proba.request.note', { note: artwork.externalRequest.note }) }}</p>
            <template v-if="requestOpen">
                <p class="lp-reorder-card__changed">{{ $tc('ld-proba.request.todo') }}</p>
                <div v-if="canDecideRequest" class="lp-request-card__form">
                    <mt-textarea
                        v-model="requestNote"
                        class="lp-request-card__note"
                        :label="$tc('ld-proba.request.noteLabel')"
                        :placeholder="$tc('ld-proba.request.notePlaceholder')"
                        :help-text="$tc('ld-proba.request.noteHelp')"
                        :disabled="requestSaving"
                    />
                    <div class="lp-request-card__buttons">
                        <mt-button variant="primary" size="small" :disabled="requestSaving" @click="decideRequest('accepted')">
                            <mt-icon name="regular-checkmark-s" size="12px" />
                            {{ $tc('ld-proba.request.accept') }}
                        </mt-button>
                        <mt-button
                            variant="secondary"
                            size="small"
                            :disabled="requestSaving || !requestNote.trim()"
                            :title="$tc('ld-proba.request.declineHelp')"
                            @click="decideRequest('declined')"
                        >
                            <mt-icon name="regular-times-s" size="12px" />
                            {{ $tc('ld-proba.request.decline') }}
                        </mt-button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- Ordo 1.52: von wem die Position hierher verschoben wurde, mit „Zurück an Absender“ -->
    <ldd-move-note v-if="artwork.ordo && artwork.ordo.moveIn" :move-in="artwork.ordo.moveIn" />

    <mt-banner v-if="artwork.changedSinceApproval" variant="attention" class="lp-artwork-file__banner">
        {{ changedSinceApprovalText }}
    </mt-banner>

    <div v-if="artwork.productionReturn" class="lp-reorder-card lp-return-card" :class="{ 'is--changed': returnOpen }">
        <mt-icon name="regular-exclamation-triangle" size="20px" class="lp-reorder-card__icon" />
        <div class="lp-reorder-card__main">
            <p class="lp-reorder-card__title">{{ returnLine }}</p>
            <p v-if="artwork.productionReturn.reason">{{ artwork.productionReturn.reason }}</p>
            <p class="ldd-muted">{{ returnMeta }}</p>
            <p v-if="returnOpen" class="lp-reorder-card__changed">{{ $tc('ld-proba.productionReturn.todo') }}</p>
            <p v-else class="ldd-muted">{{ $tc('ld-proba.productionReturn.done') }}</p>
        </div>
    </div>

    <div v-if="artwork.reuse" class="lp-reorder-card" :class="{ 'is--changed': !artwork.reuse.sameTarget }">
        <mt-icon name="regular-copy" size="20px" class="lp-reorder-card__icon" />
        <div class="lp-reorder-card__main">
            <p class="lp-reorder-card__title">{{ reuseLine }}</p>
            <p v-if="!artwork.reuse.sameTarget" class="lp-reorder-card__changed">
                <strong>{{ $t('ld-proba.reorder.changed', { fields: changedFields }) }}</strong>
                {{ $tc('ld-proba.reorder.pleaseReview') }}
            </p>
            <p v-else class="ldd-muted">{{ $tc('ld-proba.reorder.sameTarget') }}</p>
            <p class="ldd-muted">{{ $t('ld-proba.reorder.reusedAt', { date: dateTime(artwork.reuse.reusedAt) }) }} · {{ $tc('ld-proba.reorder.handoverHint') }}</p>
            <div class="lp-reorder-card__links">
                <router-link :to="sourceSearch(artwork.reuse.sourceOrderNumber)" :title="$tc('ld-proba.reorder.openSourceHelp')">
                    {{ $tc('ld-proba.reorder.openSource') }}
                </router-link>
                <a v-if="canOpenOrder" :href="'#/sw/order/detail/' + artwork.reuse.sourceOrderId" target="_blank" rel="noopener">
                    {{ $t('ld-proba.reorder.openSourceOrder', { orderNumber: artwork.reuse.sourceOrderNumber }) }}
                </a>
            </div>
        </div>
    </div>
    <div v-else-if="artwork.reorderWithoutData" class="lp-reorder-card is--changed">
        <mt-icon name="regular-copy" size="20px" class="lp-reorder-card__icon" />
        <div class="lp-reorder-card__main">
            <p class="lp-reorder-card__title">
                {{ $t('ld-proba.reorder.withoutData', { orderNumber: artwork.reorderWithoutData.sourceOrderNumber || '–' }) }}
            </p>
            <div v-if="artwork.reorderWithoutData.sourceOrderNumber" class="lp-reorder-card__links">
                <router-link :to="sourceSearch(artwork.reorderWithoutData.sourceOrderNumber)" :title="$tc('ld-proba.reorder.openSourceHelp')">
                    {{ $tc('ld-proba.reorder.openSource') }}
                </router-link>
            </div>
        </div>
    </div>

    <mt-banner v-if="artwork.external" variant="info" class="lp-artwork-file__banner">
        {{ $t('ld-proba.queue.external', { channel: $tc('ld-proba.queue.channel.' + artwork.external.channel) }) }}<span v-if="artwork.external.note"> – „{{ artwork.external.note }}“</span>
    </mt-banner>
    <mt-banner v-if="formatKeptAck" variant="info" class="lp-artwork-file__banner">
        {{ $tc('ld-proba.file.formatKept') }}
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
                    <template v-if="artwork.checkProfile">
                        <dt>{{ $tc('ld-proba.file.target.profile') }}</dt>
                        <dd>{{ $t('ld-proba.file.target.profileValue', { name: artwork.checkProfile.name, bleed: artwork.checkProfile.bleedMm ?? '–', safety: artwork.checkProfile.safetyMm ?? '–' }) }}</dd>
                    </template>
                    <template v-for="option in artwork.lineItem.options || []" :key="option.group">
                        <dt>{{ option.group }}</dt>
                        <dd>{{ option.value }}</dd>
                    </template>
                </dl>
                <div v-if="currentFile && currentFile.distribution && currentFile.distribution.length" class="lp-artwork-file__sub">
                    <strong>{{ $tc('ld-proba.file.distribution') }}</strong>
                    <span v-for="part in currentFile.distribution" :key="part.page" class="ldd-muted">
                        · {{ $t('ld-proba.file.distributionPart', { page: part.page, quantity: part.quantity }) }}
                    </span>
                </div>
                <div v-if="currentFile && currentFile.answers && currentFile.answers.length" class="lp-artwork-file__sub">
                    <strong>{{ $tc('ld-proba.file.answers') }}</strong>
                    <span v-for="answer in currentFile.answers" :key="answer.key" class="ldd-muted"> · {{ answerLine(answer) }}</span>
                </div>
            </mt-card>

            <mt-card v-if="currentFile" :title="$tc('ld-proba.file.checkTitle')">
                <h4 class="lp-artwork-file__h">
                    {{ $tc('ld-proba.file.quickCheck') }}
                    <ldd-status :state="summaryState(currentFile.quickCheck.status)" :label="$tc('ld-proba.queue.quickCheck.' + currentFile.quickCheck.status)" />
                </h4>
                <ul class="lp-artwork-file__results">
                    <li v-for="result in currentFile.quickCheck.results" :key="'q' + result.key">
                        <ldd-status :state="resultState(result.status)" :label="$tc('ld-proba.file.result.' + result.status)" />
                        <span>{{ result.message }}</span>
                        <span v-if="result.customerApproval" class="ldd-muted"> · {{ $tc('ld-proba.file.customerApproval') }}</span>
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
                    <ldd-status v-if="deep" :state="deepState" :label="deepLabel" />
                </h4>
                <p v-if="!deep" class="ldd-muted">{{ $tc('ld-proba.file.deepNone') }}</p>
                <template v-else>
                    <p v-if="deep.status === 'skipped'" class="ldd-muted">{{ $tc('ld-proba.file.deepSkipped.' + (deep.reason || 'type')) }}</p>
                    <mt-banner v-if="deep.status === 'failed'" variant="critical">{{ deep.error }}</mt-banner>
                    <ul v-if="deep.results && deep.results.length" class="lp-artwork-file__results">
                        <li v-for="result in deep.results" :key="'d' + result.key">
                            <ldd-status :state="resultState(result.status)" :label="$tc('ld-proba.file.result.' + result.status)" />
                            <span>{{ result.message }}</span>
                        </li>
                    </ul>
                    <p v-if="deep.status === 'done'" class="ldd-muted lp-artwork-file__small">
                        {{ deepTools }}<span v-if="deep.durationMs !== undefined"> · {{ $t('ld-proba.file.deepDuration', { seconds: (deep.durationMs / 1000).toFixed(1), date: dateTime(deep.finishedAt) }) }}</span>
                    </p>
                </template>
            </mt-card>

        </div>

        <div class="lp-artwork-file__column">
            <mt-card :title="$t('ld-proba.file.checklistTitle', { done: summary.done || 0, total: summary.total || 0 })">
                <p v-if="!artwork.checklist.length" class="ldd-muted">{{ $tc('ld-proba.file.checklistEmpty') }}</p>
                <ul class="lp-artwork-file__list">
                    <li v-for="item in artwork.checklist" :key="item.id" :class="{ 'is--done': item.done }">
                        <div class="lp-artwork-file__check">
                            <input
                                v-if="canCheck"
                                type="checkbox"
                                class="lp-artwork-file__checkbox"
                                :checked="item.done"
                                :disabled="checking === item.id"
                                :aria-labelledby="'lp-check-' + item.id"
                                @change="toggleItem(item, $event.target)"
                            />
                            <mt-icon v-else :name="item.done ? 'regular-checkmark-s' : 'regular-circle-s'" size="14px" />
                            <strong :id="'lp-check-' + item.id">{{ item.label }}</strong>
                            <ldd-status :state="resultState(item.result)" :label="$tc('ld-proba.file.result.' + item.result)" />
                        </div>
                        <div v-if="item.message">{{ item.message }}</div>
                        <div v-if="ruleHint(item.ruleKey)" class="lp-artwork-file__rule-hint">
                            <mt-icon name="regular-lightbulb" size="12px" /> {{ ruleHint(item.ruleKey) }}
                        </div>
                        <div class="ldd-muted">
                            {{ $tc('ld-proba.file.origin.' + (item.origin || 'user')) }}
                            <span v-if="item.done"> · {{ $t('ld-proba.file.doneBy', { who: item.doneBy || '–', date: dateTime(item.doneAt) }) }}</span>
                        </div>
                        <div v-if="item.note" class="ldd-muted">„{{ item.note }}“</div>
                    </li>
                </ul>
                <p class="ldd-muted lp-artwork-file__small">
                    {{ canCheck ? $tc('ld-proba.file.checklistHintEdit') : $tc('ld-proba.file.checklistHintRead') }}
                </p>
            </mt-card>

            <mt-card v-if="artwork.approval" :title="$tc('ld-proba.file.approvalTitle')">
                <ldd-status :state="approvalState(artwork.approval.state)" :label="$tc('ld-proba.file.approvalState.' + artwork.approval.state)" />
                <dl class="lp-artwork-file__facts lp-artwork-file__facts--small">
                    <dt>{{ $tc('ld-proba.file.approval.version') }}</dt><dd>{{ artwork.approval.versionNumber }}</dd>
                    <dt>{{ $tc('ld-proba.file.approval.sent') }}</dt><dd>{{ dateTime(artwork.approval.sentAt) }}</dd>
                    <dt>{{ $tc('ld-proba.file.approval.expires') }}</dt><dd>{{ dateTime(artwork.approval.expiresAt) }}</dd>
                    <dt>{{ $tc('ld-proba.file.approval.reminders') }}</dt>
                    <dd>{{ artwork.approval.reminderCount }} / 3<span v-if="artwork.approval.remindersStoppedAt"> · {{ $t('ld-proba.file.approval.stopped', { date: date(artwork.approval.remindersStoppedAt) }) }}</span></dd>
                    <dt v-if="artwork.approval.decidedAt">{{ $tc('ld-proba.file.approval.decided') }}</dt>
                    <dd v-if="artwork.approval.decidedAt">{{ dateTime(artwork.approval.decidedAt) }}<span v-if="artwork.approval.decidedBy"> · {{ artwork.approval.decidedBy }}</span></dd>
                </dl>
                <!-- G-25: Änderungswunsch bzw. Anmerkung des Kunden sichtbar auf der Karte, nicht nur in der Kommunikation -->
                <blockquote v-if="artwork.approval.comment" class="lp-artwork-file__wish">
                    <strong>{{ $tc('ld-proba.file.approval.wish') }}</strong>
                    <span>„{{ artwork.approval.comment }}“</span>
                </blockquote>
            </mt-card>

            <mt-card v-if="artwork.destination || (artwork.handovers && artwork.handovers.length)" :title="$tc('ld-proba.file.handoverTitle')">
                <p v-if="artwork.destination">
                    <strong>{{ $tc('ld-proba.file.destination') }}:</strong>
                    {{ destinationLine }}
                    <span class="ldd-muted"> · {{ $tc('ld-proba.file.destinationSource.' + (artwork.destination.source || 'fallback')) }}</span>
                </p>
                <ul class="lp-artwork-file__list">
                    <li v-for="handover in artwork.handovers || []" :key="handover.id">
                        <strong>{{ handover.target === 'opus' ? $tc('ld-proba.file.internal') : (handover.supplierName || '–') }}</strong>
                        <ldd-status :state="handoverState(handover.status)" :label="$tc('ld-proba.file.handoverStatus.' + handover.status)" />
                        <div class="ldd-muted">
                            {{ $t('ld-proba.queue.version', { number: handover.versionNumber || '–' }) }} · {{ dateTime(handover.createdAt) }}<span v-if="handover.user"> · {{ handover.user }}</span>
                            <span v-if="handover.linkExpiresAt"> · {{ $t('ld-proba.file.linkUntil', { date: date(handover.linkExpiresAt) }) }}</span>
                        </div>
                        <div v-if="handover.message">{{ handover.message }}</div>
                        <div v-if="fileMode(handover)" class="lp-artwork-file__handover-mode">
                            <ldd-chip
                                color="neutral"
                                :icon="fileMode(handover) === 'parts' ? 'regular-files' : 'regular-file'"
                                :label="$tc('ld-proba.file.fileMode.' + fileMode(handover))"
                                :title="$tc('ld-proba.file.fileMode.help')"
                            />
                        </div>
                        <ul v-if="artworkFiles(handover).length" class="lp-artwork-file__handover-files">
                            <li v-for="entry in artworkFiles(handover)" :key="entry.name + (entry.part || '')">
                                <code>{{ entry.name }}</code>
                                <span v-if="entry.part" class="ldd-muted"> · {{ $t('ld-proba.file.parts.part', { key: entry.part.toUpperCase() }) }}</span>
                                <span v-if="entry.archiveDeleted" class="ldd-muted"> · {{ $tc('ld-proba.file.archiveDeleted') }}</span>
                            </li>
                        </ul>
                        <div v-if="handover.orderAttachment" class="ldd-muted">
                            {{ $t('ld-proba.file.orderAttachment', { number: handover.orderAttachment.supplierOrderNumber, date: dateTime(handover.orderAttachment.sentAt) }) }}
                        </div>
                        <div v-if="handover.jobSheet && handover.jobSheet.error" class="ldd-muted">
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
                <p v-if="artwork.exchange.note" class="ldd-muted">„{{ artwork.exchange.note }}“</p>
            </mt-card>

        </div>
    </div>

    <!-- Weitere Angaben (Welle 5, DESIGN 7.31): eingeklappt, feste Reihenfolge; leere Abschnitte entfallen -->
    <ldd-sections class="lp-artwork-file__sections">
        <ldd-section v-if="hasOrderPanel" kind="order" name="proba-akte" :summary="orderSummary">
            <component :is="'lo-order-panel'" :order-id="artwork.order.id" :line-item-id="artwork.lineItem.id" :station-id="stationId" />
        </ldd-section>
        <ldd-section v-if="artwork.messages.length" kind="notes" name="proba-akte" :title="$tc('ld-proba.file.messagesTitle')" :count="artwork.messages.length">
                <p v-if="!artwork.messages.length" class="ldd-muted">{{ $tc('ld-proba.file.messagesEmpty') }}</p>
                <ul class="lp-artwork-file__list">
                    <li v-for="message in artwork.messages" :key="message.id">
                        <strong>{{ $tc('ld-proba.file.messageKind.' + message.kind) }}</strong>
                        <span class="ldd-muted"> · {{ message.author }} · {{ dateTime(message.createdAt) }}</span>
                        <div class="lp-artwork-file__text">{{ message.text }}</div>
                        <div v-if="message.link" class="ldd-muted">
                            {{ message.link.usedAt
                                ? $t('ld-proba.file.linkUsed', { date: dateTime(message.link.usedAt) })
                                : $t('ld-proba.file.linkUntil', { date: date(message.link.expiresAt) }) }}
                        </div>
                    </li>
                </ul>
        </ldd-section>
        <ldd-section v-if="artwork.files.length" name="proba-akte-versions" icon="regular-copy" :title="$tc('ld-proba.file.versionsTitle')" :count="artwork.files.length">
                <p v-if="!artwork.files.length" class="ldd-muted">{{ $tc('ld-proba.workspace.file.noVersion') }}</p>
                <ul class="lp-artwork-file__list">
                    <li v-for="file in artwork.files" :key="file.id" :class="{ 'is--current': file.id === artwork.currentVersionId }">
                        <strong>{{ $t('ld-proba.queue.version', { number: file.versionNumber }) }}</strong>
                        <ldd-status :state="versionState(file.status)" :label="$tc('ld-proba.file.versionStatus.' + file.status)" />
                        <ldd-chip v-if="file.source === 'reorder'" class="lp-reorder-chip" color="c3" icon="regular-copy" :label="$tc('ld-proba.file.source.reorder')" />
                        <dl class="lp-artwork-file__names">
                            <dt>
                                {{ $tc('ld-proba.file.names.customer') }}
                                <sw-help-text :text="$tc('ld-proba.file.names.customerHelp')" />
                            </dt>
                            <dd>{{ file.fileName }} <span class="ldd-muted">· {{ size(file.size) }}</span></dd>
                            <template v-if="file.internalName">
                                <dt>
                                    {{ $tc('ld-proba.file.names.internal') }}
                                    <sw-help-text :text="$tc('ld-proba.file.names.internalHelp')" />
                                </dt>
                                <dd><code>{{ file.internalName }}</code></dd>
                            </template>
                        </dl>
                        <div v-if="file.checkedAt || file.approvedAt || file.handedOverAt" class="lp-artwork-file__milestones">
                            <span v-if="file.checkedAt"><mt-icon name="regular-search" size="12px" /> {{ $t('ld-proba.file.milestone.checked', { date: dateTime(file.checkedAt) }) }}</span>
                            <span v-if="file.approvedAt"><mt-icon name="regular-checkmark-s" size="12px" /> {{ $t('ld-proba.file.milestone.approved', { date: dateTime(file.approvedAt) }) }}</span>
                            <span v-if="file.handedOverAt"><mt-icon name="regular-truck" size="12px" /> {{ $t('ld-proba.file.milestone.handedOver', { date: dateTime(file.handedOverAt) }) }}</span>
                        </div>
                        <div v-if="parts(file).length" class="lp-artwork-file__parts">
                            <p class="lp-artwork-file__parts-head">
                                <strong>{{ $tc('ld-proba.file.parts.title', parts(file).length, { count: parts(file).length }) }}</strong>
                                <sw-help-text :text="$tc('ld-proba.file.parts.help')" />
                            </p>
                            <ul>
                                <li v-for="part in parts(file)" :key="part.key">
                                    <ldd-chip color="neutral" icon="regular-file" :label="$t('ld-proba.file.parts.part', { key: part.key.toUpperCase() })" :title="$tc('ld-proba.file.parts.partHelp')" />
                                    <span>{{ part.fileName }}</span>
                                    <code class="ldd-muted">{{ part.internalName }}</code>
                                    <span v-if="partPages(part)" class="ldd-muted">· {{ $t('ld-proba.file.parts.pages', { pages: partPages(part) }) }}</span>
                                    <span v-if="part.size" class="ldd-muted">· {{ size(part.size) }}</span>
                                    <mt-button
                                        variant="secondary"
                                        size="x-small"
                                        :disabled="downloading === file.id + part.key"
                                        :title="$t('ld-proba.file.parts.downloadHelp', { name: part.internalName })"
                                        @click="download(partUrl(file, part), part.internalName, file.id + part.key)"
                                    >
                                        <mt-icon name="regular-cloud-download" size="12px" />
                                        {{ $t('ld-proba.file.parts.download', { key: part.key.toUpperCase() }) }}
                                    </mt-button>
                                </li>
                            </ul>
                            <mt-button
                                variant="secondary"
                                size="x-small"
                                :disabled="downloading === file.id"
                                :title="$tc('ld-proba.file.parts.mergedHelp')"
                                @click="download(file.fileUrl, file.internalName || file.fileName, file.id)"
                            >
                                <mt-icon name="regular-cloud-download" size="12px" />
                                {{ $tc('ld-proba.file.parts.merged') }}
                            </mt-button>
                        </div>
                        <div v-if="file.source === 'reorder' && artwork.reuse" class="ldd-muted">
                            {{ $t('ld-proba.reorder.versionFrom', { orderNumber: artwork.reuse.sourceOrderNumber, version: artwork.reuse.sourceVersionNumber }) }}
                        </div>
                        <div class="ldd-muted">
                            {{ $t('ld-proba.file.versionBy', { source: $tc('ld-proba.file.source.' + file.source), who: file.uploadedBy || '–', date: dateTime(file.createdAt) }) }}
                        </div>
                        <div v-if="file.note" class="ldd-muted">„{{ file.note }}“</div>
                    </li>
                </ul>
        </ldd-section>
        <ldd-section v-if="artwork.acknowledgements.length" name="proba-akte-acks" icon="regular-checkmark-s" :title="$tc('ld-proba.file.acknowledgementsTitle')" :count="artwork.acknowledgements.length">
                <ul class="lp-artwork-file__list">
                    <li v-for="ack in artwork.acknowledgements" :key="ack.versionId + ack.ruleKey">
                        <strong>{{ ack.ruleKey }}</strong> <span class="ldd-muted">· {{ dateTime(ack.acknowledgedAt) }} · {{ ack.source }}<span v-if="ack.ipAddress"> · {{ ack.ipAddress }}</span></span>
                        <div>„{{ ack.wording }}“</div>
                    </li>
                </ul>
        </ldd-section>
        <ldd-section v-if="artwork.log.length" kind="log" name="proba-akte" :count="artwork.log.length">
            <ldd-timeline :entries="logEntries" :limit="5" />
        </ldd-section>
    </ldd-sections>

    <lp-handover-modal
        v-if="resendHandover"
        :artwork="artwork"
        mode="resend"
        :handover="resendHandover"
        @close="resendHandover = null"
        @done="onResent"
        @conflict="resendHandover = null; $emit('conflict', $event)"
    />
</div>`,mixins:[Shopware.Mixin.getByName("notification")],emits:["update","conflict"],props:{artwork:{type:Object,required:!0}},data(){return{checking:null,resendHandover:null,openingSheet:null,downloading:null,requestNote:"",requestSaving:!1}},inject:{lddWorkspace:{from:"lddWorkspace",default:null}},computed:{formatKeptAck(){return(this.artwork.acknowledgements||[]).some(e=>e.ruleKey==="format.size")},hasOrderPanel(){var e;try{return!!((e=this.artwork.order)!=null&&e.id&&Shopware.Component.getComponentRegistry().has("lo-order-panel"))}catch{return!1}},stationId(){var r,t;const e=(t=(r=this.$route)==null?void 0:r.query)==null?void 0:t.station;return typeof e=="string"&&e!==""?e:null},orderSummary(){return[this.artwork.order.orderNumber,this.customerLine].filter(Boolean).join(" · ")},logEntries(){return[...this.artwork.log||[]].sort((e,r)=>String(r.createdAt||"").localeCompare(String(e.createdAt||""))).map(e=>({at:e.createdAt,who:e.actor||null,text:this.logAction(e),reason:e.reason?this.known("ld-proba.file.logReason."+e.reason,e.reason):null}))},readOnly(){return!!this.lddWorkspace&&this.lddWorkspace.canEdit===!1},canCheck(){return!this.readOnly&&(this.artwork.allowedActions||[]).includes("check_item")},currentFile(){return this.artwork.files.find(e=>e.id===this.artwork.currentVersionId)||null},summary(){return this.artwork.checklistSummary||{}},customerLine(){const e=this.artwork.customer;return[e.name,e.company,e.email].filter(Boolean).join(" · ")},canOpenOrder(){var e;return!!((e=Shopware.Service("acl"))!=null&&e.can("order.viewer"))},dueWarn(){const e=this.artwork.dueDate;return!!e&&e<=new Date().toISOString().slice(0,10)},deep(){var e;return((e=this.currentFile)==null?void 0:e.deepCheck)||null},deepState(){return this.deep?N[this.deep.status]??k[this.deep.summary]??"off":"off"},deepLabel(){return this.deep.status==="done"?this.$tc("ld-proba.queue.quickCheck."+(this.deep.summary||"not_checked")):this.$tc("ld-proba.file.deepStatus."+this.deep.status)},deepTools(){var r;const e=Object.entries(((r=this.deep)==null?void 0:r.tools)||{}).map(([t,a])=>a.available?`${t} ${a.version||""}`.trim():this.$t("ld-proba.file.toolMissing",{name:t}));return e.length?this.$t("ld-proba.file.deepTools",{tools:e.join(", ")}):""},spotColors(){var e;return(((e=this.currentFile)==null?void 0:e.spotColors)||[]).map(r=>typeof r=="string"?r:r.name).join(", ")},reorderNumber(){var e,r;return((e=this.artwork.reuse)==null?void 0:e.sourceOrderNumber)||((r=this.artwork.reorderWithoutData)==null?void 0:r.sourceOrderNumber)||null},holdLine(){return this.$t("ld-proba.paymentHold.title",{date:this.dateTime(this.artwork.paymentHold.since)})},requestOpen(){var e;return((e=this.artwork.externalRequest)==null?void 0:e.state)==="open"},canDecideRequest(){return!this.readOnly&&(this.artwork.allowedActions||[]).includes("request_decide")},requestMeta(){const e=this.artwork.externalRequest;return this.$t("ld-proba.request.meta",{who:e.actor||this.$tc("ld-proba.request.unknownActor"),date:this.dateTime(e.receivedAt)})},requestDecidedLine(){const e=this.artwork.externalRequest;return this.$t(e.state==="accepted"?"ld-proba.request.accepted":"ld-proba.request.declined",{who:e.decidedBy||this.$tc("ld-proba.request.unknownActor"),date:this.dateTime(e.decidedAt)})},changedSinceApprovalText(){const e=this.artwork.changedSinceApproval;return this.$t("ld-proba.file.changedSinceApproval",{number:(e==null?void 0:e.approvedVersionNumber)??"?",date:e!=null&&e.approvedAt?h(e.approvedAt):"–"})},returnOpen(){return!!this.artwork.productionReturn&&!["released","exchange_requested"].includes(this.artwork.status)},returnLine(){const e=this.artwork.productionReturn,r=e.stationName||this.$tc("ld-proba.productionReturn.unknownStation");return e.count>1?this.$t("ld-proba.productionReturn.titleAgain",{station:r,count:e.count}):this.$t("ld-proba.productionReturn.title",{station:r})},returnMeta(){const e=this.artwork.productionReturn;return this.$t("ld-proba.productionReturn.meta",{who:e.actorName||this.$tc("ld-proba.productionReturn.unknownActor"),date:this.dateTime(e.returnedAt),job:e.jobNumber||"–",version:e.versionNumber??"–"})},reuseLine(){const e=this.artwork.reuse;return this.$t("ld-proba.reorder.reused",{orderNumber:e.sourceOrderNumber,position:e.sourcePosition??"–",version:e.sourceVersionNumber,fileName:e.fileName})},changedFields(){var r;const e=((r=this.artwork.reuse)==null?void 0:r.changed)||[];return e.length?e.map(t=>this.known("ld-proba.reorder.field."+t,t)).join(", "):this.$tc("ld-proba.reorder.changedUnknown")},destinationLine(){const e=this.artwork.destination;return!e||!e.target?this.$tc("ld-proba.file.destinationOpen.ordo"):e.target==="opus"||e.internal?this.$tc("ld-proba.file.internal"):e.supplierName||"–"}},methods:{async toggleItem(e,r){const t=r.checked;this.checking=e.id;try{const a=await u.checkItem(this.artwork.artworkId,e.id,{versionId:this.artwork.currentVersionId,done:t}),l=this.artwork.checklist.map(o=>o.id===e.id?a.item||{...o,done:t}:o);this.$emit("update",{...this.artwork,checklist:l,checklistSummary:a.checklist||this.artwork.checklistSummary})}catch(a){const l=m(a);f(l)?this.$emit("conflict",l):(r.checked=e.done,this.createNotificationError({message:i(a,this.$tc("ld-proba.workspace.unknownError"))}))}finally{this.checking=null}},parts(e){return x(e)},partPages(e){return A(e)},partUrl(e,r){return q(e,r)},fileMode(e){return S(e)},artworkFiles(e){return y(e)},ruleHint(e){const r="ld-proba.file.ruleHint."+String(e||"").replace(/\./g,"_");return e&&this.$te(r)?this.$tc(r):null},async decideRequest(e){if(!(this.requestSaving||e==="declined"&&!this.requestNote.trim())){this.requestSaving=!0;try{const r=await u.decideRequest(this.artwork.artworkId,{decision:e,note:this.requestNote.trim()||null});this.requestNote="",this.createNotificationSuccess({message:this.$tc(`ld-proba.request.success.${e}`)}),this.$emit("update",r,"request_decide")}catch(r){const t=m(r);f(t)?this.$emit("conflict",t):this.createNotificationError({message:i(r,this.$tc("ld-proba.workspace.unknownError"))})}finally{this.requestSaving=!1}}},async download(e,r,t){this.downloading=t;try{const{blob:a,fileName:l}=await p(e,!0),o=document.createElement("a");o.href=URL.createObjectURL(a),o.download=l||r,document.body.appendChild(o),o.click(),o.remove(),window.setTimeout(()=>URL.revokeObjectURL(o.href),1e4)}catch(a){this.createNotificationError({message:i(a,this.$tc("ld-proba.workspace.unknownError"))})}finally{this.downloading=null}},known(e,r){return this.$te(e)?this.$tc(e):r},answerLine(e){const r=this.known(`ld-proba.file.answer.${e.key}.question`,e.key),t=this.known(`ld-proba.file.answer.${e.key}.${e.answer}`,e.answer);return`${r}: ${t}`},statusState(e){return _[e]||"off"},resultState(e){return $[e]||"off"},summaryState(e){return k[e]||"off"},versionState(e){return{current:"ok",requested:"warn",rejected:"err"}[e]||"off"},handoverState(e){return T[e]||"off"},canResend(e){return!this.readOnly&&(this.artwork.allowedActions||[]).includes("resend")&&e.target==="supplier"&&e.status!=="superseded"&&e.versionId===this.artwork.currentVersionId},hasJobSheet(e){return!!(e.jobSheet&&e.jobSheet.documentId&&e.jobSheet.deepLinkCode)},async openJobSheet(e){const r=window.open("","_blank");this.openingSheet=e.id;try{const{blob:t}=await p(`/api/_action/document/${e.jobSheet.documentId}/${e.jobSheet.deepLinkCode}`),a=URL.createObjectURL(t);r?r.location.href=a:window.open(a,"_blank"),setTimeout(()=>URL.revokeObjectURL(a),6e4)}catch(t){r==null||r.close(),this.createNotificationError({message:i(t,this.$tc("ld-proba.workspace.unknownError"))})}finally{this.openingSheet=null}},onResent(e){this.resendHandover=null,this.createNotificationSuccess({message:this.$tc("ld-proba.action.resend.success")}),this.$emit("update",e)},approvalState(e){return O[e]||"off"},pageLine(e){const r=[];if(e.trimMm&&r.push(this.$t("ld-proba.file.target.formatValue",{width:Math.round(e.trimMm.width),height:Math.round(e.trimMm.height)})),e.bleedMm){const t=e.bleedMm;r.push(this.$t("ld-proba.file.bleed",{mm:Math.min(t.top,t.right,t.bottom,t.left)}))}return e.effectiveDpi&&r.push(this.$t("ld-proba.file.dpi",{dpi:Math.round(e.effectiveDpi)})),r.join(" · ")||"–"},logAction(e){var t,a,l,o,s,d;if(e.action==="status"&&((t=e.newValue)!=null&&t.status))return this.$t("ld-proba.file.logStatus",{from:(a=e.oldValue)!=null&&a.status?this.$tc("ld-proba.status."+e.oldValue.status):"–",to:this.$tc("ld-proba.status."+e.newValue.status)});const r="ld-proba.file.logAction."+String(e.action).replace(/\./g,"_");if(this.$te(r)){const n=((l=e.newValue)==null?void 0:l.sourceOrderNumber)||((s=(o=e.newValue)==null?void 0:o.reuse)==null?void 0:s.sourceOrderNumber),c=(d=e.newValue)==null?void 0:d.stationName;return(n||c)&&this.$te(r+"From")?this.$t(r+"From",{orderNumber:n,stationName:c}):this.$tc(r)}return e.action},sourceSearch(e){return{name:b,params:{area:v},query:{term:e}}},size(e){return g(e)},date(e){return w(e)},dateTime(e){return h(e)}}};export{F as default};
