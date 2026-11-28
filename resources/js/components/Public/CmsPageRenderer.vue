<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import PublicPageLayout from '@/components/Public/PublicPageLayout.vue';
import CmsLayoutContent from '@/components/Public/CmsLayoutContent.vue';
import { type CmsDesignNode, type CmsDevice } from '@/lib/cmsStyle';
import type { DynamicItem } from '@/components/admin/cms/CmsDynamicBlock.vue';
type Block = CmsDesignNode & { id: string; type: string; settings: Record<string,string|number|null> };
type Column = CmsDesignNode & { id:string; width:number; blocks:Block[] };
type Section = CmsDesignNode & { id:string; columns:Column[] };
const props=defineProps<{ preview?:boolean; revision?:number; layout:{sections:Section[]}; catalog:Record<string,{available:boolean;category:string}>; dynamicContent:Record<string,DynamicItem[]>; statistics:Record<string,number|null> | [] }>();
const width=ref(1280);
const resize=()=>{width.value=window.innerWidth;};
onMounted(()=>{resize();window.addEventListener('resize',resize);});
onUnmounted(()=>window.removeEventListener('resize',resize));
const device=computed<CmsDevice>(()=>width.value<768?'mobile':width.value<1024?'tablet':'desktop');
</script>
<template>
    <div v-if="preview" class="bg-amber-100 p-2 text-center text-sm text-amber-950">Private revision preview · {{ revision ? `Revision ${revision} · ` : '' }}{{ device }}</div>
    <PublicPageLayout>
        <CmsLayoutContent v-bind="props" />
    </PublicPageLayout>
</template>
