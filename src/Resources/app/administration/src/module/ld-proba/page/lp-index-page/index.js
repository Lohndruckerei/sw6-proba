// Stile von Proba erst mit den Proba-Seiten laden (eigene CSS-Datei beim Nachladen); fremde Admin-Seiten bleiben schlank.
import '../../proba.scss';
import { openWorkspaceWindow } from '../../../../ld-admin-design/workspace';
import { apiError, probaApi } from '../../api';
import { AREA_NAMES, CHECK_PROFILE_ROUTE, DEFAULT_AREA, MESSAGE_BLOCK_ROUTE, WORKSPACE_ROUTE } from '../../constants';

/**
 * Menüpunkt „Druckdaten (Proba)“ in der normalen Administration: erklärt den Arbeitsplatz und öffnet ihn
 * hier oder in einem eigenen Fenster (KONZEPT 3.6). Dazu die Einstellungen: Textbausteine (B8) und Prüfprofile (B9a, nur mit ld_proba.admin).
 * Testbericht 04.12. I12: Kopfkarte mit den Zählern der Bereiche (Admin-API counts), jede Zahl öffnet ihren Bereich.
 */
export default {
    template: `
<sw-page class="lp-index-page" :class="lddDesignClass">
    <template #smart-bar-header>
        <h2>{{ $tc('ld-proba.general.mainMenuItem') }}</h2>
    </template>
    <template #smart-bar-actions>
        <ldd-design-switch />
    </template>
    <template #content>
        <div class="lp-index-page__content">
            <div v-if="canView" class="ldd-header lp-index-page__header">
                <div class="ldd-header__icon"><mt-icon name="regular-file-text" size="24px" /></div>
                <div class="ldd-header__main">
                    <p class="ldd-header__title">{{ $tc('ld-proba.workspace.title') }}</p>
                    <div class="ldd-header__meta">
                        <span v-if="countsError" class="lp-index-page__error">{{ countsError }}</span>
                        <span v-else-if="!counts">{{ $tc('ld-proba.index.countsLoading') }}</span>
                        <span v-else>{{ dueLine }}</span>
                    </div>
                </div>
                <div v-if="counts" class="ldd-header__stats">
                    <router-link
                        v-for="area in areaStats"
                        :key="area.name"
                        class="ldd-header__stat lp-index-page__stat"
                        :class="{ 'is--warn': area.overdue > 0 }"
                        :to="{ name: workspaceRoute, params: { area: area.name } }"
                        :title="$t('ld-proba.index.openArea', { area: area.label })"
                    >
                        <span>{{ area.label }}</span><b>{{ area.total }}</b>
                    </router-link>
                </div>
            </div>
            <ldd-info-card name="index" :title="$tc('ld-proba.index.infoTitle')">
                {{ $tc('ld-proba.index.info') }}
            </ldd-info-card>
            <mt-card :title="$tc('ld-proba.workspace.title')">
                <p class="lp-index-page__text">{{ $tc('ld-proba.index.workspaceText') }}</p>
                <div class="lp-index-page__buttons">
                    <mt-button variant="primary" @click="openHere">
                        <mt-icon name="regular-file-text" size="16px" />
                        {{ $tc('ld-proba.index.openHere') }}
                    </mt-button>
                    <mt-button variant="secondary" @click="openWindow">
                        <mt-icon name="regular-external-link" size="16px" />
                        {{ $tc('ld-proba.index.openWindow') }}
                    </mt-button>
                </div>
            </mt-card>
            <mt-card :title="$tc('ld-proba.blocks.title')">
                <p class="lp-index-page__text">{{ $tc('ld-proba.blocks.cardText') }}</p>
                <div class="lp-index-page__buttons">
                    <mt-button variant="secondary" @click="openBlocks">
                        <mt-icon name="regular-comments" size="16px" />
                        {{ $tc('ld-proba.blocks.openList') }}
                    </mt-button>
                </div>
            </mt-card>
            <mt-card :title="$tc('ld-proba.profiles.title')">
                <p class="lp-index-page__text">{{ $tc('ld-proba.profiles.cardText') }}</p>
                <div class="lp-index-page__buttons">
                    <mt-button
                        v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canProfiles, showOnDisabledElements: true }"
                        variant="secondary"
                        :disabled="!canProfiles || undefined"
                        @click="openProfiles"
                    >
                        <mt-icon name="regular-check-square" size="16px" />
                        {{ $tc('ld-proba.profiles.openList') }}
                    </mt-button>
                </div>
            </mt-card>
        </div>
    </template>
</sw-page>`,

    inject: ['acl'],

    mixins: [Shopware.Mixin.getByName('ldd-design'), Shopware.Mixin.getByName('ldd-page-title')],

    data() {
        return { counts: null, countsError: null, workspaceRoute: WORKSPACE_ROUTE };
    },

    computed: {
        canView() {
            return this.acl.can('ld_proba.viewer');
        },

        /** Bereiche des Arbeitsplatzes mit Zahl (ohne Archiv) */
        areaStats() {
            const areas = this.counts?.areas || {};

            return AREA_NAMES.filter((name) => areas[name]).map((name) => ({
                name,
                label: this.$tc(`ld-proba.workspace.areas.${name}.title`),
                total: areas[name].total || 0,
                overdue: areas[name].overdue || 0,
            }));
        },

        dueLine() {
            const areas = Object.values(this.counts?.areas || {});
            const overdue = areas.reduce((sum, a) => sum + (a.overdue || 0), 0);
            const dueToday = areas.reduce((sum, a) => sum + (a.dueToday || 0), 0);
            if (!overdue && !dueToday) {
                return this.$tc('ld-proba.index.nothingDue');
            }

            return this.$t('ld-proba.index.dueLine', { overdue, dueToday });
        },

        canProfiles() {
            return this.acl.can('ld_proba.admin');
        },
    },

    metaInfo() {
        return { title: this.$tc('ld-proba.general.mainMenuItem') };
    },

    created() {
        if (this.canView) {
            this.loadCounts();
        }
    },

    methods: {
        async loadCounts() {
            try {
                this.counts = await probaApi.counts();
            } catch (error) {
                this.countsError = apiError(error).detail || this.$tc('ld-proba.workspace.unknownError');
            }
        },

        openHere() {
            this.$router.push({ name: WORKSPACE_ROUTE, params: { area: DEFAULT_AREA } });
        },

        openProfiles() {
            this.$router.push({ name: CHECK_PROFILE_ROUTE });
        },

        openBlocks() {
            this.$router.push({ name: MESSAGE_BLOCK_ROUTE });
        },

        openWindow() {
            openWorkspaceWindow(WORKSPACE_ROUTE, { area: DEFAULT_AREA });
        },
    },
};
