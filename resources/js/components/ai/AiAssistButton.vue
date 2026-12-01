<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useFieldAssistance } from '@/composables/useFieldAssistance';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle, DialogDescription } from '@/components/ui/dialog';

const props = withDefaults(defineProps<{ modelValue: string; field?: string; disabled?: boolean; maxLength?: number; singleLine?: boolean; contextKey?: string; undo?: boolean; preserveTemplateVariables?: boolean; allowedActions?: string[]; publicContext?: { url: string; revision: number; field_id: string; choices: Record<string,string>; actions: string[]; available: boolean } }>(), { field: 'Text', disabled: false, undo: true });
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const adminAvailable = useFieldAssistance();
const page = usePage();
const available = computed(() => {
    const features = page.props.features as Record<string, boolean> | undefined;
    return features?.ai_integration === true && features?.ai_content_studio === true && (props.publicContext ? props.publicContext.available : adminAvailable.value);
});
const actions = computed(() => props.publicContext?.actions ?? props.allowedActions ?? ['generate','rewrite','proofread','shorten','expand','image_prompt']);
const actionLabels: Record<string,string> = {generate:'Generate text',rewrite:'Rewrite',proofread:'Proofread',shorten:'Shorten',expand:'Expand',image_prompt:'Generate image prompt'};
const open = ref(false);
const busy = ref(false);
const action = ref('rewrite');
const instructions = ref('');
const suggestion = ref('');
const error = ref('');
const source = ref('');
const sourceContext = ref<string | undefined>();
const previous = ref<{ before: string; after: string; context?: string } | null>(null);
const sourceLimit = computed(() => props.publicContext ? 4000 : 12000);
const instructionLimit = computed(() => props.publicContext ? 1000 : 2000);
const limit = computed(() => Math.min(props.maxLength ?? 20000, 20000));
// Compare placeholder occurrences, ignoring only whitespace inside delimiters.
function templateVariables(value: string): string[] {
    return Array.from(value.matchAll(/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/g), match => match[1]).sort();
}
const invalidVariables = computed(() => props.preserveTemplateVariables && JSON.stringify(templateVariables(source.value)) !== JSON.stringify(templateVariables(suggestion.value)));
const invalidSuggestion = computed(() => suggestion.value.length > limit.value || (props.singleLine && /[\r\n]/.test(suggestion.value)));
const changed = computed(() => props.modelValue !== source.value || props.contextKey !== sourceContext.value);
const canUndo = computed(() => props.undo && previous.value !== null && props.modelValue === previous.value.after && props.contextKey === previous.value.context);
watch(() => [props.modelValue, props.contextKey], () => {
    if (previous.value && !canUndo.value) previous.value = null;
});
function undoSuggestion() {
    if (!canUndo.value || props.disabled || !available.value || !previous.value) return;
    const before = previous.value.before;
    previous.value = null;
    emit('update:modelValue', before);
}
let generation = 0;
watch(available, value => { if (!value) open.value = false; });
watch(open, value => {
    generation++;
    busy.value = false;
    suggestion.value = '';
    error.value = '';
    instructions.value = '';
    source.value = props.modelValue;
    sourceContext.value = props.contextKey;
    if (value) { const preferred = source.value.trim() ? 'rewrite' : 'generate'; action.value = actions.value.includes(preferred) ? preferred : actions.value[0] ?? ''; }
});
watch([action, instructions], () => { suggestion.value = ''; });
async function generate() {
    if (!available.value || props.disabled || busy.value || !actions.value.includes(action.value)) return;
    const request = ++generation;
    busy.value = true;
    error.value = '';
    suggestion.value = '';
    try {
        const cookie = document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));
        const response = await fetch(props.publicContext?.url ?? '/admin/ai-content/field-assistance', {
            method: 'POST', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(cookie ? {'X-XSRF-TOKEN':decodeURIComponent(cookie.slice('XSRF-TOKEN='.length))} : {}), 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' },
            body: JSON.stringify({ action: action.value, text: source.value, instructions: instructions.value, ...(props.publicContext ? {revision:props.publicContext.revision,field_id:props.publicContext.field_id,choices:props.publicContext.choices} : {field:props.field}) }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(response.status === 422 ? 'Check the text and instructions before trying again.' : response.status === 409 ? (props.publicContext ? 'Assistance is unavailable or the form changed. Reload and try again.' : 'Configure the field assistance provider in AI Providers first.') : response.status === 429 ? 'Too many requests. Try again in a minute.' : 'AI assistance is unavailable.');
        if (request === generation && open.value) suggestion.value = typeof data.text === 'string' ? data.text : '';
    } catch (e) {
        if (request === generation && open.value) error.value = e instanceof Error ? e.message : 'AI assistance is unavailable.';
    } finally {
        if (request === generation) busy.value = false;
    }
}
function apply() {
    if (busy.value || !suggestion.value.trim() || invalidSuggestion.value || invalidVariables.value || changed.value || props.disabled || !available.value) return;
    if (props.undo) previous.value = { before: source.value, after: suggestion.value, context: sourceContext.value };
    emit('update:modelValue', suggestion.value);
    open.value = false;
}
</script>

<template>
    <template v-if="available">
        <span class="inline-flex flex-wrap items-center gap-2">
            <Button type="button" variant="outline" size="sm" :disabled="disabled" @click="open = true">AI Assist</Button>
            <Button v-if="canUndo" type="button" variant="ghost" size="sm" :disabled="disabled" @click="undoSuggestion">Undo AI change</Button>
        </span>
        <Dialog v-model:open="open">
            <DialogContent class="max-h-[85vh] overflow-y-auto">
                <DialogTitle>AI assistance · {{ field }}</DialogTitle>
                <DialogDescription>Only the text and instructions shown here are sent to the configured AI provider. Do not include confidential information. Review the suggestion before applying it.</DialogDescription>
                <label class="grid gap-1 text-sm">Action
                    <select v-model="action" :disabled="busy" class="rounded-md border bg-background p-2">
                        <option v-for="item in actions" :key="item" :value="item">{{actionLabels[item]}}</option>
                    </select>
                </label>
                <label class="grid gap-1 text-sm">Source text<textarea :value="source" readonly rows="3" class="rounded-md border bg-background p-2" /></label>
                <label class="grid gap-1 text-sm">Instructions<textarea v-model="instructions" :disabled="busy" :maxlength="instructionLimit" rows="3" class="rounded-md border bg-background p-2" /></label>
                <Button type="button" :disabled="busy || source.length > sourceLimit || (['generate', 'image_prompt'].includes(action) ? !instructions.trim() : !source.trim())" @click="generate">{{ busy ? 'Generating…' : 'Generate suggestion' }}</Button>
                <p v-if="source.length > sourceLimit" class="text-sm" role="alert">Source text exceeds the {{ sourceLimit }} character limit.</p>
                <p v-if="error" class="text-sm text-destructive" role="alert">{{ error }}</p>
                <label v-if="suggestion" class="grid gap-1 text-sm">Proposed text<textarea v-model="suggestion" rows="6" class="rounded-md border bg-background p-2" /></label>
                <p v-if="suggestion" class="text-xs text-muted-foreground">{{ suggestion.length }} / {{ limit }} characters</p>
                <p v-if="invalidSuggestion" role="alert" class="text-sm text-destructive">Shorten the suggestion to the field limit{{ singleLine ? ' and remove line breaks' : '' }} before applying.</p>
                <p v-if="suggestion && invalidVariables" role="alert" class="text-sm text-destructive">Restore the original template variables before applying. Do not add, remove or rename placeholders.</p>
                <p v-if="changed" role="alert" class="text-sm">The original field changed. Close and reopen assistance before applying.</p>
                <div class="flex justify-end gap-2">
                    <Button type="button" variant="outline" @click="open = false">Cancel</Button>
                    <Button type="button" :disabled="busy || !suggestion.trim() || invalidSuggestion || invalidVariables || changed || disabled" @click="apply">Apply suggestion</Button>
                </div>
            </DialogContent>
        </Dialog>
    </template>
</template>
