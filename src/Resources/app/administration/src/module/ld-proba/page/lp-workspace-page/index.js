import { apiError, probaApi } from '../../api';
import { AREAS, AREA_NAMES, COUNTS_REFRESH_MS, DEFAULT_AREA, FILE_ROUTE, QUERY_KEYS, WORKSPACE_ROUTE } from '../../constants';
import { STATUS_STATE } from '../../status';

/**
 * Vollbild-Arbeitsplatz Datenprüfung (KONZEPT 2.6/3.6) im gemeinsamen Rahmen lp-workspace-frame (DESIGN.md 7.12).
 *
 * B1: Kopfleiste mit den fünf Bereichen und ihren Zählern (GET workspace/counts: Anzahl, „dringend“ =
 * Kundenservice-Fälle, Warnung bei Überfälligen), Hinweis auf Kundenservice-Fälle rechts (Admin-API 0.5, Q34),
 * Erklärkarte und Kurzstand je Bereich; die Akte `#/proba/<bereich>/akte/<id>` zeigt vorerst Kopfdaten.
 * B2: Liste je Bereich (lp-queue) mit Filtern, Suche, Sortierung und Seiten; der Zustand steht in der Adresse.
 * Akte (B3) und Aktionen (B4 ff.) folgen.
 */
export default {
    template: `
<lp-workspace-frame
    class="lp-workspace-page"
    route="${WORKSPACE_ROUTE}"
    icon="regular-file-text"
    :title="$tc('ld-proba.workspace.title')"
    :areas="areaItems"
    :active="activeArea"
    :heading="$tc('ld-proba.workspace.areas.' + activeArea + '.title')"
    :info="$tc('ld-proba.workspace.areas.' + activeArea + '.info')"
    :file-title="fileId ? fileTitle : null"
    :back-label="$t('ld-proba.workspace.backToArea', { area: $tc('ld-proba.workspace.areas.' + activeArea + '.title') })"
    @select="selectArea"
    @close-file="closeFile"
>
    <template #actions>
        <button
            v-if="customerService"
            type="button"
            class="lp-workspace-page__service"
            :title="customerServiceHelp"
            @click="openCustomerService"
        >
            <lp-status :state="customerService.light === 'red' ? 'err' : 'ok'" :label="customerServiceLabel" />
        </button>
    </template>

    <mt-banner v-if="loadError" variant="critical" class="lp-workspace-page__error">
        {{ $tc('ld-proba.workspace.loadError', { detail: loadError }) }}
    </mt-banner>

    <template v-if="fileId">
        <mt-loader v-if="fileLoading" />
        <mt-empty-state
            v-else-if="fileError"
            icon="regular-search"
            :headline="$tc('ld-proba.workspace.fileMissingTitle')"
            :description="fileError"
        />
        <mt-card v-else-if="artwork" class="lp-workspace-page__file" :title="$tc('ld-proba.workspace.file.summary')">
            <dl class="lp-workspace-page__facts">
                <dt>{{ $tc('ld-proba.workspace.file.status') }}</dt>
                <dd><lp-status :state="statusState(artwork.status)" :label="statusLabel(artwork.status)" /></dd>
                <dt>{{ $tc('ld-proba.workspace.file.customer') }}</dt>
                <dd>{{ artwork.customer.name }}<span v-if="artwork.customer.company"> · {{ artwork.customer.company }}</span></dd>
                <dt>{{ $tc('ld-proba.workspace.file.product') }}</dt>
                <dd>{{ artwork.lineItem.label }} · {{ $t('ld-proba.workspace.file.quantity', { quantity: artwork.lineItem.quantity }) }}</dd>
                <dt>{{ $tc('ld-proba.workspace.file.version') }}</dt>
                <dd>{{ currentFileLabel }}</dd>
            </dl>
        </mt-card>
    </template>

    <template v-else>
        <p v-if="counts && activeArea !== 'archiv'" class="lp-workspace-page__summary-line">
            <strong>{{ $tc('ld-proba.workspace.summary.total', areaCount.total, { count: areaCount.total }) }}</strong>
            <span v-if="areaCount.overdue"> · {{ $tc('ld-proba.workspace.summary.overdue', areaCount.overdue, { count: areaCount.overdue }) }}</span>
            <span v-if="areaCount.dueToday"> · {{ $tc('ld-proba.workspace.summary.dueToday', areaCount.dueToday, { count: areaCount.dueToday }) }}</span>
            <span v-if="areaCount.customerService"> · {{ $tc('ld-proba.workspace.summary.customerService', areaCount.customerService, { count: areaCount.customerService }) }}</span>
        </p>
        <lp-queue
            :key="activeArea"
            :area="activeArea"
            :query="listQuery"
            :refresh-key="refreshKey"
            @update-query="setListQuery"
            @open="openFile"
        />
    </template>
</lp-workspace-frame>`,

    props: {
        area: { type: String, required: false, default: null },
        fileId: { type: String, required: false, default: null },
    },

    data() {
        return {
            counts: null,
            countsLoading: false,
            loadError: null,
            timer: null,
            artwork: null,
            fileLoading: false,
            fileError: null,
            refreshKey: 0,
        };
    },

    computed: {
        activeArea() {
            return AREA_NAMES.includes(this.area) ? this.area : DEFAULT_AREA;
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

        areaItems() {
            return AREAS.map(({ name, icon }) => {
                const count = this.counts?.areas?.[name] || null;
                const overdue = count?.overdue || 0;

                return {
                    name,
                    icon,
                    label: this.$tc(`ld-proba.workspace.areas.${name}.title`),
                    count: name === 'archiv' || !count ? null : count.total,
                    urgent: count?.customerService || 0,
                    urgentLabel: this.$tc('ld-proba.workspace.urgentLabel'),
                    warn: overdue > 0,
                    warnText: overdue > 0 ? this.$tc('ld-proba.workspace.overdueWarn', overdue, { count: overdue }) : '',
                };
            });
        },

        areaCount() {
            return this.counts?.areas?.[this.activeArea] || { total: 0, overdue: 0, dueToday: 0, customerService: 0 };
        },

        customerService() {
            return this.counts?.customerService || null;
        },

        customerServiceLabel() {
            const total = this.customerService?.total || 0;

            return total
                ? this.$tc('ld-proba.workspace.customerService.open', total, { count: total })
                : this.$tc('ld-proba.workspace.customerService.none');
        },

        customerServiceHelp() {
            const cs = this.customerService || {};

            return this.$t('ld-proba.workspace.customerService.help', {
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
        fileId: {
            immediate: true,
            handler(id) {
                this.artwork = null;
                this.fileError = null;
                if (id) {
                    this.loadArtwork(id);
                }
            },
        },
        // Auch beim Wechsel innerhalb des Arbeitsplatzes (#/proba ohne Bereich) die Adresse ergänzen
        area() {
            this.normalizeArea();
        },
    },

    created() {
        this.normalizeArea();
        this.loadCounts();
        this.timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                this.loadCounts();
                if (!this.fileId) {
                    this.refreshKey += 1;
                }
            }
        }, COUNTS_REFRESH_MS);
    },

    beforeUnmount() {
        window.clearInterval(this.timer);
    },

    methods: {
        async loadCounts() {
            this.countsLoading = true;
            try {
                this.counts = await probaApi.counts();
                this.loadError = null;
            } catch (error) {
                this.loadError = apiError(error).detail || this.$tc('ld-proba.workspace.unknownError');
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
                this.fileError = apiError(error).detail || this.$tc('ld-proba.workspace.unknownError');
            } finally {
                this.fileLoading = false;
            }
        },

        normalizeArea() {
            if (this.area !== this.activeArea && !this.fileId) {
                this.$router.replace({ name: WORKSPACE_ROUTE, params: { area: this.activeArea }, query: this.listQuery });
            }
        },

        selectArea(name) {
            // Filter gelten je Bereich: beim Wechsel ohne Filter beginnen
            this.$router.push({ name: WORKSPACE_ROUTE, params: { area: name } });
        },

        setListQuery(query) {
            this.$router.replace({ name: WORKSPACE_ROUTE, params: { area: this.activeArea }, query });
        },

        /** Zurück zur Liste mit denselben Filtern, Suche und Seite (stehen in der Adresse der Akte) */
        closeFile() {
            this.$router.push({ name: WORKSPACE_ROUTE, params: { area: this.activeArea }, query: this.listQuery });
        },

        openFile(artworkId, area = this.activeArea) {
            this.$router.push({ name: FILE_ROUTE, params: { area, id: artworkId }, query: this.listQuery });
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
