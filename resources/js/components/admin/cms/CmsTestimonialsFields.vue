<script setup lang="ts">
import {computed,ref} from 'vue';
import CmsImageField from './CmsImageField.vue';
import {testimonials,type Testimonial,type TestimonialSettings} from '@/lib/cmsTestimonials';
const props=defineProps<{settings:TestimonialSettings;canUseAssetLibrary:boolean}>();
const emit=defineEmits<{change:[key:string,value:string|number|null]}>();
const items=computed(()=>testimonials(props.settings));
const active=ref(-1);
const generation=ref(0);
const save=(items:Testimonial[])=>emit('change','items',JSON.stringify(items));
const patch=(i:number,p:Partial<Testimonial>)=>save(items.value.map((x,j)=>j===i?{...x,...p}:x));
function add(){if(items.value.length>=20)return;generation.value++;active.value=items.value.length;save([...items.value,{quote:'',name:'',role:'',src:'',rating:null}]);}
function move(i:number,d:number){const a=[...items.value];const j=i+d;if(j<0||j>=a.length)return;[a[i],a[j]]=[a[j],a[i]];generation.value++;active.value=j;save(a);}
function remove(i:number){generation.value++;active.value=-1;save(items.value.filter((_,j)=>i!==j));}
const val=(e:Event)=>(e.target as HTMLInputElement).value;
</script>
<template>
 <div class="space-y-3">
  <p class="text-xs text-muted-foreground">Use genuine testimonials with permission to publish names and photos. Ratings are optional.</p>
  <div v-for="(item,i) in items" :key="i" class="space-y-2 rounded border p-2">
   <div class="flex items-center gap-1"><button type="button" class="min-w-0 flex-1 truncate text-left text-sm" :aria-expanded="active===i" @click="active=active===i?-1:i">{{i+1}}. {{item.name||'New testimonial'}}</button><button type="button" class="rounded border px-2 disabled:opacity-40" :disabled="i===0" aria-label="Move testimonial up" @click="move(i,-1)">↑</button><button type="button" class="rounded border px-2 disabled:opacity-40" :disabled="i===items.length-1" aria-label="Move testimonial down" @click="move(i,1)">↓</button></div>
   <template v-if="active===i">
    <label class="block text-sm">Quotation (required)<textarea :value="item.quote" maxlength="3000" rows="4" class="w-full rounded border bg-background p-2" @input="patch(i,{quote:val($event)})"/></label>
    <label class="block text-sm">Name (required)<input :value="item.name" maxlength="150" class="w-full rounded border bg-background p-2" @input="patch(i,{name:val($event)})"/></label>
    <label class="block text-sm">Role / company<input :value="item.role" maxlength="200" class="w-full rounded border bg-background p-2" @input="patch(i,{role:val($event)})"/></label>
    <label class="block text-sm">Rating<select :value="item.rating??''" class="w-full rounded border bg-background p-2" @change="patch(i,{rating:val($event)?Number(val($event)):null})"><option value="">No rating</option><option v-for="n in 5" :key="n" :value="n">{{n}} / 5</option></select></label>
    <CmsImageField :key="`${generation}-${i}`" :model-value="item.src" block-type="image" :can-use-asset-library="canUseAssetLibrary" @update:model-value="patch(i,{src:$event})"/>
    <label class="block text-sm">Photo URL<input :value="item.src" maxlength="2048" class="w-full rounded border bg-background p-2" @input="patch(i,{src:val($event)})"/></label>
    <button type="button" class="text-sm text-destructive" @click="remove(i)">Remove testimonial</button>
   </template>
  </div>
  <button type="button" class="w-full rounded border p-2 text-sm disabled:opacity-40" :disabled="items.length>=20" @click="add">+ Add testimonial ({{items.length}}/20)</button>
  <details open class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Testimonial appearance</summary><div class="mt-2 space-y-2">
   <label class="block text-sm">Style<select :value="settings.variant" class="w-full rounded border bg-background p-2" @change="emit('change','variant',val($event))"><option value="card">Cards</option><option value="plain">Plain quotations</option></select></label>
   <label class="block text-sm">Alignment<select :value="settings.align" class="w-full rounded border bg-background p-2" @change="emit('change','align',val($event))"><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select></label>
   <label v-for="[key,label,max] in [['desktop_columns','Desktop columns',4],['tablet_columns','Tablet columns',3],['mobile_columns','Mobile columns',2]] as const" :key="key" class="block text-sm">{{label}}<input type="number" min="1" :max="max" :value="settings[key]" class="w-full rounded border bg-background p-2" @change="emit('change',key,Math.max(1,Math.min(max,Math.round(Number(val($event))||1))))"/></label>
   <label class="block text-sm">Gap (px)<input type="number" min="0" max="40" :value="settings.gap" class="w-full rounded border bg-background p-2" @change="emit('change','gap',Math.max(0,Math.min(40,Math.round(Number(val($event))||0))))"/></label>
   <label v-for="[key,label] in [['show_rating','Show ratings'],['show_avatar','Show photos']]" :key="key" class="flex gap-2 text-sm"><input type="checkbox" :checked="Number(settings[key])===1" @change="emit('change',key,Number(($event.target as HTMLInputElement).checked))"/>{{label}}</label>
   <div v-for="[key,label,fallback] in [['card_background','Card background','#ffffff'],['rating_color','Rating color','#b7791f']]" :key="key" class="flex items-center gap-2 text-sm"><label class="flex flex-1 items-center gap-2">{{label}}<input type="color" :value="String(settings[key]??fallback)" @input="emit('change',key,val($event))"/></label><button type="button" class="underline" @click="emit('change',key,null)">Reset</button></div>
  </div></details>
 </div>
</template>
