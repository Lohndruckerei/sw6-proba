import{W as o}from"./ld-proba-bPq44ZYg.js";const l={template:`
<nav v-if="targets.length" class="lp-workplace-jump" :aria-label="$tc('lp-design.workplaceJump.label')">
    <a
        v-for="target in targets"
        :key="target.key"
        class="lp-workplace-jump__link"
        :href="target.href"
    >
        <mt-icon :name="target.icon" size="14px" />
        <span>{{ $t('lp-design.workplaceJump.open', { name: target.name }) }}</span>
    </a>
</nav>`,props:{orderId:{type:String,default:null},lineItemId:{type:String,default:null},orderNumber:{type:String,default:null},positionNumber:{type:[String,Number],default:null}},computed:{targets(){const t=Shopware.Module.getModuleRegistry(),r={orderId:this.orderId,lineItemId:this.lineItemId,orderNumber:this.orderNumber,positionNumber:this.positionNumber};return o.filter(e=>e.prefix!=="lp"&&t.has(e.module)).map(e=>({place:e,location:e.target(r)})).filter(({location:e})=>e).map(({place:e,location:n})=>({key:e.key,icon:e.icon,name:this.$tc(`lp-design.workplaceJump.names.${e.key}`),href:this.$router.resolve(n).href}))}}};export{l as default};
