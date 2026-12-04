<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { MediaPresentationFile } from '@/types/mediaPresentation';
const props = defineProps<{ files: MediaPresentationFile[]; title: string; primaryId?: number | null; compact?: boolean }>();
const selected = ref<number | null>(null);
const current = computed(() => props.files.find(f => f.id === selected.value) ?? props.files.find(f => f.id === props.primaryId) ?? props.files[0]);
watch(() => props.primaryId, () => { selected.value = null; });
watch(() => props.files, () => { if (!props.files.some(f => f.id === selected.value)) selected.value = null; });
</script>
<template>
    <section v-if="current" aria-label="Product image gallery" class="space-y-3">
        <figure class="overflow-hidden rounded-2xl bg-stone-100 dark:bg-stone-800">
            <img :src="current.preview_url ?? undefined" :alt="current.alt_text || title" :class="compact ? 'max-h-[320px]' : 'max-h-[72vh]'" class="w-full object-contain" />
            <figcaption v-if="current.caption" class="p-3 text-sm">{{ current.caption }}</figcaption>
        </figure>
        <div v-if="files.length > 1" class="flex gap-2 overflow-x-auto pb-2">
            <button v-for="(file, i) in files" :key="file.id" type="button" :aria-label="file.alt_text || `Product image ${i + 1}`" :aria-pressed="current.id === file.id" :class="current.id === file.id ? 'ring-2 ring-primary' : 'border'" class="m-1 h-20 w-20 shrink-0 overflow-hidden rounded-lg" @click="selected = file.id">
                <img :src="file.preview_url ?? undefined" alt="" class="h-full w-full object-cover" loading="lazy" />
            </button>
        </div>
    </section>
</template>
