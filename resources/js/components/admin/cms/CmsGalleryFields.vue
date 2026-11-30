<script setup lang="ts">
import {computed,ref} from 'vue';
import CmsImageField from './CmsImageField.vue';
import {galleryItems,type GallerySettings,type GalleryImage} from '@/lib/cmsGallery';
const props=defineProps<{type:string;settings:GallerySettings;canUseAssetLibrary:boolean}>();
const emit=defineEmits<{change:[key:string,value:string|number]}>();
const items=computed(()=>galleryItems(props.settings));const active=ref(-1);
const save=(v:GalleryImage[])=>emit('change','items',JSON.stringify(v));
const patch=(i:number,p:Partial<GalleryImage>)=>save(items.value.map((x,j)=>i===j?{...x,...p}:x));
function add(){if(items.value.length>=40)return;active.value=items.value.length;save([...items.value,{src:'',alt:'',caption:''}]);}
function move(i:number,d:number){const a=[...items.value];const j=i+d;if(j<0||j>=a.length)return;[a[i],a[j]]=[a[j],a[i]];active.value=j;save(a);}
function remove(i:number){save(items.value.filter((_,j)=>i!==j));active.value=-1;}
const val=(e:Event)=>(e.target as HTMLInputElement).value;
</script>
<template>
<div class="space-y-3">
 <div v-for="(item,i) in items" :key="i" class="space-y-2 rounded border p-2">
  <div class="flex flex-wrap items-center gap-1"><button type="button" class="flex min-w-0 flex-1 items-center gap-2 text-left text-sm" :aria-expanded="active===i" @click="active=active===i?-1:i"><img v-if="item.src" :src="item.src" alt="" class="size-9 rounded object-cover"/><span class="truncate">{{i+1}}. {{item.caption||item.alt||'Image'}}</span></button><button type="button" :disabled="i===0" class="rounded border px-2 disabled:opacity-40" aria-label="Move image up" @click="move(i,-1)">↑</button><button type="button" :disabled="i===items.length-1" class="rounded border px-2 disabled:opacity-40" aria-label="Move image down" @click="move(i,1)">↓</button></div>
  <template v-if="active===i"><CmsImageField :key="i" :model-value="item.src" block-type="image" :can-use-asset-library="canUseAssetLibrary" @update:model-value="patch(i,{src:$event})" ai-alt ai-caption @ai-alt="patch(i,{alt:$event})" @ai-caption="patch(i,{caption:$event})"/><label class="block text-sm">Image URL<input :value="item.src" maxlength="2048" class="w-full rounded border bg-background p-2" @input="patch(i,{src:val($event)})"/></label><label class="block text-sm">Alternative text<input :value="item.alt" maxlength="500" class="w-full rounded border bg-background p-2" @input="patch(i,{alt:val($event)})"/></label><label class="block text-sm">Caption<textarea :value="item.caption" maxlength="500" class="w-full rounded border bg-background p-2" @input="patch(i,{caption:val($event)})"/></label><button type="button" class="text-sm text-destructive" @click="remove(i)">Remove image</button></template>
 </div>
 <button type="button" :disabled="items.length>=40" class="w-full rounded border p-2 text-sm disabled:opacity-40" @click="add">+ Add image ({{items.length}}/40)</button>
 <details open class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Gallery appearance</summary><div class="mt-2 space-y-2">
 <label v-if="type==='gallery'" class="block text-sm">Layout<select :value="settings.mode" class="w-full rounded border bg-background p-2" @change="emit('change','mode',val($event))"><option value="grid">Grid</option><option value="masonry">Masonry</option></select></label>
 <template v-if="type==='gallery'"><label v-for="[key,label,max] in [['desktop_columns','Desktop columns',6],['tablet_columns','Tablet columns',4],['mobile_columns','Mobile columns',2]] as const" :key="key" class="block text-sm">{{label}}<input type="number" min="1" :max="max" :value="settings[key]" class="w-full rounded border bg-background p-2" @change="emit('change',key,Math.max(1,Math.min(max,Math.round(Number(val($event))||1))))"/></label></template>
 <label class="block text-sm">Image proportions<select :value="settings.ratio" class="w-full rounded border bg-background p-2" @change="emit('change','ratio',val($event))"><option value="natural">Natural</option><option value="square">Square</option><option value="landscape">Landscape</option><option value="portrait">Portrait</option></select></label>
 <label class="block text-sm">Image gap (px)<input type="number" min="0" max="40" :value="settings.gap" class="w-full rounded border bg-background p-2" @change="emit('change','gap',Math.max(0,Math.min(40,Math.round(Number(val($event))||0))))"/></label>
 <label v-for="[key,label] in [['lightbox','Full-size lightbox'],['captions','Show captions'],...(type==='carousel'?[['thumbnails','Show thumbnails']]:[])]" :key="key" class="flex gap-2 text-sm"><input type="checkbox" :checked="Number(settings[key])===1" @change="emit('change',key,Number(($event.target as HTMLInputElement).checked))"/>{{label}}</label>
 </div></details>
</div>
</template>
