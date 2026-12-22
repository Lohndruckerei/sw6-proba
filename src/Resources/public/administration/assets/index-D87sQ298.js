/* empty css              */import{n,m as o,p as c}from"./check-profiles-B6BSg2_D.js";const{Criteria:a}=Shopware.Data,d=25,u={template:`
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
</sw-page>`,inject:["acl"],mixins:[Shopware.Mixin.getByName("ldd-design"),Shopware.Mixin.getByName("notification"),Shopware.Mixin.getByName("ldd-page-title")],data(){return{items:null,total:0,loading:!0,page:1,limit:d,term:"",filter:"all",counts:{all:null,active:null,inactive:null},names:{calculation:{},material:{}},showModal:!1,editId:null,deleteItem:null,working:!1}},metaInfo(){return{title:this.$tc("ld-proba.profiles.title")}},computed:{repository(){return c()},canEdit(){return this.acl.can("ld_proba.admin")},canView(){return this.acl.can("ld_proba.setup_view")&&this.acl.can("ld_proba_check_profile:read")},columns(){return[{property:"name",label:this.$tc("ld-proba.profiles.field.name"),primary:!0,sortable:!1,width:"30%"},{property:"assignment",label:this.$tc("ld-proba.profiles.column.assignment"),sortable:!1,width:"20%"},{property:"values",label:this.$tc("ld-proba.profiles.column.values"),sortable:!1,width:"20%"},{property:"active",label:this.$tc("ld-proba.profiles.field.active"),sortable:!1}]},filterItems(){return["all","active","inactive"].map(e=>({name:e,label:this.$tc("ld-proba.profiles.filter."+e),count:this.counts[e]}))}},created(){this.canView&&this.load()},methods:{baseCriteria(e,t){const i=new a(e,t);return this.term&&i.addFilter(a.multi("OR",[a.contains("name",this.term),a.contains("description",this.term)])),i},async load(){this.loading=!0;try{const e=this.baseCriteria(this.page,this.limit);this.filter!=="all"&&e.addFilter(a.equals("active",this.filter==="active")),e.addSorting(a.sort("isDefault","DESC")),e.addSorting(a.sort("name","ASC")),e.setTotalCountMode(1);const[t]=await Promise.all([this.repository.search(e,Shopware.Context.api),this.loadCounts()]),[i,s]=await Promise.all([o("calculation",t.map(l=>l.calculationId)),o("material",t.map(l=>l.materialId))]);this.names={calculation:i,material:s},this.items=t,this.total=t.total}catch{this.createNotificationError({message:this.$tc("ld-proba.profiles.loadError")})}finally{this.loading=!1}},async loadCounts(){const e=async s=>{const l=this.baseCriteria(1,1);return l.addFilter(a.equals("active",s)),l.setTotalCountMode(1),(await this.repository.searchIds(l,Shopware.Context.api)).total},[t,i]=await Promise.all([e(!0),e(!1)]);this.counts={all:t+i,active:t,inactive:i}},nameOf(e,t){return this.names[e][t]||`${this.$tc("ld-proba.profiles.field."+e)} ${t.slice(0,8)}…`},valuesLine(e){const t=[],i=r=>String(r).replace(".",",");e.bleedMm!=null&&t.push(this.$tc("ld-proba.profiles.values.bleed",{value:i(e.bleedMm)},0)),e.safetyMm!=null&&t.push(this.$tc("ld-proba.profiles.values.safety",{value:i(e.safetyMm)},0)),(e.minDpi!=null||e.warnDpi!=null)&&t.push(this.$tc("ld-proba.profiles.values.dpi",{min:e.minDpi??"–",warn:e.warnDpi??"–"},0));const s=Object.keys(e.rules||{}).length;s&&t.push(this.$tc("ld-proba.profiles.values.rules",{count:s},s));const l=n(e.manualItems).length;return l&&t.push(this.$tc("ld-proba.profiles.values.items",{count:l},l)),t.length?t.join(" · "):this.$tc("ld-proba.profiles.values.inherit")},canChange(e){return this.canEdit&&!e.isDefault},disabledReason(e){return this.canEdit?this.$tc("ld-proba.profiles.defaultLocked"):this.$tc("sw-privileges.tooltip.warning")},onSearch(e){this.term=(e||"").trim(),this.page=1,this.load()},setFilter(e){this.filter=e,this.page=1,this.load()},onPageChange({page:e,limit:t}){this.page=e,this.limit=t,this.load()},openCreate(){this.editId=null,this.showModal=!0},openEdit(e){this.editId=e.id,this.showModal=!0},onSaved(){this.showModal=!1,this.load()},async setActive(e,t){if(!e.isDefault){this.working=!0;try{await this.repository.save(Object.assign(e,{active:t}),Shopware.Context.api),this.createNotificationSuccess({message:this.$tc(t?"ld-proba.profiles.activated":"ld-proba.profiles.deactivated",{name:e.name},0)})}catch{this.createNotificationError({message:this.$tc("ld-proba.profiles.saveError")})}finally{this.working=!1,this.deleteItem=null,this.load()}}},async confirmDelete(){const e=this.deleteItem;if(!(!e||e.isDefault)){this.working=!0;try{await this.repository.delete(e.id,Shopware.Context.api),this.createNotificationSuccess({message:this.$tc("ld-proba.profiles.deleted",{name:e.name},0)})}catch{this.createNotificationError({message:this.$tc("ld-proba.profiles.deleteError")})}finally{this.working=!1,this.deleteItem=null,this.load()}}}}};export{u as default};
