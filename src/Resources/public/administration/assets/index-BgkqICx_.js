const i={question:"resume",customer_action:"resume"},a={template:`
<div class="lp-artwork-actions">
    <template v-for="action in actions" :key="action">
        <mt-button
            :variant="action === primary ? 'primary' : 'secondary'"
            size="small"
            :title="$tc('ld-proba.action.' + action + '.help')"
            @click="open = action"
        >
            <mt-icon :name="icons[action]" size="14px" />
            {{ $tc('ld-proba.action.' + action + '.button') }}
        </mt-button>
    </template>
    <span v-if="!actions.length" class="lp-muted">{{ $tc('ld-proba.action.none') }}</span>

    <lp-message-modal
        v-if="open === 'reject' || open === 'question'"
        :artwork="artwork"
        :mode="open"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
    <lp-note-modal
        v-if="open === 'note' || open === 'resume'"
        :artwork="artwork"
        :mode="open"
        @close="open = null"
        @done="finish"
        @conflict="fail"
    />
</div>`,mixins:[Shopware.Mixin.getByName("notification")],emits:["done","conflict"],props:{artwork:{type:Object,required:!0}},data(){return{open:null,icons:{resume:"regular-play",reject:"regular-times-circle",question:"regular-question-circle",note:"regular-file-text"}}},computed:{actions(){const t=this.artwork.allowedActions||[],e=["resume","reject","question","note"].filter(n=>t.includes(n)),o=this.primary;return o&&e.includes(o)?[o,...e.filter(n=>n!==o)]:e},primary(){return i[this.artwork.status]||null}},methods:{finish(t){const e=this.open;this.open=null,this.createNotificationSuccess({message:this.$tc("ld-proba.action."+e+".success")}),this.$emit("done",t)},fail(t){this.open=null,this.$emit("conflict",t)}}};export{a as default};
