import{o as a,D as e,W as t,M as n}from"./ld-proba-gu_iP8R9.js";const o={template:`
<sw-page class="lp-index-page" :class="lpDesignClass">
    <template #smart-bar-header>
        <h2>{{ $tc('ld-proba.general.mainMenuItem') }}</h2>
    </template>
    <template #smart-bar-actions>
        <lp-design-switch />
    </template>
    <template #content>
        <div class="lp-index-page__content">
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
        </div>
    </template>
</sw-page>`,mixins:[Shopware.Mixin.getByName("lp-design")],metaInfo(){return{title:this.$tc("ld-proba.general.mainMenuItem")}},methods:{openHere(){this.$router.push({name:t,params:{area:e}})},openBlocks(){this.$router.push({name:n})},openWindow(){a(t,{area:e})}}};export{o as default};
