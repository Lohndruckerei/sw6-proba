import{b as k}from"./ld-proba-Cv2sVy_4.js";import{p as o,h as $,s as D,R as n,I as w,a as O,d as x,D as N,b as g,M as d,c as y}from"./check-profiles-C2wLVe_p.js";const S={template:`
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

        <h3 class="lp-check-profile-modal__section">{{ $tc('ld-proba.profiles.modal.sectionRules') }}</h3>
        <p class="lp-muted">{{ $tc(profile.isDefault ? 'ld-proba.profiles.modal.rulesDefault' : 'ld-proba.profiles.modal.rulesIntro') }}</p>
        <lp-check-profile-rules
            :value="profile.rules || null"
            :inherited="profile.isDefault ? null : (standard?.rules || null)"
            :is-default="!!profile.isDefault"
            :disabled="readOnly"
            @update:value="setValue('rules', $event)"
        />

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
</sw-modal>`,inject:["acl"],mixins:[Shopware.Mixin.getByName("lp-design"),Shopware.Mixin.getByName("notification")],emits:["close","saved"],props:{profileId:{type:String,required:!1,default:null}},data(){return{profile:null,standard:null,warnings:[],idErrors:{calculation:null,material:null},saving:!1,error:null}},computed:{isNew(){return!this.profileId},readOnly(){return!this.acl.can("ld_proba.admin")},entities(){return d},mensura(){return{calculation:y("calculation"),material:y("material")}},canReadMensura(){return{calculation:this.acl.can(`${d.calculation}:read`),material:this.acl.can(`${d.material}:read`)}},criteria(){return{calculation:g("calculation"),material:g("material")}},checkOptions(){return[{value:"",label:this.$tc("ld-proba.profiles.checkOption.any")},...k.map(e=>({value:e,label:this.$tc("ld-proba.queue.checkOption."+e)}))]},numberFields(){return[{name:"bleedMm",type:"float",step:.5,max:100},{name:"safetyMm",type:"float",step:.5,max:100},{name:"minDpi",type:"int",step:1,max:2400},{name:"warnDpi",type:"int",step:1,max:2400}]},inheritedContourNames(){var l,a;return(this.standard&&!((l=this.profile)!=null&&l.isDefault)&&((a=this.standard.contourNames)!=null&&a.length)?this.standard.contourNames:N).join(", ")},canSave(){return!!this.profile&&(this.profile.name||"").trim()!==""&&!this.idErrors.calculation&&!this.idErrors.material}},async created(){try{if(this.standard=await x(),this.isNew){const e=o().create(Shopware.Context.api);Object.assign(e,{active:!0,isDefault:!1,alwaysManual:!1,calculationId:null,materialId:null,checkOption:null,bleedMm:null,safetyMm:null,minDpi:null,warnDpi:null,contourNames:null,rules:null}),this.profile=e;return}this.profile=await o().get(this.profileId,Shopware.Context.api)}catch{this.error=this.$tc("ld-proba.profiles.loadError")}},methods:{label(e){return O(e)},setValue(e,l){this.profile[e]=l,this.warnings=[]},setId(e,l){const a=String(l||"").trim().toLowerCase().replace(/-/g,"");this.idErrors[e]=a&&!/^[0-9a-f]{32}$/.test(a)?{detail:this.$tc("ld-proba.profiles.idInvalid")}:null,this.setValue(e+"Id",a||null)},setContourNames(e){const l=[...new Set((e||[]).map(a=>String(a).trim().toLowerCase()).filter(Boolean))];this.setValue("contourNames",l.length?l:null)},inheritedPlaceholder(e){var t,i,s;const l=!((t=this.profile)!=null&&t.isDefault)&&((i=this.standard)==null?void 0:i[e])!=null?this.standard[e]:n[e],a=(s=this.profile)!=null&&s.isDefault?"ld-proba.profiles.field.coreDefault":"ld-proba.profiles.field.inherited";return this.$tc(a,{value:l},0)},async collectWarnings(){var s,p,c,f,u,m,h;const e=[],l=this.profile;if(!l.isDefault&&!$(l)&&e.push(this.$tc("ld-proba.profiles.warn.noAssignment")),!l.isDefault&&l.active!==!1&&$(l)){const r=await D(l);r&&e.push(this.$tc("ld-proba.profiles.warn.sameAssignment",{name:r.name},0))}const a=l.minDpi??((s=this.standard)==null?void 0:s.minDpi)??n.minDpi,t=l.warnDpi??((p=this.standard)==null?void 0:p.warnDpi)??n.warnDpi;t<a&&e.push(this.$tc("ld-proba.profiles.warn.dpiOrder",{warnDpi:t,minDpi:a},0));const i=(c=l.rules)==null?void 0:c["color.total_ink"];if(i&&i.enabled!==!1){const r=l.isDefault?null:(u=(f=this.standard)==null?void 0:f.rules)==null?void 0:u["color.total_ink"],b=i.threshold??(r==null?void 0:r.threshold)??w.threshold,v=i.errorThreshold??(r==null?void 0:r.errorThreshold)??w.errorThreshold;v<b&&e.push(this.$tc("ld-proba.profiles.warn.inkOrder",{threshold:b,errorThreshold:v},0))}return((h=(m=l.rules)==null?void 0:m["file.readable"])==null?void 0:h.enabled)===!1&&e.push(this.$tc("ld-proba.profiles.warn.readableOff")),e},async save(){var e,l,a;this.saving=!0,this.error=null;try{if(!this.warnings.length){const t=await this.collectWarnings();if(t.length){this.warnings=t;return}}this.profile.isDefault&&(this.profile.active=!0),await o().save(this.profile,Shopware.Context.api),this.createNotificationSuccess({message:this.$tc("ld-proba.profiles.saved",{name:this.profile.name},0)}),this.$emit("saved")}catch(t){const i=(a=(l=(e=t==null?void 0:t.response)==null?void 0:e.data)==null?void 0:l.errors)==null?void 0:a[0];this.error=(i==null?void 0:i.detail)||this.$tc("ld-proba.profiles.saveError")}finally{this.saving=!1}}}};export{S as default};
