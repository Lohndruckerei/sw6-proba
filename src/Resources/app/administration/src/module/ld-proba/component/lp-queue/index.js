import { errorText, probaApi } from '../../api';
import { moveProps } from '../../move';
import { onMoved } from '../../../../ld-admin-design/move';
import { formatDate } from '../../../../ld-admin-design/format';
import { PAGE_LIMIT } from '../../constants';
import { effectiveUrgency, listRequest, pageOf, paymentHoldFilterShown } from '../../workplace';
import { CHECK_STATE, STATUS_STATE } from '../../status';

/**
 * Liste eines Bereichs (B2, Admin-API POST workspace/{area}) mit Seiten. Filter, Sortierung und Suche stehen seit Welle 5 in der
 * Stationsleiste der Seite (ldd-station-bar, DESIGN 7.30); die Liste liest sie aus `query`. Der Zustand steht in der Adresse (query), damit „Zurück“ aus der Akte und Links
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
</div>`,

    inject: { lddWorkspace: { from: 'lddWorkspace', default: null } },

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
            /** markierte Ordo-Positionen (Mehrfachauswahl) */
            picked: [],
            showHistory: false,
            total: 0,
            loading: false,
            error: null,
            requestId: 0,
        };
    },

    computed: {
        /** Zeilen mit Ordo-Position, sofern diese Rolle verschieben darf */
        movable() {
            const readOnly = this.lddWorkspace && this.lddWorkspace.canEdit === false;

            return readOnly || !Shopware.Service('acl')?.can('ld_ordo.move') ? [] : this.items.filter((item) => item.ordo);
        },

        numbers() {
            return Object.fromEntries(this.movable.map((item) => [item.ordo.positionId, item.baseNumber || item.order.orderNumber]));
        },

        /** Übergabe: Offenes zuerst, der Verlauf (schon übergeben) steht hinter einer eingeklappten Zeile (Umgebung 20.12.) */
        historyCount() {
            return this.area === 'freigabe' ? this.items.filter((item) => item.status === 'released').length : 0;
        },

        rows() {
            if (this.historyCount === 0) {
                return this.items;
            }
            const open = this.items.filter((item) => item.status !== 'released');
            const done = this.items.filter((item) => item.status === 'released');

            return [...open, { divider: true }, ...(this.showHistory ? done : [])];
        },

        /** „Datei zuordnen“ nur mit Bearbeiten-Recht und nicht bei „Nur ansehen“; ob der Stand es zulässt, prüft der Server */
        canUpload() {
            return !!Shopware.Service('acl')?.can('ld_proba.editor') && !(this.lddWorkspace && this.lddWorkspace.canEdit === false);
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

        /** Filter der Stationsleiste (Seite) bzw. Suchbegriff gesetzt: leerer Zustand „Keine Treffer“ statt „Nichts zu tun“ */
        filtered() {
            return !!(this.query.status || this.query.option || this.effectiveUrgency || this.query.term
                || (paymentHoldFilterShown(this.area, this.query, this.paymentHoldCount) && this.query.paymentHold));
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
        this.offMoved = onMoved(() => this.load());
    },

    beforeUnmount() {
        this.offMoved();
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
                this.picked = this.picked.filter((id) => this.items.some((item) => item.ordo?.positionId === id));
                this.total = result.total || 0;
                this.error = null;
                this.$emit('loaded', { total: this.total, ids: this.items.map((item) => item.artworkId) });
                // Seite hinter dem Ende (z. B. nach einer Aktion): auf die letzte vorhandene Seite
                if (!this.items.length && this.total > 0 && this.page > 1) {
                    this.update({ page: this.pages > 1 ? String(this.pages) : null });
                }
            } catch (error) {
                if (id === this.requestId) {
                    this.error = errorText(error, this.$tc('ld-proba.workspace.unknownError'));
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

        rowMove(item) {
            const readOnly = this.lddWorkspace && this.lddWorkspace.canEdit === false;

            return moveProps(item.ordo, item.baseNumber || item.order.orderNumber, !readOnly);
        },

        pick(positionId, checked) {
            this.picked = checked ? [...this.picked, positionId] : this.picked.filter((id) => id !== positionId);
        },

        pickAll(checked) {
            this.picked = checked ? this.movable.map((item) => item.ordo.positionId) : [];
        },

        /** Aktionen einer Zeile: im Eingang „Datei zuordnen“ als Hauptschritt (öffnet die Akte mit dem Upload) */
        rowActions(item) {
            // Nur ohne Datei: eine Position, die bloß auf die Zahlung wartet, hat schon eine (Gesamttest G14)
            if (this.area !== 'eingang' || !this.canUpload || !['missing', 'external_pending'].includes(item.status)) {
                return [];
            }

            return [{
                key: 'proba:assign',
                // kurz und ohne Symbol: der kompakte Platz ist 104 px breit, sonst überdeckt der Knopf den Nachbarn
                label: this.$tc('ld-proba.queue.assign'),
                main: true,
                tooltip: this.$tc('ld-proba.queue.assignHelp'),
                reason: false,
            }];
        },

        onRowAction(item, { key }) {
            if (key === 'proba:assign') {
                this.$emit('open', item.artworkId, 'upload');
            }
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

        /** Datum aus der Vorlage (7.26): Zeitpunkte in der Zeitzone des Benutzers, Kalendertage (Fälligkeit) unverändert */
        formatDate(value) {
            return value ? formatDate(value) : '';
        },
    },
};
