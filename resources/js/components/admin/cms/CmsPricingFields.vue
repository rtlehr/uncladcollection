<script setup lang="ts">
import {computed,ref} from 'vue';
import {pricingPlans,newPlan,type PricingPlan,type PricingSettings} from '@/lib/cmsPricing';
const props=defineProps<{settings:PricingSettings}>();
const emit=defineEmits<{change:[key:string,value:string|number|null]}>();
const plans=computed(()=>pricingPlans(props.settings));
const active=ref(-1);
const save=(a:PricingPlan[])=>emit('change','items',JSON.stringify(a));
const patch=(i:number,p:Partial<PricingPlan>)=>save(plans.value.map((x,j)=>i===j?{...x,...p}:x));
function add(){if(plans.value.length>=8)return;active.value=plans.value.length;save([...plans.value,newPlan()]);}
function move(i:number,d:number){const a=[...plans.value];const j=i+d;if(j<0||j>=a.length)return;[a[i],a[j]]=[a[j],a[i]];active.value=j;save(a);}
function remove(i:number){active.value=-1;save(plans.value.filter((_,j)=>i!==j));}
const val=(e:Event)=>(e.target as HTMLInputElement).value;
const checked=(e:Event)=>(e.target as HTMLInputElement).checked;
const textFields=[['name','Plan name (required)',150],['price','Price display (required)',100],['period','Billing period / price suffix',100],['badge','Highlight label',100],['button_label','Button label',120],['button_url','Button destination (HTTPS or local path)',2048]] as const;
</script>
<template>
 <div class="space-y-3">
  <p class="text-xs text-muted-foreground">Display pricing information and link to existing destinations. This block does not create checkout plans or charge customers.</p>
  <div v-for="(plan,i) in plans" :key="i" class="space-y-2 rounded border p-2">
   <div class="flex items-center gap-1"><button type="button" class="min-w-0 flex-1 truncate text-left text-sm" :aria-expanded="active===i" @click="active=active===i?-1:i">{{i+1}}. {{plan.name||'New plan'}}</button><button type="button" class="rounded border px-2 disabled:opacity-40" :disabled="i===0" aria-label="Move plan up" @click="move(i,-1)">↑</button><button type="button" class="rounded border px-2 disabled:opacity-40" :disabled="i===plans.length-1" aria-label="Move plan down" @click="move(i,1)">↓</button></div>
   <template v-if="active===i">
    <label v-for="[key,label,max] in textFields" :key="key" class="block text-sm">{{label}}<input :value="plan[key]" :maxlength="max" class="w-full rounded border bg-background p-2" @input="patch(i,{[key]:val($event)})"/></label>
    <label class="block text-sm">Description<textarea :value="plan.description" maxlength="1000" rows="3" class="w-full rounded border bg-background p-2" @input="patch(i,{description:val($event)})"/></label>
    <label class="flex gap-2 text-sm"><input type="checkbox" :checked="plan.highlighted" @change="patch(i,{highlighted:checked($event)})"/>Highlight plan</label>
    <p class="text-sm font-medium">Features</p>
    <div v-for="(f,j) in plan.features" :key="j" class="space-y-1 rounded border p-2">
     <input :value="f.label" aria-label="Feature label" maxlength="300" class="w-full rounded border bg-background p-2 text-sm" @input="patch(i,{features:plan.features.map((x,k)=>k===j?{...x,label:val($event)}:x)})"/>
     <div class="flex items-center justify-between gap-2"><label class="flex gap-2 text-sm"><input type="checkbox" :checked="f.included" @change="patch(i,{features:plan.features.map((x,k)=>k===j?{...x,included:checked($event)}:x)})"/>Included</label><button type="button" class="text-xs text-destructive" @click="patch(i,{features:plan.features.filter((_,k)=>k!==j)})">Remove</button></div>
    </div>
    <button type="button" class="w-full rounded border p-2 text-sm disabled:opacity-40" :disabled="plan.features.length>=30" @click="patch(i,{features:[...plan.features,{label:'',included:true}]})">+ Add feature</button>
    <button type="button" class="text-sm text-destructive" @click="remove(i)">Remove plan</button>
   </template>
  </div>
  <button type="button" class="w-full rounded border p-2 text-sm disabled:opacity-40" :disabled="plans.length>=8" @click="add">+ Add plan ({{plans.length}}/8)</button>
  <details open class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Pricing appearance</summary><div class="mt-2 space-y-2">
   <label class="block text-sm">Alignment<select :value="settings.align" class="w-full rounded border bg-background p-2" @change="emit('change','align',val($event))"><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select></label>
   <label v-for="[key,label,max] in [['desktop_columns','Desktop columns',4],['tablet_columns','Tablet columns',3],['mobile_columns','Mobile columns',2]] as const" :key="key" class="block text-sm">{{label}}<input type="number" min="1" :max="max" :value="settings[key]" class="w-full rounded border bg-background p-2" @change="emit('change',key,Math.max(1,Math.min(max,Math.round(Number(val($event))||1))))"/></label>
   <label class="block text-sm">Gap (px)<input type="number" min="0" max="40" :value="settings.gap" class="w-full rounded border bg-background p-2" @change="emit('change','gap',Math.max(0,Math.min(40,Math.round(Number(val($event))||0))))"/></label>
   <div v-for="[key,label,fallback] in [['card_background','Card background','#ffffff'],['accent_color','Highlight color','#2563eb']]" :key="key" class="flex items-center gap-2 text-sm"><label class="flex flex-1 items-center gap-2">{{label}}<input type="color" :value="String(settings[key]??fallback)" @input="emit('change',key,val($event))"/></label><button type="button" class="underline" @click="emit('change',key,null)">Reset</button></div>
  </div></details>
 </div>
</template>
