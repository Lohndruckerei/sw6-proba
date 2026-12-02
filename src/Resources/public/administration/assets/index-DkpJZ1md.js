const r={template:`
<div class="lp-design-switch" role="group" :aria-label="$tc('lp-design.marker.title')">
    <button
        v-tooltip.bottom="{ message: $tc('lp-design.marker.toggleTitle'), appearance: 'light' }"
        type="button"
        class="lp-design-switch__option lp-design-switch__marker"
        :class="{ 'is--active': markerActive }"
        :aria-pressed="markerActive ? 'true' : 'false'"
        @click="toggleMarker"
    >
        {{ $tc('lp-design.marker.toggle') }}
    </button>
</div>`,data(){var e;return{markerActive:((e=window.ldAdminMarker)==null?void 0:e.active)??!1,markerOff:null}},created(){var e;this.markerOff=((e=window.ldAdminMarker)==null?void 0:e.onChange(t=>{this.markerActive=t}))??null},unmounted(){var e;(e=this.markerOff)==null||e.call(this)},methods:{toggleMarker(){var e;(e=window.ldAdminMarker)==null||e.toggle()}}};export{r as default};
