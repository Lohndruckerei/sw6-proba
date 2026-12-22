// Stile von Proba erst mit den Proba-Seiten laden (eigene CSS-Datei beim Nachladen); fremde Admin-Seiten bleiben schlank.
import '../../proba.scss';
import { mensuraNames, normalizeManualItems, profileRepository } from '../../check-profiles';

const { Criteria } = Shopware.Data;
const LIMIT = 25;

/**
 * Prüfprofile pflegen (B9a, KONZEPT 3.6, PRUEFREGELN 1): Liste mit Filter Alle · Aktiv · Inaktiv und Suche;
 * Anlegen, Bearbeiten, Aktivieren/Deaktivieren und Löschen mit ld_proba.admin, sonst nur lesen.
 * Das Standardprofil steht immer oben, lässt sich bearbeiten, aber weder löschen noch deaktivieren.
 *
 * Die Liste steht in einer Karte: deshalb `:full-page="false"` (sonst Höhe 0, siehe Textbausteine B8).
 */
export default {
    template: `
<sw-page class="lp-check-profile-list" :class="lddDesignClass">
    <template #search-bar>
        <sw-search-bar
            initial-search-type="ld_proba_check_profile"
            :placeholder="$tc('ld-proba.profiles.searchPlaceholder')"
            :initial-search="term"
            @search="onSearch"
        />
    </template>

    <template #smart-bar-header>
        <h2>{{ $tc('ld-proba.profiles.title') }} <span v-if="counts.all !== null" class="ldd-muted">({{ counts.all }})</span></h2>
    </template>

    <template #smart-bar-actions>
        <ldd-design-switch />
        <mt-button v-if="canView" variant="secondary" @click="$router.push({ name: 'ld.proba.messageBlocks' })">
            {{ $tc('ld-proba.stationBar.messageBlocks') }}
        </mt-button>
        <mt-button
            v-tooltip.bottom="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canEdit, showOnDisabledElements: true }"
            variant="primary"
            :disabled="!canEdit || undefined"
            @click="openCreate"
        >
            <mt-icon name="regular-plus-xs" size="16px" />
            {{ $tc('ld-proba.profiles.buttonAdd') }}
        </mt-button>
    </template>

    <template #content>
        <ldd-view-note v-if="!canView" :who="$tc('ld-proba.viewNote.admins')" :action="$tc('ld-proba.viewNote.profiles')" />
        <template v-else>
        <div class="lp-check-profile-list__content">
            <ldd-view-note v-if="!canEdit" :station="$tc('ld-proba.profiles.title')" :who="$tc('ld-proba.viewNote.admins')" />
            <ldd-info-card name="check-profiles" :title="$tc('ld-proba.profiles.infoTitle')">
                {{ $tc('ld-proba.profiles.info') }}
            </ldd-info-card>

            <div class="ldd-filters" role="group" :aria-label="$tc('ld-proba.profiles.filterLabel')">
                <button
                    v-for="item in filterItems"
                    :key="item.name"
                    type="button"
                    class="ldd-filter"
                    :class="{ 'is--active': filter === item.name }"
                    :aria-pressed="filter === item.name ? 'true' : 'false'"
                    @click="setFilter(item.name)"
                >
                    {{ item.label }}
                    <b v-if="item.count !== null">{{ item.count }}</b>
                </button>
            </div>

            <mt-card v-if="loading || total > 0" class="lp-check-profile-list__card">
                <sw-entity-listing
                    identifier="lp-check-profile-list"
                    :full-page="false"
                    :is-loading="loading"
                    :columns="columns"
                    :repository="repository"
                    :items="items"
                    :criteria-limit="limit"
                    :disable-data-fetching="true"
                    :allow-inline-edit="false"
                    :allow-edit="false"
                    :allow-delete="false"
                    :show-selection="false"
                    @page-change="onPageChange"
                >
                    <template #column-name="{ item }">
                        <div class="ldd-namecell lp-check-profile-list__name">
                            <span class="ldd-sicon" :class="{ 'is--off': item.active === false }"><mt-icon name="regular-check-square" size="16px" /></span>
                            <span>
                                <a href="#" :title="item.name" @click.prevent="openEdit(item)">{{ item.name }}</a>
                                <small v-if="item.isDefault">{{ $tc('ld-proba.profiles.defaultLabel') }}</small>
                                <small v-else-if="item.description" :title="item.description">{{ item.description }}</small>
                            </span>
                        </div>
                    </template>
                    <template #column-assignment="{ item }">
                        <span v-if="item.isDefault" class="ldd-muted">{{ $tc('ld-proba.profiles.assignment.all') }}</span>
                        <div v-else class="lp-check-profile-list__assignment">
                            <ldd-chip v-if="item.calculationId" color="c1" icon="regular-products" :label="nameOf('calculation', item.calculationId)" :title="nameOf('calculation', item.calculationId)" />
                            <ldd-chip v-if="item.materialId" color="c2" icon="regular-layer-group" :label="nameOf('material', item.materialId)" :title="nameOf('material', item.materialId)" />
                            <ldd-chip v-if="item.checkOption" color="c3" icon="regular-check-circle" :label="$tc('ld-proba.queue.checkOption.' + item.checkOption)" />
                            <ldd-status v-if="!item.calculationId && !item.materialId && !item.checkOption" state="warn" :label="$tc('ld-proba.profiles.assignment.none')" />
                        </div>
                    </template>
                    <template #column-values="{ item }">
                        <div class="lp-check-profile-list__valuescell">
                            <span class="lp-check-profile-list__values" :title="valuesLine(item)">{{ valuesLine(item) }}</span>
                            <ldd-chip v-if="item.alwaysManual" color="c4" icon="regular-eye" :label="$tc('ld-proba.profiles.field.alwaysManual')" />
                        </div>
                    </template>
                    <template #column-active="{ item }">
                        <ldd-status
                            :state="item.active === false ? 'off' : 'ok'"
                            :label="$tc(item.active === false ? 'ld-proba.profiles.status.inactive' : 'ld-proba.profiles.status.active')"
                        />
                    </template>
                    <template #actions="{ item }">
                        <sw-context-menu-item @click="openEdit(item)">
                            {{ $tc(canEdit ? 'global.default.edit' : 'global.default.view') }}
                        </sw-context-menu-item>
                        <sw-context-menu-item
                            v-tooltip="{ message: disabledReason(item), disabled: canChange(item), showOnDisabledElements: true }"
                            :disabled="!canChange(item) || undefined"
                            @click="setActive(item, item.active === false)"
                        >
                            {{ $tc(item.active === false ? 'ld-proba.profiles.activate' : 'ld-proba.profiles.deactivate') }}
                        </sw-context-menu-item>
                        <sw-context-menu-divider />
                        <sw-context-menu-item
                            v-tooltip="{ message: disabledReason(item), disabled: canChange(item), showOnDisabledElements: true }"
                            variant="danger"
                            :disabled="!canChange(item) || undefined"
                            @click="deleteItem = item"
                        >
                            {{ $tc('global.default.delete') }}
                        </sw-context-menu-item>
                    </template>
                </sw-entity-listing>
            </mt-card>

            <sw-empty-state
                v-else-if="term"
                :title="$tc('ld-proba.profiles.noResultsTitle')"
                :subline="$tc('ld-proba.profiles.noResultsSubline', { term }, 0)"
                icon="regular-search"
                :absolute="false"
            />
            <sw-empty-state
                v-else-if="filter !== 'all'"
                :title="$tc('ld-proba.profiles.emptyFilterTitle')"
                :subline="$tc('ld-proba.profiles.emptyFilterSubline')"
                icon="regular-filter"
                :absolute="false"
            />
            <sw-empty-state
                v-else
                :title="$tc('ld-proba.profiles.emptyTitle')"
                :subline="$tc('ld-proba.profiles.emptySubline')"
                icon="regular-check-square"
                :absolute="false"
            >
                <template #actions>
                    <mt-button variant="primary" :disabled="!canEdit || undefined" @click="openCreate">
                        {{ $tc('ld-proba.profiles.buttonAdd') }}
                    </mt-button>
                </template>
            </sw-empty-state>
        </div>

        <!-- sw-modal hängt sich an body; die v-if-Hülle hält den Platzhalter in der Seite (sonst scheitert das erneute Öffnen) -->
        <div v-if="showModal" class="lp-check-profile-list__modal">
            <lp-check-profile-modal
                :profile-id="editId"
                @close="showModal = false"
                @saved="onSaved"
            />
        </div>

        <div v-if="deleteItem" class="lp-check-profile-list__modal">
            <sw-modal
                :title="$tc('ld-proba.profiles.delete.title')"
                variant="small"
                @modal-close="deleteItem = null"
            >
                <p>{{ $tc('ld-proba.profiles.delete.text', { name: deleteItem.name }, 0) }}</p>
                <template #modal-footer>
                    <mt-button variant="secondary" size="small" @click="deleteItem = null">{{ $tc('global.default.cancel') }}</mt-button>
                    <mt-button v-if="deleteItem.active !== false" variant="secondary" size="small" :disabled="working" @click="setActive(deleteItem, false)">
                        {{ $tc('ld-proba.profiles.delete.deactivateInstead') }}
                    </mt-button>
                    <mt-button variant="critical" size="small" :is-loading="working" :disabled="working" @click="confirmDelete">
                        {{ $tc('ld-proba.profiles.delete.confirm') }}
                    </mt-button>
                </template>
            </sw-modal>
        </div>
        </template>
    </template>
</sw-page>`,

    inject: ['acl'],

    mixins: [Shopware.Mixin.getByName('ldd-design'), Shopware.Mixin.getByName('notification'), Shopware.Mixin.getByName('ldd-page-title')],

    data() {
        return {
            items: null,
            total: 0,
            loading: true,
            page: 1,
            limit: LIMIT,
            term: '',
            filter: 'all',
            counts: { all: null, active: null, inactive: null },
            names: { calculation: {}, material: {} },
            showModal: false,
            editId: null,
            deleteItem: null,
            working: false,
        };
    },

    metaInfo() {
        return { title: this.$tc('ld-proba.profiles.title') };
    },

    computed: {
        repository() {
            return profileRepository();
        },

        canEdit() {
            return this.acl.can('ld_proba.admin');
        },

        /** F3: ohne „Einrichtung ansehen“ nur die Hinweiszeile (kein Laden) */
        canView() {
            // auch das Leserecht prüfen: Rollen mit dem Schlüssel allein liefen sonst in einen 403
            return this.acl.can('ld_proba.setup_view') && this.acl.can('ld_proba_check_profile:read');
        },

        /** Spalten in Prozent (Tabelle mit table-layout: fixed): passt sich jeder Kartenbreite an, Texte kürzen sich */
        columns() {
            return [
                { property: 'name', label: this.$tc('ld-proba.profiles.field.name'), primary: true, sortable: false, width: '30%' },
                { property: 'assignment', label: this.$tc('ld-proba.profiles.column.assignment'), sortable: false, width: '20%' },
                { property: 'values', label: this.$tc('ld-proba.profiles.column.values'), sortable: false, width: '20%' },
                { property: 'active', label: this.$tc('ld-proba.profiles.field.active'), sortable: false },
            ];
        },

        filterItems() {
            return ['all', 'active', 'inactive'].map((name) => ({
                name,
                label: this.$tc('ld-proba.profiles.filter.' + name),
                count: this.counts[name],
            }));
        },
    },

    created() {
        if (this.canView) {
            this.load();
        }
    },

    methods: {
        baseCriteria(page, limit) {
            const criteria = new Criteria(page, limit);
            if (this.term) {
                criteria.addFilter(Criteria.multi('OR', [
                    Criteria.contains('name', this.term),
                    Criteria.contains('description', this.term),
                ]));
            }

            return criteria;
        },

        async load() {
            this.loading = true;
            try {
                const criteria = this.baseCriteria(this.page, this.limit);
                if (this.filter !== 'all') {
                    criteria.addFilter(Criteria.equals('active', this.filter === 'active'));
                }
                criteria.addSorting(Criteria.sort('isDefault', 'DESC'));
                criteria.addSorting(Criteria.sort('name', 'ASC'));
                criteria.setTotalCountMode(1);
                const [result] = await Promise.all([
                    this.repository.search(criteria, Shopware.Context.api),
                    this.loadCounts(),
                ]);
                const [calculation, material] = await Promise.all([
                    mensuraNames('calculation', result.map((item) => item.calculationId)),
                    mensuraNames('material', result.map((item) => item.materialId)),
                ]);
                this.names = { calculation, material };
                this.items = result;
                this.total = result.total;
            } catch {
                this.createNotificationError({ message: this.$tc('ld-proba.profiles.loadError') });
            } finally {
                this.loading = false;
            }
        },

        async loadCounts() {
            const count = async (active) => {
                const criteria = this.baseCriteria(1, 1);
                criteria.addFilter(Criteria.equals('active', active));
                criteria.setTotalCountMode(1);

                return (await this.repository.searchIds(criteria, Shopware.Context.api)).total;
            };
            const [active, inactive] = await Promise.all([count(true), count(false)]);
            this.counts = { all: active + inactive, active, inactive };
        },

        /** Bezeichnung aus Mensura, sonst gekürzte ID */
        nameOf(kind, id) {
            return this.names[kind][id] || `${this.$tc('ld-proba.profiles.field.' + kind)} ${id.slice(0, 8)}…`;
        },

        valuesLine(item) {
            const parts = [];
            const mm = (value) => String(value).replace('.', ',');
            if (item.bleedMm != null) {
                parts.push(this.$tc('ld-proba.profiles.values.bleed', { value: mm(item.bleedMm) }, 0));
            }
            if (item.safetyMm != null) {
                parts.push(this.$tc('ld-proba.profiles.values.safety', { value: mm(item.safetyMm) }, 0));
            }
            if (item.minDpi != null || item.warnDpi != null) {
                parts.push(this.$tc('ld-proba.profiles.values.dpi', { min: item.minDpi ?? '–', warn: item.warnDpi ?? '–' }, 0));
            }

            const rules = Object.keys(item.rules || {}).length;
            if (rules) {
                parts.push(this.$tc('ld-proba.profiles.values.rules', { count: rules }, rules));
            }
            const items = normalizeManualItems(item.manualItems).length;
            if (items) {
                parts.push(this.$tc('ld-proba.profiles.values.items', { count: items }, items));
            }
            return parts.length ? parts.join(' · ') : this.$tc('ld-proba.profiles.values.inherit');
        },

        canChange(item) {
            return this.canEdit && !item.isDefault;
        },

        disabledReason(item) {
            return this.canEdit ? this.$tc('ld-proba.profiles.defaultLocked') : this.$tc('sw-privileges.tooltip.warning');
        },

        onSearch(term) {
            this.term = (term || '').trim();
            this.page = 1;
            this.load();
        },

        setFilter(name) {
            this.filter = name;
            this.page = 1;
            this.load();
        },

        onPageChange({ page, limit }) {
            this.page = page;
            this.limit = limit;
            this.load();
        },

        openCreate() {
            this.editId = null;
            this.showModal = true;
        },

        openEdit(item) {
            this.editId = item.id;
            this.showModal = true;
        },

        onSaved() {
            this.showModal = false;
            this.load();
        },

        async setActive(item, active) {
            if (item.isDefault) {
                return;
            }
            this.working = true;
            try {
                await this.repository.save(Object.assign(item, { active }), Shopware.Context.api);
                this.createNotificationSuccess({
                    message: this.$tc(active ? 'ld-proba.profiles.activated' : 'ld-proba.profiles.deactivated', { name: item.name }, 0),
                });
            } catch {
                this.createNotificationError({ message: this.$tc('ld-proba.profiles.saveError') });
            } finally {
                this.working = false;
                this.deleteItem = null;
                this.load();
            }
        },

        async confirmDelete() {
            const item = this.deleteItem;
            if (!item || item.isDefault) {
                return;
            }
            this.working = true;
            try {
                await this.repository.delete(item.id, Shopware.Context.api);
                this.createNotificationSuccess({ message: this.$tc('ld-proba.profiles.deleted', { name: item.name }, 0) });
            } catch {
                this.createNotificationError({ message: this.$tc('ld-proba.profiles.deleteError') });
            } finally {
                this.working = false;
                this.deleteItem = null;
                this.load();
            }
        },
    },
};
