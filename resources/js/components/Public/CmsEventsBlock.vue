<script setup lang="ts">
import {computed,ref,onMounted,onBeforeUnmount} from 'vue';
import {visibleEvents,eventDate,type EventSettings} from '@/lib/cmsEvents';
import {gallerySafeUrl} from '@/lib/cmsGallery';
import type {CmsDevice} from '@/lib/cmsStyle';
const props=defineProps<{settings:EventSettings;device:CmsDevice;preview?:boolean}>();
const now=ref(Date.now());let timer:ReturnType<typeof setInterval>|undefined;
onMounted(()=>{now.value=Date.now();timer=setInterval(()=>now.value=Date.now(),30000);});
onBeforeUnmount(()=>{if(timer!==undefined)clearInterval(timer);});
const items=computed(()=>visibleEvents(props.settings,now.value,props.preview));
const columns=computed(()=>Math.max(1,Math.min(props.device==='desktop'?4:props.device==='tablet'?3:2,Number(props.settings[props.device+'_columns'])||1)));
const gap=computed(()=>`${Math.max(0,Math.min(40,Number(props.settings.gap)||0))}px`);
const background=computed(()=>typeof props.settings.card_background==='string'&&/^#[0-9a-f]{6}$/i.test(props.settings.card_background)?props.settings.card_background:undefined);
</script>
<template>
 <p v-if="!items.length&&preview" class="rounded border border-dashed p-4 text-sm text-muted-foreground">Add events in the block settings.</p>
 <div v-else-if="items.length" class="grid min-w-0 w-full" :style="{gridTemplateColumns:`repeat(${columns},minmax(0,1fr))`,gap}">
  <article v-for="(event,i) in items" :key="i" class="flex min-w-0 flex-col overflow-hidden rounded-lg border break-words" :style="{backgroundColor:background}">
   <img v-if="gallerySafeUrl(event.src)" :src="event.src" :alt="event.alt" loading="lazy" class="aspect-video w-full object-cover"/>
   <div class="flex flex-1 flex-col gap-2 p-4">
    <h3 class="text-lg font-semibold">{{event.title||'Untitled event'}}</h3>
    <p v-if="event.start" class="text-sm font-medium"><time :datetime="event.start+':00'+event.offset">{{eventDate(event.start)}}</time><template v-if="event.end"> – <time :datetime="event.end+':00'+event.offset">{{eventDate(event.end)}}</time></template> (UTC{{event.offset}})</p>
    <p v-if="event.location" class="text-sm opacity-80">{{event.location}}</p>
    <p v-if="event.description" class="flex-1 whitespace-pre-wrap text-sm">{{event.description}}</p><div v-else class="flex-1"/>
    <template v-if="event.button_label&&gallerySafeUrl(event.button_url)"><span v-if="preview" class="rounded border px-4 py-2 text-center">{{event.button_label}}</span><a v-else :href="event.button_url" class="rounded bg-primary px-4 py-2 text-center font-medium text-primary-foreground hover:underline">{{event.button_label}}</a></template>
   </div>
  </article>
 </div>
</template>
