<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Download,
    ExternalLink,
    Pencil,
    Plus,
    Trash2,
    Upload,
} from '@lucide/vue';
import { ref } from 'vue';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
const importHomepageOpen = ref(false);
const importingHomepage = ref(false);
function importHomepage() { importingHomepage.value = true; router.post('/admin/public-pages/import-homepage', {}, { onFinish: () => { importingHomepage.value = false; } }); }

import PageHeader from '@/Components/Shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type PublicPageListItem = {
    id: number;
    title: string;
    slug: string;
    page_type: string;
    status: string;
    navigation_locations?: string[] | null;
};

const props = defineProps<{
    homepageId: number | null;
    footerId: number | null;
    pages: {
        data: PublicPageListItem[];
        links?: Array<{
            label: string;
            url: string | null;
            active: boolean;
        }>;
    };
    filters: {
        search?: string;
        status?: string;
    };
}>();

const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');

function apply(): void {
    router.get(
        '/admin/public-pages',
        {
            search: search.value,
            status: status.value,
        },
        {
            preserveState: true,
            replace: true,
        },
    );
}

const deleting = ref(false);
const deleteOpen = ref(false);
const deletePage = ref<PublicPageListItem | null>(null);
const deleteError = ref('');
function remove(page: PublicPageListItem): void {
    if (page.id === props.homepageId || page.id === props.footerId) return;
    deleteError.value = '';
    deletePage.value = page;
    deleteOpen.value = true;
}
function confirmDelete(): void {
    if (!deletePage.value || deleting.value) return;
    deleting.value = true;
    router.delete(`/admin/public-pages/${deletePage.value.slug}`, {
        preserveScroll: true,
        onSuccess: () => { deleteOpen.value = false; deletePage.value = null; },
        onError: errors => { deleteError.value = String(Object.values(errors)[0] ?? 'Unable to delete page.'); deleteOpen.value = false; },
        onFinish: () => { deleting.value = false; },
    });
}

function publicPageHref(page: PublicPageListItem): string {
    if (page.id === props.homepageId) return '/';
    return page.page_type === 'support'
        ? '/support'
        : `/${page.slug}`;
}

function importSeed(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file) {
        return;
    }

    const formData = new FormData();
    formData.append('file', file);
    formData.append('mode', 'merge');

    router.post('/admin/public-pages/import', formData);
}
</script>

<template>
    <Head title="Public Pages" />

    <AppLayout>
        <ConfirmActionDialog v-model:open="importHomepageOpen" title="Import homepage as a new draft?" description="Creates a separate editable page from current homepage settings. Existing pages and the live homepage are unchanged. Statistics, ads, campaign media and exact discovery configuration are not imported." confirm-label="Create draft" @confirm="importHomepage" />
        <ConfirmActionDialog v-model:open="deleteOpen" :title="`Delete ${deletePage?.title ?? 'page'}?`" description="This removes the page from the website. This action cannot be undone from this screen." confirm-label="Delete page" destructive :loading="deleting" @confirm="confirmDelete" />
        <div class="space-y-6 p-6">
            <p v-if="deleteError" role="alert" class="text-sm text-destructive">{{ deleteError }}</p>
            <PageHeader
                title="Public Pages"
                description="Manage lightweight informational pages for the public site."
            >
                <template #actions>
                    <div class="flex flex-wrap gap-2">
                        <Button variant="outline" as-child><Link href="/admin/cms-templates/manage">Template Library</Link></Button>
                        <Button variant="outline" :disabled="importingHomepage" @click="importHomepageOpen = true">Import Homepage Draft</Button>
                        <Button variant="outline" as-child>
                            <a href="/admin/public-pages/export">
                                <Download class="mr-2 h-4 w-4" />
                                Export Seed
                            </a>
                        </Button>

                        <label
                            class="inline-flex cursor-pointer items-center rounded-md border px-4 py-2 text-sm font-medium"
                        >
                            <Upload class="mr-2 h-4 w-4" />
                            Import Seed

                            <input
                                type="file"
                                accept="application/json,.json"
                                class="sr-only"
                                @change="importSeed"
                            />
                        </label>

                        <Button as-child>
                            <Link href="/admin/public-pages/create">
                                <Plus class="mr-2 h-4 w-4" />
                                Add Page
                            </Link>
                        </Button>
                    </div>
                </template>
            </PageHeader>

            <div
                class="flex flex-col gap-3 rounded-xl border p-4 sm:flex-row"
            >
                <Input
                    v-model="search"
                    placeholder="Search title or slug"
                    @keyup.enter="apply"
                />

                <select
                    v-model="status"
                    class="h-10 rounded-md border bg-background px-3"
                >
                    <option value="">All statuses</option>
                    <option value="draft">Draft</option>
                    <option value="published">Published</option>
                </select>

                <Button variant="outline" @click="apply">
                    Filter
                </Button>
            </div>

            <div class="overflow-hidden rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="p-4">Page</th>
                            <th class="p-4">Type</th>
                            <th class="p-4">Status</th>
                            <th class="p-4">Navigation</th>
                            <th class="p-4 text-right">Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr
                            v-for="page in pages.data"
                            :key="page.id"
                            class="border-t"
                        >
                            <td class="p-4">
                                <div class="font-medium">
                                    {{ page.title }}
                                    <span v-if="page.id === footerId" class="ml-2 rounded border px-2 py-0.5 text-xs">Selected footer</span>
                                    <span v-if="page.id === homepageId" class="ml-2 rounded border px-2 py-0.5 text-xs">Selected homepage</span>
                                </div>

                                <div class="text-muted-foreground">
                                    {{ publicPageHref(page) }}
                                </div>
                            </td>

                            <td class="p-4 capitalize">
                                {{ page.page_type }}
                            </td>

                            <td class="p-4">
                                <span
                                    class="rounded-full border px-2.5 py-1 text-xs capitalize"
                                >
                                    {{ page.status }}
                                </span>
                            </td>

                            <td class="p-4">
                                {{
                                    (page.navigation_locations ?? []).length
                                        ? page.navigation_locations?.join(', ')
                                        : 'Hidden'
                                }}
                            </td>

                            <td class="p-4">
                                <div class="flex flex-wrap justify-end gap-2">
                                    <Button variant="outline" size="sm" as-child>
                                        <Link :href="`/admin/public-pages/${page.slug}/builder`">Page Builder</Link>
                                    </Button>
                                    <Button
                                        v-if="page.status === 'published'"
                                        size="icon"
                                        variant="ghost"
                                        as-child
                                    >
                                        <a
                                            :href="publicPageHref(page)"
                                            target="_blank"
                                            :aria-label="`Preview ${page.title}`"
                                        >
                                            <ExternalLink class="h-4 w-4" />
                                        </a>
                                    </Button>

                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        as-child
                                    >
                                        <Link
                                            :href="`/admin/public-pages/${page.slug}/edit`"
                                        >
                                            <Pencil class="h-4 w-4" />
                                        </Link>
                                    </Button>

                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        :disabled="page.id === homepageId || page.id === footerId || deleting"
                                        :title="page.id === homepageId || page.id === footerId ? 'Change homepage or footer in Site Settings before deleting' : 'Delete page'"
                                        @click="remove(page)"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </Button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="!pages.data.length">
                            <td
                                colspan="5"
                                class="p-10 text-center text-muted-foreground"
                            >
                                No public pages found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="pages.links?.length"
                class="flex flex-wrap gap-2"
            >
                <template
                    v-for="link in pages.links"
                    :key="link.label"
                >
                    <Button
                        v-if="link.url"
                        size="sm"
                        :variant="link.active ? 'default' : 'outline'"
                        as-child
                    >
                        <Link
                            :href="link.url"
                        >
                            <span v-html="link.label" />
                        </Link>
                    </Button>
                </template>
            </div>
        </div>
    </AppLayout>
</template>
