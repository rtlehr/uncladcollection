<script setup lang="ts">
import {computed,ref,watch} from 'vue';
import {locationItems,mapLink,embedUrl,type LocationSettings} from '@/lib/cmsLocations';
import type {CmsDevice} from '@/lib/cmsStyle';
const props=defineProps<{settings:LocationSettings;device:CmsDevice;preview?:boolean}>();
const items=computed(()=>locationItems(props.settings));const active=ref(0);const loaded=ref(false);
watch(()=>props.settings.items,()=>{active.value=0;loaded.value=false;});watch(()=>[active.value,props.settings.provider,props.settings.click_to_load],()=>{loaded.value=false;});
const selected=computed(()=>items.value[active.value]);
const src=computed(()=>selected.value&&props.settings.provider==='osm'?embedUrl(selected.value,props.settings.zoom):null);
const height=computed(()=>Math.max(200,Math.min(700,Number(props.settings.height)||350))+'px');
</script>
<template>
 <p v-if="!items.length&&preview" class="rounded border border-dashed p-4 text-sm">Add a location in block settings.</p>
 <div v-else-if="items.length" class="space-y-3 min-w-0">
  <template v-if="settings.layout!=='cards'">
   <label v-if="items.length>1" class="block text-sm">Select location<select v-model.number="active" class="w-full rounded border bg-background p-2"><option v-for="(item,i) in items" :key="i" :value="i">{{item.name}}</option></select></label>
   <iframe v-if="src&&!preview&&(loaded||Number(settings.click_to_load)===0)" :src="src" :title="'Map of '+selected?.name" :style="{height}" class="w-full rounded border" loading="lazy" referrerpolicy="no-referrer" sandbox="allow-scripts allow-same-origin allow-popups"/>
   <div v-else class="flex flex-col items-center justify-center gap-2 rounded border p-4 text-center" :style="{minHeight:height}">
    <p class="font-medium">{{selected?.name}}</p><p class="whitespace-pre-wrap text-sm">{{selected?.address}}</p>
    <button v-if="src&&!preview" type="button" class="rounded border px-4 py-2" @click="loaded=true">Load OpenStreetMap</button>
    <p v-if="src&&!preview" class="text-xs">Loading the map connects to an external provider.</p>
    <p v-else-if="preview" class="text-xs">External maps are disabled in editor preview.</p>
    <p v-else class="text-xs">Open the external map using the link below.</p>
   </div>
   <a v-if="selected&&!preview" :href="mapLink(selected,settings.provider)" target="_blank" rel="noopener noreferrer" class="text-sm underline">{{settings.provider==='google'?'Get directions':'Open map'}} — {{selected.name}}</a>
   <p v-if="src&&!preview" class="text-xs">© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer" class="underline">OpenStreetMap contributors</a></p>
  </template>
  <div v-if="settings.layout!=='map'" class="grid gap-3" :style="{gridTemplateColumns:`repeat(${device==='mobile'?1:2},minmax(0,1fr))`}">
   <article v-for="(item,i) in items" :key="i" class="rounded border p-4 min-w-0 break-words space-y-2"><h3 class="font-semibold">{{item.name}}</h3><p class="whitespace-pre-wrap text-sm">{{item.address}}</p><p v-if="item.phone" class="text-sm">{{item.phone}}</p><p v-if="item.hours" class="whitespace-pre-wrap text-sm">{{item.hours}}</p><p v-if="item.description" class="whitespace-pre-wrap text-sm">{{item.description}}</p><a v-if="!preview" :href="mapLink(item,settings.provider)" target="_blank" rel="noopener noreferrer" class="text-sm underline">{{settings.provider==='google'?'Get directions':'Open map'}}</a></article>
  </div>
 </div>
</template>
