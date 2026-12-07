/* empty css              */import{o as l,D as o,W as n,M as p,l as c,k as d}from"./ld-proba-byKTECj7.js";import{p as u,a as m}from"./api-DQ2FKOtk.js";const h={template:`
<sw-page class="lp-index-page" :class="lpDesignClass">
    <template #smart-bar-header>
        <h2>{{ $tc('ld-proba.general.mainMenuItem') }}</h2>
    </template>
    <template #smart-bar-actions>
        <lp-design-switch />
    </template>
    <template #content>
        <div class="lp-index-page__content">
            <div v-if="canView" class="lp-header lp-index-page__header">
                <div class="lp-header__icon"><mt-icon name="regular-file-text" size="24px" /></div>
                <div class="lp-header__main">
                    <p class="lp-header__title">{{ $tc('ld-proba.workspace.title') }}</p>
                    <div class="lp-header__meta">
                        <span v-if="countsError" class="lp-index-page__error">{{ countsError }}</span>
                        <span v-else-if="!counts">{{ $tc('ld-proba.index.countsLoading') }}</span>
                        <span v-else>{{ dueLine }}</span>
                    </div>
                </div>
                <div v-if="counts" class="lp-header__stats">
                    <router-link
                        v-for="area in areaStats"
                        :key="area.name"
                        class="lp-header__stat lp-index-page__stat"
                        :class="{ 'is--warn': area.overdue > 0 }"
                        :to="{ name: workspaceRoute, params: { area: area.name } }"
                        :title="$t('ld-proba.index.openArea', { area: area.label })"
                    >
                        <span>{{ area.label }}</span><b>{{ area.total }}</b>
                    </router-link>
                </div>
            </div>
            <lp-info-card name="index" :title="$tc('ld-proba.index.infoTitle')">
                {{ $tc('ld-proba.index.info') }}
            </lp-info-card>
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
</sw-page>`,inject:["acl"],mixins:[Shopware.Mixin.getByName("lp-design"),Shopware.Mixin.getByName("lp-page-title")],data(){return{counts:null,countsError:null,workspaceRoute:n}},computed:{canView(){return this.acl.can("ld_proba.viewer")},areaStats(){var t;const a=((t=this.counts)==null?void 0:t.areas)||{};return d.filter(e=>a[e]).map(e=>({name:e,label:this.$tc(`ld-proba.workspace.areas.${e}.title`),total:a[e].total||0,overdue:a[e].overdue||0}))},dueLine(){var i;const a=Object.values(((i=this.counts)==null?void 0:i.areas)||{}),t=a.reduce((r,s)=>r+(s.overdue||0),0),e=a.reduce((r,s)=>r+(s.dueToday||0),0);return!t&&!e?this.$tc("ld-proba.index.nothingDue"):this.$t("ld-proba.index.dueLine",{overdue:t,dueToday:e})},canProfiles(){return this.acl.can("ld_proba.admin")}},metaInfo(){return{title:this.$tc("ld-proba.general.mainMenuItem")}},created(){this.canView&&this.loadCounts()},methods:{async loadCounts(){try{this.counts=await u.counts()}catch(a){this.countsError=m(a).detail||this.$tc("ld-proba.workspace.unknownError")}},openHere(){this.$router.push({name:n,params:{area:o}})},openProfiles(){this.$router.push({name:c})},openBlocks(){this.$router.push({name:p})},openWindow(){l(n,{area:o})}}};export{h as default};
