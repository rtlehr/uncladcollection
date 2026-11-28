<script setup lang="ts">
import { computed } from 'vue';
import CmsRichText from './CmsRichText.vue';
const props = defineProps<{ type: string; settings: Record<string, string | number | null> }>();
const str = (key: string) => String(props.settings[key] ?? '');
const alignment = computed(() => (['left','center','right'].includes(str('align')) ? str('align') : 'left') as 'left'|'center'|'right');
const media = computed(() => /^(https:\/\/[^\s\\]+|\/(?!\/)[^\s\\]*)$/i.test(str('src')) ? str('src') : '');
const imageWidth = computed(() => `${Math.max(10,Math.min(100, Number(props.settings.width)||100))}%`);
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
        <div class="relative space-y-2"><h2 class="text-2xl font-semibold break-words">{{ str('title') }}</h2><p class="whitespace-pre-wrap break-words">{{ str('description') }}</p></div>
    </div>
    <div v-else-if="type==='card' || type==='call_to_action'" class="space-y-2 rounded border p-4" :style="{textAlign:alignment}">
        <img v-if="type==='card' && media" :src="media" alt="" class="inline-block max-w-full rounded" loading="lazy" referrerpolicy="no-referrer" />
        <h3 class="text-lg font-semibold break-words">{{ str('title') }}</h3><p class="whitespace-pre-wrap break-words text-sm">{{ str('description') }}</p>
        <span v-if="type==='call_to_action'" class="inline-block rounded bg-primary px-4 py-2 text-sm text-primary-foreground">{{ str('label') }}</span>
    </div>
</template>
