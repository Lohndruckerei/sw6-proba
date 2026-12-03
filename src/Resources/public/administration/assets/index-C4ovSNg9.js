import{o as s,b as n}from"./message-blocks-DZiVZvrC.js";const{Criteria:a}=Shopware.Data,r=25,d={template:`
<sw-page class="lp-message-block-list" :class="lpDesignClass">
    <template #search-bar>
        <sw-search-bar
            initial-search-type="ld_proba_message_block"
            :placeholder="$tc('ld-proba.blocks.searchPlaceholder')"
            :initial-search="term"
            @search="onSearch"
        />
    </template>

    <template #smart-bar-header>
        <h2>{{ $tc('ld-proba.blocks.title') }} <span v-if="counts.all !== null" class="lp-muted">({{ counts.all }})</span></h2>
    </template>

    <template #language-switch>
        <sw-language-switch @on-change="onChangeLanguage" />
    </template>

    <template #smart-bar-actions>
        <lp-design-switch />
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
        <div class="lp-message-block-list__content">
            <lp-info-card name="message-blocks" :title="$tc('ld-proba.blocks.infoTitle')">
                {{ $tc('ld-proba.blocks.info') }}
            </lp-info-card>

            <div class="lp-filters" role="group" :aria-label="$tc('ld-proba.blocks.filterLabel')">
                <button
                    v-for="item in filterItems"
                    :key="item.name"
                    type="button"
                    class="lp-filter"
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
                        <div class="lp-namecell">
                            <span class="lp-sicon" :class="{ 'is--off': item.active === false }"><mt-icon name="regular-comments" size="16px" /></span>
                            <span>
                                <a href="#" @click.prevent="openEdit(item)">{{ item.translated?.name || item.key }}</a>
                                <small>{{ item.key }} · {{ $tc('ld-proba.blocks.field.position') }} {{ item.position ?? 0 }}</small>
                            </span>
                        </div>
                    </template>
                    <template #column-text="{ item }">
                        <span class="lp-message-block-list__text">{{ item.translated?.text }}</span>
                    </template>
                    <template #column-ruleKey="{ item }">
                        <lp-chip v-if="item.ruleKey" color="c1" icon="regular-search" :label="item.ruleKey" />
                        <span v-else class="lp-muted">{{ $tc('ld-proba.blocks.noRule') }}</span>
                    </template>
                    <template #column-active="{ item }">
                        <lp-status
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

        <lp-message-block-modal
            v-if="showModal"
            :block-id="editId"
            @close="showModal = false"
            @saved="onSaved"
        />

        <sw-modal
            v-if="deleteItem"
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

        <sw-modal
            v-if="deactivateItem"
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
    </template>
</sw-page>`,inject:["acl"],mixins:[Shopware.Mixin.getByName("lp-design"),Shopware.Mixin.getByName("notification")],data(){return{items:null,total:0,loading:!0,page:1,limit:r,term:"",filter:"all",counts:{all:null,active:null,inactive:null},showModal:!1,editId:null,deleteItem:null,deleteLastRule:null,deactivateItem:null,working:!1}},metaInfo(){return{title:this.$tc("ld-proba.blocks.title")}},computed:{repository(){return n()},canEdit(){return this.acl.can("ld_proba.admin")},isSystemLanguage(){return Shopware.Context.api.languageId===Shopware.Context.api.systemLanguageId},canCreate(){return this.canEdit&&this.isSystemLanguage},addTooltip(){return this.canEdit?this.$tc("ld-proba.blocks.createOnlyDefaultLanguage"):this.$tc("sw-privileges.tooltip.warning")},columns(){return[{property:"name",label:this.$tc("ld-proba.blocks.field.name"),primary:!0,sortable:!1,width:"220px"},{property:"text",label:this.$tc("ld-proba.blocks.field.text"),sortable:!1,width:"280px"},{property:"ruleKey",label:this.$tc("ld-proba.blocks.field.ruleKey"),sortable:!1,width:"170px"},{property:"active",label:this.$tc("ld-proba.blocks.field.active"),sortable:!1,width:"110px"}]},filterItems(){return["all","active","inactive"].map(t=>({name:t,label:this.$tc("ld-proba.blocks.filter."+t),count:this.counts[t]}))}},created(){this.load()},methods:{baseCriteria(t,e){const l=new a(t,e);return this.term&&l.addFilter(a.multi("OR",[a.contains("name",this.term),a.contains("key",this.term),a.contains("ruleKey",this.term)])),l},async load(){this.loading=!0;try{const t=this.baseCriteria(this.page,this.limit);this.filter!=="all"&&t.addFilter(a.equals("active",this.filter==="active")),t.addSorting(a.sort("position","ASC")),t.addSorting(a.sort("key","ASC")),t.setTotalCountMode(1);const[e]=await Promise.all([this.repository.search(t,Shopware.Context.api),this.loadCounts()]);this.items=e,this.total=e.total}catch{this.createNotificationError({message:this.$tc("ld-proba.blocks.loadError")})}finally{this.loading=!1}},async loadCounts(){const t=async o=>{const i=this.baseCriteria(1,1);return i.addFilter(a.equals("active",o)),i.setTotalCountMode(1),(await this.repository.searchIds(i,Shopware.Context.api)).total},[e,l]=await Promise.all([t(!0),t(!1)]);this.counts={all:e+l,active:e,inactive:l}},onSearch(t){this.term=(t||"").trim(),this.page=1,this.load()},setFilter(t){this.filter=t,this.page=1,this.load()},onPageChange({page:t,limit:e}){this.page=t,this.limit=e,this.load()},onChangeLanguage(){this.load()},openEdit(t){this.editId=t.id,this.showModal=!0},onSaved(){this.showModal=!1,this.load()},async toggleActive(t){if(t.active===!1){await this.setActive(t,!0);return}if(t.ruleKey&&await s(t.ruleKey,t.id)===0){this.deactivateItem=t;return}await this.setActive(t,!1)},async setActive(t,e){var l;this.working=!0;try{await this.repository.save(Object.assign(t,{active:e}),Shopware.Context.api),this.createNotificationSuccess({message:this.$tc(e?"ld-proba.blocks.activated":"ld-proba.blocks.deactivated",{name:((l=t.translated)==null?void 0:l.name)||t.key},0)})}catch{this.createNotificationError({message:this.$tc("ld-proba.blocks.saveError")})}finally{this.working=!1,this.deactivateItem=null,this.deleteItem=null,this.load()}},async askDelete(t){this.deleteLastRule=t.active!==!1&&t.ruleKey&&await s(t.ruleKey,t.id)===0?t.ruleKey:null,this.deleteItem=t},deactivateInstead(){this.setActive(this.deleteItem,!1)},async confirmDelete(){var e;const t=this.deleteItem;this.working=!0;try{await this.repository.delete(t.id,Shopware.Context.api),this.createNotificationSuccess({message:this.$tc("ld-proba.blocks.deleted",{name:((e=t.translated)==null?void 0:e.name)||t.key},0)})}catch{this.createNotificationError({message:this.$tc("ld-proba.blocks.deleteError")})}finally{this.working=!1,this.deleteItem=null,this.load()}}}};export{d as default};
