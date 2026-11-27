<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    ChevronRight,
    CircleAlert,
    Settings2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { homepageSections, normalizeHomepageOrder } from '@/lib/homepageLayout';

import BrandingSettingsPanel from '@/components/admin/BrandingSettingsPanel.vue';
import SiteSettingField from '@/components/admin/SiteSettingField.vue';
import FormActions from '@/Components/Forms/FormActions.vue';
import PageHeader from '@/Components/Shared/PageHeader.vue';

import type {
    GroupedSiteSettings,
    SiteSettingFormValue,
} from '@/types/siteSetting';

type GroupName = keyof GroupedSiteSettings & string;

type SettingsGroupDefinition = {
    title: string;
    description: string;
};

const props = defineProps<{
    settings: GroupedSiteSettings;
    heroAssetOptions: Array<{
        value: string;
        label: string;
    }>;
}>();

const groupDefinitions: Record<string, SettingsGroupDefinition> = {
    general: {
        title: 'General',
        description:
            'Control the public site name, tagline, contact information, and other general identity settings.',
    },

    terminology: {
        title: 'Website Terminology',
        description: 'Choose public labels for your marketplace, items, creators, collections and articles. Blank values use neutral defaults. Custom homepage and campaign button labels take precedence.',
    },

    branding: {
        title: 'Branding',
        description:
            'Manage logos, icons, brand imagery, and other visual identity elements used throughout the site.',
    },

    theme: {
        title: 'Theme & Appearance',
        description:
            'Set the primary colors, visual theme, and appearance options used across public and administrative pages.',
    },

    homepage: {
        title: 'Homepage',
        description:
            'Control homepage headlines, calls to action, visible sections, hero presentation, and featured content.',
    },

    hero: {
        title: 'Homepage Hero',
        description:
            'Configure the homepage hero media, layout, overlay, autoplay behavior, positioning, and promotional text.',
    },

    contact: {
        title: 'Contact Information',
        description:
            'Manage the public contact details shown in the footer, support pages, invoices, and other customer-facing areas.',
    },

    social: {
        title: 'Social Media',
        description:
            'Add links to the organization’s social profiles and control which social channels appear publicly.',
    },

    seo: {
        title: 'SEO & Sharing',
        description:
            'Set default search-engine titles, descriptions, sharing images, and metadata used when a page has no custom SEO content.',
    },

    commerce: {
        title: 'Commerce',
        description:
            'Manage marketplace, purchasing, licensing, checkout, and customer-order settings.',
    },

    email: {
        title: 'Email',
        description:
            'Control the sender identity and default wording used for automated site and commerce emails.',
    },

    legal: {
        title: 'Legal',
        description:
            'Manage copyright notices, licensing language, privacy references, terms, and other legal information.',
    },

    footer: {
        title: 'Footer',
        description:
            'Control the text, links, contact details, and supporting information displayed in the public site footer.',
    },

    analytics: {
        title: 'Analytics',
        description:
            'Configure analytics, tracking, and measurement settings used to understand site usage and campaign performance.',
    },

    integrations: {
        title: 'Integrations',
        description:
            'Manage settings for connected services and external platforms used by the application.',
    },
};

const preferredGroupOrder = [
    'general',
    'terminology',
    'branding',
    'theme',
    'homepage',
    'hero',
    'commerce',
    'contact',
    'social',
    'seo',
    'email',
    'legal',
    'footer',
    'analytics',
    'integrations',
];

const orderedGroups = computed(() => {
    const availableGroups = Object.keys(props.settings);

    return [...availableGroups].sort((first, second) => {
        const firstPosition = preferredGroupOrder.indexOf(first);
        const secondPosition = preferredGroupOrder.indexOf(second);

        if (firstPosition === -1 && secondPosition === -1) {
            return first.localeCompare(second);
        }

        if (firstPosition === -1) {
            return 1;
        }

        if (secondPosition === -1) {
            return -1;
        }

        return firstPosition - secondPosition;
    });
});

const activeGroup = ref<GroupName>(
    (orderedGroups.value[0] ?? '') as GroupName,
);

const form = useForm<{
    settings: SiteSettingFormValue[];
    branding_uploads: Record<string, File | null>;
    branding_remove: Record<string, boolean>;
}>({
    settings: Object.values(props.settings)
        .flat()
        .map((setting) => ({
            id: setting.id,
            setting_value: setting.setting_value ?? '',
        })),
    branding_uploads: {},
    branding_remove: {},
});

const formValuesById = computed(() => {
    return new Map(
        form.settings.map((setting, index) => [
            setting.id,
            index,
        ]),
    );
});

const activeGroupSettings = computed(() => {
    if (!activeGroup.value) {
        return [];
    }

    return props.settings[activeGroup.value] ?? [];
});

const homepageOrderSetting = computed(() => props.settings.homepage?.find(setting => setting.setting_key === 'section_order'));
const homepageOrder = computed(() => normalizeHomepageOrder(homepageOrderSetting.value ? settingValue(homepageOrderSetting.value.id) : null));
const visibleGroupSettings = computed(() => activeGroupSettings.value.filter(setting => setting.setting_key !== 'section_order' || activeGroup.value !== 'homepage'));

type SettingSectionDefinition = { title: string; description: string; keys: string[] };
const heroSections: SettingSectionDefinition[] = [
    { title: 'Hero content', description: 'Control visibility and introductory text.', keys: ['show_hero', 'hero_eyebrow', 'hero_title', 'hero_description'] },
    { title: 'Hero buttons', description: 'Configure the primary and secondary calls to action.', keys: ['hero_primary_button_label', 'hero_primary_button_url', 'hero_secondary_button_label', 'hero_secondary_button_url'] },
    { title: 'Hero media and appearance', description: 'Choose media, sizing, positioning and text alignment.', keys: ['hero_asset_id', 'hero_image_id', 'hero_media_mode', 'hero_height', 'hero_media_position', 'hero_text_alignment', 'hero_overlay_opacity', 'hero_show_asset_caption'] },
    { title: 'Hero video playback', description: 'Configure automatic playback and looping.', keys: ['hero_video_autoplay_first_visit', 'hero_mobile_autoplay', 'hero_video_loop'] },
];
const homepageSettingSections: SettingSectionDefinition[] = [
    ...heroSections,
    { title: 'Advertising', description: 'Control the homepage advertising placement.', keys: ['show_advertisement'] },
    { title: 'Statistics', description: 'Show marketplace statistics and configure the heading.', keys: ['show_statistics', 'statistics_heading'] },
    { title: 'About us', description: 'Configure the introductory About section.', keys: ['show_about', 'about_eyebrow', 'why_title', 'why_description'] },
    ...[1, 2, 3, 4].map(number => ({ title: `About card ${number}`, description: 'Customize this informational card.', keys: [`about_card_${number}_title`, `about_card_${number}_description`] })),
    { title: 'Featured collections', description: 'Configure the featured collections section.', keys: ['show_featured_collections', 'collections_eyebrow', 'collections_title', 'collections_description', 'featured_collection_ids'] },
    { title: 'Marketplace discovery', description: 'Control the discovery area and featured images.', keys: ['show_discovery', 'show_featured_images', 'images_eyebrow', 'images_title', 'images_description', 'featured_image_ids'] },
    { title: 'Latest articles', description: 'Configure the latest blog articles section.', keys: ['show_latest_articles', 'articles_eyebrow', 'articles_title', 'articles_description'] },
    { title: 'Closing call to action', description: 'Configure the closing section and button.', keys: ['show_cta', 'cta_title', 'cta_description', 'cta_button_label'] },
];
const visibleSettingSections = computed(() => {
    const settings = visibleGroupSettings.value;
    const definitions = activeGroup.value === 'homepage' ? homepageSettingSections : activeGroup.value === 'hero' ? heroSections : [];
    if (!definitions.length) return [{ title: '', description: '', settings }];
    const assigned = new Set<number>();
    const sections = definitions.map(definition => {
        const members = definition.keys.flatMap(key => settings.filter(setting => setting.setting_key === key && !assigned.has(setting.id)));
        members.forEach(setting => assigned.add(setting.id));
        return { title: definition.title, description: definition.description, settings: members };
    }).filter(section => section.settings.length > 0);
    const remaining = settings.filter(setting => !assigned.has(setting.id));
    if (remaining.length) sections.push({ title: 'Additional settings', description: 'Other settings for this area.', settings: remaining });
    return sections;
});

function moveHomepageSection(index: number, direction: number) {
    const setting = homepageOrderSetting.value;
    const order = [...homepageOrder.value];
    const target = index + direction;
    if (!setting || target < 0 || target >= order.length) return;
    [order[index], order[target]] = [order[target], order[index]];
    updateSettingValue(setting.id, JSON.stringify(order));
}
function resetHomepageOrder() {
    if (homepageOrderSetting.value) updateSettingValue(homepageOrderSetting.value.id, JSON.stringify(homepageSections.map(section => section.key)));
}

const activeGroupDefinition = computed(() => {
    return groupDefinition(activeGroup.value);
});

function fallbackGroupLabel(groupName: string): string {
    return groupName
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (character) => character.toUpperCase());
}

function groupDefinition(
    groupName: string,
): SettingsGroupDefinition {
    return (
        groupDefinitions[groupName] ?? {
            title: fallbackGroupLabel(groupName),
            description:
                'Manage the settings and public behavior associated with this section of the site.',
        }
    );
}

function settingValue(settingId: number): string {
    const index = formValuesById.value.get(settingId);

    return index === undefined
        ? ''
        : form.settings[index].setting_value;
}

function updateSettingValue(
    settingId: number,
    value: string,
): void {
    const index = formValuesById.value.get(settingId);

    if (index === undefined) {
        return;
    }

    form.settings = form.settings.map((setting, position) =>
        position === index ? { ...setting, setting_value: value } : setting,
    );
}

function settingError(
    settingId: number,
): string | undefined {
    return (
        form.errors[`settings.${formValuesById.value.get(settingId)}.setting_value`]
        ?? form.errors[`settings.${settingId}`]
        ?? undefined
    );
}

function groupHasError(groupName: string): boolean {
    const groupSettings = props.settings[groupName] ?? [];

    return groupSettings.some(
        (setting) => Boolean(settingError(setting.id)),
    );
}

function groupDirtyCount(groupName: string): number {
    const groupSettings = props.settings[groupName] ?? [];

    return groupSettings.filter((setting) => {
        const formIndex = formValuesById.value.get(setting.id);

        if (formIndex === undefined) {
            return false;
        }

        const originalValue = setting.setting_value ?? '';
        const currentValue =
            form.settings[formIndex].setting_value ?? '';

        return originalValue !== currentValue;
    }).length;
}

const hasUnsavedChanges = computed(() =>
    orderedGroups.value.some((group) => groupDirtyCount(group) > 0)
    || Object.values(form.branding_uploads).some((file) => file !== null)
    || Object.values(form.branding_remove).some(Boolean),
);

function selectGroup(groupName: string): void {
    activeGroup.value = groupName as GroupName;
}

const brandingValues = computed<Record<number, string>>(() => Object.fromEntries(form.settings.map(item => [item.id, item.setting_value])));
const brandingErrors = computed<Record<string, string | undefined>>(() => Object.fromEntries([...Object.keys(form.branding_uploads).map(key => [key, form.errors[`branding_uploads.${key}`]]), ...form.settings.map((item, index) => [String(item.id), form.errors[`settings.${index}.setting_value`]])]));
function updateBrandingUpload(key: string, file: File | null): void {
    form.branding_uploads = {
        ...form.branding_uploads,
        [key]: file,
    };
}

function updateBrandingRemoval(key: string, value: boolean): void {
    form.branding_remove = {
        ...form.branding_remove,
        [key]: value,
    };
}

function submit(): void {
    if (form.processing || !hasUnsavedChanges.value) return;

    form.post('/admin/site-settings', {
        forceFormData: true,
        preserveScroll: true,

        onSuccess: () => {
            form.settings = Object.values(props.settings).flat().map((setting) => ({
                id: setting.id,
                setting_value: setting.setting_value ?? '',
            }));
            form.branding_uploads = {};
            form.branding_remove = {};
            form.defaults();
        },
        onError: () => {
            const groupWithError = orderedGroups.value.find(
                (groupName) => groupHasError(groupName),
            );

            if (groupWithError) {
                activeGroup.value = groupWithError as GroupName;
            }
        },
    });
}
</script>

<template>
    <Head title="Site Settings" />

    <div class="space-y-8 p-6">
        <PageHeader
            title="Site Settings"
            description="Manage branding, homepage presentation, commerce preferences, contact information, SEO, social links, and other public site configuration."
        />

        <form
            class="space-y-6"
            @submit.prevent="submit"
        >
            <div
                class="overflow-hidden rounded-2xl border border-border bg-background shadow-sm"
            >
                <!-- Mobile tab selector -->
                <div
                    class="border-b border-border p-4 lg:hidden"
                >
                    <label
                        for="settings-section"
                        class="mb-2 block text-sm font-medium"
                    >
                        Settings section
                    </label>

                    <select
                        id="settings-section"
                        v-model="activeGroup"
                        class="h-11 w-full rounded-lg border border-input bg-background px-3 text-sm"
                    >
                        <option
                            v-for="groupName in orderedGroups"
                            :key="groupName"
                            :value="groupName"
                        >
                            {{ groupDefinition(groupName).title }}
                        </option>
                    </select>
                </div>

                <div class="lg:grid lg:grid-cols-[280px_minmax(0,1fr)]">
                    <!-- Desktop tabs -->
                    <aside
                        class="hidden border-r border-border bg-muted/20 p-3 lg:block"
                    >
                        <div class="px-3 pb-3 pt-2">
                            <div
                                class="flex items-center gap-2 text-sm font-semibold"
                            >
                                <Settings2 class="h-4 w-4" />
                                Settings Sections
                            </div>

                            <p
                                class="mt-1 text-xs leading-5 text-muted-foreground"
                            >
                                Select a section to review and update its
                                settings.
                            </p>
                        </div>

                        <nav
                            class="space-y-1"
                            aria-label="Site settings sections"
                        >
                            <button
                                v-for="groupName in orderedGroups"
                                :key="groupName"
                                type="button"
                                :class="[
                                    'group flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left transition',
                                    activeGroup === groupName
                                        ? 'bg-background text-foreground shadow-sm ring-1 ring-border'
                                        : 'text-muted-foreground hover:bg-background/70 hover:text-foreground',
                                ]"
                                @click="selectGroup(groupName)"
                            >
                                <div class="min-w-0 flex-1">
                                    <div
                                        class="flex items-center gap-2"
                                    >
                                        <span
                                            class="truncate text-sm font-medium"
                                        >
                                            {{
                                                groupDefinition(
                                                    groupName,
                                                ).title
                                            }}
                                        </span>

                                        <CircleAlert
                                            v-if="
                                                groupHasError(
                                                    groupName,
                                                )
                                            "
                                            class="h-4 w-4 shrink-0 text-destructive"
                                        />
                                    </div>

                                    <div
                                        class="mt-1 flex items-center gap-2 text-xs text-muted-foreground"
                                    >
                                        <span>
                                            {{
                                                settings[groupName]
                                                    ?.length ?? 0
                                            }}
                                            settings
                                        </span>

                                        <span
                                            v-if="
                                                groupDirtyCount(
                                                    groupName,
                                                )
                                            "
                                            class="rounded-full bg-primary/10 px-2 py-0.5 font-medium text-primary"
                                        >
                                            {{
                                                groupDirtyCount(
                                                    groupName,
                                                )
                                            }}
                                            changed
                                        </span>
                                    </div>
                                </div>

                                <ChevronRight
                                    :class="[
                                        'h-4 w-4 shrink-0 transition',
                                        activeGroup === groupName
                                            ? 'translate-x-0 text-foreground'
                                            : '-translate-x-1 opacity-0 group-hover:translate-x-0 group-hover:opacity-100',
                                    ]"
                                />
                            </button>
                        </nav>
                    </aside>

                    <!-- Active section -->
                    <section class="min-w-0">
                        <header
                            class="border-b border-border bg-muted/10 px-5 py-6 sm:px-7"
                        >
                            <div
                                class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                            >
                                <div class="max-w-3xl">
                                    <p
                                        class="text-xs font-semibold uppercase tracking-[0.16em] text-primary"
                                    >
                                        Site Settings
                                    </p>

                                    <h2
                                        class="mt-2 text-2xl font-semibold tracking-tight"
                                    >
                                        {{
                                            activeGroupDefinition.title
                                        }}
                                    </h2>

                                    <p
                                        class="mt-2 text-sm leading-6 text-muted-foreground"
                                    >
                                        {{
                                            activeGroupDefinition.description
                                        }}
                                    </p>
                                </div>

                                <div
                                    class="shrink-0 rounded-full border border-border bg-background px-3 py-1.5 text-xs font-medium text-muted-foreground"
                                >
                                    {{ activeGroupSettings.length }}
                                    setting{{
                                        activeGroupSettings.length === 1
                                            ? ''
                                            : 's'
                                    }}
                                </div>
                            </div>
                        </header>

                        <div class="p-5 sm:p-7">
                            <div v-if="activeGroup === 'homepage' && homepageOrderSetting" class="mb-8 space-y-3 rounded-lg border p-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h3 class="font-semibold">Homepage section order</h3>
                                    <button type="button" class="rounded-md border px-3 py-1 text-sm" @click="resetHomepageOrder">Reset order</button>
                                </div>
                                <p class="text-sm text-muted-foreground">Hero and advertising remain at the top when enabled. Reorder the remaining sections, then save settings. Disabled features and empty sections are still hidden.</p>
                                <div v-for="(key, index) in homepageOrder" :key="key" class="flex items-center gap-2 rounded-md border p-2">
                                    <span class="flex-1 text-sm">{{ index + 1 }}. {{ homepageSections.find(section => section.key === key)?.label }}</span>
                                    <button type="button" class="rounded border px-2 py-1 text-sm disabled:opacity-40" :disabled="index === 0" :aria-label="`Move ${key} up`" @click="moveHomepageSection(index, -1)">↑</button>
                                    <button type="button" class="rounded border px-2 py-1 text-sm disabled:opacity-40" :disabled="index === homepageOrder.length - 1" :aria-label="`Move ${key} down`" @click="moveHomepageSection(index, 1)">↓</button>
                                </div>
                                <p v-if="settingError(homepageOrderSetting.id)" class="text-sm text-destructive">{{ settingError(homepageOrderSetting.id) }}</p>
                            </div>
                            <BrandingSettingsPanel
                                v-if="activeGroup === 'branding'"
                                :settings="activeGroupSettings"
                                :values="brandingValues"
                                :uploads="form.branding_uploads"
                                :removals="form.branding_remove"
                                :errors="brandingErrors"
                                @update:value="updateSettingValue"
                                @update:upload="updateBrandingUpload"
                                @update:remove="updateBrandingRemoval"
                            />

                            <div v-else-if="activeGroupSettings.length" class="space-y-6">
                                <section v-for="section in visibleSettingSections" :key="section.title" :class="section.title ? 'rounded-xl border border-border' : ''">
                                    <header v-if="section.title" class="rounded-t-xl border-b border-border bg-muted/30 px-4 py-3 sm:px-5">
                                        <h3 class="font-semibold">{{ section.title }}</h3>
                                        <p class="mt-1 text-sm text-muted-foreground">{{ section.description }}</p>
                                    </header>
                                    <div :class="['grid gap-x-8 gap-y-7 xl:grid-cols-2', section.title ? 'p-4 sm:p-5' : '']">
                                        <SiteSettingField
                                            v-for="setting in section.settings"
                                            :key="setting.id"
                                            :setting="setting"
                                            :model-value="
                                                settingValue(setting.id)
                                            "
                                            :error="
                                                settingError(setting.id)
                                            "
                                            :options="
                                                setting.setting_key
                                                    === 'hero_asset_id'
                                                    ? heroAssetOptions
                                                    : undefined
                                            "
                                            @update:model-value="
                                                updateSettingValue(
                                                    setting.id,
                                                    $event,
                                                )
                                            "
                                        />
                                    </div>
                                </section>
                            </div>

                            <div
                                v-else
                                class="rounded-xl border border-dashed border-border p-10 text-center"
                            >
                                <Settings2
                                    class="mx-auto h-8 w-8 text-muted-foreground"
                                />

                                <h3 class="mt-3 font-semibold">
                                    No settings in this section
                                </h3>

                                <p
                                    class="mt-1 text-sm text-muted-foreground"
                                >
                                    Settings added to this group will
                                    appear here automatically.
                                </p>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <FormActions
                submit-label="Save Settings"
                processing-label="Saving..."
                :processing="form.processing"
                :disabled="!hasUnsavedChanges"
                :show-cancel="false"
                sticky
            />
        </form>
    </div>
</template>