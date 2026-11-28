<script setup lang="ts">
import {computed,ref,watch} from 'vue';
import {Dialog,DialogContent,DialogTitle,DialogDescription} from '@/components/ui/dialog';
import {galleryItems,gallerySafeUrl,type GallerySettings} from '@/lib/cmsGallery';
const props=defineProps<{type:string;settings:GallerySettings;device:'desktop'|'tablet'|'mobile';interactive?:boolean}>();
const items=computed(()=>galleryItems(props.settings).filter(x=>gallerySafeUrl(x.src)));const index=ref(0);const light=ref(false);
watch(items,()=>{if(index.value>=items.value.length)index.value=0;if(!items.value.length)light.value=false;});
const current=computed(()=>items.value[index.value]);
const columns=computed(()=>Math.max(1,Math.min(props.device==='desktop'?6:props.device==='tablet'?4:2,Number(props.settings[props.device+'_columns'])||1)));
const gap=computed(()=>`${Math.max(0,Math.min(40,Number(props.settings.gap)||0))}px`);
const masonry=computed(()=>props.type==='gallery'&&props.settings.mode==='masonry');
const ratio=computed(()=>masonry.value?'auto':({square:'1 / 1',landscape:'16 / 9',portrait:'3 / 4',natural:'auto'}[String(props.settings.ratio)]??'auto'));
const canLight=computed(()=>props.interactive&&Number(props.settings.lightbox)===1);
function move(d:number){if(items.value.length)index.value=(index.value+d+items.value.length)%items.value.length;}
function open(i:number){if(canLight.value){index.value=i;light.value=true;}}
function keys(e:KeyboardEvent){if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();move(e.key==='ArrowLeft'?-1:1);}}
</script>
<template>
<div class="w-full min-w-0">
 <p v-if="!items.length&&!interactive" class="rounded border border-dashed p-4 text-center text-sm text-muted-foreground">Add images to this {{type}}.</p>
 <template v-else-if="items.length">
  <div v-if="type==='gallery'" :class="masonry?'':'grid'" :style="masonry?{columnCount:columns,columnGap:gap}:{gridTemplateColumns:`repeat(${columns},minmax(0,1fr))`,gap}">
   <figure v-for="(item,i) in items" :key="i" class="break-inside-avoid" :style="masonry?{marginBottom:gap}:{}">
    <component :is="canLight?'button':'div'" :type="canLight?'button':undefined" :aria-label="canLight?`View image ${i+1}: ${item.alt||item.caption}`:undefined" class="block w-full overflow-hidden rounded" @click="open(i)"><img :src="item.src" :alt="item.alt" loading="lazy" class="block w-full object-cover" :style="{aspectRatio:ratio}"/></component>
    <figcaption v-if="Number(settings.captions)===1&&item.caption" class="mt-1 break-words text-sm">{{item.caption}}</figcaption>
   </figure>
  </div>
  <div v-else-if="current" class="space-y-2" @keydown="keys">
   <figure><component :is="canLight?'button':'div'" :type="canLight?'button':undefined" :aria-label="canLight?'View full-size image':undefined" class="block w-full" @click="open(index)"><img :src="current.src" :alt="current.alt" class="w-full rounded object-cover" :style="{aspectRatio:ratio}"/></component><figcaption v-if="Number(settings.captions)===1&&current.caption" class="mt-1 text-center text-sm">{{current.caption}}</figcaption></figure>
   <div v-if="items.length>1" class="flex items-center justify-center gap-3"><button type="button" class="rounded border px-3 py-2" aria-label="Previous image" @click.stop="move(-1)">‹</button><span aria-live="polite" class="text-sm">{{index+1}} / {{items.length}}</span><button type="button" class="rounded border px-3 py-2" aria-label="Next image" @click.stop="move(1)">›</button></div>
   <div v-if="Number(settings.thumbnails)===1&&items.length>1" class="flex overflow-x-auto" :style="{gap}"><button v-for="(item,i) in items" :key="i" type="button" class="shrink-0 rounded border p-1" :class="i===index?'ring-2 ring-current':''" :aria-label="`Show image ${i+1}`" :aria-current="i===index?'true':undefined" @click.stop="index=i"><img :src="item.src" alt="" loading="lazy" class="h-14 w-20 rounded object-cover"/></button></div>
  </div>
 </template>
 <Dialog v-if="interactive" v-model:open="light"><DialogContent class="max-h-[95vh] overflow-auto sm:max-w-[92vw]" @keydown="keys"><DialogTitle>Image {{index+1}} of {{items.length}}</DialogTitle><DialogDescription>{{current?.caption||current?.alt||'Full-size gallery image'}}</DialogDescription><img v-if="current" :src="current.src" :alt="current.alt" class="max-h-[70vh] w-full object-contain"/><div v-if="items.length>1" class="flex justify-center gap-3"><button type="button" class="rounded border px-4 py-2" @click="move(-1)">Previous</button><button type="button" class="rounded border px-4 py-2" @click="move(1)">Next</button></div></DialogContent></Dialog>
</div>
</template>
