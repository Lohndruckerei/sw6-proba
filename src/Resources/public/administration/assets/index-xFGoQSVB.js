/* empty css              */import{o as s,b as n}from"./message-blocks-DZiVZvrC.js";const{Criteria:a}=Shopware.Data,c=25,m={template:`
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
</sw-page>`,inject:["acl"],mixins:[Shopware.Mixin.getByName("ldd-design"),Shopware.Mixin.getByName("notification"),Shopware.Mixin.getByName("ldd-page-title")],data(){return{items:null,total:0,loading:!0,page:1,limit:c,term:"",filter:"all",counts:{all:null,active:null,inactive:null},showModal:!1,editId:null,deleteItem:null,deleteLastRule:null,deactivateItem:null,working:!1}},metaInfo(){return{title:this.$tc("ld-proba.blocks.title")}},computed:{repository(){return n()},canEdit(){return this.acl.can("ld_proba.admin")},canView(){return this.acl.can("ld_proba.setup_view")&&this.acl.can("ld_proba_message_block:read")},isSystemLanguage(){return Shopware.Context.api.languageId===Shopware.Context.api.systemLanguageId},canCreate(){return this.canEdit&&this.isSystemLanguage},addTooltip(){return this.canEdit?this.$tc("ld-proba.blocks.createOnlyDefaultLanguage"):this.$tc("sw-privileges.tooltip.warning")},columns(){return[{property:"name",label:this.$tc("ld-proba.blocks.field.name"),primary:!0,sortable:!1,width:"220px"},{property:"text",label:this.$tc("ld-proba.blocks.field.text"),sortable:!1,width:"280px"},{property:"ruleKey",label:this.$tc("ld-proba.blocks.field.ruleKey"),sortable:!1,width:"170px"},{property:"active",label:this.$tc("ld-proba.blocks.field.active"),sortable:!1,width:"110px"}]},filterItems(){return["all","active","inactive"].map(e=>({name:e,label:this.$tc("ld-proba.blocks.filter."+e),count:this.counts[e]}))}},created(){this.canView&&this.load()},methods:{baseCriteria(e,t){const l=new a(e,t);return this.term&&l.addFilter(a.multi("OR",[a.contains("name",this.term),a.contains("key",this.term),a.contains("ruleKey",this.term)])),l},async load(){this.loading=!0;try{const e=this.baseCriteria(this.page,this.limit);this.filter!=="all"&&e.addFilter(a.equals("active",this.filter==="active")),e.addSorting(a.sort("position","ASC")),e.addSorting(a.sort("key","ASC")),e.setTotalCountMode(1);const[t]=await Promise.all([this.repository.search(e,Shopware.Context.api),this.loadCounts()]);this.items=t,this.total=t.total}catch{this.createNotificationError({message:this.$tc("ld-proba.blocks.loadError")})}finally{this.loading=!1}},async loadCounts(){const e=async o=>{const i=this.baseCriteria(1,1);return i.addFilter(a.equals("active",o)),i.setTotalCountMode(1),(await this.repository.searchIds(i,Shopware.Context.api)).total},[t,l]=await Promise.all([e(!0),e(!1)]);this.counts={all:t+l,active:t,inactive:l}},onSearch(e){this.term=(e||"").trim(),this.page=1,this.load()},setFilter(e){this.filter=e,this.page=1,this.load()},onPageChange({page:e,limit:t}){this.page=e,this.limit=t,this.load()},onChangeLanguage(){this.load()},openEdit(e){this.editId=e.id,this.showModal=!0},onSaved(){this.showModal=!1,this.load()},async toggleActive(e){if(e.active===!1){await this.setActive(e,!0);return}if(e.ruleKey&&await s(e.ruleKey,e.id)===0){this.deactivateItem=e;return}await this.setActive(e,!1)},async setActive(e,t){var l;this.working=!0;try{await this.repository.save(Object.assign(e,{active:t}),Shopware.Context.api),this.createNotificationSuccess({message:this.$tc(t?"ld-proba.blocks.activated":"ld-proba.blocks.deactivated",{name:((l=e.translated)==null?void 0:l.name)||e.key},0)})}catch{this.createNotificationError({message:this.$tc("ld-proba.blocks.saveError")})}finally{this.working=!1,this.deactivateItem=null,this.deleteItem=null,this.load()}},async askDelete(e){this.deleteLastRule=e.active!==!1&&e.ruleKey&&await s(e.ruleKey,e.id)===0?e.ruleKey:null,this.deleteItem=e},deactivateInstead(){this.setActive(this.deleteItem,!1)},async confirmDelete(){var t;const e=this.deleteItem;this.working=!0;try{await this.repository.delete(e.id,Shopware.Context.api),this.createNotificationSuccess({message:this.$tc("ld-proba.blocks.deleted",{name:((t=e.translated)==null?void 0:t.name)||e.key},0)})}catch{this.createNotificationError({message:this.$tc("ld-proba.blocks.deleteError")})}finally{this.working=!1,this.deleteItem=null,this.load()}}}};export{m as default};
