<script setup lang="ts">
import ProductImageGallery from '@/components/Assets/Public/ProductImageGallery.vue';
import RichTextEditorV2 from '@/components/admin/RichTextEditorV2.vue';
import ImageAiAssist from '@/components/ai/ImageAiAssist.vue';
import { useMarketplaceFeatures } from '@/composables/useMarketplaceFeatures';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import AdminSectionNavigator from '@/components/admin/AdminSectionNavigator.vue';
import AdminAssetWorkspaceHeader from '@/components/admin/assets/AdminAssetWorkspaceHeader.vue';
import AssetAiAssistant from '@/components/admin/assets/AssetAiAssistant.vue';
import AssetConfigurationBuilder from '@/components/admin/assets/AssetConfigurationBuilder.vue';
import AssetFileDropzone from '@/components/admin/assets/AssetFileDropzone.vue';
import AssetFileRelationshipManager from '@/components/admin/assets/AssetFileRelationshipManager.vue';
import AssetFileWorkspace from '@/components/admin/assets/AssetFileWorkspace.vue';
import AssetHealthCard from '@/components/admin/assets/AssetHealthCard.vue';
import AssetMarketplaceImageEditor from '@/components/admin/assets/AssetMarketplaceImageEditor.vue';
import AssetOfferingBuilder from '@/components/admin/assets/AssetOfferingBuilder.vue';
import AssetOfferingMatrix from '@/components/admin/assets/AssetOfferingMatrix.vue';
import CreatableTagInput from '@/components/admin/tags/CreatableTagInput.vue';
import FormActions from '@/Components/Forms/FormActions.vue';
import FormField from '@/Components/Forms/FormField.vue';
import FormSection from '@/Components/Forms/FormSection.vue';
import type { ImageEditData } from '@/components/media/ImageEditorDialog.vue';
import ConfirmActionDialog from '@/Components/Shared/ConfirmActionDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AssetFilePreviewGallery from '@/components/unclad/assets/AssetFilePreviewGallery.vue';
import { useDeleteConfirmation } from '@/composables/useDeleteConfirmation';
import type {
    AdminAsset,
    AdminAssetFile,
    AdminAssetFileRelationship,
    AssetFileRelationshipTypeOption,
    NamedOption,
    PendingAssetFile,
    SelectOption,
    AdminAssetOffering,
    LicenseTypeOption,
    AdminAssetConfigurationGroup,
    ConfigurationDisplayTypeOption,
} from '@/types/adminAsset';
import type { ConfigurationTemplateSummary } from '@/types/configurationTemplate';

const props = defineProps<{
    assetRecord: AdminAsset;
    guidedProduct?: boolean;
    collections: NamedOption[];
    assetTypes: SelectOption[];
    statuses: SelectOption[];
    fileRoles: SelectOption[];
    acceptedExtensions: string[];
    maxUploadKilobytes: number;
    licenseTypes: LicenseTypeOption[];
    fulfillmentTypes: SelectOption[];
    configurationDisplayTypes: ConfigurationDisplayTypeOption[];
    configurationTemplates: ConfigurationTemplateSummary[];
    imageTags: NamedOption[];
    relationshipTypes: AssetFileRelationshipTypeOption[];
}>();

const form = useForm({
    collection_id: props.assetRecord.collection_id ?? '' as string | number,
    title: props.assetRecord.title,
    description: props.assetRecord.description ?? '',
    description_html: props.assetRecord.description_html ?? '',
    product_specifications: props.assetRecord.product_specifications ?? '',
    alt_text: props.assetRecord.alt_text ?? '',
    seo_title: props.assetRecord.seo_title ?? '',
    seo_description: props.assetRecord.seo_description ?? '',
    dominant_colors: [...(props.assetRecord.dominant_colors ?? [])] as string[],
    detected_objects: [...(props.assetRecord.detected_objects ?? [])] as string[],
    tag_names: [...(props.assetRecord.keywords ?? [])] as string[],
    photographer: props.assetRecord.photographer ?? '',
    asset_type: props.assetRecord.asset_type,
    status: props.assetRecord.status,
    sort_order: props.assetRecord.sort_order,
    is_active: props.assetRecord.is_active,
    is_featured: props.assetRecord.is_featured,
    is_ai_generated: props.assetRecord.is_ai_generated,
    allows_quantity: props.assetRecord.allows_quantity,
    fulfillment_type: props.assetRecord.fulfillment_type,
    collects_shipping_address: props.assetRecord.collects_shipping_address,
    shipping_address_required: props.assetRecord.shipping_address_required,
});

const formRevision = ref(0);
const pendingFiles = ref<PendingAssetFile[]>([]);
const uploadForm = useForm({ files: [] as File[], file_roles: [] as string[], file_downloadable: [] as number[] });
const replacingId = ref<number | null>(null);
const productImages = computed(() => (props.assetRecord.files ?? []).filter(f => f.is_active && !f.is_downloadable && f.role === 'preview' && f.preview_kind === 'image' && f.preview_url));
const galleryUpload = useForm({ product_images: true, files: [] as File[], file_roles: [] as string[], file_downloadable: [] as number[] });
const galleryInput = ref<HTMLInputElement | null>(null);
function uploadProductImages() {
    if (!galleryUpload.files.length || galleryUpload.processing) return;
    galleryUpload.file_roles = galleryUpload.files.map(() => 'preview');
    galleryUpload.file_downloadable = galleryUpload.files.map(() => 0);
    galleryUpload.post(`/admin/assets/${props.assetRecord.id}/files`, { forceFormData: true, preserveScroll: true, onSuccess: () => { galleryUpload.reset(); if (galleryInput.value) galleryInput.value.value = ''; } });
}

const offeringForm = useForm({ offerings: (props.assetRecord.offerings ?? []) as AdminAssetOffering[] });
const simplePriceAvailable = computed(() => props.guidedProduct && props.assetRecord.fulfillment_type === 'physical' && props.assetRecord.offerings?.length === 1 && props.assetRecord.offerings[0].is_active && props.assetRecord.offerings[0].price_override_cents !== null);
const priceOffering = props.assetRecord.offerings?.[0];
const simplePrice = useForm({ price_cents: priceOffering?.price_override_cents ?? priceOffering?.price_cents ?? 0 });
function saveSimplePrice(): void {
    simplePrice.patch(`/admin/assets/${props.assetRecord.id}/product-price`, { preserveScroll: true });
}
const configurationForm = useForm({ configurations: (props.assetRecord.configurations ?? []) as AdminAssetConfigurationGroup[] });
const relationshipForm = useForm({
    relationships: (
        props.assetRecord.file_relationships ?? []
    ) as AdminAssetFileRelationship[],
});
const deletion = useDeleteConfirmation<AdminAssetFile>();

const marketplacePreviewUrl = ref<string | null>(
    props.assetRecord.marketplace_image_url,
);
const marketplaceEditData = ref<Partial<ImageEditData> | null>(
    props.assetRecord.marketplace_image_edit_data as Partial<ImageEditData> | null,
);
const marketplaceSourceKey = ref<string | null>(
    props.assetRecord.marketplace_source_asset_file_id
        ? String(props.assetRecord.marketplace_source_asset_file_id)
        : null,
);
const presentationForm = useForm({
    marketplace_image: null as File | null,
    marketplace_edit_data: null as string | null,
    marketplace_source_asset_file_id:
        props.assetRecord.marketplace_source_asset_file_id as number | null,
    remove_marketplace_image: false,
});

const marketplaceSources = computed(() =>
    (props.assetRecord.files ?? [])
        .filter(
            (file) =>
                file.can_preview &&
                ['image', 'vector'].includes(file.preview_kind) &&
                Boolean(file.preview_url),
        )
        .map((file) => ({
            key: String(file.id),
            label: `${file.original_filename} (${file.extension.toUpperCase()})`,
            source: file.preview_url as string,
            sourceAssetFileId: file.id,
        })),
);

const marketplaceFormats = computed(() =>
    (props.assetRecord.files ?? [])
        .map((file) => file.extension.toUpperCase())
        .filter((value, index, values) => values.indexOf(value) === index),
);

function applyMarketplaceImage(payload: {
    file: File;
    edit: ImageEditData;
    previewUrl: string;
    sourceAssetFileId: number | null;
}): void {
    if (marketplacePreviewUrl.value?.startsWith('blob:')) {
        URL.revokeObjectURL(marketplacePreviewUrl.value);
    }

    marketplacePreviewUrl.value = payload.previewUrl;
    marketplaceEditData.value = payload.edit;
    presentationForm.marketplace_image = payload.file;
    presentationForm.marketplace_edit_data = JSON.stringify(payload.edit);
    presentationForm.marketplace_source_asset_file_id =
        payload.sourceAssetFileId;
    presentationForm.remove_marketplace_image = false;
}

function saveMarketplaceImage(): void {
    presentationForm.post(
        `/admin/assets/${props.assetRecord.id}/presentation`,
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                presentationForm.marketplace_image = null;
                presentationForm.remove_marketplace_image = false;
            },
        },
    );
}

function clearMarketplaceImage(): void {
    presentationForm.marketplace_image = null;
    presentationForm.marketplace_edit_data = null;
    presentationForm.remove_marketplace_image = true;

    presentationForm.post(
        `/admin/assets/${props.assetRecord.id}/presentation`,
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                marketplacePreviewUrl.value = null;
                marketplaceEditData.value = null;
                presentationForm.remove_marketplace_image = false;
            },
        },
    );
}

const canViewPublicPage = computed(
    () => props.assetRecord.status === 'published' && props.assetRecord.is_active,
);

function viewPublicPage(): void {
    if (!canViewPublicPage.value) {
        return;
    }

    window.open(
        `/assets/${encodeURIComponent(props.assetRecord.slug)}`,
        '_blank',
        'noopener,noreferrer',
    );
}

const adminSections = computed(() => [
    {
        id: 'asset-overview',
        title: 'Overview',
        description: 'Asset health and core details.',
        errorKeys: ['title', 'photographer', 'description', 'description_html', 'product_specifications', 'asset_type', 'status'],
        dirty: form.isDirty,
    },
    {
        id: 'asset-presentation',
        title: props.guidedProduct ? 'Product images' : 'Presentation',
        description: 'Marketplace image and public preview.',
        errorKeys: ['marketplace_image'],
        dirty: presentationForm.isDirty || Boolean(presentationForm.marketplace_image),
    },
    {
        id: 'asset-files',
        title: props.guidedProduct ? 'Media and downloads' : 'Files',
        description: 'Preview, reorder, replace, and upload files.',
        errorKeys: ['files'],
        badge: props.assetRecord.active_files_count,
        dirty: uploadForm.isDirty || pendingFiles.value.length > 0,
    },
    {
        id: 'asset-relationships',
        title: 'Relationships',
        description: 'Connect source and derived files.',
        errorKeys: ['relationships'],
        badge: relationshipForm.relationships.length,
        dirty: relationshipForm.isDirty,
    },
    {
        id: 'asset-configuration',
        title: props.guidedProduct ? 'Product options' : 'Configuration',
        description: 'Customer-selectable options.',
        errorKeys: ['configurations'],
        badge: configurationForm.configurations.length,
        dirty: configurationForm.isDirty,
    },
    {
        id: 'asset-offerings',
        title: props.guidedProduct ? 'Pricing and purchase options' : 'License Offerings',
        description: 'Pricing, licenses, and included files.',
        errorKeys: ['offerings'],
        badge: offeringForm.offerings.length,
        dirty: offeringForm.isDirty || simplePrice.isDirty,
    },
].filter(section => !props.guidedProduct || section.id !== 'asset-relationships'));

function updateAsset() {
    form.transform((data) => ({ ...data, collection_id: data.collection_id === '' ? null : data.collection_id }))
        .put(`/admin/assets/${props.assetRecord.id}`, { preserveScroll: true });
}

const pendingFilesAreValid = computed(
    () =>
        pendingFiles.value.length > 0 &&
        pendingFiles.value.every(
            (item) => item.validationErrors.length === 0,
        ),
);

const uploadPercentage = computed(
    () => uploadForm.progress?.percentage ?? null,
);

function uploadFiles() {
    if (!pendingFilesAreValid.value) {
        return;
    }

    uploadForm.files = pendingFiles.value.map((item) => item.file);
    uploadForm.file_roles = pendingFiles.value.map((item) => item.role);
    uploadForm.file_downloadable = pendingFiles.value.map((item) => item.downloadable ? 1 : 0);
    uploadForm.post(`/admin/assets/${props.assetRecord.id}/files`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
 pendingFiles.value = []; uploadForm.reset(); 
},
    });
}

function saveFile(file: AdminAssetFile) {
    router.patch(`/admin/assets/${props.assetRecord.id}/files/${file.id}`, {
        role: file.role,
        is_downloadable: file.is_downloadable,
        is_active: file.is_active,
        primary_preview: file.is_primary_preview,
        poster: file.is_poster,
        caption: file.caption ?? null,
        alt_text: file.alt_text ?? null,
    }, { preserveScroll: true });
}

function replaceFile(file: AdminAssetFile, event: Event) {
    const replacement = (event.target as HTMLInputElement).files?.[0];

    if (!replacement) {
return;
}

    replacingId.value = file.id;
    router.post(`/admin/assets/${props.assetRecord.id}/files/${file.id}/replace`, { file: replacement }, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => replacingId.value = null,
    });
}

function removeFile(file: AdminAssetFile): void {
    deletion.requestDelete(file);
}

function confirmRemoveFile(): void {
    deletion.runDelete((file, finish) => {
        router.delete(`/admin/assets/${props.assetRecord.id}/files/${file.id}`, {
            preserveScroll: true,
            onFinish: finish,
        });
    });
}

function saveConfigurations(): void {
    configurationForm.put(`/admin/assets/${props.assetRecord.id}/configurations`, { preserveScroll: true });
}

function saveRelationships(): void {
    relationshipForm.put(
        `/admin/assets/${props.assetRecord.id}/relationships`,
        {
            preserveScroll: true,
        },
    );
}

function saveOfferings(): void {
    offeringForm.put(`/admin/assets/${props.assetRecord.id}/offerings`, { preserveScroll: true });
}

async function applyAiSuggestionsToForm(values: Record<string, unknown>): Promise<void> {
    if (typeof values.title === 'string') {
form.title = values.title;
}

    if (typeof values.description === 'string') {
form.description = values.description;
}

    if (typeof values.alt_text === 'string') {
form.alt_text = values.alt_text;
}

    if (typeof values.seo_title === 'string') {
form.seo_title = values.seo_title;
}

    if (typeof values.seo_description === 'string') {
form.seo_description = values.seo_description;
}

    if (Array.isArray(values.keywords)) {
        form.tag_names = values.keywords.filter((value): value is string => typeof value === 'string');
    }

    if (Array.isArray(values.dominant_colors)) {
        form.dominant_colors = values.dominant_colors.filter((value): value is string => typeof value === 'string');
    }

    if (Array.isArray(values.detected_objects)) {
        form.detected_objects = values.detected_objects.filter((value): value is string => typeof value === 'string');
    }

    // The Apply Selected POST returns an Inertia redirect. Remount the controls only
    // after the final values have been assigned so native textareas and tag chips
    // cannot retain pre-visit DOM state.
    await nextTick();
    formRevision.value += 1;
}

function reorderFiles(files: AdminAssetFile[]): void {
    router.put(`/admin/assets/${props.assetRecord.id}/files/order`, {
        files: files.map((file, position) => ({
            id: file.id,
            sort_order: (position + 1) * 10,
        })),
    }, { preserveScroll: true });
}
const { enabled: featureEnabled } = useMarketplaceFeatures();
</script>

<template>
    <Head :title="`Edit ${assetRecord.title}`" />
    <div class="space-y-8 p-6">
        <AdminAssetWorkspaceHeader
            :asset="assetRecord"
            :can-view-public-page="canViewPublicPage"
            @view-public-page="viewPublicPage"
        />

        <div class="flex flex-wrap items-center gap-3 rounded-lg border p-3">
            <span class="text-sm font-medium">{{ guidedProduct ? 'Product editing' : 'Advanced asset editing' }}</span>
            <Button type="button" variant="outline" @click="router.visit(`/admin/assets/${assetRecord.id}/${guidedProduct ? 'edit' : 'product-edit'}`)">{{ guidedProduct ? 'Advanced Asset Editor' : 'Simplified Product Editor' }}</Button>
            <span v-if="guidedProduct" class="text-xs text-muted-foreground">Save each section separately. Review files, options and pricing before publishing.</span>
        </div>
        <AssetAiAssistant
            v-if="!guidedProduct && featureEnabled('ai_image_analysis')"
            :asset-id="assetRecord.id"
            :enabled="assetRecord.ai_assistant_enabled ?? false"
            :current="assetRecord"
            :history="assetRecord.ai_suggestions ?? []"
            :providers="assetRecord.ai_providers ?? []"
            :default-provider="assetRecord.ai_default_provider ?? 'ollama'"
            @applied="applyAiSuggestionsToForm"
        />

        <AdminSectionNavigator :sections="adminSections" :errors="{ ...form.errors, ...presentationForm.errors, ...relationshipForm.errors, ...configurationForm.errors, ...offeringForm.errors, ...simplePrice.errors, ...uploadForm.errors }" label="Asset sections" :storage-key="guidedProduct ? 'admin.products.edit.workspace' : 'admin.assets.edit.workspace'" v-slot="{ activeSection }">
        <div v-show="activeSection === 'asset-overview'" id="asset-overview" class="space-y-6">
            <AssetHealthCard :health="assetRecord.health" />

        <form class="space-y-6" @submit.prevent="updateAsset">
            <div class="grid gap-6 xl:grid-cols-2">
                <FormSection :title="guidedProduct ? 'Product details' : 'Asset Details'" description="Customer-facing information and classification.">
                    <div :key="formRevision" class="grid gap-4 md:grid-cols-2">
                        <FormField v-model:ai-text="form.title" ai-field="Marketplace asset or product title" :ai-max-length="255" ai-single-line :ai-disabled="form.processing" label="Title" for-id="title" :error="form.errors.title"><Input id="title" v-model="form.title" /></FormField>
                        <FormField label="Creator" for-id="photographer"><Input id="photographer" v-model="form.photographer" /></FormField>
                        <FormField v-model:ai-text="form.description" ai-field="Marketplace asset or product description and selling points" :ai-max-length="12000" :ai-disabled="form.processing" class="md:col-span-2" label="Short description" for-id="description"><textarea id="description" v-model="form.description" rows="5" class="w-full rounded-md border bg-background px-3 py-2 text-sm"></textarea></FormField>
                        <FormField v-model:ai-text="form.alt_text" ai-field="Marketplace image alternative text from supplied facts" :ai-max-length="1000" ai-single-line :ai-disabled="form.processing" class="md:col-span-2" label="Alternative Text" for-id="alt_text" :error="form.errors.alt_text"><textarea id="alt_text" v-model="form.alt_text" rows="3" class="w-full rounded-md border bg-background px-3 py-2 text-sm"></textarea></FormField>
                        <FormField v-model:ai-text="form.seo_title" ai-field="Marketplace SEO title" :ai-max-length="255" ai-single-line :ai-disabled="form.processing" label="SEO Title" for-id="seo_title" :error="form.errors.seo_title"><Input id="seo_title" v-model="form.seo_title" /></FormField>
                        <div class="space-y-2 md:col-span-2"><h3 class="font-medium">Detailed product description</h3><RichTextEditorV2 v-model="form.description_html" email-mode product-mode ai-assist ai-field="Product description" :ai-max-length="12000" :ai-disabled="form.processing" /><p v-if="form.errors.description_html" class="text-sm text-destructive">{{ form.errors.description_html }}</p></div>
                        <FormField class="md:col-span-2" label="Product specifications" for-id="product-specifications" :error="form.errors.product_specifications"><textarea id="product-specifications" v-model="form.product_specifications" rows="4" placeholder="Material: Cotton&#10;Care: Machine wash cold" class="w-full rounded border bg-background p-2" /></FormField>
                        <FormField v-model:ai-text="form.seo_description" ai-field="Marketplace SEO description" :ai-max-length="1000" :ai-disabled="form.processing" label="SEO Description" for-id="seo_description" :error="form.errors.seo_description"><textarea id="seo_description" v-model="form.seo_description" rows="3" class="w-full rounded-md border bg-background px-3 py-2 text-sm"></textarea></FormField>
                        <div class="md:col-span-2"><ImageAiAssist image="" context="Marketplace product photography" prompt-only /></div>
                        <FormField class="md:col-span-2" label="Keywords" for-id="keywords" :error="form.errors.tag_names"><CreatableTagInput :key="`keywords-${form.tag_names.join('|')}`" v-model="form.tag_names" :options="imageTags" /></FormField>
                        <FormField class="md:col-span-2" label="Detected Objects" for-id="detected_objects" :error="form.errors.detected_objects"><CreatableTagInput :key="`objects-${form.detected_objects.join('|')}`" v-model="form.detected_objects" :options="[]" /></FormField>
                        <FormField class="md:col-span-2" label="Dominant Colors" for-id="dominant_colors" :error="form.errors.dominant_colors"><CreatableTagInput :key="`colors-${form.dominant_colors.join('|')}`" v-model="form.dominant_colors" :options="[]" /></FormField>
                    </div>
                </FormSection>
                <FormSection title="Publishing" description="Asset type, workflow, and public availability.">
                    <div class="space-y-4">
                        <FormField label="Asset Type" for-id="asset_type"><select id="asset_type" v-model="form.asset_type" class="h-10 w-full rounded-md border bg-background px-3 text-sm"><option v-for="option in assetTypes" :key="option.value" :value="option.value">{{ option.label }}</option></select></FormField>
                        <FormField label="Status" for-id="status"><select id="status" v-model="form.status" class="h-10 w-full rounded-md border bg-background px-3 text-sm"><option v-for="option in statuses" :key="option.value" :value="option.value">{{ option.label }}</option></select></FormField>
                        <FormField v-if="featureEnabled('collections')" label="Collection" for-id="collection_id"><select id="collection_id" v-model="form.collection_id" class="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">No Collection</option><option v-for="collection in collections" :key="collection.id" :value="collection.id">{{ collection.name }}</option></select></FormField>
                        <FormField label="Sort Order" for-id="sort_order"><Input id="sort_order" v-model="form.sort_order" type="number" min="0" /></FormField>
                        <label class="flex gap-2 text-sm"><input v-model="form.is_active" type="checkbox" /> Active</label>
                        <label class="flex gap-2 text-sm"><input v-model="form.is_featured" type="checkbox" /> Featured</label>
                        <label class="flex gap-2 text-sm"><input v-model="form.is_ai_generated" type="checkbox" /> AI Generated</label>
                        <label class="flex items-start gap-2 text-sm"><input v-model="form.allows_quantity" type="checkbox" class="mt-0.5" /><span><span class="font-medium">Allow quantity selection</span><span class="mt-0.5 block text-xs text-muted-foreground">Enable this only when customers may order more than one unit.</span></span></label>
                        <FormField label="Fulfillment" for-id="fulfillment_type"><select id="fulfillment_type" v-model="form.fulfillment_type" class="h-10 w-full rounded-md border bg-background px-3 text-sm"><option v-for="option in fulfillmentTypes" :key="option.value" :value="option.value">{{ option.label }}</option></select></FormField>
                        <label class="flex items-start gap-2 text-sm"><input v-model="form.collects_shipping_address" type="checkbox" class="mt-0.5" /><span><span class="font-medium">Collect shipping address</span><span class="mt-0.5 block text-xs text-muted-foreground">Show delivery-address fields on the public asset page and preserve the address with the cart and order.</span></span></label>
                        <label v-if="form.collects_shipping_address" class="ml-6 flex items-start gap-2 text-sm"><input v-model="form.shipping_address_required" type="checkbox" class="mt-0.5" /><span><span class="font-medium">Shipping address is mandatory</span><span class="mt-0.5 block text-xs text-muted-foreground">Keep Add to Cart disabled until the customer completes the required address fields.</span></span></label>
                    </div>
                </FormSection>
            </div>
            <FormActions :submit-label="guidedProduct ? 'Save Product' : 'Save Asset'" :processing="form.processing" @cancel="router.visit('/admin/assets')" />
        </form>
        </div>

        <FormSection
            v-show="activeSection === 'asset-presentation'"
            id="asset-presentation"
            class="scroll-mt-24"
            title="Asset Presentation"
            description="Control the dedicated marketplace-card image independently from the full asset preview."
        >
            <div v-if="guidedProduct" class="mb-6 space-y-4 rounded-lg border p-4">
                <h3 class="font-semibold">Customer product gallery</h3>
                <ProductImageGallery :files="productImages" :title="assetRecord.title" :primary-id="assetRecord.primary_preview_file_id" />
                <p v-if="!productImages.length" class="text-sm text-muted-foreground">Upload product photos to show a dedicated product gallery.</p>
                <form class="space-y-3" @submit.prevent="uploadProductImages">
                    <label class="block text-sm font-medium" for="product-gallery-upload">Add product photos (JPG, PNG or WebP)</label>
                    <input id="product-gallery-upload" ref="galleryInput" type="file" multiple accept="image/jpeg,image/png,image/webp" :disabled="galleryUpload.processing" @change="galleryUpload.files = Array.from(($event.target as HTMLInputElement).files ?? [])" />
                    <p class="text-xs text-muted-foreground">These photos are not included as downloads. Use Media and downloads to reorder photos, select the primary preview, or edit captions and alt text.</p>
                    <p v-for="(message, key) in galleryUpload.errors" :key="key" role="alert" class="text-sm text-destructive">{{ message }}</p>
                    <Button type="submit" :disabled="!galleryUpload.files.length || galleryUpload.processing">{{ galleryUpload.processing ? 'Uploading…' : 'Upload product photos' }}</Button>
                </form>
            </div>
            <form class="space-y-5" @submit.prevent="saveMarketplaceImage">
                <AssetMarketplaceImageEditor
                    v-model:source-key="marketplaceSourceKey"
                    :sources="marketplaceSources"
                    :preview-url="marketplacePreviewUrl"
                    :edit-data="marketplaceEditData"
                    :title="assetRecord.title"
                    :creator="assetRecord.photographer"
                    :asset-type-label="assetTypes.find((item) => item.value === assetRecord.asset_type)?.label ?? 'Asset'"
                    :formats="marketplaceFormats"
                    :disabled="presentationForm.processing"
                    allow-clear
                    @apply="applyMarketplaceImage"
                    @clear="clearMarketplaceImage"
                />

                <div class="flex justify-end border-t pt-4">
                    <Button
                        type="submit"
                        :disabled="
                            presentationForm.processing ||
                            !presentationForm.marketplace_image
                        "
                    >
                        {{
                            presentationForm.processing
                                ? 'Saving…'
                                : 'Save Marketplace Image'
                        }}
                    </Button>
                </div>

                <p
                    v-if="presentationForm.errors.marketplace_image"
                    class="text-sm text-destructive"
                >
                    {{ presentationForm.errors.marketplace_image }}
                </p>
            </form>
        </FormSection>

        <div v-show="activeSection === 'asset-files'" id="asset-files" class="space-y-6">
        <FormSection title="Preview Gallery" description="Review browser-safe asset files using the same presentation framework as the public page.">
            <AssetFilePreviewGallery
                :files="assetRecord.files ?? []"
                :asset-title="assetRecord.title"
                :initial-file-id="assetRecord.primary_preview_file_id"
                compact
            />
        </FormSection>

        <FormSection title="File Workspace" description="Drag files to reorder them, update presentation settings inline, and manage revisions from one workspace.">
            <AssetFileWorkspace
                :files="assetRecord.files ?? []"
                :roles="fileRoles"
                :replacing-id="replacingId"
                :accepted-extensions="acceptedExtensions"
                @save="saveFile"
                @replace="replaceFile"
                @remove="removeFile"
                @reorder="reorderFiles"
            />
        </FormSection>


        </div>

        <ConfirmActionDialog
            v-model:open="deletion.open.value"
            title="Remove asset file?"
            :description="
                deletion.selected.value
                    ? `Remove '${deletion.selected.value.original_filename}' from this asset? The stored revision will be retained for historical licenses and audit purposes.`
                    : 'The stored revision will be retained for historical licenses and audit purposes.'
            "
            confirm-label="Remove File"
            processing-label="Removing..."
            destructive
            :loading="deletion.processing.value"
            @confirm="confirmRemoveFile"
            @cancel="deletion.cancelDelete"
        />



        <FormSection
            v-show="activeSection === 'asset-relationships'"
            id="asset-relationships"
            class="scroll-mt-24"
            title="File Relationships"
            description="Connect previews, source files, videos, archives, and related deliverables."
        >
            <form class="space-y-5" @submit.prevent="saveRelationships">
                <AssetFileRelationshipManager
                    v-model="relationshipForm.relationships"
                    :files="assetRecord.files ?? []"
                    :relationship-types="relationshipTypes"
                    :processing="relationshipForm.processing"
                />

                <div
                    v-if="Object.keys(relationshipForm.errors).length"
                    class="rounded-xl border border-destructive/30 bg-destructive/5 p-4 text-sm text-destructive"
                >
                    <p class="font-medium">
                        Some relationships need attention.
                    </p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        <li
                            v-for="(message, key) in relationshipForm.errors"
                            :key="key"
                        >
                            {{ message }}
                        </li>
                    </ul>
                </div>

                <div class="flex justify-end border-t pt-4">
                    <Button
                        type="submit"
                        :disabled="relationshipForm.processing"
                    >
                        {{
                            relationshipForm.processing
                                ? 'Saving…'
                                : 'Save Relationships'
                        }}
                    </Button>
                </div>
            </form>
        </FormSection>

        <FormSection v-show="activeSection === 'asset-configuration'" id="asset-configuration" class="scroll-mt-24" title="Product Configuration" description="Optional customer choices such as size, color, resolution, language, or personalization.">
            <form class="space-y-6" @submit.prevent="saveConfigurations">
                <AssetConfigurationBuilder v-model="configurationForm.configurations" :display-types="configurationDisplayTypes" :templates="configurationTemplates" />
                <div class="flex justify-end border-t pt-4"><Button type="submit" :disabled="configurationForm.processing">{{ configurationForm.processing ? 'Saving…' : 'Save Configuration' }}</Button></div>
            </form>
        </FormSection>

        <FormSection v-if="guidedProduct || featureEnabled('asset_licensing')" v-show="activeSection === 'asset-offerings'" id="asset-offerings" class="scroll-mt-24" :title="guidedProduct ? 'Pricing and purchase options' : 'License Offerings'" description="Configure prices, purchase options and included files.">
            <form v-if="simplePriceAvailable" class="space-y-4" @submit.prevent="saveSimplePrice">
                <label class="block text-sm font-medium">Selling price ({{ priceOffering?.currency }})
                    <input type="number" min="0.01" max="999999.99" step="0.01" required class="mt-1 block w-full max-w-xs rounded-md border bg-background p-2" :value="simplePrice.price_cents / 100" @input="simplePrice.price_cents = Math.round(Number(($event.target as HTMLInputElement).value) * 100)" />
                </label>
                <p v-if="simplePrice.errors.price_cents" class="text-sm text-destructive">{{ simplePrice.errors.price_cents }}</p>
                <p class="text-sm text-muted-foreground">Updates the base selling price only. Quantity discounts and option adjustments are unchanged. Use the advanced editor to manage those settings.</p>
                <Button type="submit" :disabled="simplePrice.processing">Save price</Button>
            </form>
            <form v-else class="space-y-6" @submit.prevent="saveOfferings">
                <AssetOfferingMatrix
                    :files="assetRecord.files ?? []"
                    :offerings="offeringForm.offerings"
                />

                <AssetOfferingBuilder
                    v-model="offeringForm.offerings"
                    :files="assetRecord.files ?? []"
                    :license-types="licenseTypes"
                />

                <div class="sticky bottom-0 z-10 flex justify-end border-t bg-background/95 py-4 backdrop-blur">
                    <Button type="submit" :disabled="offeringForm.processing">
                        {{ offeringForm.processing ? 'Saving…' : 'Save Offerings' }}
                    </Button>
                </div>
            </form>
        </FormSection>

        <FormSection v-show="activeSection === 'asset-files'" id="asset-add-files" class="scroll-mt-24" title="Add Files" description="Upload additional associated files to this existing asset.">
            <AssetFileDropzone
                v-model="pendingFiles"
                :roles="fileRoles"
                :accepted-extensions="acceptedExtensions"
                :max-upload-kilobytes="maxUploadKilobytes"
                :disabled="uploadForm.processing"
            />

            <div
                v-if="uploadForm.processing && uploadPercentage !== null"
                class="rounded-xl border bg-muted/20 p-4"
            >
                <div class="flex items-center justify-between text-sm">
                    <span class="font-medium">Uploading files</span>
                    <span class="text-muted-foreground">
                        {{ uploadPercentage }}%
                    </span>
                </div>

                <div class="mt-2 h-2 overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-full rounded-full bg-primary transition-all"
                        :style="{ width: `${uploadPercentage}%` }"
                    />
                </div>
            </div>

            <div
                v-if="Object.keys(uploadForm.errors).length"
                class="rounded-xl border border-destructive/30 bg-destructive/5 p-4 text-sm text-destructive"
            >
                <p class="font-medium">Some files could not be uploaded.</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    <li
                        v-for="(message, key) in uploadForm.errors"
                        :key="key"
                    >
                        {{ message }}
                    </li>
                </ul>
            </div>
            <div class="mt-4 flex justify-end"><Button type="button" :disabled="!pendingFilesAreValid || uploadForm.processing" @click="uploadFiles">Upload {{ pendingFiles.length || '' }} File{{ pendingFiles.length === 1 ? '' : 's' }}</Button></div>
        </FormSection>
        </AdminSectionNavigator>
    </div>
</template>
