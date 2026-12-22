// Stile von Proba erst mit den Proba-Seiten laden (eigene CSS-Datei beim Nachladen); fremde Admin-Seiten bleiben schlank.
import '../../proba.scss';
import { blockRepository, otherActiveForRule } from '../../message-blocks';

const { Criteria } = Shopware.Data;
const LIMIT = 25;

/**
 * Textbausteine pflegen (B8, KONZEPT 3.6): Liste mit Filter Alle · Aktiv · Inaktiv, Suche, Sprachumschalter;
 * Anlegen, Bearbeiten, Aktivieren/Deaktivieren und Löschen mit ld_proba.admin, sonst nur lesen.
 *
 * Der Dialog „Fehlermeldung senden“ zeigt nur aktive Bausteine (nach Position) und wählt die mit passender Regel
 * vor. Löschen fragt nach und warnt, wenn es der letzte aktive Baustein zu einer Regel ist; Deaktivieren ebenso.
 *
 * Die Liste steht in einer Karte: deshalb `:full-page="false"`. Mit der Vorgabe (full-page = position: absolute)
 * hat das Raster in der Karte die Höhe 0, die Zeilen sind unsichtbar und der Tab friert beim Neuzeichnen ein.
 */
export default {
    template: `
<sw-page class="lp-message-block-list" :class="lddDesignClass">
    <template #search-bar>
        <sw-search-bar
            initial-search-type="ld_proba_message_block"
            :placeholder="$tc('ld-proba.blocks.searchPlaceholder')"
            :initial-search="term"
            @search="onSearch"
        />
    </template>

    <template #smart-bar-header>
        <h2>{{ $tc('ld-proba.blocks.title') }} <span v-if="counts.all !== null" class="ldd-muted">({{ counts.all }})</span></h2>
    </template>

    <template #language-switch>
        <sw-language-switch @on-change="onChangeLanguage" />
    </template>

    <template #smart-bar-actions>
        <ldd-design-switch />
        <mt-button v-if="canView" variant="secondary" @click="$router.push({ name: 'ld.proba.checkProfiles' })">
            {{ $tc('ld-proba.profiles.title') }}
        </mt-button>
        <mt-button
            v-tooltip.bottom="{ message: addTooltip, disabled: canCreate, showOnDisabledElements: true }"
            variant="primary"
            :disabled="!canCreate || undefined"
            @click="editId = null; showModal = true"
        >
            <mt-icon name="regular-plus-xs" size="16px" />
            {{ $tc('ld-proba.blocks.buttonAdd') }}
        </mt-button>
    </template>

    <template #content>
        <ldd-view-note v-if="!canView" :who="$tc('ld-proba.viewNote.admins')" :action="$tc('ld-proba.viewNote.blocks')" />
        <template v-else>
        <div class="lp-message-block-list__content">
            <ldd-view-note v-if="!canEdit" :station="$tc('ld-proba.blocks.title')" :who="$tc('ld-proba.viewNote.admins')" />
            <ldd-info-card name="message-blocks" :title="$tc('ld-proba.blocks.infoTitle')">
                {{ $tc('ld-proba.blocks.info') }}
            </ldd-info-card>

            <div class="ldd-filters" role="group" :aria-label="$tc('ld-proba.blocks.filterLabel')">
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

            <mt-card v-if="loading || total > 0" class="lp-message-block-list__card">
                <sw-entity-listing
                    identifier="lp-message-block-list"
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
                        <div class="ldd-namecell">
                            <span class="ldd-sicon" :class="{ 'is--off': item.active === false }"><mt-icon name="regular-comments" size="16px" /></span>
                            <span>
                                <a href="#" :title="item.translated?.name || item.key" @click.prevent="openEdit(item)">{{ item.translated?.name || item.key }}</a>
                                <small>{{ item.key }} · {{ $tc('ld-proba.blocks.field.position') }} {{ item.position ?? 0 }}</small>
                            </span>
                        </div>
                    </template>
                    <template #column-text="{ item }">
                        <span class="lp-message-block-list__text">{{ item.translated?.text }}</span>
                    </template>
                    <template #column-ruleKey="{ item }">
                        <ldd-chip v-if="item.ruleKey" color="c1" icon="regular-search" :label="item.ruleKey" />
                        <span v-else class="ldd-muted">{{ $tc('ld-proba.blocks.noRule') }}</span>
                    </template>
                    <template #column-active="{ item }">
                        <ldd-status
                            :state="item.active === false ? 'off' : 'ok'"
                            :label="$tc(item.active === false ? 'ld-proba.blocks.status.inactive' : 'ld-proba.blocks.status.active')"
                        />
                    </template>
                    <template #actions="{ item }">
                        <sw-context-menu-item @click="openEdit(item)">
                            {{ $tc(canEdit ? 'global.default.edit' : 'global.default.view') }}
                        </sw-context-menu-item>
                        <sw-context-menu-item
                            v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canEdit, showOnDisabledElements: true }"
                            :disabled="!canEdit || undefined"
                            @click="toggleActive(item)"
                        >
                            {{ $tc(item.active === false ? 'ld-proba.blocks.activate' : 'ld-proba.blocks.deactivate') }}
                        </sw-context-menu-item>
                        <sw-context-menu-divider />
                        <sw-context-menu-item
                            v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canEdit, showOnDisabledElements: true }"
                            variant="danger"
                            :disabled="!canEdit || undefined"
                            @click="askDelete(item)"
                        >
                            {{ $tc('global.default.delete') }}
                        </sw-context-menu-item>
                    </template>
                </sw-entity-listing>
            </mt-card>

            <sw-empty-state
                v-else-if="term"
                :title="$tc('ld-proba.blocks.noResultsTitle')"
                :subline="$tc('ld-proba.blocks.noResultsSubline', { term }, 0)"
                icon="regular-search"
                :absolute="false"
            />
            <sw-empty-state
                v-else-if="filter !== 'all'"
                :title="$tc('ld-proba.blocks.emptyFilterTitle')"
                :subline="$tc('ld-proba.blocks.emptyFilterSubline')"
                icon="regular-filter"
                :absolute="false"
            />
            <sw-empty-state
                v-else
                :title="$tc('ld-proba.blocks.emptyTitle')"
                :subline="$tc('ld-proba.blocks.emptySubline')"
                icon="regular-comments"
                :absolute="false"
            >
                <template #actions>
                    <mt-button variant="primary" :disabled="!canCreate || undefined" @click="editId = null; showModal = true">
                        {{ $tc('ld-proba.blocks.buttonAdd') }}
                    </mt-button>
                </template>
            </sw-empty-state>
        </div>

        <!-- sw-modal hängt sich an body; die v-if-Hülle hält den Platzhalter in der Seite (sonst scheitert das erneute Öffnen) -->
        <div v-if="showModal" class="lp-message-block-list__modal">
            <lp-message-block-modal
                :block-id="editId"
                @close="showModal = false"
                @saved="onSaved"
            />
        </div>

        <div v-if="deleteItem" class="lp-message-block-list__modal">
            <sw-modal
                :title="$tc('ld-proba.blocks.delete.title')"
                variant="small"
                @modal-close="deleteItem = null"
            >
                <p>{{ $tc('ld-proba.blocks.delete.text', { name: deleteItem.translated?.name || deleteItem.key }, 0) }}</p>
                <mt-banner v-if="deleteLastRule" variant="attention" class="lp-message-block-list__warning">
                    {{ $tc('ld-proba.blocks.lastForRuleDelete', { rule: deleteLastRule }, 0) }}
                </mt-banner>
                <template #modal-footer>
                    <mt-button variant="secondary" size="small" @click="deleteItem = null">{{ $tc('global.default.cancel') }}</mt-button>
                    <mt-button v-if="deleteItem.active !== false" variant="secondary" size="small" :disabled="working" @click="deactivateInstead">
                        {{ $tc('ld-proba.blocks.delete.deactivateInstead') }}
                    </mt-button>
                    <mt-button variant="critical" size="small" :is-loading="working" :disabled="working" @click="confirmDelete">
                        {{ $tc('ld-proba.blocks.delete.confirm') }}
                    </mt-button>
                </template>
            </sw-modal>
        </div>

        <div v-if="deactivateItem" class="lp-message-block-list__modal">
            <sw-modal
                :title="$tc('ld-proba.blocks.deactivateTitle')"
                variant="small"
                @modal-close="deactivateItem = null"
            >
                <mt-banner variant="attention">
                    {{ $tc('ld-proba.blocks.lastForRuleSave', { rule: deactivateItem.ruleKey }, 0) }}
                </mt-banner>
                <template #modal-footer>
                    <mt-button variant="secondary" size="small" @click="deactivateItem = null">{{ $tc('global.default.cancel') }}</mt-button>
                    <mt-button variant="primary" size="small" :is-loading="working" :disabled="working" @click="setActive(deactivateItem, false)">
                        {{ $tc('ld-proba.blocks.deactivate') }}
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
            showModal: false,
            editId: null,
            deleteItem: null,
            deleteLastRule: null,
            deactivateItem: null,
            working: false,
        };
    },

    metaInfo() {
        return { title: this.$tc('ld-proba.blocks.title') };
    },

    computed: {
        repository() {
            return blockRepository();
        },

        canEdit() {
            return this.acl.can('ld_proba.admin');
        },

        /** F3: ohne „Einrichtung ansehen“ nur die Hinweiszeile (kein Laden) */
        canView() {
            // auch das Leserecht prüfen: Rollen mit dem Schlüssel allein liefen sonst in einen 403
            return this.acl.can('ld_proba.setup_view') && this.acl.can('ld_proba_message_block:read');
        },

        isSystemLanguage() {
            return Shopware.Context.api.languageId === Shopware.Context.api.systemLanguageId;
        },

        /** Neue Bausteine nur mit Recht und in der Standardsprache (Übersetzungen danach über den Umschalter) */
        canCreate() {
            return this.canEdit && this.isSystemLanguage;
        },

        addTooltip() {
            return this.canEdit ? this.$tc('ld-proba.blocks.createOnlyDefaultLanguage') : this.$tc('sw-privileges.tooltip.warning');
        },

        columns() {
            return [
                { property: 'name', label: this.$tc('ld-proba.blocks.field.name'), primary: true, sortable: false, width: '220px' },
                { property: 'text', label: this.$tc('ld-proba.blocks.field.text'), sortable: false, width: '280px' },
                { property: 'ruleKey', label: this.$tc('ld-proba.blocks.field.ruleKey'), sortable: false, width: '170px' },
                { property: 'active', label: this.$tc('ld-proba.blocks.field.active'), sortable: false, width: '110px' },
            ];
        },

        filterItems() {
            return ['all', 'active', 'inactive'].map((name) => ({
                name,
                label: this.$tc('ld-proba.blocks.filter.' + name),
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
                    Criteria.contains('key', this.term),
                    Criteria.contains('ruleKey', this.term),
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
                criteria.addSorting(Criteria.sort('position', 'ASC'));
                criteria.addSorting(Criteria.sort('key', 'ASC'));
                criteria.setTotalCountMode(1);
                const [result] = await Promise.all([
                    this.repository.search(criteria, Shopware.Context.api),
                    this.loadCounts(),
                ]);
                this.items = result;
                this.total = result.total;
            } catch {
                this.createNotificationError({ message: this.$tc('ld-proba.blocks.loadError') });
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

        onChangeLanguage() {
            this.load();
        },

        openEdit(item) {
            this.editId = item.id;
            this.showModal = true;
        },

        onSaved() {
            this.showModal = false;
            this.load();
        },

        async toggleActive(item) {
            if (item.active === false) {
                await this.setActive(item, true);

                return;
            }
            if (item.ruleKey && (await otherActiveForRule(item.ruleKey, item.id)) === 0) {
                this.deactivateItem = item;

                return;
            }
            await this.setActive(item, false);
        },

        async setActive(item, active) {
            this.working = true;
            try {
                await this.repository.save(Object.assign(item, { active }), Shopware.Context.api);
                this.createNotificationSuccess({
                    message: this.$tc(active ? 'ld-proba.blocks.activated' : 'ld-proba.blocks.deactivated', { name: item.translated?.name || item.key }, 0),
                });
            } catch {
                this.createNotificationError({ message: this.$tc('ld-proba.blocks.saveError') });
            } finally {
                this.working = false;
                this.deactivateItem = null;
                this.deleteItem = null;
                this.load();
            }
        },

        async askDelete(item) {
            this.deleteLastRule = item.active !== false && item.ruleKey && (await otherActiveForRule(item.ruleKey, item.id)) === 0
                ? item.ruleKey
                : null;
            this.deleteItem = item;
        },

        deactivateInstead() {
            this.setActive(this.deleteItem, false);
        },

        async confirmDelete() {
            const item = this.deleteItem;
            this.working = true;
            try {
                await this.repository.delete(item.id, Shopware.Context.api);
                this.createNotificationSuccess({ message: this.$tc('ld-proba.blocks.deleted', { name: item.translated?.name || item.key }, 0) });
            } catch {
                this.createNotificationError({ message: this.$tc('ld-proba.blocks.deleteError') });
            } finally {
                this.working = false;
                this.deleteItem = null;
                this.load();
            }
        },
    },
};
