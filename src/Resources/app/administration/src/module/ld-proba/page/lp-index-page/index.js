import { openWorkspaceWindow } from '../../../../ld-admin-design/workspace';
import { CHECK_PROFILE_ROUTE, DEFAULT_AREA, MESSAGE_BLOCK_ROUTE, WORKSPACE_ROUTE } from '../../constants';

/**
 * Menüpunkt „Druckdaten (Proba)“ in der normalen Administration: erklärt den Arbeitsplatz und öffnet ihn
 * hier oder in einem eigenen Fenster (KONZEPT 3.6). Dazu die Einstellungen: Textbausteine (B8) und Prüfprofile (B9a, nur mit ld_proba.admin).
 */
export default {
    template: `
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

    mixins: [Shopware.Mixin.getByName('lp-design')],

    computed: {
        canProfiles() {
            return this.acl.can('ld_proba.admin');
        },
    },

    metaInfo() {
        return { title: this.$tc('ld-proba.general.mainMenuItem') };
    },

    methods: {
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
