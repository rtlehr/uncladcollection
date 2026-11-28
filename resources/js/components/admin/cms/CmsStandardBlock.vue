<script setup lang="ts">
import { computed } from 'vue';
import CmsRichText from './CmsRichText.vue';
import CmsHomepageBlock from './CmsHomepageBlock.vue';
import { useMarketplaceFeatures } from '@/composables/useMarketplaceFeatures';
const props = defineProps<{ type: string; settings: Record<string, string | number | null>; interactive?: boolean }>();
const str = (key: string) => String(props.settings[key] ?? '');
const alignment = computed(() => (['left','center','right'].includes(str('align')) ? str('align') : 'left') as 'left'|'center'|'right');
const media = computed(() => /^(https:\/\/[^\s\\]+|\/(?!\/)[^\s\\]*)$/i.test(str('src')) ? str('src') : '');
const imageWidth = computed(() => `${Math.max(10,Math.min(100, Number(props.settings.width)||100))}%`);
const {enabled}=useMarketplaceFeatures();
const heroLinks=computed(()=>['primary','secondary'].filter(k=>{const feature=str(k+'_feature');return str(k+'_label') && /^(https:\/\/[^\s\\]+|\/(?!\/)[^\s\\]*)$/i.test(str(k+'_url')) && (feature==='store'||feature==='blog'?enabled(feature):true); }));
const heroHeight = computed(() => `${Math.max(120,Math.min(800, Number(props.settings.height)||320))}px`);
</script>
<template>
    <CmsRichText v-if="type==='rich_text'" :model-value="str('html')" readonly />
    <figure v-else-if="type==='image'" :style="{textAlign:alignment}">
        <img v-if="media" :src="media" :alt="str('alt')" :style="{width:imageWidth}" class="inline-block h-auto max-w-full rounded" loading="lazy" referrerpolicy="no-referrer" />
        <p v-else class="rounded bg-muted p-4 text-xs">Enter an image URL</p>
        <figcaption v-if="str('caption')" class="text-xs text-muted-foreground">{{ str('caption') }}</figcaption>
    </figure>
    <div v-else-if="type==='video'" class="space-y-1">
        <video v-if="media" :src="media" controls preload="none" class="w-full rounded" />
        <p v-else class="rounded bg-muted p-4 text-xs">Enter a direct video URL</p>
        <p class="text-xs text-muted-foreground">{{ str('caption') }}</p>
    </div>
    <div v-else-if="type==='button'" :style="{textAlign:alignment}">
        <span class="inline-block rounded px-4 py-2 text-sm font-medium" :class="str('variant')==='outline'?'border':'bg-primary text-primary-foreground'">{{ str('label') }}</span>
    </div>
    <div v-else-if="type==='hero'" class="relative flex flex-col justify-center overflow-hidden rounded bg-primary p-5 text-primary-foreground" :style="{minHeight:heroHeight,textAlign:alignment}">
        <img v-if="media" :src="media" alt="" class="absolute inset-0 h-full w-full object-cover opacity-30" loading="lazy" referrerpolicy="no-referrer" />
        <div class="relative mx-auto w-full max-w-[1200px] space-y-5 px-2 py-8 sm:px-8">
            <p v-if="str('eyebrow')" class="text-sm font-semibold uppercase tracking-wider">{{ str('eyebrow') }}</p>
            <h2 class="break-words font-semibold leading-tight" style="font-size:clamp(2rem,4vw,3.75rem)">{{ str('title') }}</h2>
            <CmsRichText v-if="settings.description_html != null" :model-value="str('description_html')" readonly/><p v-else class="whitespace-pre-wrap break-words text-lg">{{ str('description') }}</p>
            <CmsHomepageBlock v-if="Number(settings.show_search)===1 && enabled('store')" type="marketplace_search" :settings="{}" :interactive="interactive" />
            <div v-if="heroLinks.length" class="flex flex-wrap gap-3" :class="alignment==='center'?'justify-center':alignment==='right'?'justify-end':'justify-start'">
                <component v-for="key in heroLinks" :key="key" :is="interactive?'a':'span'" :href="interactive?str(key+'_url'):undefined" class="rounded-full px-5 py-3 text-sm font-semibold" :class="key==='primary'?'bg-white text-stone-950':'border border-current'">{{ str(key+'_label') }}</component>
            </div>
        </div>
    </div>
    <div v-else-if="type==='card' || type==='call_to_action'" class="space-y-2 rounded border p-4" :style="{textAlign:alignment}">
        <img v-if="type==='card' && media" :src="media" alt="" class="inline-block max-w-full rounded" loading="lazy" referrerpolicy="no-referrer" />
        <h3 class="text-lg font-semibold break-words">{{ str('title') }}</h3><CmsRichText v-if="settings.description_html != null" :model-value="str('description_html')" readonly/><p v-else class="whitespace-pre-wrap break-words text-sm">{{ str('description') }}</p>
        <span v-if="type==='call_to_action'" class="inline-block rounded bg-primary px-4 py-2 text-sm text-primary-foreground">{{ str('label') }}</span>
    </div>
</template>
