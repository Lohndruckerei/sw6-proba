const e={template:`
<nav
    class="lp-tabs"
    :aria-label="ariaLabel"
>
    <button
        v-for="item in items"
        :key="item.name"
        type="button"
        class="lp-tabs__item"
        :class="{ 'is--active': item.name === active, 'is--warn': item.warn }"
        :aria-current="item.name === active ? 'page' : undefined"
        @click="$emit('select', item.name)"
    >
        <mt-icon
            class="lp-tabs__icon"
            :name="item.icon"
            size="16px"
        />
        <span class="lp-tabs__label">{{ item.label }}</span>
        <span
            v-if="item.count !== undefined && item.count !== null"
            class="lp-tabs__count"
        >
            {{ item.count }}
        </span>
        <span
            v-if="item.urgent"
            class="lp-tabs__urgent"
        >
            · {{ item.urgent }} {{ item.urgentLabel || $tc('lp-design.tabs.urgent') }}
        </span>
        <mt-icon
            v-if="item.warn"
            v-tooltip="item.warnText || ''"
            class="lp-tabs__warn"
            name="regular-exclamation-triangle"
            size="12px"
        />
    </button>
</nav>`,emits:["select"],props:{items:{type:Array,required:!0},active:{type:String,required:!0},ariaLabel:{type:String,required:!1,default:null}}};export{e as default};
