import { apiError, probaApi } from '../../api';
import { AREA_STATUSES, CHECK_OPTIONS, PAGE_LIMIT, PAYMENT_HOLD_AREAS, PAYMENT_HOLD_VALUES, SORTS, URGENCIES } from '../../constants';
import { activeSort, effectiveUrgency, listRequest, pageOf } from '../../workplace';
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
            requestId: 0,
            filtersOpen: false,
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
            return pageOf(this.query);
        },

        pages() {
            return Math.max(1, Math.ceil(this.total / this.limit));
        },

        sorts() {
            return SORTS;
        },

        activeSort() {
            return activeSort(this.query);
        },

        filterGroups() {
            const groups = [];
            const statuses = AREA_STATUSES[this.area] || [];
            if (statuses.length > 1) {
                groups.push({ name: 'status', label: this.$tc('ld-proba.queue.filter.status'), values: statuses, snippet: 'ld-proba.status.' });
            }
            groups.push({ name: 'option', label: this.$tc('ld-proba.queue.filter.option'), values: CHECK_OPTIONS, snippet: 'ld-proba.queue.checkOption.' });
            const urgencies = ['due'].concat(this.customerService || this.query.urgency === 'customer_service'
                ? URGENCIES
                : URGENCIES.filter((value) => value !== 'customer_service'));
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

        /** Zahl der gesetzten Filter (ohne Suchbegriff und Sortierung) für die eingeklappte Leiste */
        activeFilterCount() {
            return [this.query.status, this.query.option, this.effectiveUrgency, this.paymentHoldFilter && this.query.paymentHold]
                .filter(Boolean).length;
        },

        filtered() {
            return !!(this.query.status || this.query.option || this.effectiveUrgency || this.query.term
                || (this.paymentHoldFilter && this.query.paymentHold));
        },

        /** B4: gültige Dringlichkeit (Vorgabe „Heute fällig“ außer im Archiv) */
        effectiveUrgency() {
            return effectiveUrgency(this.area, this.query);
        },

        /** Archiv nur mit Suchbegriff oder Filter (Admin-API: „nur mit Suchbegriff oder Filter sinnvoll“) */
        needsSearch() {
            return this.area === 'archiv' && !this.filtered;
        },

        /** Gleiche Anfrage wie „Automatisch weiter“ (workplace.js), damit die nächste Akte aus genau dieser Liste kommt */
        request() {
            return listRequest(this.area, this.query);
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
    },

    created() {
        this.load();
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
                this.$emit('loaded', { total: this.total, ids: this.items.map((item) => item.artworkId) });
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

        /** Alle Filter zurücknehmen (Suchbegriff und Sortierung bleiben) */
        clearFilters() {
            this.update({ status: null, option: null, urgency: null, paymentHold: null });
        },

        /** Gewählter Wert einer Filtergruppe */
        activeValue(name) {
            return name === 'urgency' ? this.effectiveUrgency : this.query[name];
        },

        isAll(name) {
            return name === 'urgency' ? !this.effectiveUrgency : !this.query[name];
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
