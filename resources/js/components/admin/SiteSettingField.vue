<script setup lang="ts">
import { computed } from 'vue';
import FormField from '@/Components/Forms/FormField.vue';
import { Input } from '@/components/ui/input';


import type { SiteSetting } from '@/types/siteSetting';

const props = defineProps<{
    setting: SiteSetting;
    modelValue: string;
    error?: string;
    options?: Array<{ value: string; label: string }>;
}>();


const builtInOptions: Record<string, Array<{ value: string; label: string }>> = {
    hero_media_mode: [
        { value: 'automatic', label: 'Automatic — prefer video, then image' },
        { value: 'image', label: 'Image only' },
        { value: 'video', label: 'Video only' },
    ],
    hero_media_position: [
        { value: 'center', label: 'Center' },
        { value: 'top', label: 'Top' },
        { value: 'bottom', label: 'Bottom' },
        { value: 'left', label: 'Left' },
        { value: 'right', label: 'Right' },
    ],
    hero_height: [
        { value: 'compact', label: 'Compact' },
        { value: 'medium', label: 'Medium' },
        { value: 'large', label: 'Large' },
        { value: 'fullscreen', label: 'Fullscreen' },
    ],
    hero_text_alignment: [
        { value: 'left', label: 'Left' },
        { value: 'center', label: 'Center' },
        { value: 'right', label: 'Right' },
    ],
};

// Explicit allowlist: never offer assistance on URLs, identifiers or settings such as credentials.
const aiFields: Record<string, number> = {
    'general.site_tagline': 255,
    'seo.default_meta_title': 255, 'seo.default_meta_description': 500,
    'homepage.hero_eyebrow': 120, 'homepage.hero_title': 255, 'homepage.hero_description': 3000,
    'homepage.hero_primary_button_label': 120, 'homepage.hero_secondary_button_label': 120,
    'homepage.statistics_heading': 255, 'homepage.collections_eyebrow': 120, 'homepage.collections_title': 255,
    'homepage.collections_description': 3000, 'homepage.images_eyebrow': 120, 'homepage.images_title': 255,
    'homepage.images_description': 3000, 'homepage.articles_eyebrow': 120, 'homepage.articles_title': 255,
    'homepage.articles_description': 3000, 'homepage.why_title': 255, 'homepage.why_description': 3000,
    'homepage.cta_title': 255, 'homepage.cta_description': 3000, 'homepage.cta_button_label': 120,
};
const aiLimit = computed(() => ['text','textarea'].includes(props.setting.setting_type) ? aiFields[`${props.setting.group_name}.${props.setting.setting_key}`] : undefined);
const effectiveOptions = computed(() =>
    props.options ?? builtInOptions[props.setting.setting_key] ?? [],
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

function settingLabel(settingKey: string): string {
    return settingKey
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());
}

const booleanEnabled = computed(() =>
    ['true', '1', 'yes', 'on'].includes(String(props.modelValue).trim().toLowerCase()),
);

function updateBoolean(value: boolean) {
    emit('update:modelValue', value ? 'true' : 'false');
}

function updateValue(value: string | number) {
    emit('update:modelValue', String(value));
}
</script>

<template>
    <FormField
        :label="settingLabel(setting.setting_key)"
        :for-id="`setting-${setting.id}`"
        :description="setting.description ?? undefined"
        :error="error"
        :ai-text="aiLimit && !effectiveOptions.length ? modelValue : undefined"
        :ai-field="`Website ${setting.group_name} ${settingLabel(setting.setting_key)}`"
        :ai-max-length="aiLimit"
        :ai-single-line="setting.setting_type === 'text'"
        @update:ai-text="updateValue"
    >

        <select
            v-if="effectiveOptions.length"
            :id="`setting-${setting.id}`"
            :value="modelValue"
            class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
            @change="updateValue(($event.target as HTMLSelectElement).value)"
        >
            <option value="">Automatic fallback</option>
            <option v-for="option in effectiveOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
        </select>

        <div
            v-else-if="setting.setting_type === 'boolean'"
            class="flex items-start justify-between gap-4 rounded-md border p-4"
        >
            <div>
                <div class="text-sm font-medium">
                    {{ booleanEnabled ? 'Enabled' : 'Disabled' }}
                </div>

                <p class="mt-1 text-xs text-muted-foreground">
                    Toggle this setting on or off.
                </p>
            </div>

            <button
                :id="`setting-${setting.id}`"
                type="button"
                role="switch"
                :aria-label="settingLabel(setting.setting_key)"
                :aria-checked="booleanEnabled"
                class="relative h-7 w-12 shrink-0 rounded-full border transition focus-visible:outline-2 focus-visible:outline-offset-2"
                :class="booleanEnabled ? 'bg-primary' : 'bg-muted'"
                @click="updateBoolean(!booleanEnabled)"
            >
                <span
                    class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all"
                    :class="booleanEnabled ? 'left-6' : 'left-0.5'"
                />
            </button>
        </div>

        <textarea
            v-else-if="setting.setting_type === 'textarea'"
            :id="`setting-${setting.id}`"
            :value="modelValue"
            rows="4"
            class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-sm"
            @input="emit(
                'update:modelValue',
                ($event.target as HTMLTextAreaElement).value,
            )"
        />

        <div
            v-else-if="setting.setting_type === 'color'"
            class="flex items-center gap-3"
        >
            <Input
                :id="`setting-${setting.id}`"
                :model-value="modelValue"
                type="color"
                class="h-10 w-16 cursor-pointer p-1"
                @update:model-value="updateValue"
            />

            <Input
                :model-value="modelValue"
                type="text"
                placeholder="#000000"
                class="font-mono"
                @update:model-value="updateValue"
            />
        </div>

        <div
            v-else-if="setting.setting_type === 'image'"
            class="space-y-2"
        >
            <Input
                :id="`setting-${setting.id}`"
                :model-value="modelValue"
                type="text"
                placeholder="Image path or URL"
                @update:model-value="updateValue"
            />

            <p class="text-xs text-muted-foreground">
                Enter a storage path or full image URL.
            </p>

            <img
                v-if="modelValue"
                :src="modelValue"
                :alt="settingLabel(setting.setting_key)"
                class="max-h-40 rounded-md border object-contain"
            />
        </div>

        <Input
            v-else
            :id="`setting-${setting.id}`"
            :model-value="modelValue"
            :type="
                setting.setting_type === 'email'
                    ? 'email'
                    : setting.setting_type === 'url'
                        ? 'url'
                        : 'text'
            "
            @update:model-value="updateValue"
        />

        <div class="mt-2">
            <span
                :class="[
                    'inline-flex rounded-full border px-2 py-0.5 text-xs',
                    setting.is_public
                        ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-300'
                        : 'bg-muted text-muted-foreground',
                ]"
            >
                {{ setting.is_public ? 'Public setting' : 'Private setting' }}
            </span>
        </div>
    </FormField>
</template>
