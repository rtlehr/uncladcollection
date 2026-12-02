<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import RichTextEditorV2 from '@/components/admin/RichTextEditorV2.vue';
import PageHeader from '@/components/Shared/PageHeader.vue';
import FormField from '@/components/Forms/FormField.vue';
import { Button } from '@/components/ui/button';
import AssetConfigurationBuilder from '@/components/admin/assets/AssetConfigurationBuilder.vue';
import CreatableTagInput from '@/components/admin/tags/CreatableTagInput.vue';
import type { AdminAssetConfigurationGroup, ConfigurationDisplayTypeOption, NamedOption, SelectOption } from '@/types/adminAsset';
import type { ConfigurationTemplateSummary } from '@/types/configurationTemplate';

const props = defineProps<{ collections: NamedOption[]; imageTags: NamedOption[]; assetTypes: SelectOption[]; fulfillmentTypes: SelectOption[]; configurationDisplayTypes: ConfigurationDisplayTypeOption[]; configurationTemplates: ConfigurationTemplateSummary[]; licenseTypes: {id: number; name: string; currency: string}[] }>();
const step = ref(0);
const steps = ['Product type', 'Details and media', 'Customer options', 'Price and delivery', 'Review'];
const previews = ref<File[]>([]);
const preview = computed(() => previews.value[0] ?? null);
const downloads = ref<File[]>([]);
const price = ref('');
const form = useForm({ fulfillment_type: 'physical', asset_type: 'mixed_media', title: '', description: '', description_html: '', product_specifications: '', preview_count: 1, collection_id: '', tag_names: [] as string[], allows_quantity: true, configurations: [] as AdminAssetConfigurationGroup[], license_type_id: '', price_cents: 0, files: [] as File[] });
const physical = computed(() => form.fulfillment_type === 'physical');
const ships = computed(() => form.fulfillment_type !== 'digital');
const currency = computed(() => physical.value ? 'USD' : props.licenseTypes.find(l => String(l.id) === form.license_type_id)?.currency ?? 'USD');
const validPrice = computed(() => /^\d+(\.\d{1,2})?$/.test(price.value) && Number(price.value) > 0 && Number(price.value) <= 999999.99);
const ready = computed(() => !!form.title.trim() && !!preview.value && (physical.value || (downloads.value.length > 0 && !!form.license_type_id)) && validPrice.value);
function chooseType(value: string) { form.fulfillment_type = value; form.allows_quantity = value !== 'digital'; }
function pickPreview(event: Event) { previews.value = Array.from((event.target as HTMLInputElement).files ?? []); }
function pickDownloads(event: Event) { downloads.value = Array.from((event.target as HTMLInputElement).files ?? []); }
function submit() {
    if (!ready.value || !preview.value || form.processing) return;
    form.price_cents = Math.round(Number(price.value) * 100);
    form.preview_count = previews.value.length;
    form.files = [...previews.value, ...(physical.value ? [] : downloads.value)];
    form.transform(data => ({...data, collection_id: data.collection_id || null, license_type_id: physical.value ? null : data.license_type_id})).post('/admin/assets/product-wizard', {forceFormData: true, preserveScroll: true});
}
</script>
<template>
    <Head title="Create Product" />
    <div class="space-y-6 p-6">
        <PageHeader title="Create Product" description="Set up a new digital, physical or hybrid product in five steps." />
        <div class="flex flex-wrap gap-2" aria-label="Product creation steps">
            <Button v-for="(label, i) in steps" :key="label" type="button" :variant="step === i ? 'default' : 'outline'" :disabled="form.processing" @click="step = i">{{ i + 1 }}. {{ label }}</Button>
        </div>
        <form class="space-y-5 rounded-xl border p-5" @submit.prevent="submit">
            <div v-if="Object.keys(form.errors).length" role="alert" class="rounded border border-destructive p-3 text-sm text-destructive">
                <p class="font-semibold">Please correct the following before creating the product:</p>
                <p v-for="(error, key) in form.errors" :key="key">{{ key }}: {{ error }}</p>
            </div>
            <fieldset :disabled="form.processing" class="space-y-5">
                <section v-show="step === 0" class="space-y-4">
                    <h2 class="text-lg font-semibold">What are you selling?</h2>
                    <button v-for="type in fulfillmentTypes" :key="type.value" type="button" class="block w-full rounded-lg border p-4 text-left" :class="form.fulfillment_type === type.value ? 'border-primary bg-muted' : ''" :aria-pressed="form.fulfillment_type === type.value" @click="chooseType(type.value)">
                        <span class="font-medium">{{ type.label }}</span><p class="text-sm text-muted-foreground">{{ type.value === 'physical' ? 'Merchandise shipped to the customer.' : type.value === 'digital' ? 'Downloadable files with digital licensing.' : 'Shipped merchandise plus downloadable files.' }}</p>
                    </button>
                    <FormField v-if="!ships" label="Digital asset type" for-id="wizard-asset-type"><select id="wizard-asset-type" v-model="form.asset_type" class="w-full rounded border bg-background p-2"><option v-for="type in assetTypes.filter(t => t.value !== 'product')" :key="type.value" :value="type.value">{{ type.label }}</option></select></FormField>
                </section>
                <section v-show="step === 1" class="space-y-4">
                    <FormField v-model:ai-text="form.title" ai-field="Product title" :ai-max-length="255" ai-single-line label="Product name" for-id="wizard-title" required><input id="wizard-title" v-model="form.title" maxlength="255" class="w-full rounded border bg-background p-2" /></FormField>
                    <FormField v-model:ai-text="form.description" ai-field="Product description" :ai-max-length="12000" label="Short description" for-id="wizard-description"><textarea id="wizard-description" v-model="form.description" rows="5" class="w-full rounded border bg-background p-2" /></FormField>
                    <div class="space-y-2"><h3 class="font-medium">Detailed product description</h3><RichTextEditorV2 v-model="form.description_html" email-mode product-mode ai-assist ai-field="Product description" :ai-max-length="12000" :ai-disabled="form.processing" /></div>
                    <FormField label="Product specifications" for-id="wizard-specs"><textarea id="wizard-specs" v-model="form.product_specifications" rows="4" placeholder="Material: Cotton&#10;Care: Machine wash cold" class="w-full rounded border bg-background p-2" /></FormField>
                    <FormField label="Collection" for-id="wizard-collection"><select id="wizard-collection" v-model="form.collection_id" class="w-full rounded border bg-background p-2"><option value="">No collection</option><option v-for="collection in collections" :key="collection.id" :value="String(collection.id)">{{ collection.name }}</option></select></FormField>
                    <FormField label="Keywords" for-id="wizard-tags"><CreatableTagInput v-model="form.tag_names" :options="imageTags" /></FormField>
                    <FormField label="Product preview images" for-id="wizard-preview" required><input id="wizard-preview" type="file" multiple accept="image/jpeg,image/png,image/webp" @change="pickPreview" /><p class="text-xs text-muted-foreground">{{ previews.map(f => f.name).join(', ') || 'Choose JPG, PNG or WebP images.' }} The first image is the primary preview. None are purchased downloads.</p></FormField>
                    <div v-show="!physical"><FormField label="Digital deliverables" for-id="wizard-downloads"><input id="wizard-downloads" type="file" multiple @change="pickDownloads" /><p class="text-xs text-muted-foreground">{{ downloads.map(f => f.name).join(', ') || 'Choose one or more files.' }}</p></FormField></div>
                </section>
                <section v-show="step === 2" class="space-y-4">
                    <h2 class="text-lg font-semibold">Customer options</h2><p class="text-sm text-muted-foreground">Optional sizes, colors, text personalization and other choices. Use existing configuration templates or create your own.</p>
                    <label class="flex gap-2"><input v-model="form.allows_quantity" type="checkbox" /> Allow quantity selection</label>
                    <AssetConfigurationBuilder v-model="form.configurations" :display-types="configurationDisplayTypes" :templates="configurationTemplates" />
                </section>
                <section v-show="step === 3" class="space-y-4">
                    <FormField v-if="!physical" label="Digital license" for-id="wizard-license" required><select id="wizard-license" v-model="form.license_type_id" class="w-full rounded border bg-background p-2"><option value="">Choose a license</option><option v-for="license in licenseTypes" :key="license.id" :value="String(license.id)">{{ license.name }} ({{ license.currency }})</option></select></FormField>
                    <FormField :label="`Selling price (${currency})`" for-id="wizard-price" required><input id="wizard-price" v-model="price" inputmode="decimal" placeholder="24.99" class="w-full rounded border bg-background p-2" /></FormField>
                    <p class="rounded border p-3 text-sm">{{ ships ? 'Shipping address required. Physical fulfillment starts after payment.' : 'Digital delivery is available after payment.' }} Inventory, shipping rates and custom workflows will be added in later phases.</p>
                </section>
                <section v-show="step === 4" class="space-y-3">
                    <h2 class="text-lg font-semibold">Review your product</h2>
                    <dl class="grid grid-cols-2 gap-2 text-sm"><dt>Name</dt><dd>{{ form.title || 'Not entered' }}</dd><dt>Type</dt><dd>{{ form.fulfillment_type }}</dd><dt>Price</dt><dd>{{ price || 'Not entered' }} {{ currency }}</dd><dt>Preview</dt><dd>{{ previews.map(f => f.name).join(', ') || 'Not selected' }}</dd><dt>Downloads</dt><dd>{{ physical ? 'None' : downloads.length }}</dd><dt>Options</dt><dd>{{ form.configurations.length }}</dd><dt>Delivery</dt><dd>{{ ships ? 'Shipping required' : 'Digital only' }}</dd></dl>
                    <p class="text-sm text-muted-foreground">The product will be created as a draft with its initial price and offering. Review processing, preview and options in the existing editor before publishing.</p>
                    <p v-if="!ready" class="text-sm text-destructive">Enter a name, valid price, preview and (for digital or hybrid products) a license and deliverable.</p>
                </section>
            </fieldset>
            <div class="flex flex-wrap gap-2 border-t pt-4">
                <Button type="button" variant="outline" :disabled="form.processing" @click="router.visit('/admin/assets')">Cancel</Button>
                <Button v-if="step > 0" type="button" variant="outline" :disabled="form.processing" @click="step--">Back</Button>
                <Button v-if="step < 4" type="button" :disabled="form.processing" @click="step++">Next</Button>
                <Button v-else type="submit" :disabled="!ready || form.processing">{{ form.processing ? 'Creating…' : 'Create Product Draft' }}</Button>
                <span v-if="form.progress" class="text-sm">Uploading {{ form.progress.percentage }}%</span>
            </div>
        </form>
    </div>
</template>
