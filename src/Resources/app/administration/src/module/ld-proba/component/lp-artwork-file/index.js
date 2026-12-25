import { apiError, errorText, fileBlob, isConflict, probaApi } from '../../api';
import { formatDate, formatDateTime, formatSize } from '../../../../ld-admin-design/format';
import { CHECK_STATE, STATUS_STATE } from '../../status';
import { ARCHIVE_AREA, WORKSPACE_ROUTE } from '../../constants';
import { handoverArtworkFiles, handoverFileMode, partFileUrl, partPages, partsOf } from '../../workplace';

/**
 * Akte einer Position, lesend (B3, Admin-API GET artwork/{id}, KONZEPT 2.6 W2).
 *
 * Kopfkarte (Stand, Kunde, Bestellung, Termin, Kennzahlen), links die Daten (Vorschau der aktuellen Version,
 * Sollwerte und Konfiguration, Schnell- und Tiefenprüfung, Versionen), rechts die Arbeit (Checkliste, Kunden-
 * freigaben, Korrekturabzug, Ziel und Übergaben, Datentausch, Kommunikation, Protokoll).
 * B4: Aktionsleiste (lp-artwork-actions) und Abhaken der Checkliste; neue Akte bzw. 409 gehen als update/conflict
 * an die Seite.
 * Q49 (Admin-API 0.10): Nachbestellung mit übernommenen Druckdaten (`reuse`) bzw. ohne Daten (`reorderWithoutData`)
 * als Chip in der Kopfkarte und Hinweiskarte oben; Versionen mit Quelle `reorder`; Protokoll artwork.reused bzw.
 * artwork.reorder_without_data. Die Übergabe bleibt ein Klick des Mitarbeiters (Hinweis auch im Übergabe-Dialog).
 * Q50 (Admin-API 0.11): Rückmeldung „Daten fehlerhaft“ aus der Produktion (`productionReturn`) als Status-Hinweis in der
 * Kopfkarte (solange nicht wieder übergeben) und Hinweiskarte oben (Station, Grund, wer, wann, Version); Protokoll
 * artwork.production_returned bzw. artwork.production_return_ignored.
 * Q51 (Admin-API 0.12): Zahlungstor (`paymentHold` {since, reason}) als Status „Wartet auf Zahlung“ in der Kopfkarte und
 * Hinweiskarte oben (seit wann, Grund, was gesperrt ist); Protokoll artwork.payment_hold_set/_released/_ignored.
 * Admin-API 0.13: Grundnummer (`baseNumber`) in der Kopfkarte; Versionen mit Kundenname (`fileName`) und internem Namen
 * (`internalName`, Download-Name), Zeitpunkten (`checkedAt`, `approvedAt`, `handedOverAt`) und Teilen (`parts`, a, b …)
 * mit Download je Teil (`?part=`) und dem zusammengeführten PDF; Übergaben mit `fileMode` und `files[].part`.
 * Ü1 (DESIGN 7.15): rechts in der Kopfkarte Sprung zu Ordo, Opus und Versand für denselben Auftrag (ldd-workplace-jump).
 * Stationen Stufe 2 (Ordo 1.22, 5.13.5): Anfrage von außen (`externalRequest`) als Status in der Kopfkarte und Hinweiskarte oben;
 * offen mit „Annehmen“ (neue Prüfrunde) bzw. „Ablehnen“ (Begründung Pflicht), danach als erledigter Hinweis. Protokoll
 * artwork.request_received/_decided, artwork.path_action (Knöpfe aus Ordos Leiste).
 */
const CHECK_SUMMARY = { ok: 'ok', warning: 'warn', error: 'err', not_checked: 'off' };
const DEEP_STATE = { queued: 'off', done: null, failed: 'err', skipped: 'off' };
const HANDOVER_STATE = { sent: 'ok', downloaded: 'ok', prepared: 'warn', failed: 'err', superseded: 'off' };
const APPROVAL_STATE = { open: 'warn', approved: 'ok', rejected: 'err', expired: 'err', superseded: 'off' };

export default {
    template: `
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
</div>`,

    mixins: [Shopware.Mixin.getByName('notification')],

    emits: ['update', 'conflict'],

    props: {
        artwork: { type: Object, required: true },
    },

    data() {
        return { checking: null, resendHandover: null, openingSheet: null, downloading: null, requestNote: '', requestSaving: false };
    },

    inject: { lddWorkspace: { from: 'lddWorkspace', default: null } },

    computed: {
        /** G-24: Der Kunde hat „Angegebenes Format beibehalten“ gewählt (Bestätigung format.size) */
        formatKeptAck() {
            return (this.artwork.acknowledgements || []).some((ack) => ack.ruleKey === 'format.size');
        },

        /** Ordos Auftragsdaten (Zahlung, Versand, Sammelhinweis, „Kunde sieht“) eingeklappt unten, nur wenn Ordo da ist (7.31) */
        hasOrderPanel() {
            try {
                return !!(this.artwork.order?.id && Shopware.Component.getComponentRegistry().has('lo-order-panel'));
            } catch {
                return false;
            }
        },

        stationId() {
            const value = this.$route?.query?.station;

            return typeof value === 'string' && value !== '' ? value : null;
        },

        orderSummary() {
            return [this.artwork.order.orderNumber, this.customerLine].filter(Boolean).join(' · ');
        },

        /** Protokoll für ldd-timeline (7.28): neueste zuerst, Zeit in der Zeitzone des Benutzers */
        logEntries() {
            return [...(this.artwork.log || [])]
                .sort((a, b) => String(b.createdAt || '').localeCompare(String(a.createdAt || '')))
                .map((entry) => ({
                    at: entry.createdAt,
                    who: entry.actor || null,
                    text: this.logAction(entry),
                    reason: entry.reason ? this.known('ld-proba.file.logReason.' + entry.reason, entry.reason) : null,
                }));
        },

        /** Nur ansehen (Vorlage 2.3.0): Abhaken, Erneut senden u. Ä. ausgeblendet */
        readOnly() {
            return !!this.lddWorkspace && this.lddWorkspace.canEdit === false;
        },

        /** Abhaken nur, wenn der Server es erlaubt (Stand der Prüfung und Recht ld_proba.editor) */
        canCheck() {
            return !this.readOnly && (this.artwork.allowedActions || []).includes('check_item');
        },

        currentFile() {
            return this.artwork.files.find((file) => file.id === this.artwork.currentVersionId) || null;
        },

        summary() {
            return this.artwork.checklistSummary || {};
        },

        customerLine() {
            const c = this.artwork.customer;

            return [c.name, c.company, c.email].filter(Boolean).join(' · ');
        },

        canOpenOrder() {
            return !!Shopware.Service('acl')?.can('order.viewer');
        },

        dueWarn() {
            const due = this.artwork.dueDate;

            return !!due && due <= new Date().toISOString().slice(0, 10);
        },

        deep() {
            return this.currentFile?.deepCheck || null;
        },

        deepState() {
            if (!this.deep) {
                return 'off';
            }

            return DEEP_STATE[this.deep.status] ?? CHECK_SUMMARY[this.deep.summary] ?? 'off';
        },

        deepLabel() {
            return this.deep.status === 'done'
                ? this.$tc('ld-proba.queue.quickCheck.' + (this.deep.summary || 'not_checked'))
                : this.$tc('ld-proba.file.deepStatus.' + this.deep.status);
        },

        deepTools() {
            const tools = Object.entries(this.deep?.tools || {})
                .map(([name, tool]) => (tool.available ? `${name} ${tool.version || ''}`.trim() : this.$t('ld-proba.file.toolMissing', { name })));

            return tools.length ? this.$t('ld-proba.file.deepTools', { tools: tools.join(', ') }) : '';
        },

        spotColors() {
            return (this.currentFile?.spotColors || []).map((spot) => (typeof spot === 'string' ? spot : spot.name)).join(', ');
        },

        /** Bestellnummer der Quelle für den Chip (mit oder ohne übernommene Daten) */
        reorderNumber() {
            return this.artwork.reuse?.sourceOrderNumber || this.artwork.reorderWithoutData?.sourceOrderNumber || null;
        },

        /** Q51: „Wartet auf Zahlung seit 05.12.2026, 09:12“ */
        holdLine() {
            return this.$t('ld-proba.paymentHold.title', { date: this.dateTime(this.artwork.paymentHold.since) });
        },

        /** Anfrage von außen (Ordo 1.22) noch nicht entschieden */
        requestOpen() {
            return this.artwork.externalRequest?.state === 'open';
        },

        canDecideRequest() {
            return !this.readOnly && (this.artwork.allowedActions || []).includes('request_decide');
        },

        /** „von Max Muster am 13.12.2026, 10:15 (aus Schneiden)“ */
        requestMeta() {
            const r = this.artwork.externalRequest;

            return this.$t('ld-proba.request.meta', {
                who: r.actor || this.$tc('ld-proba.request.unknownActor'),
                date: this.dateTime(r.receivedAt),
            });
        },

        requestDecidedLine() {
            const r = this.artwork.externalRequest;

            return this.$t(r.state === 'accepted' ? 'ld-proba.request.accepted' : 'ld-proba.request.declined', {
                who: r.decidedBy || this.$tc('ld-proba.request.unknownActor'),
                date: this.dateTime(r.decidedAt),
            });
        },

        /** Rückmeldung aus der Produktion noch offen (Position nicht wieder übergeben) */
        /** Admin-API 0.15: der Kunde hat eine andere Fassung freigegeben als die aktuelle */
        changedSinceApprovalText() {
            const approval = this.artwork.changedSinceApproval;

            return this.$t('ld-proba.file.changedSinceApproval', {
                number: approval?.approvedVersionNumber ?? '?',
                date: approval?.approvedAt ? formatDateTime(approval.approvedAt) : '–',
            });
        },

        returnOpen() {
            return !!this.artwork.productionReturn && !['released', 'exchange_requested'].includes(this.artwork.status);
        },

        returnLine() {
            const r = this.artwork.productionReturn;
            const station = r.stationName || this.$tc('ld-proba.productionReturn.unknownStation');

            return r.count > 1
                ? this.$t('ld-proba.productionReturn.titleAgain', { station, count: r.count })
                : this.$t('ld-proba.productionReturn.title', { station });
        },

        returnMeta() {
            const r = this.artwork.productionReturn;

            return this.$t('ld-proba.productionReturn.meta', {
                who: r.actorName || this.$tc('ld-proba.productionReturn.unknownActor'),
                date: this.dateTime(r.returnedAt),
                job: r.jobNumber || '–',
                version: r.versionNumber ?? '–',
            });
        },

        reuseLine() {
            const r = this.artwork.reuse;

            return this.$t('ld-proba.reorder.reused', {
                orderNumber: r.sourceOrderNumber,
                position: r.sourcePosition ?? '–',
                version: r.sourceVersionNumber,
                fileName: r.fileName,
            });
        },

        changedFields() {
            const changed = this.artwork.reuse?.changed || [];
            if (!changed.length) {
                return this.$tc('ld-proba.reorder.changedUnknown');
            }

            return changed.map((field) => this.known('ld-proba.reorder.field.' + field, field)).join(', ');
        },

        destinationLine() {
            const d = this.artwork.destination;
            if (!d || !d.target) {
                return this.$tc('ld-proba.file.destinationOpen.ordo');
            }

            return d.target === 'opus' || d.internal ? this.$tc('ld-proba.file.internal') : (d.supplierName || '–');
        },
    },

    methods: {
        /**
         * Punkt abhaken bzw. wieder öffnen (POST check-item, versionId der angezeigten Version). Die Antwort enthält
         * nur Punkt und Zusammenfassung; beides wird in eine Kopie der Akte übernommen. 409 → Akte aus meta.artwork.
         */
        async toggleItem(item, input) {
            const done = input.checked;
            this.checking = item.id;
            try {
                const result = await probaApi.checkItem(this.artwork.artworkId, item.id, { versionId: this.artwork.currentVersionId, done });
                const checklist = this.artwork.checklist.map((entry) => (entry.id === item.id ? (result.item || { ...entry, done }) : entry));
                this.$emit('update', { ...this.artwork, checklist, checklistSummary: result.checklist || this.artwork.checklistSummary });
            } catch (error) {
                const failure = apiError(error);
                if (isConflict(failure)) {
                    this.$emit('conflict', failure);
                } else {
                    // Kästchen auf den gespeicherten Stand zurück (Vue setzt es nicht neu, weil sich item.done nicht ändert)
                    input.checked = item.done;
                    this.createNotificationError({ message: errorText(error, this.$tc('ld-proba.workspace.unknownError')) });
                }
            } finally {
                this.checking = null;
            }
        },

        parts(file) {
            return partsOf(file);
        },

        partPages(part) {
            return partPages(part);
        },

        partUrl(file, part) {
            return partFileUrl(file, part);
        },

        fileMode(handover) {
            return handoverFileMode(handover);
        },

        artworkFiles(handover) {
            return handoverArtworkFiles(handover);
        },

        /** Hinweis für den Mitarbeiter zu einer Prüfregel (Admin-API 0.13: Teile, Format der Teile, Weiß), sonst null */
        ruleHint(ruleKey) {
            const key = 'ld-proba.file.ruleHint.' + String(ruleKey || '').replace(/\./g, '_');

            return ruleKey && this.$te(key) ? this.$tc(key) : null;
        },

        /** Datei bzw. Teil herunterladen (Name vom Server: interner Name, Admin-API 0.13) */
        /** Anfrage von außen entscheiden; Ablehnen nur mit Begründung (der Server prüft es auch) */
        async decideRequest(decision) {
            if (this.requestSaving || (decision === 'declined' && !this.requestNote.trim())) {
                return;
            }
            this.requestSaving = true;
            try {
                const artwork = await probaApi.decideRequest(this.artwork.artworkId, { decision, note: this.requestNote.trim() || null });
                this.requestNote = '';
                this.createNotificationSuccess({ message: this.$tc(`ld-proba.request.success.${decision}`) });
                this.$emit('update', artwork, 'request_decide');
            } catch (error) {
                const failure = apiError(error);
                if (isConflict(failure)) {
                    this.$emit('conflict', failure);
                } else {
                    this.createNotificationError({ message: errorText(error, this.$tc('ld-proba.workspace.unknownError')) });
                }
            } finally {
                this.requestSaving = false;
            }
        },

        async download(url, fallbackName, key) {
            this.downloading = key;
            try {
                const { blob, fileName } = await fileBlob(url, true);
                const link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = fileName || fallbackName;
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.setTimeout(() => URL.revokeObjectURL(link.href), 10000);
            } catch (error) {
                this.createNotificationError({ message: errorText(error, this.$tc('ld-proba.workspace.unknownError')) });
            } finally {
                this.downloading = null;
            }
        },

        /** Text zu einem Schlüssel, sonst der Rohwert (Werte kommen aus Mensura und können neu sein) */
        known(key, fallback) {
            return this.$te(key) ? this.$tc(key) : fallback;
        },

        answerLine(answer) {
            const question = this.known(`ld-proba.file.answer.${answer.key}.question`, answer.key);
            const value = this.known(`ld-proba.file.answer.${answer.key}.${answer.answer}`, answer.answer);

            return `${question}: ${value}`;
        },

        statusState(status) {
            return STATUS_STATE[status] || 'off';
        },

        resultState(status) {
            return CHECK_STATE[status] || 'off';
        },

        summaryState(status) {
            return CHECK_SUMMARY[status] || 'off';
        },

        versionState(status) {
            return { current: 'ok', requested: 'warn', rejected: 'err' }[status] || 'off';
        },

        handoverState(status) {
            return HANDOVER_STATE[status] || 'off';
        },

        /** Erneut senden nur an Lieferanten, für die aktuelle Version und nicht ersetzt (sonst 409 HANDOVER_NOT_RESENDABLE) */
        canResend(handover) {
            return !this.readOnly && (this.artwork.allowedActions || []).includes('resend')
                && handover.target === 'supplier'
                && handover.status !== 'superseded'
                && handover.versionId === this.artwork.currentVersionId;
        },

        hasJobSheet(handover) {
            return !!(handover.jobSheet && handover.jobSheet.documentId && handover.jobSheet.deepLinkCode);
        },

        /** Auftragsblatt (Shopware-Dokument) über die Admin-API laden und in einem neuen Tab zeigen */
        async openJobSheet(handover) {
            const tab = window.open('', '_blank');
            this.openingSheet = handover.id;
            try {
                const { blob } = await fileBlob(`/api/_action/document/${handover.jobSheet.documentId}/${handover.jobSheet.deepLinkCode}`);
                const url = URL.createObjectURL(blob);
                if (tab) {
                    tab.location.href = url;
                } else {
                    window.open(url, '_blank');
                }
                setTimeout(() => URL.revokeObjectURL(url), 60000);
            } catch (error) {
                tab?.close();
                this.createNotificationError({ message: errorText(error, this.$tc('ld-proba.workspace.unknownError')) });
            } finally {
                this.openingSheet = null;
            }
        },

        onResent(artwork) {
            this.resendHandover = null;
            this.createNotificationSuccess({ message: this.$tc('ld-proba.action.resend.success') });
            this.$emit('update', artwork);
        },

        approvalState(state) {
            return APPROVAL_STATE[state] || 'off';
        },

        pageLine(page) {
            const parts = [];
            if (page.trimMm) {
                parts.push(this.$t('ld-proba.file.target.formatValue', { width: Math.round(page.trimMm.width), height: Math.round(page.trimMm.height) }));
            }
            if (page.bleedMm) {
                const b = page.bleedMm;
                parts.push(this.$t('ld-proba.file.bleed', { mm: Math.min(b.top, b.right, b.bottom, b.left) }));
            }
            if (page.effectiveDpi) {
                parts.push(this.$t('ld-proba.file.dpi', { dpi: Math.round(page.effectiveDpi) }));
            }

            return parts.join(' · ') || '–';
        },

        logAction(entry) {
            if (entry.action === 'status' && entry.newValue?.status) {
                return this.$t('ld-proba.file.logStatus', {
                    from: entry.oldValue?.status ? this.$tc('ld-proba.status.' + entry.oldValue.status) : '–',
                    to: this.$tc('ld-proba.status.' + entry.newValue.status),
                });
            }

            const key = 'ld-proba.file.logAction.' + String(entry.action).replace(/\./g, '_');
            if (this.$te(key)) {
                const orderNumber = entry.newValue?.sourceOrderNumber || entry.newValue?.reuse?.sourceOrderNumber;
                const stationName = entry.newValue?.stationName;

                return (orderNumber || stationName) && this.$te(key + 'From')
                    ? this.$t(key + 'From', { orderNumber, stationName })
                    : this.$tc(key);
            }

            return entry.action;
        },

        /** Quell-Akte: Archiv mit Suche nach der Bestellnummer (die Akte der Quelle hat keine eigene ID im Vertrag) */
        sourceSearch(orderNumber) {
            return { name: WORKSPACE_ROUTE, params: { area: ARCHIVE_AREA }, query: { term: orderNumber } };
        },

        // Formate aus der Vorlage (DESIGN.md 7.26): Sprache und Zeitzone des Benutzers, UTC gilt als Europe/Berlin
        size(bytes) {
            return formatSize(bytes);
        },

        date(value) {
            return formatDate(value);
        },

        dateTime(value) {
            return formatDateTime(value);
        },
    },
};
