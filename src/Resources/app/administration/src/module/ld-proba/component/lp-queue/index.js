import { apiError, probaApi } from '../../api';
import { AREA_STATUSES, CHECK_OPTIONS, PAGE_LIMIT, PAYMENT_HOLD_AREAS, PAYMENT_HOLD_VALUES, SORTS, URGENCIES } from '../../constants';
import { CHECK_STATE, STATUS_STATE } from '../../status';

/**
 * Liste eines Bereichs (B2, Admin-API POST workspace/{area}): Filterchips für Stand, Daten-Option und Dringlichkeit,
 * Suche, Sortierung und Seiten. Der Zustand steht in der Adresse (query), damit „Zurück“ aus der Akte und Links
 * (z. B. der Kundenservice-Hinweis mit ?urgency=customer_service) genau diese Liste wieder öffnen.
 * Eine Hauptaktion je Zeile: „Akte öffnen“.
 * Q49: Chip „Nachbestellung aus …“ in allen Bereichen (queueItem.reuse); in der Freigabe zusätzlich markierte Zeile
 * und Hinweis, damit übernommene Daten nicht unbemerkt an die Produktion gehen.
 * Q50: Hinweis „Zurück aus der Produktion“ (queueItem.productionReturn, nur solange nicht wieder übergeben) mit
 * Station und Grund; die Zeile ist wie bei Fristen markiert.
 * Q51 (Admin-API 0.12): Hinweis „Wartet auf Zahlung“ (queueItem.paymentHold, Vorkasse ohne Zahlungseingang) und Filter
 * „Zahlung“ (filter.paymentHold) im Eingang und Archiv, mit Zähler aus areas.eingang.paymentHold.
 */
export default {
    template: `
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
</div>`,

    emits: ['open', 'update-query', 'loaded'],

    props: {
        area: { type: String, required: true },
        /** Zustand aus der Adresse: status, option, urgency, term, sort, page (alles Text oder fehlend) */
        query: { type: Object, required: false, default: () => ({}) },
        /** Neu laden, wenn sich der Wert ändert (z. B. Zähler wurden aktualisiert) */
        refreshKey: { type: Number, required: false, default: 0 },
        /** Filter „Kundenservice“ anbieten (aus, wenn mit Ordo kein Proba-Fall offen ist, Q47) */
        customerService: { type: Boolean, required: false, default: true },
        /** Q51: Anzahl der Positionen, die auf die Zahlung warten (areas.eingang.paymentHold), für den Filter */
        paymentHoldCount: { type: Number, required: false, default: 0 },
    },

    data() {
        return {
            items: [],
            total: 0,
            loading: false,
            error: null,
            termInput: this.query.term || '',
            termTimer: null,
            requestId: 0,
        };
    },

    computed: {
        /** „Datei zuordnen“ nur mit Bearbeiten-Recht; ob der Stand es zulässt, prüft der Server beim Anmelden */
        canUpload() {
            return !!Shopware.Service('acl')?.can('ld_proba.editor');
        },

        limit() {
            return PAGE_LIMIT;
        },

        page() {
            return Math.max(1, parseInt(this.query.page || '1', 10) || 1);
        },

        pages() {
            return Math.max(1, Math.ceil(this.total / this.limit));
        },

        sorts() {
            return SORTS;
        },

        activeSort() {
            return SORTS.includes(this.query.sort) ? this.query.sort : 'urgency';
        },

        filterGroups() {
            const groups = [];
            const statuses = AREA_STATUSES[this.area] || [];
            if (statuses.length > 1) {
                groups.push({ name: 'status', label: this.$tc('ld-proba.queue.filter.status'), values: statuses, snippet: 'ld-proba.status.' });
            }
            groups.push({ name: 'option', label: this.$tc('ld-proba.queue.filter.option'), values: CHECK_OPTIONS, snippet: 'ld-proba.queue.checkOption.' });
            const urgencies = this.customerService || this.query.urgency === 'customer_service'
                ? URGENCIES
                : URGENCIES.filter((value) => value !== 'customer_service');
            groups.push({ name: 'urgency', label: this.$tc('ld-proba.queue.filter.urgency'), values: urgencies, snippet: 'ld-proba.queue.urgency.' });
            if (this.paymentHoldFilter) {
                groups.push({
                    name: 'paymentHold',
                    label: this.$tc('ld-proba.queue.filter.paymentHold'),
                    help: this.$tc('ld-proba.queue.filter.paymentHoldHelp'),
                    values: PAYMENT_HOLD_VALUES,
                    snippet: 'ld-proba.queue.paymentHold.',
                    counts: this.area === 'eingang' ? { yes: this.paymentHoldCount } : null,
                });
            }

            return groups;
        },

        /** Filter „Zahlung“ nur, wo er wirkt (Eingang, Archiv); im Eingang nur, wenn gerade etwas wartet oder er gesetzt ist */
        paymentHoldFilter() {
            if (!PAYMENT_HOLD_AREAS.includes(this.area)) {
                return false;
            }

            return this.area !== 'eingang' || this.paymentHoldCount > 0 || !!this.query.paymentHold;
        },

        filtered() {
            return !!(this.query.status || this.query.option || this.query.urgency || this.query.term
                || (this.paymentHoldFilter && this.query.paymentHold));
        },

        /** Archiv nur mit Suchbegriff oder Filter (Admin-API: „nur mit Suchbegriff oder Filter sinnvoll“) */
        needsSearch() {
            return this.area === 'archiv' && !this.filtered;
        },

        request() {
            const filter = {};
            if (this.query.status && (AREA_STATUSES[this.area] || []).includes(this.query.status)) {
                filter.status = [this.query.status];
            }
            if (CHECK_OPTIONS.includes(this.query.option)) {
                filter.checkOption = [this.query.option];
            }
            if (URGENCIES.includes(this.query.urgency)) {
                filter.urgency = [this.query.urgency];
            }
            if (PAYMENT_HOLD_AREAS.includes(this.area) && PAYMENT_HOLD_VALUES.includes(this.query.paymentHold)) {
                filter.paymentHold = this.query.paymentHold === 'yes';
            }

            return { page: this.page, limit: this.limit, term: this.query.term || undefined, sort: this.activeSort, filter };
        },
    },

    watch: {
        request: {
            deep: true,
            handler() {
                this.load();
            },
        },
        area() {
            this.items = [];
            this.total = 0;
        },
        refreshKey() {
            this.load();
        },
        'query.term'(value) {
            if ((value || '') !== this.termInput.trim()) {
                this.termInput = value || '';
            }
        },
    },

    created() {
        this.load();
    },

    beforeUnmount() {
        window.clearTimeout(this.termTimer);
    },

    methods: {
        /** Q50: „Laminieren: Daten fehlerhaft …“ (Station und Grund aus Opus) */
        returnText(r) {
            const station = r.stationName || this.$tc('ld-proba.productionReturn.unknownStation');

            return r.reason ? `${station}: ${r.reason}` : station;
        },

        /** Q51: „seit 05.12.2026 · Vorkasse offen“ (Grund laut Ordo, sonst nur das Datum) */
        holdText(hold) {
            const since = this.$t('ld-proba.paymentHold.since', { date: this.formatDate(hold.since) });

            return hold.reason ? `${since} · ${hold.reason}` : since;
        },

        async load() {
            if (this.needsSearch) {
                this.items = [];
                this.total = 0;
                this.error = null;

                return;
            }
            const id = ++this.requestId;
            this.loading = true;
            try {
                const result = await probaApi.list(this.area, this.request);
                if (id !== this.requestId) {
                    return;
                }
                this.items = result.items || [];
                this.total = result.total || 0;
                this.error = null;
                this.$emit('loaded', { total: this.total });
                // Seite hinter dem Ende (z. B. nach einer Aktion): auf die letzte vorhandene Seite
                if (!this.items.length && this.total > 0 && this.page > 1) {
                    this.update({ page: this.pages > 1 ? String(this.pages) : null });
                }
            } catch (error) {
                if (id === this.requestId) {
                    this.error = apiError(error).detail || this.$tc('ld-proba.workspace.unknownError');
                }
            } finally {
                if (id === this.requestId) {
                    this.loading = false;
                }
            }
        },

        /** Änderung des Zustands an die Seite geben (die schreibt sie in die Adresse); Filterwechsel = Seite 1 */
        update(changes) {
            const next = { ...this.query, ...changes };
            if (!('page' in changes)) {
                delete next.page;
            }
            Object.keys(next).forEach((key) => {
                if (next[key] === null || next[key] === undefined || next[key] === '') {
                    delete next[key];
                }
            });
            this.$emit('update-query', next);
        },

        onTerm(value) {
            this.termInput = value || '';
            window.clearTimeout(this.termTimer);
            this.termTimer = window.setTimeout(() => {
                const term = this.termInput.trim().slice(0, 100);
                if (term !== (this.query.term || '')) {
                    this.update({ term: term || null });
                }
            }, 400);
        },

        statusState(status) {
            return STATUS_STATE[status] || 'off';
        },

        checkState(status) {
            return CHECK_STATE[status] || 'off';
        },

        customerLine(item) {
            return [item.customer.name, item.customer.company].filter(Boolean).join(' · ');
        },

        checklistLine(checklist) {
            return this.$t('ld-proba.queue.checklist', { open: checklist.open, errors: checklist.errors || 0 });
        },

        serviceLine(service) {
            const since = service.since ? this.formatDate(service.since) : '';

            return this.$t('ld-proba.queue.service.' + service.reason, { since });
        },

        waitingLine(since) {
            if (!since) {
                return '';
            }
            const days = Math.floor((Date.now() - new Date(since).getTime()) / 86400000);

            return days < 1
                ? this.$tc('ld-proba.queue.waitingToday')
                : this.$tc('ld-proba.queue.waitingDays', days, { count: days });
        },

        formatDate(value) {
            if (!value) {
                return '';
            }

            return Shopware.Utils.format.date(value, { day: '2-digit', month: '2-digit', year: 'numeric', hour: undefined, minute: undefined });
        },
    },
};
