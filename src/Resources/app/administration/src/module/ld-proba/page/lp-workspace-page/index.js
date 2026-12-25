import { formatDateTime } from '../../../../ld-admin-design/format';
// Stile von Proba erst mit den Proba-Seiten laden (eigene CSS-Datei beim Nachladen); fremde Admin-Seiten bleiben schlank.
import '../../proba.scss';
import { errorText, probaApi } from '../../api';
import { ARCHIVE_AREA, AREA_NAMES, COUNTS_REFRESH_MS, DEFAULT_AREA, FILE_REFRESH_MS, FILE_ROUTE, QUERY_KEYS, WORKSPACE_ROUTE } from '../../constants';
import { STATUS_STATE } from '../../status';
import { AUTO_NEXT_ACTIONS, FILTER_RESET, activeFilters, filterGroups, jumpPlan, jumpQuery, listRequest, nextArtworkId, pageOf, readAutoNext, writeAutoNext } from '../../workplace';
import { fileBridge } from '../../stations';
import { onMoved } from '../../../../ld-admin-design/move';

/** Fachaktionen, die ein Einsprung (`?action=`) bzw. Ordos Leiste in der Akte starten darf (P4) */
const START_ACTIONS = ['upload'];

const { Criteria } = Shopware.Data;

/** Speicher für „Automatisch weiter“; im privaten Fenster bzw. bei gesperrtem Speicher null */
function storage() {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
}

/**
 * Vollbild-Arbeitsplatz Datenprüfung (KONZEPT 2.6/3.6) im gemeinsamen Rahmen ldd-workspace-frame (DESIGN.md 7.12).
 *
 * B1: Kopfleiste mit den fünf Bereichen und ihren Zählern (GET workspace/counts: Anzahl, „dringend“ =
 * Kundenservice-Fälle, Warnung bei Überfälligen), Hinweis auf Kundenservice-Fälle rechts (Admin-API 0.5, Q34),
 * Erklärkarte und Kurzstand je Bereich; die Akte `#/proba/<bereich>/akte/<id>` zeigt vorerst Kopfdaten.
 * B2: Liste je Bereich (lp-queue) mit Filtern, Suche, Sortierung und Seiten; der Zustand steht in der Adresse.
 * B3: Akte lesend (lp-artwork-file). Aktionen folgen mit B4 ff.
 * Q47: Mit Ordo (handledByOrdo) erscheint der Kundenservice-Hinweis nur noch bei abgelaufenen Freigabe-Links.
 * Q51 (Admin-API 0.12): Zähler „warten auf Zahlung“ im Kurzstand des Eingangs (Klick setzt den Filter) und am Reiter
 * als Tooltip; ein 409 PROBA__PAYMENT_HOLD (ohne meta.artwork) lädt die Akte neu und erklärt die Sperre.
 * P1 „Automatisch weiter“: Nach „Für Produktion freigeben“ bzw. „Fehlermeldung senden“ (Neue Daten nötig) öffnet die
 * Seite die nächste Akte derselben Liste (gleicher Bereich, Filter, Sortierung); gibt es keine mehr, „Alles erledigt“.
 * Schalter je Benutzer im Browser gespeichert (Vorgabe an).
 * Ü1 (DESIGN 7.15): Einsprung `#/proba?order=<orderId>&lineItem=<lineItemId>` bzw. `#/ld-proba/proba?…` (Adresse aus
 * der gemeinsamen Vorlage, Route ld.proba.jump): genau eine Akte → Akte, mehrere → Archiv mit Suche nach der
 * Bestellnummer, keine → leerer Zustand mit „Zur Liste“.
 */
export default {
    template: `
<ldd-workspace-frame
    class="lp-workspace-page"
    route="${WORKSPACE_ROUTE}"
    icon="regular-file-text"
    :title="$tc('ld-proba.workspace.title')"
    :active="activeArea"
    :heading="$tc('ld-proba.workspace.areas.' + activeArea + '.title')"
    :info="$tc('ld-proba.workspace.areas.' + activeArea + '.info')"
    :file-title="fileId ? fileTitle : null"
    :side-title="$tc('ld-proba.file.orderPanel')"
    :back-label="$t('ld-proba.workspace.backToArea', { area: $tc('ld-proba.workspace.areas.' + activeArea + '.title') })"
    @close-file="closeFile"
>
    <!-- Stationsleiste (Welle 5, DESIGN 7.30): links Filter und Suche, rechts Datencheck und Prüfwerkzeuge -->
    <template #station-bar>
        <ldd-station-bar
            :name="'proba-' + activeArea"
            :active-filters="activeFilterGroups.length"
            :filter-summary="filterSummary"
            :tools="stationTools"
            :max-visible="2"
            @tool="onTool"
            @reset-filters="setListQuery(resetQuery)"
        >
            <template #search>
                <mt-text-field
                    class="lp-workspace-page__search"
                    :model-value="searchInput"
                    :placeholder="$tc('ld-proba.queue.searchPlaceholder')"
                    :aria-label="$tc('ld-proba.queue.search')"
                    @update:model-value="onSearch"
                />
            </template>
            <template #filters>
                <div v-for="group in filterGroups" :key="group.name" class="lp-workspace-page__filter-group">
                    <span class="lp-workspace-page__filter-label">
                        {{ $tc(group.label) }}
                        <sw-help-text v-if="group.help" :text="$tc(group.help)" />
                    </span>
                    <div class="ldd-filters" role="group" :aria-label="$tc(group.label)">
                        <button
                            type="button"
                            class="ldd-filter"
                            :class="{ 'is--active': !group.value }"
                            :aria-pressed="!group.value ? 'true' : 'false'"
                            @click="setFilter(group.name, null)"
                        >{{ $tc(group.all || 'ld-proba.queue.all') }}</button>
                        <button
                            v-for="value in group.values.filter((entry) => !group.all || entry !== 'urgency')"
                            :key="value"
                            type="button"
                            class="ldd-filter"
                            :class="{ 'is--active': group.value === value }"
                            :aria-pressed="group.value === value ? 'true' : 'false'"
                            @click="setFilter(group.name, group.value === value ? null : value)"
                        >
                            {{ $tc(group.snippet + value) }}
                            <b v-if="group.counts && group.counts[value]">{{ group.counts[value] }}</b>
                        </button>
                    </div>
                </div>
            </template>
        </ldd-station-bar>
    </template>

    <template #actions>
        <button
            v-if="showCustomerService"
            type="button"
            class="lp-workspace-page__service"
            :title="customerServiceHelp"
            @click="openCustomerService"
        >
            <ldd-status :state="customerService.light === 'red' ? 'err' : 'ok'" :label="customerServiceLabel" />
        </button>
    </template>

    <mt-banner v-if="loadError" variant="critical" class="lp-workspace-page__error">
        {{ $tc('ld-proba.workspace.loadError', { detail: loadError }) }}
    </mt-banner>

    <template v-if="jumping">
        <mt-loader />
    </template>

    <mt-empty-state
        v-else-if="jumpMissing"
        class="lp-workspace-page__empty"
        icon="regular-search"
        :headline="$tc('ld-proba.workspace.jump.missingTitle')"
        :description="$tc('ld-proba.workspace.jump.missingText')"
        :button-text="$tc('ld-proba.workspace.jump.toList')"
        @button-click="leaveJump"
    />

    <mt-empty-state
        v-else-if="allDone"
        class="lp-workspace-page__empty"
        icon="regular-checkmark"
        :headline="$tc('ld-proba.workspace.autoNext.doneTitle')"
        :description="$t('ld-proba.workspace.autoNext.doneText', { area: $tc('ld-proba.workspace.areas.' + activeArea + '.title') })"
        :button-text="$tc('ld-proba.workspace.autoNext.toList')"
        @button-click="closeFile"
    />

    <template v-else-if="fileId">
        <div v-if="canAutoNext" class="lp-workspace-page__file-tools">
            <mt-switch
                class="lp-workspace-page__auto-next"
                :model-value="autoNext"
                :label="$tc('ld-proba.workspace.autoNext.label')"
                :help-text="$tc('ld-proba.workspace.autoNext.help')"
                @update:model-value="setAutoNext"
            />
            <span v-if="nextLoading" class="ldd-muted">{{ $tc('ld-proba.workspace.autoNext.loading') }}</span>
        </div>
        <mt-loader v-if="fileLoading" />
        <mt-empty-state
            v-else-if="fileError"
            icon="regular-search"
            :headline="$tc('ld-proba.workspace.fileMissingTitle')"
            :description="fileError"
        />
        <template v-else-if="artwork">
            <mt-banner v-if="staleNotice" variant="attention" class="lp-workspace-page__stale" :title="$tc('ld-proba.workspace.stale.title')">
                {{ staleNotice }}
            </mt-banner>
            <lp-artwork-file
                :key="artwork.artworkId"
                :artwork="artwork"
                @update="onArtworkUpdate"
                @conflict="onConflict"
            />
        </template>
    </template>

    <template v-else>
        <p v-if="counts && activeArea !== 'archiv'" class="lp-workspace-page__summary-line">
            <strong>{{ $tc('ld-proba.workspace.summary.total', areaCount.total, { count: areaCount.total }) }}</strong>
            <span v-if="areaCount.overdue"> · {{ $tc('ld-proba.workspace.summary.overdue', areaCount.overdue, { count: areaCount.overdue }) }}</span>
            <span v-if="areaCount.dueToday"> · {{ $tc('ld-proba.workspace.summary.dueToday', areaCount.dueToday, { count: areaCount.dueToday }) }}</span>
            <span v-if="areaCount.customerService"> · {{ $tc('ld-proba.workspace.summary.customerService', areaCount.customerService, { count: areaCount.customerService }) }}</span>
            <span v-if="areaCount.paymentHold" class="lp-workspace-page__hold">
                ·
                <a href="#" :title="$tc('ld-proba.paymentHold.summaryHelp')" @click.prevent="setListQuery({ paymentHold: 'yes' })">
                    {{ $tc('ld-proba.workspace.summary.paymentHold', areaCount.paymentHold, { count: areaCount.paymentHold }) }}
                </a>
            </span>
            <span v-if="ordoHint" class="lp-workspace-page__ordo-hint">
                · {{ $tc('ld-proba.workspace.customerService.ordoHint') }}
                <sw-help-text :text="$tc('ld-proba.workspace.customerService.ordoHintHelp')" />
            </span>
        </p>
        <lp-queue
            :key="activeArea"
            :area="activeArea"
            :query="listQuery"
            :refresh-key="refreshKey"
            :customer-service="showCustomerService"
            :payment-hold-count="paymentHoldCount"
            @update-query="setListQuery"
            @loaded="queueIds = $event.ids || []"
            @open="openFile"
        />
    </template>
    <!-- Aktionsleiste der Akte direkt unter der Überschrift (Welle 5, DESIGN 7.20/7.30): Hauptschritt zuerst -->
    <template v-if="fileId && artwork && !fileLoading && !fileError && !allDone" #station-actions>
        <lp-artwork-actions
            :key="artwork.artworkId"
            class="lp-artwork-file__actions"
            :artwork="artwork"
            :initial-action="initialAction"
            @done="(next, action) => onArtworkUpdate(next, action)"
            @conflict="onConflict"
        />
    </template>
    <!-- Ordos Seitenpanel nur mit Weg und Knöpfen (compact); Zahlung, Versand, Sammelhinweis und „Kunde sieht“ stehen
         eingeklappt unter „Weitere Angaben“ der Akte (Welle 5, DESIGN 7.31) -->
    <template v-if="hasOrderPanel" #side>
        <component
            :is="'lo-order-panel'"
            :order-id="artwork.order.id"
            :line-item-id="artwork.lineItem.id"
            :station-id="stationId"
            compact
            @changed="onPanelChanged"
        />
    </template>
</ldd-workspace-frame>`,

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        area: { type: String, required: false, default: null },
        fileId: { type: String, required: false, default: null },
    },

    data() {
        return {
            counts: null,
            searchInput: this.$route?.query?.term || '',
            searchTimer: null,
            countsLoading: false,
            loadError: null,
            timer: null,
            artwork: null,
            fileLoading: false,
            fileError: null,
            refreshKey: 0,
            staleNotice: null,
            fileTimer: null,
            initialAction: null,
            autoNext: true,
            /** Reihenfolge der zuletzt gezeigten Liste (für „Automatisch weiter“ die Akte dahinter) */
            queueIds: [],
            nextLoading: false,
            allDone: false,
            jumping: false,
            jumpMissing: false,
        };
    },

    computed: {
        /** A3 (Bedienung Runde 2, DESIGN 7.17): Seitenleiste „Auftrag“ aus Ordo, nur wenn Ordo sie registriert hat */
        hasOrderPanel() {
            try {
                return !!(this.fileId && this.artwork && this.artwork.order && this.artwork.order.id
                    && Shopware.Component.getComponentRegistry().has('lo-order-panel'));
            } catch (error) {
                return false;
            }
        },

        activeArea() {
            return AREA_NAMES.includes(this.area) ? this.area : DEFAULT_AREA;
        },

        /** Geöffnete Ordo-Station (Stationen-Modus, `?station=`), für Hervorhebung und Vorauswahl in Ordos Leiste */
        stationId() {
            const value = this.$route?.query?.station;

            return typeof value === 'string' && value !== '' ? value : null;
        },

        /** Schalter nur für Benutzer, die freigeben bzw. Fehlermeldungen senden dürfen (ld_proba.editor) */
        canAutoNext() {
            return !!Shopware.Service('acl')?.can('ld_proba.editor');
        },

        /** Zustand der Liste aus der Adresse (nur bekannte Schlüssel, nur Text) */
        listQuery() {
            const query = {};
            QUERY_KEYS.forEach((key) => {
                const value = this.$route.query[key];
                if (typeof value === 'string' && value !== '') {
                    query[key] = value;
                }
            });

            return query;
        },

        /** Filtergruppen der Stationsleiste (Sortierung, Stand, Datencheck, Fälligkeit, Zahlung), Logik in workplace.js */
        filterGroups() {
            return filterGroups(this.activeArea, this.listQuery, {
                customerService: this.showCustomerService,
                paymentHoldCount: this.paymentHoldCount,
            });
        },

        activeFilterGroups() {
            return activeFilters(this.filterGroups);
        },

        /** Zugeklappt sichtbar: „Datencheck: Mit Datencheck · Zahlung: wartet“ */
        filterSummary() {
            return this.activeFilterGroups
                .map((group) => `${this.$tc(group.label)}: ${this.$tc(group.snippet + group.value)}`)
                .join(' · ');
        },

        resetQuery() {
            return { ...this.listQuery, ...FILTER_RESET, page: undefined };
        },

        /**
         * Sonderfunktionen rechts (DESIGN 7.30, Bedienungsprüfung 14.12.: „Prüfwerkzeuge, Datencheck“): „Datencheck“ zeigt nur
         * Positionen mit bezahltem Datencheck (Schalter), „Prüfwerkzeuge“ führt zu den Prüfprofilen, „Textbausteine“ steht im
         * Menü. Die Einrichtung sieht nur, wer sie ändern darf (ld_proba.admin); andere Rollen sehen nur den Datencheck.
         */
        stationTools() {
            const acl = Shopware.Service('acl');
            const checkOn = this.listQuery.option === 'check';
            const tools = [{
                key: 'datacheck',
                label: this.$tc('ld-proba.stationBar.dataCheck'),
                icon: 'regular-sliders-v',
                primary: checkOn,
                tooltip: this.$tc(checkOn ? 'ld-proba.stationBar.dataCheckOff' : 'ld-proba.stationBar.dataCheckHelp'),
            }];
            if (acl?.can('ld_proba.admin')) {
                tools.push(
                    { key: 'profiles', label: this.$tc('ld-proba.stationBar.checkTools'), icon: 'regular-tools', to: { name: 'ld.proba.checkProfiles' }, tooltip: this.$tc('ld-proba.stationBar.checkToolsHelp') },
                    { key: 'blocks', label: this.$tc('ld-proba.stationBar.messageBlocks'), icon: 'regular-file-text', to: { name: 'ld.proba.messageBlocks' } },
                );
            }

            return tools;
        },

        areaCount() {
            return this.counts?.areas?.[this.activeArea] || { total: 0, overdue: 0, dueToday: 0, customerService: 0 };
        },

        customerService() {
            return this.counts?.customerService || null;
        },

        /** Q51: Positionen, deren Bestellung auf die Zahlung wartet (stehen nur im Eingang) */
        paymentHoldCount() {
            return this.counts?.areas?.eingang?.paymentHold || 0;
        },

        /**
         * Kundenservice-Hinweis und -Filter zeigen? Mit Ordo (Q47, Admin-API 0.9 handledByOrdo) nur, solange noch ein
         * Proba-Fall offen ist (abgelaufener Freigabe-Link); fehlende Daten und Freigaben nach drei Erinnerungen
         * stehen dann als Aufgabe in Ordo.
         */
        showCustomerService() {
            const cs = this.customerService;
            if (!cs) {
                return false;
            }

            return !cs.handledByOrdo || (cs.total || 0) > 0;
        },

        /** Hinweis „Kundenservice-Aufgaben in Ordo“ in Eingang und Ausgang, nur mit Ordo (Q47, handledByOrdo) */
        ordoHint() {
            return !!this.customerService?.handledByOrdo && ['eingang', 'ausgang'].includes(this.activeArea);
        },

        customerServiceLabel() {
            const total = this.customerService?.total || 0;

            return total
                ? this.$tc('ld-proba.workspace.customerService.open', total, { count: total })
                : this.$tc('ld-proba.workspace.customerService.none');
        },

        customerServiceHelp() {
            const cs = this.customerService || {};

            return this.$t(cs.handledByOrdo ? 'ld-proba.workspace.customerService.helpOrdo' : 'ld-proba.workspace.customerService.help', {
                missingData: cs.missingData || 0,
                approval: cs.approval || 0,
                approvalExpired: cs.approvalExpired || 0,
            });
        },

        fileTitle() {
            if (!this.artwork) {
                return this.$tc('ld-proba.workspace.file.loading');
            }

            return this.$t('ld-proba.workspace.file.title', {
                orderNumber: this.artwork.order.orderNumber,
                position: this.artwork.lineItem.position,
            });
        },

        currentFileLabel() {
            const current = (this.artwork?.files || []).find((file) => file.id === this.artwork.currentVersionId);

            return current
                ? this.$t('ld-proba.workspace.file.versionLabel', { number: current.versionNumber, name: current.fileName })
                : this.$tc('ld-proba.workspace.file.noVersion');
        },
    },

    watch: {
        '$route.query.term'(value) {
            if ((value || '') !== this.searchInput.trim()) {
                this.searchInput = value || '';
            }
        },
        fileId: {
            immediate: true,
            handler(id) {
                this.artwork = null;
                this.fileError = null;
                this.staleNotice = null;
                this.allDone = false;
                // Ü1: ein leerer Einsprung darf eine danach aufgerufene Akte nicht verdecken
                this.jumpMissing = false;
                if (id) {
                    this.loadArtwork(id);
                }
            },
        },
        // Ordos Leiste (Fachaktion „Korrigierte Version hochladen“) startet die Aktion in dieser Akte, ohne neu zu laden
        artwork(value) {
            fileBridge.current = value?.lineItem?.id
                ? { lineItemId: value.lineItem.id, run: (action) => this.startAction(action) }
                : null;
        },
        // Auch beim Wechsel innerhalb des Arbeitsplatzes (#/proba ohne Bereich) die Adresse ergänzen
        area() {
            this.allDone = false;
            this.jumpMissing = false;
            this.normalizeArea();
        },
        // Ü1: Einsprung auch, wenn der Arbeitsplatz schon offen ist (Link aus Ordo im selben Fenster)
        '$route.query.order'(value) {
            if (value) {
                this.resolveJump();
            } else {
                this.jumpMissing = false;
            }
        },
    },

    created() {
        this.autoNext = readAutoNext(storage(), this.userId());
        if (jumpQuery(this.$route.query).orderId) {
            this.resolveJump();
        } else {
            this.normalizeArea();
        }
        this.loadCounts();
        // „Verschieben“ (auch Rückgängig): offene Akte bzw. Zähler nachziehen, die Liste lädt sich selbst
        this.offMoved = onMoved(() => (this.fileId ? this.onPanelChanged({ action: 'move' }) : this.loadCounts()));
        this.timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                this.loadCounts();
                if (!this.fileId) {
                    this.refreshKey += 1;
                }
            }
        }, COUNTS_REFRESH_MS);
        // W5: offene Akte still neu laden; kam inzwischen eine neue Version, zeigt die Leiste es an
        this.fileTimer = window.setInterval(() => {
            if (this.fileId && this.artwork && document.visibilityState === 'visible' && !document.querySelector('.sw-modal')) {
                this.refreshArtwork();
            }
        }, FILE_REFRESH_MS);
    },

    beforeUnmount() {
        this.offMoved();
        fileBridge.current = null;
        window.clearInterval(this.timer);
        window.clearInterval(this.fileTimer);
    },

    methods: {
        /** Suchfeld der Kopfleiste (Slot search): schreibt den Begriff in die Adresse der Liste */
        onSearch(value) {
            this.searchInput = value || '';
            window.clearTimeout(this.searchTimer);
            this.searchTimer = window.setTimeout(() => {
                const term = this.searchInput.trim().slice(0, 100);
                if (term !== (this.listQuery.term || '')) {
                    if (this.fileId) {
                        this.$router.push({ name: WORKSPACE_ROUTE, params: { area: this.activeArea }, query: term ? { term } : {} });
                    } else {
                        this.setListQuery({ ...this.listQuery, term: term || undefined, page: undefined });
                    }
                }
            }, 400);
        },

        /** Filterwert setzen (null = „Alle“); Sortierung „Dringlichkeit“ ist die Vorgabe und steht nicht in der Adresse */
        setFilter(name, value) {
            const next = { ...this.listQuery, [name]: value || undefined, page: undefined };
            this.setListQuery(next);
        },

        onTool(key) {
            if (key === 'datacheck') {
                this.setFilter('option', this.listQuery.option === 'check' ? null : 'check');
            }
        },

        async loadCounts() {
            this.countsLoading = true;
            try {
                this.counts = await probaApi.counts({ fresh: true });
                this.loadError = null;
                // linke Leiste und Hinweise sofort nachziehen (Vorlage 3.0.0)
                window.ldAdminWorkspaces?.refresh?.();
            } catch (error) {
                this.loadError = errorText(error, this.$tc('ld-proba.workspace.unknownError'));
            } finally {
                this.countsLoading = false;
            }
        },

        async loadArtwork(id) {
            this.fileLoading = true;
            try {
                const artwork = await probaApi.artwork(id);
                if (this.fileId === id) {
                    this.artwork = artwork;
                }
            } catch (error) {
                this.fileError = errorText(error, this.$tc('ld-proba.workspace.unknownError'));
            } finally {
                this.fileLoading = false;
            }
        },

        /** Aktion der Akte starten (P4, Ordos Leiste bzw. Einsprung mit `?action=`); neu gesetzt, damit sie auch zweimal greift */
        startAction(action) {
            if (!START_ACTIONS.includes(action)) {
                return;
            }
            this.initialAction = null;
            this.$nextTick(() => {
                this.initialAction = action;
            });
        },

        /**
         * Ordos Leiste hat etwas getan (Weiterleiten, Zurück, Anhalten …, Ordo-Vertrag 1.22, 5.13.10): Akte still neu laden, Zähler
         * und Liste nachziehen. Nur die Auswahl einer Position ändert nichts.
         */
        async onPanelChanged(event) {
            if (!event || event.action === 'select' || !this.fileId) {
                return;
            }
            const id = this.fileId;
            try {
                const artwork = await probaApi.artwork(id);
                if (this.fileId === id) {
                    this.artwork = artwork;
                    this.staleNotice = null;
                }
            } catch (error) {
                // Akte bleibt, wie sie war; der nächste stille Abgleich holt sie
            }
            this.loadCounts();
            this.refreshKey += 1;
        },

        /** Neue Akte nach einer Aktion: übernehmen, Zähler und Liste neu laden; P1: ggf. zur nächsten Akte */
        onArtworkUpdate(artwork, action = null) {
            this.artwork = artwork;
            this.staleNotice = null;
            this.loadCounts();
            this.refreshKey += 1;
            if (action && this.autoNext && AUTO_NEXT_ACTIONS.includes(action)) {
                // G-19: erst die Akte mit der neuen Fassung fertig zeichnen lassen, dann zur nächsten springen
                this.$nextTick(() => this.openNext(artwork.artworkId));
            }
        },

        userId() {
            return Shopware.Store.get('session')?.currentUser?.id || null;
        },

        setAutoNext(value) {
            this.autoNext = !!value;
            writeAutoNext(storage(), this.userId(), this.autoNext);
        },

        /**
         * P1: nächste Akte derselben Liste (Bereich, Filter, Suche, Sortierung, Seite aus der Adresse). Ist die Seite leer,
         * von vorn. Keine mehr → „Alles erledigt“. Fehler → die bearbeitete Akte bleibt offen.
         */
        async openNext(currentId) {
            this.nextLoading = true;
            try {
                let query = this.listQuery;
                let result = await probaApi.list(this.activeArea, listRequest(this.activeArea, query));
                let nextId = nextArtworkId(result.items, currentId, this.queueIds);
                if (!nextId && pageOf(query) > 1) {
                    query = { ...query };
                    delete query.page;
                    result = await probaApi.list(this.activeArea, listRequest(this.activeArea, query));
                    nextId = nextArtworkId(result.items, currentId, this.queueIds);
                }
                if (this.fileId !== currentId) {
                    return; // inzwischen selbst weitergeklickt
                }
                if (!nextId) {
                    this.allDone = true;

                    return;
                }
                this.queueIds = (result.items || []).map((item) => item.artworkId);
                this.initialAction = null;
                this.$router.push({ name: FILE_ROUTE, params: { area: this.activeArea, id: nextId }, query });
            } catch (error) {
                this.createNotificationError({ message: this.$t('ld-proba.workspace.autoNext.error', { detail: errorText(error, this.$tc('ld-proba.workspace.unknownError')) }) });
            } finally {
                this.nextLoading = false;
            }
        },

        /**
         * Ü1: Akten zur Bestellung bzw. Position über die Entity-API (ld_proba_artwork:read gehört zu ld_proba.viewer)
         * suchen, dann Akte, Liste oder leerer Zustand (jumpPlan).
         */
        async resolveJump() {
            const { orderId, lineItemId } = jumpQuery(this.$route.query);
            if (!orderId) {
                return;
            }
            this.jumping = true;
            this.jumpMissing = false;
            try {
                const repository = Shopware.Service('repositoryFactory').create('ld_proba_artwork');
                const search = async (withLine) => {
                    const criteria = new Criteria(1, 50);
                    criteria.addFilter(Criteria.equals('orderId', orderId));
                    if (withLine) {
                        criteria.addFilter(Criteria.equals('orderLineItemId', lineItemId));
                    }

                    return (await repository.searchIds(criteria, Shopware.Context.api)).data || [];
                };
                const hits = await search(!!lineItemId);
                const orderHits = lineItemId && !hits.length ? await search(false) : [];
                const plan = jumpPlan(hits, orderHits);
                if (plan.kind === 'none') {
                    this.jumpMissing = true;

                    return;
                }
                const artwork = await probaApi.artwork(plan.artworkId);
                if (plan.kind === 'file') {
                    const area = AREA_NAMES.includes(artwork.area) ? artwork.area : ARCHIVE_AREA;
                    // P4: Einsprung mit `action=upload` (Ordos Leiste) öffnet gleich den Upload
                    this.initialAction = START_ACTIONS.includes(this.$route.query.action) ? this.$route.query.action : null;
                    this.$router.replace({ name: FILE_ROUTE, params: { area, id: artwork.artworkId } });
                } else {
                    this.$router.replace({ name: WORKSPACE_ROUTE, params: { area: ARCHIVE_AREA }, query: { term: artwork.order.orderNumber } });
                }
            } catch (error) {
                this.loadError = errorText(error, this.$tc('ld-proba.workspace.unknownError'));
                this.leaveJump();
            } finally {
                this.jumping = false;
            }
        },

        /** Leerer Einsprung: zur Liste des Bereichs (ohne order/lineItem in der Adresse) */
        leaveJump() {
            this.jumpMissing = false;
            this.$router.replace({ name: WORKSPACE_ROUTE, params: { area: this.activeArea } });
        },

        /** 409 (W5): Aktion nicht ausgeführt, die aktuelle Akte aus meta.artwork anzeigen und sagen, warum */
        async onConflict(failure) {
            if (failure.code === 'PROBA__PAYMENT_HOLD' && !failure.meta?.artwork) {
                // Zahlungstor (Q51): Die Antwort enthält keine Akte; neu laden, damit Hinweiskarte und Aktionen stimmen
                this.staleNotice = this.$tc('ld-proba.paymentHold.conflict');
                try {
                    const fresh = await probaApi.artwork(this.fileId);
                    if (this.artwork && fresh.artworkId === this.artwork.artworkId) {
                        this.artwork = fresh;
                    }
                } catch {
                    // Hinweis bleibt; beim nächsten stillen Neuladen erneut
                }
                this.loadCounts();
                this.refreshKey += 1;

                return;
            }
            const fresh = failure.meta.artwork;
            const before = this.artwork;
            this.artwork = fresh;
            this.staleNotice = failure.code === 'PROBA__VERSION_OUTDATED'
                ? this.versionNotice(before, fresh)
                : this.$t('ld-proba.workspace.stale.status', { status: this.$tc('ld-proba.status.' + fresh.status) });
            this.loadCounts();
        },

        async refreshArtwork() {
            try {
                const fresh = await probaApi.artwork(this.fileId);
                if (!this.artwork || fresh.artworkId !== this.artwork.artworkId) {
                    return;
                }
                if (fresh.currentVersionId !== this.artwork.currentVersionId) {
                    this.staleNotice = this.versionNotice(this.artwork, fresh);
                    this.artwork = fresh;
                } else if (fresh.status !== this.artwork.status) {
                    this.staleNotice = this.$t('ld-proba.workspace.stale.changed', { status: this.$tc('ld-proba.status.' + fresh.status) });
                    this.artwork = fresh;
                } else if (!!fresh.paymentHold !== !!this.artwork.paymentHold) {
                    // Q51: Ordo hat die Zahlung geklärt bzw. zurückgenommen
                    this.staleNotice = this.$tc(fresh.paymentHold ? 'ld-proba.paymentHold.changedHold' : 'ld-proba.paymentHold.changedReleased');
                    this.artwork = fresh;
                }
            } catch {
                // still: beim nächsten Mal erneut
            }
        },

        versionNotice(before, fresh) {
            const current = (fresh.files || []).find((file) => file.id === fresh.currentVersionId);
            if (!current) {
                return this.$tc('ld-proba.workspace.stale.generic');
            }

            return this.$t('ld-proba.workspace.stale.version', {
                number: current.versionNumber,
                date: formatDateTime(current.createdAt),
                source: this.$tc('ld-proba.file.source.' + current.source),
            });
        },

        normalizeArea() {
            if (this.area !== this.activeArea && !this.fileId) {
                this.$router.replace({ name: WORKSPACE_ROUTE, params: { area: this.activeArea }, query: this.listQuery });
            }
        },

        setListQuery(query) {
            const clean = Object.fromEntries(Object.entries(query || {}).filter(([, value]) => value !== null && value !== undefined && value !== ''));
            this.$router.replace({ name: WORKSPACE_ROUTE, params: { area: this.activeArea }, query: clean });
        },

        /** Zurück zur Liste mit denselben Filtern, Suche und Seite (stehen in der Adresse der Akte) */
        closeFile() {
            this.initialAction = null;
            this.allDone = false;
            this.$router.push({ name: WORKSPACE_ROUTE, params: { area: this.activeArea }, query: this.listQuery });
        },

        /** Akte öffnen; action (z. B. upload) startet dort gleich die Aktion („Datei zuordnen“ aus dem Eingang) */
        openFile(artworkId, action = null) {
            this.initialAction = action;
            this.$router.push({ name: FILE_ROUTE, params: { area: this.activeArea, id: artworkId }, query: this.listQuery });
        },

        /** Fehlende Daten liegen im Eingang, Druckfreigaben im Ausgang (Admin-API 0.5). */
        openCustomerService() {
            const area = (this.customerService?.missingData || 0) > 0 ? 'eingang' : 'ausgang';
            this.$router.push({ name: WORKSPACE_ROUTE, params: { area }, query: { urgency: 'customer_service' } });
        },

        statusState(status) {
            return STATUS_STATE[status] || 'off';
        },

        statusLabel(status) {
            return this.$tc(`ld-proba.status.${status}`);
        },
    },
};
