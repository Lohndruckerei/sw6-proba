import{b as m}from"./ld-proba-DH2LR5Of.js";import{p as s,h as p,s as u,R as o,a as h,d as b,D as v,b as c,M as n,c as f}from"./check-profiles-Cbc3Fwn1.js";const g={template:`
<sw-modal
    class="lp-check-profile-modal"
    :class="lpDesignClass"
    :title="$tc(isNew ? 'ld-proba.profiles.modal.titleCreate' : 'ld-proba.profiles.modal.titleEdit')"
    variant="large"
    @modal-close="$emit('close')"
>
    <mt-loader v-if="!profile" />
    <template v-else>
        <mt-banner v-if="profile.isDefault" variant="info">{{ $tc('ld-proba.profiles.modal.defaultHint') }}</mt-banner>

        <h3 class="lp-check-profile-modal__section">{{ $tc('ld-proba.profiles.modal.sectionBase') }}</h3>
        <mt-text-field
            v-model="profile.name"
            :label="$tc('ld-proba.profiles.field.name')"
            :help-text="$tc('ld-proba.profiles.field.nameHelp')"
            :placeholder="$tc('ld-proba.profiles.field.namePlaceholder')"
            :disabled="readOnly"
            :maxlength="255"
            required
        />
        <mt-textarea
            v-model="profile.description"
            :label="$tc('ld-proba.profiles.field.description')"
            :help-text="$tc('ld-proba.profiles.field.descriptionHelp')"
            :placeholder="$tc('ld-proba.profiles.field.descriptionPlaceholder')"
            :disabled="readOnly"
        />
        <mt-switch
            :model-value="profile.active !== false"
            :label="$tc('ld-proba.profiles.field.active')"
            :help-text="$tc(profile.isDefault ? 'ld-proba.profiles.field.activeDefaultHelp' : 'ld-proba.profiles.field.activeHelp')"
            :disabled="readOnly || profile.isDefault"
            @update:model-value="setValue('active', $event)"
        />

        <h3 class="lp-check-profile-modal__section">{{ $tc('ld-proba.profiles.modal.sectionAssignment') }}</h3>
        <p class="lp-muted">{{ $tc(profile.isDefault ? 'ld-proba.profiles.modal.assignmentDefault' : 'ld-proba.profiles.modal.assignmentIntro') }}</p>
        <div class="lp-check-profile-modal__row">
            <template v-for="kind in ['calculation', 'material']" :key="kind">
                <sw-entity-single-select
                    v-if="mensura[kind]"
                    :entity="entities[kind]"
                    :value="profile[kind + 'Id'] || null"
                    :criteria="criteria[kind]"
                    :label-callback="label"
                    :label="$tc('ld-proba.profiles.field.' + kind)"
                    :help-text="$tc('ld-proba.profiles.field.' + kind + 'Help')"
                    :placeholder="$tc('ld-proba.profiles.field.anyPlaceholder')"
                    :disabled="readOnly || profile.isDefault || !canReadMensura[kind]"
                    show-clearable-button
                    @update:value="setValue(kind + 'Id', $event || null)"
                />
                <mt-text-field
                    v-else
                    :model-value="profile[kind + 'Id'] || ''"
                    :label="$tc('ld-proba.profiles.field.' + kind)"
                    :help-text="$tc('ld-proba.profiles.field.' + kind + 'IdHelp')"
                    :hint="$tc('ld-proba.profiles.mensuraMissing')"
                    :placeholder="$tc('ld-proba.profiles.field.idPlaceholder')"
                    :disabled="readOnly || profile.isDefault"
                    :error="idErrors[kind]"
                    @update:model-value="setId(kind, $event)"
                />
            </template>
            <sw-single-select
                :value="profile.checkOption || ''"
                :options="checkOptions"
                value-property="value"
                label-property="label"
                :label="$tc('ld-proba.profiles.field.checkOption')"
                :help-text="$tc('ld-proba.profiles.field.checkOptionHelp')"
                :disabled="readOnly || profile.isDefault"
                @update:value="setValue('checkOption', $event || null)"
            />
        </div>

        <h3 class="lp-check-profile-modal__section">{{ $tc('ld-proba.profiles.modal.sectionValues') }}</h3>
        <p class="lp-muted">{{ $tc(profile.isDefault ? 'ld-proba.profiles.modal.valuesDefault' : 'ld-proba.profiles.modal.valuesIntro') }}</p>
        <div class="lp-check-profile-modal__row">
            <mt-number-field
                v-for="field in numberFields"
                :key="field.name"
                :model-value="profile[field.name] ?? null"
                :number-type="field.type"
                :step="field.step"
                :min="0"
                :max="field.max"
                :digits="field.type === 'float' ? 1 : 0"
                :label="$tc('ld-proba.profiles.field.' + field.name)"
                :help-text="$tc('ld-proba.profiles.field.' + field.name + 'Help')"
                :placeholder="inheritedPlaceholder(field.name)"
                :disabled="readOnly"
                @update:model-value="setValue(field.name, $event === '' || $event === undefined ? null : $event)"
            />
        </div>
        <mt-switch
            :model-value="!!profile.alwaysManual"
            :label="$tc('ld-proba.profiles.field.alwaysManual')"
            :help-text="$tc('ld-proba.profiles.field.alwaysManualHelp')"
            :disabled="readOnly"
            @update:model-value="setValue('alwaysManual', $event)"
        />
        <sw-multi-tag-select
            :value="profile.contourNames || []"
            :label="$tc('ld-proba.profiles.field.contourNames')"
            :help-text="$tc('ld-proba.profiles.field.contourNamesHelp')"
            :placeholder="$tc('ld-proba.profiles.field.contourNamesPlaceholder')"
            :disabled="readOnly"
            @update:value="setContourNames"
        />
        <p class="lp-muted lp-check-profile-modal__hint">
            {{ $tc('ld-proba.profiles.field.contourNamesInherited', { names: inheritedContourNames }, 0) }}
        </p>

        <mt-banner v-for="warning in warnings" :key="warning" variant="attention">{{ warning }}</mt-banner>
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
            {{ $tc(warnings.length ? 'ld-proba.profiles.modal.saveAnyway' : 'ld-proba.profiles.modal.save') }}
        </mt-button>
    </template>
</sw-modal>`,inject:["acl"],mixins:[Shopware.Mixin.getByName("lp-design"),Shopware.Mixin.getByName("notification")],emits:["close","saved"],props:{profileId:{type:String,required:!1,default:null}},data(){return{profile:null,standard:null,warnings:[],idErrors:{calculation:null,material:null},saving:!1,error:null}},computed:{isNew(){return!this.profileId},readOnly(){return!this.acl.can("ld_proba.admin")},entities(){return n},mensura(){return{calculation:f("calculation"),material:f("material")}},canReadMensura(){return{calculation:this.acl.can(`${n.calculation}:read`),material:this.acl.can(`${n.material}:read`)}},criteria(){return{calculation:c("calculation"),material:c("material")}},checkOptions(){return[{value:"",label:this.$tc("ld-proba.profiles.checkOption.any")},...m.map(e=>({value:e,label:this.$tc("ld-proba.queue.checkOption."+e)}))]},numberFields(){return[{name:"bleedMm",type:"float",step:.5,max:100},{name:"safetyMm",type:"float",step:.5,max:100},{name:"minDpi",type:"int",step:1,max:2400},{name:"warnDpi",type:"int",step:1,max:2400}]},inheritedContourNames(){var l,a;return(this.standard&&!((l=this.profile)!=null&&l.isDefault)&&((a=this.standard.contourNames)!=null&&a.length)?this.standard.contourNames:v).join(", ")},canSave(){return!!this.profile&&(this.profile.name||"").trim()!==""&&!this.idErrors.calculation&&!this.idErrors.material}},async created(){try{if(this.standard=await b(),this.isNew){const e=s().create(Shopware.Context.api);Object.assign(e,{active:!0,isDefault:!1,alwaysManual:!1,calculationId:null,materialId:null,checkOption:null,bleedMm:null,safetyMm:null,minDpi:null,warnDpi:null,contourNames:null}),this.profile=e;return}this.profile=await s().get(this.profileId,Shopware.Context.api)}catch{this.error=this.$tc("ld-proba.profiles.loadError")}},methods:{label(e){return h(e)},setValue(e,l){this.profile[e]=l,this.warnings=[]},setId(e,l){const a=String(l||"").trim().toLowerCase().replace(/-/g,"");this.idErrors[e]=a&&!/^[0-9a-f]{32}$/.test(a)?{detail:this.$tc("ld-proba.profiles.idInvalid")}:null,this.setValue(e+"Id",a||null)},setContourNames(e){const l=[...new Set((e||[]).map(a=>String(a).trim().toLowerCase()).filter(Boolean))];this.setValue("contourNames",l.length?l:null)},inheritedPlaceholder(e){var i,t,r;const l=!((i=this.profile)!=null&&i.isDefault)&&((t=this.standard)==null?void 0:t[e])!=null?this.standard[e]:o[e],a=(r=this.profile)!=null&&r.isDefault?"ld-proba.profiles.field.coreDefault":"ld-proba.profiles.field.inherited";return this.$tc(a,{value:l},0)},async collectWarnings(){var t,r;const e=[],l=this.profile;if(!l.isDefault&&!p(l)&&e.push(this.$tc("ld-proba.profiles.warn.noAssignment")),!l.isDefault&&l.active!==!1&&p(l)){const d=await u(l);d&&e.push(this.$tc("ld-proba.profiles.warn.sameAssignment",{name:d.name},0))}const a=l.minDpi??((t=this.standard)==null?void 0:t.minDpi)??o.minDpi,i=l.warnDpi??((r=this.standard)==null?void 0:r.warnDpi)??o.warnDpi;return i<a&&e.push(this.$tc("ld-proba.profiles.warn.dpiOrder",{warnDpi:i,minDpi:a},0)),e},async save(){var e,l,a;this.saving=!0,this.error=null;try{if(!this.warnings.length){const i=await this.collectWarnings();if(i.length){this.warnings=i;return}}this.profile.isDefault&&(this.profile.active=!0),await s().save(this.profile,Shopware.Context.api),this.createNotificationSuccess({message:this.$tc("ld-proba.profiles.saved",{name:this.profile.name},0)}),this.$emit("saved")}catch(i){const t=(a=(l=(e=i==null?void 0:i.response)==null?void 0:e.data)==null?void 0:l.errors)==null?void 0:a[0];this.error=(t==null?void 0:t.detail)||this.$tc("ld-proba.profiles.saveError")}finally{this.saving=!1}}}};export{g as default};
