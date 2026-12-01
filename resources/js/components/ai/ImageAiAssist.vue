<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle, DialogDescription } from '@/components/ui/dialog';
import { useFieldAssistance } from '@/composables/useFieldAssistance';
const props = defineProps<{ image: string; context: string; allowAlt?: boolean; allowCaption?: boolean; promptOnly?: boolean }>();
const emit = defineEmits<{ alt: [value: string]; caption: [value: string] }>();
const promptAvailable = useFieldAssistance('image_field_prompt');
const visionAvailable = useFieldAssistance('image_field_vision');
const available = computed(() => promptAvailable.value || (!props.promptOnly && visionAvailable.value));
const open = ref(false), busy = ref(false), action = ref('prompt'), brief = ref(''), instructions = ref(''), result = ref(''), error = ref(''), copied = ref(false), originalImage = ref('');
const vision = computed(() => ['alt','caption','describe'].includes(action.value));
const changed = computed(() => vision.value && props.image !== originalImage.value);
const canApply = computed(() => !busy.value && !changed.value && available.value && result.value.trim() !== '' && result.value.length <= 500 && !/[\r\n]/.test(result.value) && ((action.value === 'alt' && props.allowAlt) || (action.value === 'caption' && props.allowCaption)));
let serial = 0;
watch(available, value => { if (!value) open.value = false; });
watch(open, value => { serial++; busy.value = false; error.value = ''; result.value = ''; copied.value = false; brief.value = ''; instructions.value = ''; originalImage.value = props.image; if(value) action.value = promptAvailable.value ? 'prompt' : 'alt'; });
watch([action, brief, instructions], () => { result.value = ''; copied.value = false; });
async function generate() {
    if (!available.value || busy.value || (vision.value ? props.promptOnly || !visionAvailable.value : !promptAvailable.value)) return;
    const id = ++serial; busy.value = true; error.value = ''; result.value = ''; copied.value = false;
    try {
        const cookie = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='));
        const response = await fetch('/admin/ai-content/image-field-assistance', {
            method: 'POST', credentials: 'same-origin', headers: {Accept:'application/json','Content-Type':'application/json', ...(cookie ? {'X-XSRF-TOKEN':decodeURIComponent(cookie.slice('XSRF-TOKEN='.length))} : {}), 'X-CSRF-TOKEN':document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''},
            body: JSON.stringify({ action:action.value, context:props.context, brief:brief.value, instructions:instructions.value, ...(vision.value ? {image_url:originalImage.value} : {}) }),
        });
        const data = await response.json().catch(() => null);
        if (!response.ok) throw new Error(response.status === 429 ? 'Too many requests. Try again in a minute.' : data?.message || 'Image assistance is unavailable.');
        if (id === serial && open.value) result.value = typeof data?.text === 'string' ? data.text : '';
    } catch(e) { if(id === serial && open.value) error.value = e instanceof Error ? e.message : 'Image assistance is unavailable.'; }
    finally { if(id === serial) busy.value = false; }
}
async function copy() { try { await navigator.clipboard.writeText(result.value); copied.value = true; } catch { error.value = 'Clipboard unavailable. Select and copy the proposed text manually.'; } }
function apply() { if(!canApply.value) return; if(action.value === 'alt') emit('alt',result.value); else if(action.value === 'caption') emit('caption',result.value); open.value = false; }
</script>
<template>
    <template v-if="available">
        <Button type="button" variant="outline" @click="open=true">AI Image Assist</Button>
        <Dialog v-model:open="open">
            <DialogContent class="max-h-[85vh] overflow-y-auto">
                <DialogTitle>AI image assistance</DialogTitle>
                <DialogDescription>{{ promptOnly ? 'Generate or refine a prompt for an external image-generation tool. No image is sent or generated.' : 'Generate prompts or analyze a CMS library image. For analysis, the actual image is sent to the configured vision provider, including any enabled fallback. Do not use confidential images.' }}</DialogDescription>
                <label class="grid gap-1 text-sm">Action<select v-model="action" :disabled="busy" class="rounded border bg-background p-2"><option v-if="promptAvailable" value="prompt">Generate image prompt</option><option v-if="promptAvailable" value="refine">Refine image prompt</option><option v-if="!promptOnly && visionAvailable" value="alt">Suggest alternative text</option><option v-if="!promptOnly && visionAvailable" value="caption">Suggest caption</option><option v-if="!promptOnly && visionAvailable" value="describe">Describe image</option></select></label>
                <label v-if="!vision" class="grid gap-1 text-sm">{{action==='refine'?'Existing prompt':'Image idea'}}<textarea v-model="brief" :disabled="busy" maxlength="4000" rows="4" class="rounded border bg-background p-2"/></label>
                <template v-else><img v-if="originalImage" :src="originalImage" alt="Image to analyze" class="max-h-40 w-full object-contain"/><p class="text-xs text-muted-foreground">Analysis requires an image saved in the CMS library (up to 5 MB). External image URLs are not supported.</p></template>
                <label class="grid gap-1 text-sm">Additional instructions<textarea v-model="instructions" :disabled="busy" maxlength="2000" rows="3" class="rounded border bg-background p-2"/></label>
                <Button type="button" :disabled="busy || changed || (vision ? !originalImage : !brief.trim())" @click="generate">{{busy?'Generating…':'Generate suggestion'}}</Button>
                <p v-if="changed" role="alert" class="text-sm">The selected image changed. Close and reopen to analyze it.</p>
                <p v-if="error" role="alert" class="text-sm text-destructive">{{error}}</p>
                <label v-if="result" class="grid gap-1 text-sm">Proposed text<textarea v-model="result" rows="6" class="rounded border bg-background p-2"/></label>
                <p v-if="result && (action==='alt'||action==='caption')" class="text-xs">{{result.length}} / 500 characters for direct application; use a single line.</p>
                <div class="flex flex-wrap justify-end gap-2"><Button type="button" variant="outline" @click="open=false">Close</Button><Button v-if="result" type="button" variant="outline" @click="copy">{{copied?'Copied':'Copy text'}}</Button><Button v-if="(action==='alt'&&allowAlt)||(action==='caption'&&allowCaption)" type="button" :disabled="!canApply" @click="apply">Apply suggestion</Button></div>
            </DialogContent>
        </Dialog>
    </template>
</template>
