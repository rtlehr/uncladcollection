<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CircleCheck, CircleAlert } from '@lucide/vue';
import { ref } from 'vue';

import PageHeader from '@/Components/Shared/PageHeader.vue';
import StatusBadge from '@/Components/Shared/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import type { AdminAsset, SelectOption } from '@/types/adminAsset';

const props = defineProps<{
    assets: AdminAsset[];
    filters: {
        search: string;
        type: string;
        status: string;
    };
    assetTypes: SelectOption[];
    statuses: SelectOption[];
}>();

const search = ref(props.filters.search ?? '');
const type = ref(props.filters.type ?? '');
const status = ref(props.filters.status ?? '');

function reload(): void {
    router.get(
        '/admin/assets',
        {
            search: search.value || undefined,
            asset_type: type.value || undefined,
            status: status.value || undefined,
        },
        {
            preserveState: true,
            replace: true,
        },
    );
}

function createAsset(): void {
    router.visit('/admin/assets/create');
}

function editAsset(assetId: number): void {
    router.visit(`/admin/assets/${assetId}/edit`);
}
const duplicateSource = ref<AdminAsset | null>(null);
const duplicateForm = useForm({ title: '', description: true, classification: true, keywords: true, previews: true, deliverables: true, pricing: true, configuration: true });
const copyOptions = [
    { key: 'description', label: 'Description' }, { key: 'classification', label: 'Collection and categories' },
    { key: 'keywords', label: 'Keywords and tags' }, { key: 'previews', label: 'Preview and presentation files' },
    { key: 'deliverables', label: 'Downloadable files' }, { key: 'pricing', label: 'Pricing, offerings and quantity tiers' },
    { key: 'configuration', label: 'Product options and pricing rules' },
] as const;
function openDuplicate(asset: AdminAsset): void {
    duplicateForm.reset(); duplicateForm.clearErrors();
    duplicateForm.title = asset.title.slice(0, 248) + ' - Copy';
    duplicateSource.value = asset;
}
function duplicateProduct(): void {
    if (!duplicateSource.value) return;
    duplicateForm.post(`/admin/assets/${duplicateSource.value.id}/duplicate-product`, { onSuccess: () => { duplicateSource.value = null; } });
}
</script>

<template>
    <Head title="Assets" />

    <div class="space-y-6 p-6">
        <PageHeader
            title="Assets"
            description="Manage digital, physical and hybrid products and their processing state."
        />

        <Button variant="outline" @click="router.visit('/admin/assets/inventory')">Inventory Management</Button>
        <Button variant="outline" @click="router.visit('/admin/assets/shipping')">Shipping Management</Button>

        <div class="flex flex-wrap gap-3 rounded-xl border p-4">
            <input
                v-model="search"
                class="h-10 min-w-64 rounded-md border bg-background px-3 text-sm"
                placeholder="Search assets..."
                @keyup.enter="reload"
            />

            <select
                v-model="type"
                class="h-10 rounded-md border bg-background px-3 text-sm"
                @change="reload"
            >
                <option value="">All types</option>

                <option
                    v-for="option in assetTypes"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>

            <select
                v-model="status"
                class="h-10 rounded-md border bg-background px-3 text-sm"
                @change="reload"
            >
                <option value="">All statuses</option>

                <option
                    v-for="option in statuses"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>

            <Button
                type="button"
                variant="outline"
                @click="reload"
            >
                Search
            </Button>

            <Button type="button" class="ml-auto" @click="router.visit('/admin/assets/product-wizard')">Create Product</Button>
            <Button
                type="button"
                variant="outline"
                @click="createAsset"
            >
                Advanced Asset Editor
            </Button>
        </div>

        <form v-if="duplicateSource" class="space-y-4 rounded-xl border p-4" @submit.prevent="duplicateProduct">
            <h2 class="text-lg font-semibold">Duplicate {{ duplicateSource.title }}</h2>
            <label class="block text-sm">New product name <input v-model="duplicateForm.title" maxlength="255" required class="mt-1 block w-full rounded-md border bg-background p-2" /></label>
            <p v-for="(error, key) in duplicateForm.errors" :key="key" class="text-sm text-destructive">{{ error }}</p>
            <div class="grid gap-3 md:grid-cols-2">
                <label v-for="option in copyOptions" :key="option.key" class="flex gap-2 text-sm"><input v-model="duplicateForm[option.key]" type="checkbox" />{{ option.label }}</label>
            </div>
            <p class="text-sm text-muted-foreground">Delivery type and shipping requirements are retained. Files are copied independently. Orders, sales, licenses and customer history are never copied. The copy is an inactive draft.</p>
            <div class="flex gap-2"><Button type="submit" :disabled="duplicateForm.processing">{{ duplicateForm.processing ? 'Copying…' : 'Create draft copy' }}</Button><Button type="button" variant="outline" :disabled="duplicateForm.processing" @click="duplicateSource = null">Cancel</Button></div>
        </form>
        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-3">Asset</th>
                        <th class="p-3">Type</th>
                        <th class="p-3">Status</th>
                        <th class="p-3">Files</th>
                        <th class="p-3">Collection</th><th class="p-3">Health</th>
                        <th class="p-3 text-right">Actions</th>
                    </tr>
                </thead>

                <tbody>
                    <tr
                        v-for="asset in assets"
                        :key="asset.id"
                        class="border-t"
                    >
                        <td class="p-3">
                            <div class="font-medium">
                                {{ asset.title }}
                            </div>

                            <div class="text-xs text-muted-foreground">
                                {{ asset.slug }}
                            </div>
                        </td>

                        <td class="p-3">
                            {{ asset.asset_type.replace('_', ' ') }}
                        </td>

                        <td class="p-3">
                            <StatusBadge :status="asset.status" />
                        </td>

                        <td class="p-3">
                            {{ asset.active_files_count }} active
                        </td>

                        <td class="p-3">
                            {{ asset.collection?.name ?? '—' }}
                        </td>

                        <td class="p-3">
                            <div class="flex items-center gap-2">
                                <CircleCheck v-if="asset.health.score >= 90" class="h-4 w-4 text-emerald-600" />
                                <CircleAlert v-else class="h-4 w-4 text-amber-600" />
                                <span class="font-medium tabular-nums">{{ asset.health.score }}%</span>
                            </div>
                            <div class="mt-1 h-1.5 w-24 overflow-hidden rounded-full bg-muted">
                                <div class="h-full rounded-full bg-primary" :style="{ width: `${asset.health.score}%` }" />
                            </div>
                        </td>

                        <td class="p-3 text-right">
                            <div class="flex flex-wrap justify-end gap-2">
                            <Button type="button" size="sm" @click="router.visit(`/admin/assets/${asset.id}/product-edit`)">Edit Product</Button>
                            <Button type="button" size="sm" variant="outline" @click="openDuplicate(asset)">Duplicate</Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                @click="editAsset(asset.id)"
                            >
                                Advanced
                            </Button>
                            </div>
                        </td>
                    </tr>

                    <tr v-if="!assets.length">
                        <td
                            colspan="7"
                            class="p-8 text-center text-muted-foreground"
                        >
                            No assets found.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>