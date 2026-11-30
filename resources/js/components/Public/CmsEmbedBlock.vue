<script setup lang="ts">
import {computed,ref,watch} from 'vue';
import {embedSource,useEmbedProviders,type EmbedSettings} from '@/lib/cmsEmbeds';
const props=defineProps<{settings:EmbedSettings;preview?:boolean}>();
const providers=useEmbedProviders();const provider=computed(()=>providers.value[String(props.settings.provider)]);
const src=computed(()=>embedSource(props.settings,providers.value));const loaded=ref(false);
watch([src,()=>props.settings.click_to_load,()=>props.preview],()=>{loaded.value=false;});
const ratios:Record<string,string>={'16:9':'16 / 9','4:3':'4 / 3','1:1':'1 / 1','9:16':'9 / 16'};
const sizing=computed(()=>props.settings.ratio==='custom'?{height:Math.max(150,Math.min(1000,Number(props.settings.height)||450))+'px'}:{aspectRatio:ratios[String(props.settings.ratio)]??'16 / 9'});
const title=computed(()=>String(props.settings.title||provider.value?.label||'External content'));
</script>
<template>
 <div v-if="src||preview" class="min-w-0 space-y-2">
  <iframe v-if="src&&!preview&&(loaded||Number(settings.click_to_load)===0)" :key="src" :src="src" :title="title" :style="sizing" class="w-full rounded border" loading="lazy" :referrerpolicy="settings.provider === 'youtube' ? 'strict-origin-when-cross-origin' : 'no-referrer'" sandbox="allow-scripts allow-same-origin allow-presentation allow-popups" allow="autoplay; encrypted-media; fullscreen; picture-in-picture" allowfullscreen />
  <div v-else class="flex w-full flex-col items-center justify-center gap-2 rounded border p-4 text-center overflow-auto" :style="sizing">
   <p class="font-medium break-words">{{title}}</p>
   <template v-if="preview"><p class="text-xs">{{src?'External content is disabled in preview.':'Configure an enabled provider and supported content URL.'}}</p></template>
   <template v-else><p class="text-xs">Loading this content connects to {{provider?.label}}, which may collect information about your visit.</p><button type="button" class="rounded border px-4 py-2 text-sm" @click="loaded=true">Load {{provider?.label}}</button></template>
  </div>
  <a v-if="src&&!preview" :href="String(settings.url)" target="_blank" rel="noopener noreferrer" class="text-sm underline">Open on {{provider?.label}}</a>
 </div>
</template>
