<script setup lang="ts">
import {computed,ref} from 'vue';
import {countdownOffsets} from '@/lib/cmsCountdown';
import CmsImageField from './CmsImageField.vue';
import {eventItems,newEvent,type CmsEvent,type EventSettings} from '@/lib/cmsEvents';
const props=defineProps<{settings:EventSettings;canUseAssetLibrary:boolean}>();
const emit=defineEmits<{change:[key:string,value:string|number|null]}>();
const items=computed(()=>eventItems(props.settings));
const active=ref(-1);
const generation=ref(0);
const save=(items:CmsEvent[])=>emit('change','items',JSON.stringify(items));
const patch=(i:number,p:Partial<CmsEvent>)=>save(items.value.map((x,j)=>j===i?{...x,...p}:x));
function add(){if(items.value.length>=30)return;generation.value++;active.value=items.value.length;save([...items.value,newEvent()]);}
function move(i:number,d:number){const a=[...items.value];const j=i+d;if(j<0||j>=a.length)return;[a[i],a[j]]=[a[j],a[i]];generation.value++;active.value=j;save(a);}
function remove(i:number){generation.value++;active.value=-1;save(items.value.filter((_,j)=>i!==j));}
const val=(e:Event)=>(e.target as HTMLInputElement).value;
</script>
<template>
 <div class="space-y-3">
  <p class="text-xs text-muted-foreground">Events are entered in their local date and time with an explicit UTC offset. Preview includes past events so they remain editable.</p>
  <label class="block text-sm">Show<select :value="settings.filter" class="w-full rounded border bg-background p-2" @change="emit('change','filter',val($event))"><option value="upcoming">Upcoming and ongoing</option><option value="all">All events</option></select></label>
  <label class="block text-sm">Order<select :value="settings.sort" class="w-full rounded border bg-background p-2" @change="emit('change','sort',val($event))"><option value="date">Date (earliest first)</option><option value="manual">Manual order</option></select></label>
  <div v-for="(item,i) in items" :key="i" class="space-y-2 rounded border p-2">
   <div class="flex items-center gap-1"><button type="button" class="min-w-0 flex-1 truncate text-left text-sm" :aria-expanded="active===i" @click="active=active===i?-1:i">{{i+1}}. {{item.title||'New event'}}</button><button type="button" class="rounded border px-2 disabled:opacity-40" :disabled="i===0" aria-label="Move event up" @click="move(i,-1)">↑</button><button type="button" class="rounded border px-2 disabled:opacity-40" :disabled="i===items.length-1" aria-label="Move event down" @click="move(i,1)">↓</button></div>
   <template v-if="active===i">
    <label class="block text-sm">Event title (required)<input :value="item.title" maxlength="200" class="w-full rounded border bg-background p-2" @input="patch(i,{title:val($event)})"/></label>
    <label class="block text-sm">Description<textarea :value="item.description" maxlength="2000" rows="4" class="w-full rounded border bg-background p-2" @input="patch(i,{description:val($event)})"/></label>
    <label class="block text-sm">Start (required)<input type="datetime-local" :value="item.start" class="w-full rounded border bg-background p-2" @input="patch(i,{start:val($event)})"/></label>
    <label class="block text-sm">End (optional)<input type="datetime-local" :value="item.end" class="w-full rounded border bg-background p-2" @input="patch(i,{end:val($event)})"/></label>
    <label class="block text-sm">UTC offset<select :value="item.offset" class="w-full rounded border bg-background p-2" @change="patch(i,{offset:val($event)})"><option v-for="offset in countdownOffsets" :key="offset" :value="offset">UTC{{offset}}</option></select></label>
    <label class="block text-sm">Location<input :value="item.location" maxlength="300" class="w-full rounded border bg-background p-2" @input="patch(i,{location:val($event)})"/></label>
    <label class="block text-sm">Button label<input :value="item.button_label" maxlength="120" class="w-full rounded border bg-background p-2" @input="patch(i,{button_label:val($event)})"/></label>
    <label class="block text-sm">Button URL<input :value="item.button_url" maxlength="2048" class="w-full rounded border bg-background p-2" @input="patch(i,{button_url:val($event)})"/></label>
    <CmsImageField :key="`${generation}-${i}`" :model-value="item.src" block-type="image" :can-use-asset-library="canUseAssetLibrary" @update:model-value="patch(i,{src:$event})"/>
    <label class="block text-sm">Image URL<input :value="item.src" maxlength="2048" class="w-full rounded border bg-background p-2" @input="patch(i,{src:val($event)})"/></label>
    <label class="block text-sm">Image alternative text<input :value="item.alt" maxlength="500" class="w-full rounded border bg-background p-2" @input="patch(i,{alt:val($event)})"/></label>
    <button type="button" class="text-sm text-destructive" @click="remove(i)">Remove event</button>
   </template>
  </div>
  <button type="button" class="w-full rounded border p-2 text-sm disabled:opacity-40" :disabled="items.length>=30" @click="add">+ Add event ({{items.length}}/30)</button>
  <details open class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Event appearance</summary><div class="mt-2 space-y-2">
   <label v-for="[key,label,max] in [['desktop_columns','Desktop columns',4],['tablet_columns','Tablet columns',3],['mobile_columns','Mobile columns',2]] as const" :key="key" class="block text-sm">{{label}}<input type="number" min="1" :max="max" :value="settings[key]" class="w-full rounded border bg-background p-2" @change="emit('change',key,Math.max(1,Math.min(max,Math.round(Number(val($event))||1))))"/></label>
   <label class="block text-sm">Gap (px)<input type="number" min="0" max="40" :value="settings.gap" class="w-full rounded border bg-background p-2" @change="emit('change','gap',Math.max(0,Math.min(40,Math.round(Number(val($event))||0))))"/></label>
   <div v-for="[key,label,fallback] in [['card_background','Card background','#ffffff']]" :key="key" class="flex items-center gap-2 text-sm"><label class="flex flex-1 items-center gap-2">{{label}}<input type="color" :value="String(settings[key]??fallback)" @input="emit('change',key,val($event))"/></label><button type="button" class="underline" @click="emit('change',key,null)">Reset</button></div>
  </div></details>
 </div>
</template>
