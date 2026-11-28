<script setup lang="ts">
import { computed } from 'vue';

export type DynamicItem = { id: number; title: string; url: string; image_url: string | null };
const props = defineProps<{ items: DynamicItem[]; limit: number; device: string }>();
const visible = computed(() => props.items.slice(0, Math.max(1, Math.min(24, Math.trunc(props.limit) || 1))));
</script>

<template>
    <div class="space-y-2">
        <p v-if="!visible.length" class="rounded border border-dashed p-3 text-xs text-muted-foreground">No eligible published content yet.</p>
        <div v-else class="grid gap-2" :style="{ gridTemplateColumns: `repeat(${device === 'mobile' ? 1 : device === 'tablet' ? 2 : 3}, minmax(0, 1fr))` }">
            <div v-for="item in visible" :key="item.id" class="min-w-0 overflow-hidden rounded border">
                <img v-if="item.image_url" :src="item.image_url" alt="" loading="lazy" class="aspect-video w-full object-cover" />
                <div v-else class="flex aspect-video items-center justify-center bg-muted text-xs text-muted-foreground">No image</div>
                <p class="break-words p-2 text-xs font-medium">{{ item.title }}</p>
            </div>
        </div>
        <p class="text-xs text-muted-foreground">{{ visible.length }} shown · content updates when the builder reloads</p>
    </div>
</template>
