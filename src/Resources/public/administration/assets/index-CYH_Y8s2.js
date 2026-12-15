import{J as s,R as n}from"./ld-proba-BrzvfNEO.js";import{k as c,b as r,o as d,a as b}from"./message-blocks-DZiVZvrC.js";const p={template:`
<sw-modal
    class="lp-message-block-modal"
    :class="lddDesignClass"
    :title="$tc(isNew ? 'ld-proba.blocks.modal.titleCreate' : 'ld-proba.blocks.modal.titleEdit')"
    variant="default"
    @modal-close="$emit('close')"
>
    <mt-loader v-if="!block" />
    <template v-else>
        <mt-banner v-if="!isSystemLanguage" variant="info">{{ $tc('ld-proba.blocks.modal.languageHint') }}</mt-banner>

        <mt-text-field
            v-model="block.name"
            :label="$tc('ld-proba.blocks.field.name')"
            :help-text="$tc('ld-proba.blocks.field.nameHelp')"
            :placeholder="block.translated?.name || $tc('ld-proba.blocks.field.namePlaceholder')"
            :disabled="readOnly"
            :maxlength="255"
            required
            @update:model-value="onNameChange"
        />

        <mt-textarea
            v-model="block.text"
            :label="$tc('ld-proba.blocks.field.text')"
            :help-text="$tc('ld-proba.blocks.field.textHelp')"
            :placeholder="block.translated?.text || $tc('ld-proba.blocks.field.textPlaceholder')"
            :disabled="readOnly"
            :maxlength="5000"
            required
        />

        <div class="lp-message-block-modal__row">
            <mt-text-field
                :model-value="block.key"
                :label="$tc('ld-proba.blocks.field.key')"
                :help-text="$tc(isNew ? 'ld-proba.blocks.field.keyHelp' : 'ld-proba.blocks.field.keyFixedHelp')"
                :placeholder="$tc('ld-proba.blocks.field.keyPlaceholder')"
                :disabled="!isNew || readOnly"
                :error="keyError"
                :maxlength="64"
                required
                @update:model-value="onKeyChange"
            />

            <sw-single-select
                :value="block.ruleKey || ''"
                :options="ruleOptions"
                value-property="value"
                label-property="label"
                :label="$tc('ld-proba.blocks.field.ruleKey')"
                :help-text="$tc('ld-proba.blocks.field.ruleKeyHelp')"
                :disabled="readOnly"
                @update:value="onRuleChange"
            />
        </div>

        <div class="lp-message-block-modal__row">
            <mt-number-field
                :model-value="block.position"
                number-type="int"
                :min="0"
                :max="100000"
                :label="$tc('ld-proba.blocks.field.position')"
                :help-text="$tc('ld-proba.blocks.field.positionHelp')"
                :disabled="readOnly"
                @update:model-value="block.position = $event ?? 0"
            />

            <mt-switch
                :model-value="block.active !== false"
                :label="$tc('ld-proba.blocks.field.active')"
                :help-text="$tc('ld-proba.blocks.field.activeHelp')"
                :disabled="readOnly"
                @update:model-value="onActiveChange"
            />
        </div>

        <mt-banner v-if="lastForRule" variant="attention">
            {{ $tc('ld-proba.blocks.lastForRuleSave', { rule: lastForRule }, 0) }}
        </mt-banner>
        <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>
    </template>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button
            v-if="!readOnly"
            variant="primary"
            size="small"
            :disabled="!canSave || saving"
            :is-loading="saving"
            @click="save"
        >
            {{ $tc(lastForRule ? 'ld-proba.blocks.modal.saveAnyway' : 'ld-proba.blocks.modal.save') }}
        </mt-button>
    </template>
</sw-modal>`,inject:["acl"],mixins:[Shopware.Mixin.getByName("ldd-design"),Shopware.Mixin.getByName("notification")],emits:["close","saved"],props:{blockId:{type:String,required:!1,default:null}},data(){return{block:null,original:{active:!0,ruleKey:null},keyEdited:!1,keyError:null,lastForRule:null,saving:!1,error:null}},computed:{isNew(){return!this.blockId},readOnly(){return!this.acl.can("ld_proba.admin")},isSystemLanguage(){return Shopware.Context.api.languageId===Shopware.Context.api.systemLanguageId},ruleOptions(){var l;const e=[...n];return(l=this.block)!=null&&l.ruleKey&&!e.includes(this.block.ruleKey)&&e.push(this.block.ruleKey),[{value:"",label:this.$tc("ld-proba.blocks.noRule")},...e.map(t=>({value:t,label:t}))]},canSave(){var t,o;if(!this.block)return!1;const e=(this.block.name||((t=this.block.translated)==null?void 0:t.name)||"").trim(),l=(this.block.text||((o=this.block.translated)==null?void 0:o.text)||"").trim();return e!==""&&l!==""&&s.test(this.block.key||"")}},async created(){const e=r();if(this.isNew){const l=e.create(Shopware.Context.api);l.active=!0,l.position=100,l.ruleKey=null,this.block=l;return}try{this.block=await e.get(this.blockId,Shopware.Context.api),this.original={active:this.block.active!==!1,ruleKey:this.block.ruleKey||null}}catch{this.error=this.$tc("ld-proba.blocks.loadError")}},methods:{onNameChange(e){this.isNew&&!this.keyEdited&&(this.block.key=b(e))},onKeyChange(e){this.keyEdited=!0,this.block.key=String(e||"").trim().toLowerCase(),this.keyError=null},onRuleChange(e){this.block.ruleKey=e||null,this.lastForRule=null},onActiveChange(e){this.block.active=e,this.lastForRule=null},async removesLastForRule(){const e=this.original.ruleKey;return this.isNew||!e||!this.original.active||this.block.active!==!1&&(this.block.ruleKey||null)===e?null:await d(e,this.blockId)===0?e:null},async save(){var e,l,t,o;this.saving=!0,this.error=null;try{if(!s.test(this.block.key||"")){this.keyError={detail:this.$tc("ld-proba.blocks.keyInvalid")};return}if(this.isNew&&await c(this.block.key,null)){this.keyError={detail:this.$tc("ld-proba.blocks.keyTaken")};return}if(!this.lastForRule){const a=await this.removesLastForRule();if(a){this.lastForRule=a;return}}await r().save(this.block,Shopware.Context.api),this.createNotificationSuccess({message:this.$tc("ld-proba.blocks.saved",{name:this.block.name||((e=this.block.translated)==null?void 0:e.name)},0)}),this.$emit("saved")}catch(a){const i=(o=(t=(l=a==null?void 0:a.response)==null?void 0:l.data)==null?void 0:t.errors)==null?void 0:o[0];this.error=(i==null?void 0:i.detail)||this.$tc("ld-proba.blocks.saveError")}finally{this.saving=!1}}}};export{p as default};
