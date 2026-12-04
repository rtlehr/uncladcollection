<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

type Group = { id: number | null; name: string; display_type: string; is_active: boolean; allows_multiple: boolean; values: {id: number | null; label: string; is_active: boolean}[] };
type Movement = {id: number; quantity_delta: number; balance_after: number; reason: string; created_at: string};
type Variant = {id: number; is_active: boolean; sku: string; option_value_ids: number[]; inventory_mode: string; on_hand: number; reserved_quantity: number; low_stock_threshold: number; movements: Movement[]; historical_option_labels?: Record<number, string>};
const props = defineProps<{assetId: number; groups: Group[]; variants: Variant[]}>();
const eligible = computed(() => props.groups.flatMap(g => g.id !== null && g.is_active && !g.allows_multiple && !['text','number'].includes(g.display_type) ? [{...g, id: g.id, values: g.values.flatMap(v => v.id !== null && v.is_active ? [{...v, id: v.id}] : [])}] : []));
const bulk = useForm({prefix: '', group_ids: [] as number[], inventory_mode: 'stocked', low_stock_threshold: 0});
const combinationCount = computed(() => eligible.value.filter(g => bulk.group_ids.includes(g.id)).reduce((total, g) => total * g.values.length, 1));
const editing = ref<number | null>(null);
const edit = useForm({sku: '', inventory_mode: 'stocked', low_stock_threshold: 0, is_active: true});
function startEdit(variant: Variant) {
    editing.value = variant.id;
    edit.clearErrors();
    edit.sku = variant.sku;
    edit.inventory_mode = variant.inventory_mode;
    edit.low_stock_threshold = variant.low_stock_threshold;
    edit.is_active = variant.is_active;
}
function saveEdit() {
    if (editing.value === null) return;
    edit.patch(`${url}/${editing.value}`, {preserveScroll: true, onSuccess: () => {editing.value = null;}});
}
function generateVariants() {
    bulk.post(`${url}/generate`, {preserveScroll: true});
}
const repairing = ref<number | null>(null);
const repairChoices = ref<Record<number, string>>({});
const repair = useForm({option_value_ids: [] as number[], reason: ''});
function unavailable(variant: Variant) {
    return variant.option_value_ids.some(id => !eligible.value.some(g => g.values.some(v => v.id === id)));
}
function startRepair(variant: Variant) {
    repairing.value = variant.id;
    repair.reset(); repair.clearErrors();
    repairChoices.value = {};
    for (const group of eligible.value) {
        const value = group.values.find(v => variant.option_value_ids.includes(v.id));
        if (value) repairChoices.value[group.id] = String(value.id);
    }
}
function saveRepair() {
    if (repairing.value === null) return;
    repair.option_value_ids = eligible.value.map(g => Number(repairChoices.value[g.id])).filter(id => id > 0);
    repair.post(`${url}/${repairing.value}/repair`, {preserveScroll: true, onSuccess: () => {repairing.value = null;}});
}
const choices = ref<Record<number, string>>({});
const createForm = useForm({sku: '', inventory_mode: 'stocked', option_value_ids: [] as number[], low_stock_threshold: 0});
const selectedVariant = ref<number | null>(null);
const adjustment = useForm({delta: 0, reason: ''});
const url = `/admin/assets/${props.assetId}/inventory/variants`;
function createVariant() {
    createForm.option_value_ids = eligible.value.map(g => Number(choices.value[g.id])).filter(id => id > 0);
    createForm.post(url, {preserveScroll: true, onSuccess: () => {createForm.reset(); choices.value = {};}});
}
function adjustStock() {
    if (selectedVariant.value === null) return;
    adjustment.post(`${url}/${selectedVariant.value}/adjust`, {preserveScroll: true, onSuccess: () => {adjustment.reset(); selectedVariant.value = null;}});
}
function describe(variant: Variant) {
    return variant.option_value_ids.map(id => {for (const group of props.groups) {const value = group.values.find(v => v.id === id); if (value) return `${group.name}: ${value.label}${!group.is_active || !value.is_active ? ' (inactive)' : ''}`;} return variant.historical_option_labels?.[id] ? `${variant.historical_option_labels[id]} (unavailable)` : `Unavailable option #${id}`;}).join(' · ') || 'Base product';
}
</script>
<template>
    <section class="space-y-4 rounded-lg border p-4" aria-label="Product inventory">
        <div><h2 class="text-lg font-semibold">Product variants &amp; inventory</h2><p class="text-sm text-muted-foreground">Checkout reserves available stock. Confirmed payment deducts stock; confirmed expiration or failure releases the reservation.</p></div>
        <form class="space-y-3 rounded-md border p-3" @submit.prevent="createVariant">
            <h3 class="font-medium">Add a SKU</h3>
            <div class="grid gap-3 md:grid-cols-3">
                <label class="space-y-1 text-sm">SKU<input v-model="createForm.sku" required maxlength="80" class="block w-full rounded-md border bg-background p-2" placeholder="TSH-BLK-M" /></label>
                <label class="space-y-1 text-sm">Inventory method<select v-model="createForm.inventory_mode" class="block w-full rounded-md border bg-background p-2"><option value="stocked">Stocked merchandise</option><option value="made_to_order">Made to order</option><option value="unlimited">Unlimited / untracked</option></select></label>
                <label v-if="createForm.inventory_mode === 'stocked'" class="space-y-1 text-sm">Low stock threshold<input v-model.number="createForm.low_stock_threshold" type="number" min="0" max="1000000000" required class="block w-full rounded-md border bg-background p-2" /></label>
                <label v-for="group in eligible" :key="group.id" class="space-y-1 text-sm">{{ group.name }}<select v-model="choices[group.id]" class="block w-full rounded-md border bg-background p-2"><option value="">Not part of this SKU</option><option v-for="value in group.values" :key="value.id" :value="String(value.id)">{{ value.label }}</option></select></label>
            </div>
            <p class="text-xs text-muted-foreground">Save product options first. Text personalization is not a stock dimension. New SKUs start with zero stock; add opening stock using an adjustment.</p>
            <p v-for="(error, key) in createForm.errors" :key="key" class="text-sm text-destructive" role="alert">{{ error }}</p>
            <Button type="submit" :disabled="createForm.processing">Add SKU</Button>
        </form>
        <form class="space-y-3 rounded-md border p-3" @submit.prevent="generateVariants">
            <h3 class="font-medium">Generate SKU combinations</h3>
            <p class="text-sm text-muted-foreground">Select inventory dimensions. All active values in each selected group are combined. Existing combinations, including retired ones, are skipped. New stock starts at zero.</p>
            <div class="flex flex-wrap gap-4">
                <label v-for="group in eligible" :key="group.id" class="flex items-center gap-2 text-sm"><input v-model="bulk.group_ids" type="checkbox" :value="group.id" :disabled="!group.values.length" />{{ group.name }} ({{ group.values.length }})</label>
            </div>
            <div class="grid gap-3 md:grid-cols-3">
                <label class="text-sm">SKU prefix<input v-model="bulk.prefix" required maxlength="32" placeholder="TSH" class="block w-full rounded-md border bg-background p-2" /></label>
                <label class="text-sm">Inventory method<select v-model="bulk.inventory_mode" class="block w-full rounded-md border bg-background p-2"><option value="stocked">Stocked merchandise</option><option value="made_to_order">Made to order</option><option value="unlimited">Unlimited / untracked</option></select></label>
                <label v-if="bulk.inventory_mode === 'stocked'" class="text-sm">Low stock threshold<input v-model.number="bulk.low_stock_threshold" type="number" min="0" max="1000000000" required class="block w-full rounded-md border bg-background p-2" /></label>
            </div>
            <p class="text-sm">{{ combinationCount }} possible combinations before existing records are excluded (maximum 200). With no groups selected, only the base product is generated.</p>
            <p v-for="(error, key) in bulk.errors" :key="key" class="text-sm text-destructive" role="alert">{{ error }}</p>
            <Button type="submit" :disabled="bulk.processing || combinationCount > 200 || combinationCount === 0">Generate missing combinations</Button>
        </form>
        <p v-if="!variants.length" class="text-sm text-muted-foreground">No inventory records yet. Existing purchase behavior is unchanged.</p>
        <div v-for="variant in variants" :key="variant.id" class="space-y-2 rounded-md border p-3">
            <div class="flex flex-wrap items-start justify-between gap-2"><div><strong>{{ variant.sku }}</strong><span v-if="!variant.is_active" class="ml-2 text-sm text-muted-foreground">Retired</span><p class="text-sm text-muted-foreground">{{ describe(variant) }}</p></div><div class="text-right text-sm"><template v-if="variant.inventory_mode === 'stocked'"><strong>{{ variant.on_hand }} on hand</strong><p>{{ variant.reserved_quantity }} reserved · {{ variant.on_hand - variant.reserved_quantity }} available</p><p v-if="variant.on_hand - variant.reserved_quantity <= variant.low_stock_threshold" class="text-amber-700 dark:text-amber-400">Low stock</p></template><span v-else>{{ variant.inventory_mode === 'made_to_order' ? 'Made to order' : 'Untracked' }}</span></div></div>
            <div v-if="variant.is_active && unavailable(variant)" class="space-y-2 rounded-md border border-amber-500 p-3">
                <p class="text-sm text-amber-700 dark:text-amber-400">Unavailable option references. Restore any missing product options first, then explicitly select the correct combination for this existing SKU. Stock will not change.</p>
                <Button type="button" variant="outline" @click="startRepair(variant)">Repair option references</Button>
                <form v-if="repairing === variant.id" class="space-y-2" @submit.prevent="saveRepair">
                    <label v-for="group in eligible" :key="group.id" class="block text-sm">{{ group.name }}<select v-model="repairChoices[group.id]" class="block w-full rounded-md border bg-background p-2"><option value="">Not part of this SKU</option><option v-for="value in group.values" :key="value.id" :value="String(value.id)">{{ value.label }}</option></select></label>
                    <label class="block text-sm">Reason for confirmed mapping<input v-model="repair.reason" required maxlength="500" class="block w-full rounded-md border bg-background p-2" /></label>
                    <p v-for="(error, key) in repair.errors" :key="key" class="text-sm text-destructive" role="alert">{{ error }}</p>
                    <div class="flex gap-2"><Button type="submit" :disabled="repair.processing">Confirm repair</Button><Button type="button" variant="outline" @click="repairing = null">Cancel</Button></div>
                </form>
            </div>
            <Button type="button" variant="outline" @click="startEdit(variant)">Edit SKU / status</Button>
            <form v-if="editing === variant.id" class="space-y-2 rounded-md border p-3" @submit.prevent="saveEdit">
                <label class="block text-sm">SKU<input v-model="edit.sku" required maxlength="80" class="block w-full rounded-md border bg-background p-2" /></label>
                <label class="block text-sm">Inventory method<select v-model="edit.inventory_mode" class="block w-full rounded-md border bg-background p-2"><option value="stocked">Stocked merchandise</option><option value="made_to_order">Made to order</option><option value="unlimited">Unlimited / untracked</option></select></label>
                <label v-if="edit.inventory_mode === 'stocked'" class="block text-sm">Low stock threshold<input v-model.number="edit.low_stock_threshold" type="number" min="0" max="1000000000" required class="block w-full rounded-md border bg-background p-2" /></label>
                <label class="flex items-center gap-2 text-sm"><input v-model="edit.is_active" type="checkbox" />Active variant</label>
                <p class="text-xs text-muted-foreground">Retiring preserves history and reserves the SKU and combination. Adjust stock to zero before retiring or changing inventory method. To change option combinations, create a new variant.</p>
                <p v-for="(error, key) in edit.errors" :key="key" class="text-sm text-destructive" role="alert">{{ error }}</p>
                <div class="flex gap-2"><Button type="submit" :disabled="edit.processing">Save variant</Button><Button type="button" variant="outline" @click="editing = null">Cancel</Button></div>
            </form>
            <Button v-if="variant.is_active && variant.inventory_mode === 'stocked'" type="button" variant="outline" @click="selectedVariant = variant.id; adjustment.reset(); adjustment.clearErrors()">Adjust stock</Button>
            <form v-if="selectedVariant === variant.id" class="space-y-2" @submit.prevent="adjustStock">
                <label class="block text-sm">Quantity change (+ received / − removed)<input v-model.number="adjustment.delta" type="number" required class="block w-full rounded-md border bg-background p-2" /></label>
                <label class="block text-sm">Reason<input v-model="adjustment.reason" required maxlength="500" class="block w-full rounded-md border bg-background p-2" /></label>
                <p v-for="(error, key) in adjustment.errors" :key="key" class="text-sm text-destructive" role="alert">{{ error }}</p>
                <div class="flex gap-2"><Button type="submit" :disabled="adjustment.processing">Record adjustment</Button><Button type="button" variant="outline" @click="selectedVariant = null">Cancel</Button></div>
            </form>
            <details v-if="variant.movements.length"><summary class="cursor-pointer text-sm">Recent stock movements</summary><div v-for="movement in variant.movements" :key="movement.id" class="border-t py-2 text-sm">{{ movement.quantity_delta > 0 ? '+' : '' }}{{ movement.quantity_delta }} · Balance {{ movement.balance_after }} · {{ movement.reason }} <span class="text-muted-foreground">{{ new Date(movement.created_at).toLocaleString() }}</span></div></details>
        </div>
    </section>
</template>
