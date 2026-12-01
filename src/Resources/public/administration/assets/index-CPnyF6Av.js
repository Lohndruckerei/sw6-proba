const r="ld-workspace-",n="popup=yes,width=1440,height=900";function o(){var t,a,s,i;const e=(a=(t=Shopware.Application).getApplicationRoot)==null?void 0:a.call(t);return e&&((i=(s=e.config)==null?void 0:s.globalProperties)==null?void 0:i.$router)||null}function l(e){return r+String(e).replace(/[^a-z0-9]+/gi,"-")}function c(){return typeof window.name=="string"&&window.name.startsWith(r)}function p(e,t={}){const a=o();if(!a)return null;const{href:s}=a.resolve({name:e,params:t}),i=window.open(s,l(e),n);return i==null||i.focus(),i}function u(){return window.ldAdminWorkspaces??null}const d={template:`
<div class="lp-workspace-frame" :class="lpDesignClass">
    <header class="lp-workspace-frame__bar">
        <slot name="brand">
            <a href="#" class="lp-workspace-frame__brand" @click.prevent="toHome">
                <mt-icon :name="icon" size="20px" />
                {{ title }}
            </a>
        </slot>

        <slot name="tabs">
            <lp-tabs
                v-if="areas.length > 1"
                class="lp-workspace-frame__tabs"
                :items="areas"
                :active="active || ''"
                :aria-label="$tc('lp-design.workspace.areasLabel')"
                @select="$emit('select', $event)"
            />
        </slot>

        <span class="lp-workspace-frame__spacer"></span>

        <slot name="actions" />

        <lp-design-switch v-if="designSwitch" />

        <nav
            v-if="others.length"
            class="lp-workspace-frame__switch"
            :aria-label="$tc('lp-design.workspace.switchLabel')"
        >
            <mt-button
                v-for="workspace in others"
                :key="workspace.route"
                variant="secondary"
                size="small"
                @click="switchTo(workspace)"
            >
                <mt-icon :name="workspace.icon" size="14px" />
                {{ $tc(workspace.title) }}
            </mt-button>
        </nav>

        <span v-if="userName" class="lp-workspace-frame__user">{{ userName }}</span>

        <mt-button
            v-if="!inWindow"
            v-tooltip="$tc('lp-design.workspace.openWindowHelp')"
            variant="secondary"
            size="small"
            @click="openWindow"
        >
            <mt-icon name="regular-external-link" size="14px" />
            {{ $tc('lp-design.workspace.openWindow') }}
        </mt-button>
        <mt-button v-if="showAdministration" variant="secondary" size="small" @click="toAdministration">
            {{ $tc('lp-design.workspace.toAdministration') }}
        </mt-button>
        <mt-button variant="secondary" size="small" @click="logout">
            {{ $tc('lp-design.workspace.logout') }}
        </mt-button>
    </header>

    <main class="lp-workspace-frame__main">
        <template v-if="fileTitle !== null">
            <mt-button class="lp-workspace-frame__back" variant="secondary" @click="$emit('close-file')">
                <mt-icon name="regular-chevron-left-xs" size="12px" />
                {{ backLabel || $tc('lp-design.workspace.back') }}
            </mt-button>
            <div class="lp-workspace-frame__head">
                <h1 class="lp-workspace-frame__heading">{{ fileTitle }}</h1>
                <slot name="heading-actions" />
            </div>
        </template>

        <template v-else-if="active">
            <div v-if="heading" class="lp-workspace-frame__head">
                <h1 class="lp-workspace-frame__heading">{{ heading }}</h1>
                <slot name="heading-actions" />
            </div>
            <lp-info-card
                v-if="info"
                :key="route + '.' + active"
                :name="'workspace-' + active"
                :title="heading || title"
            >
                {{ info }}
            </lp-info-card>
        </template>

        <mt-empty-state
            v-else-if="!areas.length"
            :headline="$tc('lp-design.workspace.noAreaTitle')"
            :description="$tc('lp-design.workspace.noAreaText')"
            icon="regular-lock"
        />

        <slot />
    </main>
</div>`,inject:["loginService"],mixins:[Shopware.Mixin.getByName("lp-design")],emits:["select","close-file"],props:{route:{type:String,required:!0},title:{type:String,required:!0},icon:{type:String,required:!1,default:"regular-clipboard"},areas:{type:Array,required:!1,default:()=>[]},active:{type:String,required:!1,default:null},heading:{type:String,required:!1,default:null},info:{type:String,required:!1,default:null},fileTitle:{type:String,required:!1,default:null},backLabel:{type:String,required:!1,default:null},adminRoute:{type:String,required:!1,default:null},designSwitch:{type:Boolean,required:!1,default:!0}},watch:{active(){this.scrollTop()},fileTitle(e,t){e===null!=(t===null)&&this.scrollTop()}},metaInfo(){return{title:this.title}},data(){return{inWindow:c()}},computed:{registry(){return u()},own(){var e;return((e=this.registry)==null?void 0:e.workspaces.find(t=>t.route===this.route))||null},others(){var e;return(((e=this.registry)==null?void 0:e.allowed())||[]).filter(t=>t.route!==this.route)},administrationRoute(){var e;return this.adminRoute||((e=this.own)==null?void 0:e.adminRoute)||null},showAdministration(){var e;return!!this.administrationRoute&&!((e=this.registry)!=null&&e.isWorkspaceOnly())},userName(){const e=Shopware.Store.get("session").currentUser;return e?`${e.firstName||""} ${e.lastName||""}`.trim()||e.username:""}},methods:{scrollTop(){var e,t;(t=(e=this.$el)==null?void 0:e.scrollTo)==null||t.call(e,{top:0})},toHome(){this.$router.push({name:this.route})},switchTo(e){this.$router.push({name:e.route})},openWindow(){p(this.$route.name||this.route,this.$route.params)},toAdministration(){this.$router.push({name:this.administrationRoute})},logout(){this.loginService.logout(),this.$router.push({name:"sw.login.index"})}}};export{d as default};
