<script setup lang="ts">
import { computed } from 'vue';
import { useMarketplaceTerminology } from '@/composables/useMarketplaceTerminology';
const props=defineProps<{type:string;settings:Record<string,string|number|null>;statistics?:Record<string,number|null>|null;interactive?:boolean;device?:'desktop'|'tablet'|'mobile'}>();
const terminology=useMarketplaceTerminology();
const metrics=computed(()=>[
    {key:'images',label:terminology('item_plural')}, {key:'collections',label:terminology('collections_name')},
    {key:'articles',label:terminology('blog_name')}, {key:'downloads',label:'Downloads'},
].filter(m=>props.statistics?.[m.key]!=null));
</script>
<template>
    <form v-if="type==='marketplace_search'" action="/images" method="get" role="search" class="mx-auto flex w-full min-w-0 max-w-xl flex-wrap items-center gap-2 rounded-full border bg-white p-2 text-stone-900 shadow-sm" @submit="!interactive && $event.preventDefault()">
        <input name="search" type="search" aria-label="Search marketplace" :placeholder="String(settings.placeholder || 'Search the marketplace…')" class="min-w-0 flex-1 basis-24 rounded-full bg-transparent px-3 py-2 outline-none" />
        <button type="submit" class="rounded-full bg-[var(--brand-primary,#1e2a38)] px-5 py-2 font-medium text-white">Search</button>
    </form>
    <div v-else-if="type==='statistics'" class="grid gap-4 text-center" :class="device ? (device==='mobile'?'grid-cols-2':'grid-cols-4') : 'grid-cols-2 md:grid-cols-4'">
        <div v-for="m in metrics" :key="m.key" class="p-3"><p class="text-3xl font-semibold">{{ Number(statistics?.[m.key] ?? 0).toLocaleString() }}</p><p class="text-sm">{{ m.label }}</p></div>
    </div>
    <div v-else-if="type==='advertisement'" class="rounded border border-dashed p-6 text-center text-sm">
        Advertising placement: {{ settings.placement }}<p class="mt-1 text-xs opacity-70">Preview placeholder — no campaign delivery or tracking.</p>
    </div>
</template>
