<script setup lang="ts">
import {computed,onMounted,onUnmounted,ref,watch} from 'vue';
import {FileText,Download} from '@lucide/vue';
import {resourceCatalog,resourceIds,resourceSize,type CmsResource,type ResourceSettings} from '@/lib/cmsResources';
import type {CmsDevice} from '@/lib/cmsStyle';
const props=defineProps<{settings:ResourceSettings;device:CmsDevice;preview?:boolean}>();
const ids=computed(()=>resourceIds(props.settings));const docs=ref<CmsResource[]>([]),error=ref(false);let seq=0,mounted=false;
async function load(){const n=++seq;docs.value=[];error.value=false;if(!ids.value.length)return;try{const rows=await resourceCatalog(ids.value,!!props.preview);if(n===seq)docs.value=rows;}catch{if(n===seq)error.value=true;}}
onMounted(()=>{mounted=true;void load();});onUnmounted(()=>{mounted=false;seq++;});watch(()=>[props.settings.items,props.preview],()=>{if(mounted)void load();});
const ordered=computed(()=>ids.value.flatMap(id=>{const d=docs.value.find(d=>d.public_id===id);return d?[d]:[];}));
const columns=computed(()=>props.settings.layout==='cards'?Math.max(1,Math.min(4,Number(props.settings[`${props.device}_columns`])||1)):1);
</script>
<template><div v-if="ordered.length" class="grid gap-3" :style="{gridTemplateColumns:`repeat(${columns},minmax(0,1fr))`}">
 <article v-for="d in ordered" :key="d.public_id" class="min-w-0 break-words" :class="settings.layout==='compact'?'flex flex-wrap items-center gap-2 border-b py-2':'rounded border p-3 space-y-2'">
  <img v-if="settings.layout!=='compact'&&d.thumbnail_url" :src="d.thumbnail_url" alt="" loading="lazy" class="aspect-video w-full rounded object-contain"/>
  <div class="flex items-start gap-2"><FileText class="h-5 w-5 shrink-0" aria-hidden="true"/><div><h3 class="font-semibold">{{d.title}}</h3><p class="text-xs text-muted-foreground">{{d.extension.toUpperCase()}} · {{resourceSize(d.size)}}<span v-if="d.access==='verified'"> · Verified account</span><span v-if="preview&&!d.enabled"> · Disabled</span></p></div></div>
  <p v-if="settings.layout!=='compact'&&d.description" class="whitespace-pre-wrap text-sm">{{d.description}}</p><p v-if="settings.layout!=='compact'&&d.category" class="text-xs text-muted-foreground">{{d.category}}</p>
  <span v-if="preview" class="inline-flex items-center gap-2 rounded border px-3 py-2 text-sm"><Download class="h-4 w-4"/>{{settings.button_label}}</span>
  <a v-else :href="`/cms-documents/${d.public_id}/download`" :aria-label="`${settings.button_label}: ${d.title}`" class="inline-flex items-center gap-2 rounded border px-3 py-2 text-sm underline"><Download class="h-4 w-4"/>{{settings.button_label}}</a>
 </article>
</div><p v-else-if="preview" class="rounded border border-dashed p-3 text-sm">{{error?'Unable to load documents.':'Choose documents from the Document Library.'}}</p></template>
