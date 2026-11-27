<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';

type Definition = { label: string; description: string; requires: string[] };
type Preset = { label: string; description: string; enabled: Record<string, boolean>; custom?: boolean; id?: number };
const props = defineProps<{ categories: Record<string, string[]>; presets: Record<string, Preset>; definitions: Record<string, Definition>; enabled: Record<string, boolean>; effective: Record<string, boolean> }>();
const form = useForm({ enabled: true });
const presetForm = useForm({ preset: '' });
const presetOpen = ref(false);
const currentPreset = computed(() => Object.values(props.presets).find(preset => Object.keys(props.definitions).every(key => preset.enabled[key] === props.enabled[key]))?.label ?? 'Customized');
const categorized = computed(() => {
    const groups = Object.entries(props.categories).map(([title, keys]) => ({ title, keys: keys.filter(key => key in props.definitions) }));
    const remaining = Object.keys(props.definitions).filter(key => !groups.some(group => group.keys.includes(key)));
    if (remaining.length) groups.push({ title: 'Other Features', keys: remaining });
    return groups.filter(group => group.keys.length);
});
const selectedPreset = computed(() => props.presets[presetForm.preset]);
const changedCount = computed(() => selectedPreset.value ? Object.keys(props.definitions).filter(key => selectedPreset.value.enabled[key] !== props.enabled[key]).length : 0);
const customForm = useForm({ label: '', description: '', enabled: {} as Record<string, boolean> });
const deleteForm = useForm({});
const editing = ref(false);
const editId = ref<number | null>(null);
const deleteTarget = ref<Preset | null>(null);
const deleteOpen = ref(false);
const importError = ref('');
const customPresets = computed(() => Object.values(props.presets).filter(preset => preset.custom));
const busy = computed(() => form.processing || presetForm.processing || customForm.processing || deleteForm.processing);
const base = '/admin/feature-management/custom-presets';
function editPreset(preset?: Preset) {
    customForm.clearErrors();
    importError.value = '';
    editId.value = preset?.id ?? null;
    customForm.label = preset?.label ?? '';
    customForm.description = preset?.description ?? '';
    customForm.enabled = { ...(preset?.enabled ?? props.enabled) };
    editing.value = true;
}
function saveCustom() {
    const options = { preserveScroll: true, onSuccess: () => { editing.value = false; } };
    if (editId.value === null) customForm.post(base, options);
    else customForm.put(`${base}/${editId.value}`, options);
}
function deleteCustom() {
    if (!deleteTarget.value?.id || busy.value) return;
    const id = deleteTarget.value.id;
    deleteForm.delete(`${base}/${id}`, { preserveScroll: true, onSuccess: () => {
        if (presetForm.preset === `custom-${id}`) presetForm.reset();
        deleteOpen.value = false;
        deleteTarget.value = null;
    } });
}
function exportPreset(preset: Preset) {
    const data = { version: 1, label: preset.label, description: preset.description, enabled: preset.enabled };
    const url = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'marketplace-feature-preset.json';
    link.click();
    URL.revokeObjectURL(url);
}
async function importPreset(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    importError.value = '';
    try {
        if (file.size > 65536) throw new Error('Preset file is too large.');
        const data = JSON.parse(await file.text());
        const keys = Object.keys(props.definitions);
        if (data?.version !== 1 || typeof data.label !== 'string' || typeof data.description !== 'string' || !data.enabled || typeof data.enabled !== 'object' || Object.keys(data.enabled).length !== keys.length || !keys.every(key => typeof data.enabled[key] === 'boolean')) throw new Error('Invalid or incompatible feature preset file.');
        editPreset();
        customForm.label = data.label;
        customForm.description = data.description;
        customForm.enabled = Object.fromEntries(keys.map(key => [key, data.enabled[key]]));
    } catch (error) {
        importError.value = error instanceof Error ? error.message : 'Unable to read preset.';
    }
}
function applyPreset() {
    if (busy.value || !selectedPreset.value || !changedCount.value) return;
    presetForm.post('/admin/feature-management/preset', {
        preserveScroll: true,
        onSuccess: () => { presetOpen.value = false; presetForm.reset(); },
        onError: () => { presetOpen.value = false; },
    });
}
const pending = ref<string | null>(null);
const confirmationOpen = ref(false);
const confirmationKey = ref<string | null>(null);

function save(key: string, next: boolean) {
    if (busy.value) return;
    pending.value = key;
    form.enabled = next;
    form.patch(`/admin/feature-management/${key}`, {
        preserveScroll: true,
        onFinish: () => {
            pending.value = null;
            confirmationOpen.value = false;
            confirmationKey.value = null;
        },
    });
}

function toggle(key: string) {
    if (busy.value || confirmationOpen.value || presetOpen.value) return;
    if (props.enabled[key]) {
        confirmationKey.value = key;
        confirmationOpen.value = true;
        return;
    }
    save(key, true);
}

function confirmDisable() {
    if (confirmationKey.value !== null) save(confirmationKey.value, false);
}

function cancelDisable() {
    if (!form.processing) {
        confirmationOpen.value = false;
        confirmationKey.value = null;
    }
}
</script>

<template>
    <Head title="Feature Management" />
    <div class="mx-auto w-full max-w-5xl space-y-6 p-6">
        <div>
            <h1 class="text-2xl font-semibold">Feature Management</h1>
            <p class="mt-2 text-sm text-muted-foreground">Configure optional functionality for this installation only. Changes do not affect other websites.</p>
        </div>
        <p class="rounded-lg border bg-muted/40 p-4 text-sm">Authentication, administration, security and site configuration always remain available. Disabling a module preserves its data. Dependent features become unavailable when a required module is disabled, but retain their own saved settings.</p>
        <div v-if="form.hasErrors" role="alert" class="text-sm text-destructive">{{ Object.values(form.errors).join(' ') }}</div>
        <section class="space-y-4 rounded-xl border bg-card p-5">
            <div>
                <h2 class="font-semibold">Website Type</h2>
                <p class="text-sm text-muted-foreground">Current configuration: {{ currentPreset }}</p>
                <p class="mt-1 text-sm text-muted-foreground">Apply a starting configuration, then customize any individual feature below.</p>
            </div>
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-48 flex-1">
                    <label for="website-preset" class="mb-1 block text-sm font-medium">Website preset</label>
                    <select id="website-preset" v-model="presetForm.preset" :disabled="busy || presetOpen || confirmationOpen || editing || deleteOpen" class="w-full rounded-md border bg-background px-3 py-2 text-sm">
                        <option value="">Choose a website type</option>
                        <option v-for="(preset, key) in presets" :key="key" :value="key">{{ preset.label }}</option>
                    </select>
                </div>
                <button type="button" class="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50" :disabled="busy || presetOpen || confirmationOpen || editing || deleteOpen || !selectedPreset || !changedCount" @click="presetOpen = true">Apply website preset</button>
            </div>
            <p v-if="selectedPreset" class="text-sm text-muted-foreground">{{ selectedPreset.description }} {{ changedCount }} feature setting(s) will change.</p>
            <p v-if="presetForm.hasErrors" role="alert" class="text-sm text-destructive">{{ Object.values(presetForm.errors).join(' ') }}</p>
        </section>
        <section class="space-y-4 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Custom Website Presets</h2>
            <p class="text-sm text-muted-foreground">Save, edit or transfer feature configurations. Saving or importing does not apply a preset.</p>
            <div class="flex flex-wrap gap-3">
                <button type="button" class="rounded-md border px-3 py-2 text-sm" :disabled="busy || editing || presetOpen || confirmationOpen || deleteOpen" @click="editPreset()">Save current configuration as preset</button>
                <label class="rounded-md border px-3 py-2 text-sm">Import JSON <input type="file" accept=".json,application/json" class="block text-xs" :disabled="busy || editing || presetOpen || confirmationOpen || deleteOpen" @change="importPreset" /></label>
            </div>
            <p v-if="importError" role="alert" class="text-sm text-destructive">{{ importError }}</p>
            <p v-if="!customPresets.length" class="text-sm text-muted-foreground">No saved custom presets.</p>
            <div v-for="preset in customPresets" :key="preset.id" class="flex flex-wrap items-center gap-3 border-t pt-3">
                <div class="min-w-40 flex-1"><p class="font-medium">{{ preset.label }}</p><p class="text-sm text-muted-foreground">{{ preset.description }}</p></div>
                <button type="button" class="rounded-md border px-3 py-1 text-sm" :disabled="busy || editing || presetOpen || confirmationOpen || deleteOpen" @click="editPreset(preset)">Edit</button>
                <button type="button" class="rounded-md border px-3 py-1 text-sm" @click="exportPreset(preset)">Export</button>
                <button type="button" class="rounded-md border px-3 py-1 text-sm text-destructive" :disabled="busy || editing || presetOpen || confirmationOpen || deleteOpen" @click="deleteTarget = preset; deleteOpen = true">Delete</button>
            </div>
            <p v-if="deleteForm.hasErrors" role="alert" class="text-sm text-destructive">{{ Object.values(deleteForm.errors).join(' ') }}</p>
            <form v-if="editing" class="space-y-4 rounded-lg border p-4" @submit.prevent="saveCustom">
                <h3 class="font-semibold">{{ editId === null ? 'New custom preset' : 'Edit custom preset' }}</h3>
                <label class="block text-sm">Name <input v-model="customForm.label" required maxlength="120" class="mt-1 block w-full rounded-md border bg-background p-2" /></label>
                <label class="block text-sm">Description <textarea v-model="customForm.description" maxlength="500" class="mt-1 block w-full rounded-md border bg-background p-2" /></label>
                <fieldset v-for="group in categorized" :key="group.title" class="space-y-2">
                    <legend class="text-sm font-medium">{{ group.title }}</legend>
                    <label v-for="key in group.keys" :key="key" class="flex items-center gap-2 text-sm"><input v-model="customForm.enabled[key]" type="checkbox" /> {{ definitions[key].label }}</label>
                </fieldset>
                <p class="text-xs text-muted-foreground">Dependent features retain their saved preference but are unavailable without their prerequisites.</p>
                <p v-if="customForm.hasErrors" role="alert" class="text-sm text-destructive">{{ Object.values(customForm.errors).join(' ') }}</p>
                <div class="flex gap-3"><button type="submit" class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground" :disabled="busy">Save preset</button><button type="button" class="rounded-md border px-4 py-2 text-sm" :disabled="busy" @click="editing = false">Cancel</button></div>
            </form>
        </section>
        <ConfirmActionDialog v-model:open="deleteOpen" :title="`Delete ${deleteTarget?.label ?? 'preset'}?`" description="Only the saved preset will be removed. Active feature settings and existing data remain unchanged." confirm-label="Delete preset" processing-label="Deleting..." :loading="deleteForm.processing" @confirm="deleteCustom" />
        <section v-for="group in categorized" :key="group.title" class="space-y-2">
            <h2 class="text-lg font-semibold">{{ group.title }}</h2>
            <div class="divide-y rounded-xl border bg-card">
            <div v-for="key in group.keys" :key="key" class="flex items-center justify-between gap-5 p-5">
                <div>
                    <h2 class="font-semibold">{{ definitions[key].label }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ definitions[key].description }}</p>
                    <p v-if="definitions[key].requires.length" class="mt-2 text-xs text-muted-foreground">Requires: {{ definitions[key].requires.map(required => definitions[required]?.label ?? required).join(', ') }}</p>
                    <p class="mt-2 text-xs font-medium">{{ !enabled[key] ? 'Disabled' : effective[key] ? 'Enabled' : 'Enabled preference — currently unavailable' }}</p>
                </div>
                <button type="button" role="switch" :aria-label="definitions[key].label" :aria-checked="enabled[key]" :disabled="busy || confirmationOpen || presetOpen || editing || deleteOpen" class="relative h-7 w-12 shrink-0 rounded-full border transition focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50" :class="enabled[key] ? 'bg-primary' : 'bg-muted'" @click="toggle(key)">
                    <span class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all" :class="enabled[key] ? 'left-6' : 'left-0.5'" />
                    <span v-if="pending === key" class="sr-only">Saving</span>
                </button>
            </div>
        </div>
        </section>
        <ConfirmActionDialog
            v-model:open="presetOpen"
            :title="`Apply ${selectedPreset?.label ?? 'website preset'}?`"
            :description="`This will change ${changedCount} feature setting(s) on this website only. Existing records are preserved. You can customize the switches afterward.`"
            confirm-label="Apply preset"
            processing-label="Applying..."
            :loading="presetForm.processing"
            @confirm="applyPreset"
        />
        <ConfirmActionDialog
            v-model:open="confirmationOpen"
            :title="confirmationKey ? `Disable ${definitions[confirmationKey].label}?` : 'Disable feature?'"
            description="This feature will be unavailable on this website. Dependent features may also become unavailable. Existing records and preferences will be preserved."
            confirm-label="Disable feature"
            processing-label="Disabling..."
            :loading="form.processing"
            @confirm="confirmDisable"
            @cancel="cancelDisable"
        />
    </div>
</template>
