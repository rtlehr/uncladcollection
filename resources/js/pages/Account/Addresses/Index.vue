<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AccountPageLayout from '@/components/Account/AccountPageLayout.vue';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';

const blank = () => ({ full_name: '', company: '', address_line_1: '', address_line_2: '', city: '', region: '', postal_code: '', country_code: 'US', phone: '', delivery_instructions: '' });
type Address = ReturnType<typeof blank>;
type SavedAddress = { id: number; nickname: string | null; address: { [K in keyof Address]: string | null }; is_default: boolean };
const props = defineProps<{ addresses: SavedAddress[] }>();
const editing = ref<number | null>(null);
const showForm = ref(false);
const removeId = ref<number | null>(null);
const confirmOpen = ref(false);
const form = useForm({ nickname: '', is_default: false, address: blank() });
const action = useForm({});
const currentDefault = computed(() => props.addresses.find(a => a.id === editing.value)?.is_default ?? false);
const fields: { key: keyof Address; label: string; required?: boolean; autocomplete?: string; wide?: boolean }[] = [
    { key: 'full_name', label: 'Recipient name', required: true, autocomplete: 'shipping name' },
    { key: 'company', label: 'Company', autocomplete: 'shipping organization' },
    { key: 'address_line_1', label: 'Street address', required: true, autocomplete: 'shipping address-line1', wide: true },
    { key: 'address_line_2', label: 'Apartment / suite', autocomplete: 'shipping address-line2', wide: true },
    { key: 'city', label: 'City', required: true, autocomplete: 'shipping address-level2' },
    { key: 'region', label: 'State', required: true, autocomplete: 'shipping address-level1' },
    { key: 'postal_code', label: 'ZIP code', required: true, autocomplete: 'shipping postal-code' },
    { key: 'phone', label: 'Phone', autocomplete: 'shipping tel' },
];
function openForm(record?: SavedAddress) {
    editing.value = record?.id ?? null;
    form.clearErrors();
    form.nickname = record?.nickname ?? '';
    form.is_default = record?.is_default ?? props.addresses.length === 0;
    form.address = blank();
    if (record) for (const key of Object.keys(form.address) as (keyof Address)[]) form.address[key] = record.address[key] ?? '';
    showForm.value = true;
}
function save() {
    const options = { preserveScroll: true, onSuccess: () => { showForm.value = false; } };
    if (editing.value === null) form.post('/account/addresses', options);
    else form.put(`/account/addresses/${editing.value}`, options);
}
function makeDefault(id: number) {
    action.patch(`/account/addresses/${id}/default`, { preserveScroll: true });
}
function remove() {
    if (removeId.value === null) return;
    action.delete(`/account/addresses/${removeId.value}`, { preserveScroll: true, onSuccess: () => { confirmOpen.value = false; if (editing.value === removeId.value) showForm.value = false; removeId.value = null; } });
}
const errorFor = (key: string) => (form.errors as Record<string, string | undefined>)[key];
</script>

<template>
    <Head title="Shipping addresses" />
    <AccountPageLayout>
        <template #title>Shipping addresses</template>
        <template #description>Save and manage addresses for future purchases. Changes do not affect previous orders.</template>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">Your address book</h2>
                <button type="button" class="rounded-xl bg-[var(--brand-primary)] px-4 py-2.5 text-sm font-medium text-white" :disabled="form.processing || action.processing" @click="openForm()">Add address</button>
            </div>
            <p v-if="!addresses.length" class="rounded-2xl border p-5 text-sm text-stone-500">No saved addresses yet. Add your first shipping address to get started.</p>
            <div class="grid gap-4 md:grid-cols-2">
                <section v-for="record in addresses" :key="record.id" class="rounded-2xl border p-5 space-y-3">
                    <div class="flex flex-wrap items-center gap-2"><h3 class="font-semibold">{{ record.nickname || record.address.full_name }}</h3><span v-if="record.is_default" class="rounded-full bg-emerald-100 px-2 py-1 text-xs font-medium text-emerald-800">Default</span></div>
                    <address class="not-italic text-sm leading-6">
                        {{ record.address.full_name }}<br />
                        <template v-if="record.address.company">{{ record.address.company }}<br /></template>
                        {{ record.address.address_line_1 }}<br />
                        <template v-if="record.address.address_line_2">{{ record.address.address_line_2 }}<br /></template>
                        {{ record.address.city }}, {{ record.address.region }} {{ record.address.postal_code }}<br />
                        United States
                    </address>
                    <p v-if="record.address.phone" class="text-sm">{{ record.address.phone }}</p>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="rounded-lg border px-3 py-2 text-sm" :disabled="action.processing || form.processing" @click="openForm(record)">Edit</button>
                        <button v-if="!record.is_default" type="button" class="rounded-lg border px-3 py-2 text-sm" :disabled="action.processing || form.processing" @click="makeDefault(record.id)">Make default</button>
                        <button type="button" class="rounded-lg border px-3 py-2 text-sm text-red-600" :disabled="action.processing || form.processing" @click="removeId = record.id; confirmOpen = true">Remove</button>
                    </div>
                </section>
            </div>
            <form v-if="showForm" class="rounded-2xl border p-5 space-y-5" @submit.prevent="save">
                <h2 class="text-lg font-semibold">{{ editing === null ? 'Add shipping address' : 'Edit shipping address' }}</h2>
                <label class="block text-sm font-medium">Address nickname (optional)<input v-model="form.nickname" maxlength="80" placeholder="Home, Work, etc." class="mt-1 w-full rounded-xl border bg-transparent px-3 py-2.5" /><span v-if="form.errors.nickname" class="text-red-600">{{ form.errors.nickname }}</span></label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label v-for="field in fields" :key="field.key" :class="['block text-sm font-medium', field.wide && 'sm:col-span-2']">{{ field.label }}{{ field.required ? ' *' : '' }}<input v-model="form.address[field.key]" :required="field.required" :autocomplete="field.autocomplete" class="mt-1 w-full rounded-xl border bg-transparent px-3 py-2.5" /><span v-if="errorFor(`address.${field.key}`)" class="text-red-600">{{ errorFor(`address.${field.key}`) }}</span></label>
                    <label class="block text-sm font-medium">Country<input value="United States" disabled class="mt-1 w-full rounded-xl border bg-transparent px-3 py-2.5" /></label>
                    <label class="block text-sm font-medium sm:col-span-2">Delivery instructions (optional)<textarea v-model="form.address.delivery_instructions" maxlength="1000" rows="3" class="mt-1 w-full rounded-xl border bg-transparent px-3 py-2" /><span v-if="errorFor('address.delivery_instructions')" class="text-red-600">{{ errorFor('address.delivery_instructions') }}</span></label>
                </div>
                <label class="flex items-center gap-2 text-sm"><input v-model="form.is_default" type="checkbox" :disabled="currentDefault || addresses.length === 0" /> Make this my default shipping address</label>
                <p v-if="currentDefault" class="text-xs text-stone-500">To change your default, select Make default on another address.</p>
                <div class="flex gap-2"><button type="submit" class="rounded-xl bg-[var(--brand-primary)] px-4 py-2.5 text-sm font-medium text-white" :disabled="form.processing || action.processing">{{ form.processing ? 'Saving...' : 'Save address' }}</button><button type="button" class="rounded-xl border px-4 py-2.5 text-sm" :disabled="form.processing" @click="showForm = false">Cancel</button></div>
            </form>
            <ConfirmActionDialog v-model:open="confirmOpen" title="Remove saved address?" description="This removes the address from your address book. Previous orders keep their original shipping address." confirm-label="Remove address" destructive :loading="action.processing" @confirm="remove" />
        </div>
    </AccountPageLayout>
</template>
