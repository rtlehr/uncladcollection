<script setup lang="ts">
import { computed, ref, onBeforeUnmount } from 'vue';
import ImageAiAssist from '@/components/ai/ImageAiAssist.vue';
import { Button } from '@/components/ui/button';
import ImagePickerDialog, { type LibraryImage } from '@/components/admin/ImagePickerDialog.vue';
import ImageEditorDialog from '@/components/media/ImageEditorDialog.vue';
import { IMAGE_EDITOR_PRESETS } from '@/config/imageEditorPresets';

const props = defineProps<{ modelValue: string; blockType: string; canUseAssetLibrary: boolean; aiAlt?: boolean; aiCaption?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: string]; 'ai-alt': [value: string]; 'ai-caption': [value: string] }>();
const picker = ref<'cms' | 'assets' | null>(null);
const editing = ref(false);
const source = ref<string | null>(null);
const busy = ref(false);
const error = ref('');
const fileInput = ref<HTMLInputElement | null>(null);
let mounted = true;
onBeforeUnmount(() => { mounted = false; });
const presets = [IMAGE_EDITOR_PRESETS.publicPageHeader, IMAGE_EDITOR_PRESETS.blogContentLandscape, IMAGE_EDITOR_PRESETS.blogContentPortrait, IMAGE_EDITOR_PRESETS.square, IMAGE_EDITOR_PRESETS.marketingHero];
const preset = computed(() => props.blockType === 'hero' ? IMAGE_EDITOR_PRESETS.marketingHero : IMAGE_EDITOR_PRESETS.blogContentLandscape);

async function upload(file: File) {
    if (busy.value) return;
    busy.value = true; error.value = '';
    try {
        const body = new FormData();
        body.append('image', file);
        const headers: Record<string, string> = { Accept: 'application/json' };
        const token = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='));
        if (token) headers['X-XSRF-TOKEN'] = decodeURIComponent(token.slice('XSRF-TOKEN='.length));
        const meta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (meta) headers['X-CSRF-TOKEN'] = meta;
        const response = await fetch('/admin/cms-media', { method: 'POST', body, headers, credentials: 'same-origin' });
        const data = await response.json().catch(() => null);
        if (!response.ok || !data?.public_url) throw new Error(data?.errors?.image?.[0] ?? data?.message ?? `Upload failed (${response.status}).`);
        if (mounted) emit('update:modelValue', data.public_url);
    } catch (e) { if (mounted) error.value = e instanceof Error ? e.message : 'Image upload failed.'; }
    finally { busy.value = false; }
}
function uploadedFile(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0]; input.value = '';
    if (file) void upload(file);
}
function edit(url: string) { if (!url || busy.value) return; error.value = ''; source.value = url; editing.value = true; }
function choose(image: LibraryImage) {
    const kind = picker.value; picker.value = null;
    if (kind === 'assets') { const url = image.high_res_url ?? image.thumbnail_url; if (url) edit(url); }
    else if (image.public_url) emit('update:modelValue', image.public_url);
}
function apply(payload: { file: File; previewUrl: string }) { URL.revokeObjectURL(payload.previewUrl); void upload(payload.file); }
</script>
<template>
    <div class="space-y-2 rounded-md border p-2">
        <p class="text-sm font-medium">Image library &amp; editor</p>
        <p class="text-xs text-muted-foreground">Uploaded images and edited copies are stored as public website media. Do not upload private files.</p>
        <img v-if="modelValue" :src="modelValue" alt="Selected image preview" class="max-h-36 w-full rounded object-contain" />
        <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="uploadedFile" />
        <div class="grid gap-2">
            <Button type="button" variant="outline" :disabled="busy" @click="picker='cms'">Choose from CMS library</Button>
            <Button v-if="canUseAssetLibrary" type="button" variant="outline" :disabled="busy" @click="picker='assets'">Choose marketplace image</Button>
            <Button type="button" variant="outline" :disabled="busy" @click="fileInput?.click()">Upload image</Button>
            <Button type="button" variant="outline" :disabled="busy || !modelValue" @click="edit(modelValue)">Edit image</Button>
            <ImageAiAssist :image="modelValue" :context="`CMS ${blockType} image`" :allow-alt="aiAlt" :allow-caption="aiCaption" @alt="emit('ai-alt',$event)" @caption="emit('ai-caption',$event)" />
            <Button type="button" variant="ghost" :disabled="busy || !modelValue" @click="emit('update:modelValue','')">Remove from block</Button>
        </div>
        <p v-if="busy" role="status" class="text-xs">Saving image…</p>
        <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
        <ImagePickerDialog :open="picker !== null" :endpoint="picker==='assets'?'/admin/cms-media/assets':'/admin/cms-media'" :heading="picker==='assets'?'Marketplace image library':'CMS media library'" :description="picker==='assets'?'Select an eligible preview to edit and save as CMS media.':'Select an existing website image.'" @close="picker=null" @select="choose" />
        <ImageEditorDialog :open="editing" :source="source" filename="cms-edited.jpg" :preset="preset" :presets="presets" allow-preset-selection @update:open="editing=$event" @apply="apply" />
    </div>
</template>
