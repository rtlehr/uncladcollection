<script lang="ts">
import PublicBlankLayout from '@/layouts/PublicBlankLayout.vue';
export default { layout: PublicBlankLayout };
</script>
<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import CmsPageRenderer from '@/components/Public/CmsPageRenderer.vue';
import type { CmsDesignNode } from '@/lib/cmsStyle';
import type { DynamicItem } from '@/components/admin/cms/CmsDynamicBlock.vue';
type Block = CmsDesignNode & { id:string; type:string; settings:Record<string,string|number|null> };
type Column = CmsDesignNode & { id:string; width:number; blocks:Block[] };
type Section = CmsDesignNode & { id:string; columns:Column[] };
defineOptions({inheritAttrs:false});
const props = defineProps<{title:string; layout:{sections:Section[]}; catalog:Record<string,{available:boolean;category:string}>; dynamicContent:Record<string,DynamicItem[]>; statistics:Record<string,number|null> | []; seoTitle?:string|null; seoDescription?:string|null; canonicalUrl?:string|null}>();
</script>
<template>
    <Head :title="props.seoTitle || props.title">
        <meta v-if="props.seoDescription" name="description" :content="props.seoDescription" />
        <link v-if="props.canonicalUrl" rel="canonical" :href="props.canonicalUrl" />
    </Head>
    <CmsPageRenderer :layout="props.layout" :catalog="props.catalog" :dynamic-content="props.dynamicContent" :statistics="props.statistics" />
</template>
