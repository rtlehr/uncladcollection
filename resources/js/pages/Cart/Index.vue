<script lang="ts">
import PublicBlankLayout from '@/layouts/PublicBlankLayout.vue';

export default {
    layout: PublicBlankLayout,
};
</script>

<script setup lang="ts">
import { useMarketplaceTerminology } from '@/composables/useMarketplaceTerminology';
const term = useMarketplaceTerminology();
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import {
    ArrowLeft,
    Minus,
    Plus,
    ShieldCheck,
    ShoppingCart,
    Trash2,
} from '@lucide/vue';
import PublicPageLayout from '@/components/Public/PublicPageLayout.vue';
import { Button } from '@/components/ui/button';






const csrfToken =
    document
        .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';

type ConfigurationLabel = {
    group: string;
    values: string[];
};

type CartItem = {
    id: number;
    kind: 'asset' | 'legacy_image';
    quantity: number;
    unit_price_cents: number;
    line_total_cents: number;
    currency: string;

    configuration: {
        labels?: ConfigurationLabel[];
    } | null;

    shipping_address?: { full_name?: string; address_line_1?: string; address_line_2?: string | null; city?: string; region?: string; postal_code?: string; country_code?: string } | null;
    pricing: {
        pricing_tier_label?: string | null;
    } | null;

    asset?: {
        id: number;
        title: string;
        slug: string;
        preview_url: string | null;
    };

    offering?: {
        id: number;
        name: string;
        description: string | null;
    };

    image?: {
        id: number;
        title: string;
        slug: string;
        preview_url: string | null;
    };

    license_type?: {
        id: number;
        name: string;
        description: string | null;
    };
};

type Address = { full_name: string; company: string; address_line_1: string; address_line_2: string; city: string; region: string; postal_code: string; country_code: string; phone: string; delivery_instructions: string };
type SavedAddress = { id: number; nickname: string | null; address: Address; is_default: boolean };
const addressFields: { key: keyof Address; label: string; required?: boolean; autocomplete?: string; wide?: boolean }[] = [
    { key: 'full_name', label: 'Recipient name', required: true, autocomplete: 'shipping name' },
    { key: 'company', label: 'Company', autocomplete: 'shipping organization' },
    { key: 'address_line_1', label: 'Street address', required: true, autocomplete: 'shipping address-line1', wide: true },
    { key: 'address_line_2', label: 'Apartment / suite', autocomplete: 'shipping address-line2', wide: true },
    { key: 'city', label: 'City', required: true, autocomplete: 'shipping address-level2' },
    { key: 'region', label: 'State', required: true, autocomplete: 'shipping address-level1' },
    { key: 'postal_code', label: 'ZIP code', required: true, autocomplete: 'shipping postal-code' },
    { key: 'phone', label: 'Phone', autocomplete: 'shipping tel' },
];
const props = defineProps<{
    cartItems: CartItem[];
    cartTotalCents: number;
    inventoryError?: string | null;
    containsAssetItems: boolean;
    requiresShipping: boolean;
    shippingPreviewEnabled: boolean;
    shippingEnabled: boolean;
    pickupLocations: {id:number;name:string;address:string;hours:string|null;instructions:string|null}[];
    savedAddresses: SavedAddress[];
    legacyAddress: Address | null;
    multipleLegacyAddresses: boolean;
    shippingInput: { saved_address_id?: string | null; address?: Partial<Address>; save_address?: string; nickname?: string; pickup_location_id?: string } | null;
}>();

const page = usePage();
const initialSaved = props.shippingInput?.saved_address_id;
const selectedAddress = ref(props.shippingInput ? (props.savedAddresses.some(a => String(a.id) === String(initialSaved)) ? String(initialSaved) : '') : (props.multipleLegacyAddresses ? '' : String(props.savedAddresses.find(a => a.is_default)?.id ?? '')));
const emptyAddress: Address = { full_name: '', company: '', address_line_1: '', address_line_2: '', city: '', region: '', postal_code: '', country_code: 'US', phone: '', delivery_instructions: '' };
const initialAddress = { ...emptyAddress, ...(props.legacyAddress ?? {}), ...(props.shippingInput?.address ?? {}) };
for (const key of Object.keys(emptyAddress) as (keyof Address)[]) {
    if (typeof initialAddress[key] !== 'string') initialAddress[key] = '';
}
const newAddress = ref<Address>({ ...initialAddress, country_code: 'US' });
const saveAddress = ref(props.shippingInput?.save_address === '1');
const nickname = ref(props.shippingInput?.nickname ?? '');
const pickupId = ref(props.shippingInput?.pickup_location_id ? String(props.shippingInput.pickup_location_id) : '');
const pickup = computed(() => props.requiresShipping && !!pickupId.value);
const pickupReady = computed(() => props.pickupLocations.some(l => String(l.id) === pickupId.value));
const addressReady = computed(() => !props.requiresShipping || pickup.value || (selectedAddress.value ? props.savedAddresses.some(a => String(a.id) === selectedAddress.value) : addressFields.filter(f => f.required).every(f => typeof newAddress.value[f.key] === 'string' && newAddress.value[f.key].trim() !== '')));
const shippingErrors = computed(() => Object.entries(page.props.errors ?? {}).filter(([key]) => key === 'address' || key.startsWith('address.') || ['saved_address_id', 'save_address', 'nickname'].includes(key)));
watch(() => props.savedAddresses, (addresses) => {
    if (selectedAddress.value && !addresses.some(a => String(a.id) === selectedAddress.value)) selectedAddress.value = '';
});

type ShippingMethod = { code: string; name: string; cost_cents: number; min_days: number | null; max_days: number | null };
const methods = ref<ShippingMethod[]>([]);
const methodCode = ref('');
const quoteError = ref('');
const quoteLoading = ref(false);
const region = computed(() => selectedAddress.value ? props.savedAddresses.find(a => String(a.id) === selectedAddress.value)?.address.region ?? '' : newAddress.value.region);
const shippingQuotesEnabled = computed(() => props.shippingEnabled || props.shippingPreviewEnabled);
const chosenMethod = computed(() => methods.value.find(m => m.code === methodCode.value));
watch([region, () => props.cartItems, shippingQuotesEnabled, () => props.requiresShipping, pickup], (_, __, onCleanup) => {
    const previous = methodCode.value;
    methods.value = []; methodCode.value = ''; quoteError.value = ''; quoteLoading.value = false;
    if (pickup.value || !shippingQuotesEnabled.value || !props.requiresShipping || !region.value.trim()) return;
    const controller = new AbortController();
    quoteLoading.value = true;
    const timer = window.setTimeout(async () => {
        try {
            const response = await fetch('/cart/shipping-quote', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken }, body: JSON.stringify({ region: region.value }), signal: controller.signal });
            const data = await response.json();
            if (controller.signal.aborted) return;
            if (!response.ok) throw new Error(data.errors?.shipping?.[0] ?? 'Shipping quote unavailable.');
            methods.value = data.methods;
            methodCode.value = methods.value.some(m => m.code === previous) ? previous : methods.value[0]?.code ?? '';
        } catch (error) {
            if (!controller.signal.aborted) quoteError.value = error instanceof Error ? error.message : 'Shipping quote unavailable.';
        } finally { if (!controller.signal.aborted) quoteLoading.value = false; }
    }, 350);
    onCleanup(() => { window.clearTimeout(timer); controller.abort(); });
}, { immediate: true, deep: true });

function formatPrice(
    cents: number,
    currency = 'USD',
): string {
    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency,
    }).format(cents / 100);
}

function itemTitle(item: CartItem): string {
    return (
        item.asset?.title
        ?? item.image?.title
        ?? 'Marketplace item'
    );
}

function itemHref(item: CartItem): string {
    if (item.kind === 'asset') {
        return `/assets/${item.asset?.slug}`;
    }

    return `/images/${item.image?.slug}`;
}

function itemPreview(item: CartItem): string | null {
    return (
        item.asset?.preview_url
        ?? item.image?.preview_url
        ?? null
    );
}

function packageName(item: CartItem): string {
    return (
        item.offering?.name
        ?? item.license_type?.name
        ?? 'License'
    );
}

function totalQuantity(): number {
    return props.cartItems.reduce(
        (sum, item) => sum + item.quantity,
        0,
    );
}

function updateQuantity(
    item: CartItem,
    quantity: number,
): void {
    if (
        item.kind !== 'asset'
        || quantity < 1
        || quantity > 999
    ) {
        return;
    }

    router.patch(
        `/cart/items/${item.id}`,
        { quantity },
        {
            preserveScroll: true,
        },
    );
}

function removeItem(item: CartItem): void {
    router.delete(
        `/cart/items/${item.id}`,
        {
            preserveScroll: true,
        },
    );
}

function clearCart(): void {
    router.delete(
        '/cart',
        {
            preserveScroll: true,
        },
    );
}
</script>

<template>
    <Head title="Shopping Cart" />

    <PublicPageLayout>
        <section
            class="border-b border-stone-200 bg-white dark:border-stone-800 dark:bg-stone-900"
        >
            <div
                class="mx-auto max-w-[1280px] px-4 py-10 sm:px-8 lg:px-12"
            >
                <Link
                    href="/images"
                    class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-stone-500 transition hover:text-[var(--brand-accent)]"
                >
                    <ArrowLeft class="h-4 w-4" />
                    Continue browsing
                </Link>

                <div
                    class="mt-5 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between"
                >
                    <div>
                        <p
                            class="text-xs font-semibold uppercase tracking-[0.18em] text-[var(--brand-accent)]"
                        >
                            Secure checkout
                        </p>

                        <h1
                            class="mt-3 text-3xl font-semibold sm:text-5xl"
                        >
                            Shopping Cart
                        </h1>

                        <p
                            class="mt-3 text-sm text-stone-600 dark:text-stone-400"
                        >
                            Review configured assets, quantities, and
                            license packages.
                        </p>
                    </div>

                    <button
                        v-if="cartItems.length"
                        type="button"
                        class="min-h-11 rounded-full border border-stone-300 px-5 text-sm font-semibold transition hover:bg-stone-50 dark:border-stone-700 dark:hover:bg-stone-800"
                        @click="clearCart"
                    >
                        Clear Cart
                    </button>
                </div>
            </div>
        </section>

        <main
            class="mx-auto max-w-[1280px] px-4 py-10 sm:px-8 lg:px-12"
        >
            <div
                v-if="!cartItems.length"
                class="rounded-3xl border border-dashed border-stone-300 p-14 text-center dark:border-stone-700"
            >
                <ShoppingCart
                    class="mx-auto h-8 w-8 text-stone-500"
                />

                <h2 class="mt-4 text-xl font-semibold">
                    Your cart is empty
                </h2>

                <p class="mt-2 text-sm text-stone-500">
                    Browse the marketplace and configure an asset to
                    begin.
                </p>

                <Link
                    href="/images"
                    class="mt-6 inline-flex h-11 items-center rounded-full bg-[var(--brand-primary)] px-5 text-sm font-semibold text-white"
                >
                    {{ term('browse_label') }}
                </Link>
            </div>

            <div
                v-else
                class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]"
            >
                <section class="space-y-4">
                    <article
                        v-for="item in cartItems"
                        :key="item.id"
                        class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm sm:grid-cols-[150px_minmax(0,1fr)] dark:border-stone-800 dark:bg-stone-900"
                    >
                        <Link
                            :href="itemHref(item)"
                            class="overflow-hidden rounded-xl bg-stone-100 dark:bg-stone-800"
                        >
                            <img
                                v-if="itemPreview(item)"
                                :src="itemPreview(item)!"
                                :alt="itemTitle(item)"
                                class="aspect-[4/3] h-full w-full object-cover"
                            />
                        </Link>

                        <div
                            class="flex min-w-0 flex-col justify-between gap-4"
                        >
                            <div>
                                <Link
                                    :href="itemHref(item)"
                                    class="text-lg font-semibold transition hover:text-[var(--brand-accent)]"
                                >
                                    {{ itemTitle(item) }}
                                </Link>

                                <p class="mt-1 text-sm font-medium">
                                    {{ packageName(item) }}
                                </p>

                                <div
                                    v-if="item.configuration?.labels?.length"
                                    class="mt-3 flex flex-wrap gap-2"
                                >
                                    <span
                                        v-for="label in item.configuration.labels"
                                        :key="label.group"
                                        class="rounded-full bg-stone-100 px-3 py-1 text-xs dark:bg-stone-800"
                                    >
                                        {{ label.group }}:
                                        {{ label.values.join(', ') }}
                                    </span>
                                </div>

                                <p
                                    v-if="item.pricing?.pricing_tier_label"
                                    class="mt-2 text-xs font-semibold text-emerald-600"
                                >
                                    Bulk price:
                                    {{ item.pricing.pricing_tier_label }}
                                </p>
                            </div>

                            <div
                                class="flex flex-wrap items-center justify-between gap-4"
                            >
                                <div
                                    v-if="item.kind === 'asset'"
                                    class="flex h-10 items-center rounded-xl border border-stone-300 dark:border-stone-700"
                                >
                                    <button
                                        type="button"
                                        class="h-full px-3"
                                        :disabled="item.quantity <= 1"
                                        :aria-label="`Decrease quantity for ${itemTitle(item)}`"
                                        @click="updateQuantity(item, item.quantity - 1)"
                                    >
                                        <Minus class="h-4 w-4" />
                                    </button>

                                    <span
                                        class="min-w-10 text-center text-sm font-semibold"
                                    >
                                        {{ item.quantity }}
                                    </span>

                                    <button
                                        type="button"
                                        class="h-full px-3"
                                        :aria-label="`Increase quantity for ${itemTitle(item)}`"
                                        @click="updateQuantity(item, item.quantity + 1)"
                                    >
                                        <Plus class="h-4 w-4" />
                                    </button>
                                </div>

                                <span
                                    v-else
                                    class="text-sm text-stone-500"
                                >
                                    Quantity 1
                                </span>

                                <div class="ml-auto text-right">
                                    <p class="text-xs text-stone-500">
                                        {{
                                            formatPrice(
                                                item.unit_price_cents,
                                                item.currency,
                                            )
                                        }}
                                        each
                                    </p>

                                    <p class="text-lg font-semibold">
                                        {{
                                            formatPrice(
                                                item.line_total_cents,
                                                item.currency,
                                            )
                                        }}
                                    </p>
                                </div>

                                <button
                                    type="button"
                                    class="h-10 w-10 rounded-full border border-stone-300 text-stone-500 transition hover:border-red-300 hover:text-red-600 dark:border-stone-700"
                                    :aria-label="`Remove ${itemTitle(item)}`"
                                    @click="removeItem(item)"
                                >
                                    <Trash2 class="mx-auto h-4 w-4" />
                                </button>
                            </div>
                        </div>
                    </article>
                    <section v-if="requiresShipping && (pickupLocations.length || pickup)" class="rounded-3xl border p-5 space-y-3">
                        <h2 class="text-xl font-semibold">Delivery method</h2>
                        <label class="flex gap-2"><input v-model="pickupId" type="radio" value="" /> Ship my order</label>
                        <label v-for="location in pickupLocations" :key="location.id" class="flex gap-2 rounded-lg border p-3"><input v-model="pickupId" type="radio" :value="String(location.id)" /><span><strong>Local pickup — {{ location.name }} · FREE</strong><span class="block whitespace-pre-line text-sm">{{ location.address }}</span><span class="block text-sm">{{ location.hours }}</span><span class="block whitespace-pre-line text-sm">{{ location.instructions }}</span></span></label>
                        <p v-if="pickup" class="text-sm">Wait for your ready-for-pickup notification before visiting.</p>
                    </section>
                    <p v-if="page.props.errors?.pickup_location_id || (pickup && (page.props.errors?.shipping || page.props.errors?.quoted_total_cents))" role="alert" class="text-sm text-red-600">{{ page.props.errors?.pickup_location_id || page.props.errors?.shipping || page.props.errors?.quoted_total_cents }}</p>
                    <section v-if="requiresShipping && !pickup" class="rounded-3xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
                        <h2 class="text-xl font-semibold">Shipping address</h2>
                        <p class="mt-2 text-sm text-stone-500">All physical items in this order will ship to the address selected here.</p>
                        <p v-if="multipleLegacyAddresses" class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Your existing cart contains different shipping addresses. Select one address for this order, or split the items into separate orders.</p>
                        <div class="mt-4 space-y-3">
                            <label v-for="address in savedAddresses" :key="address.id" class="flex cursor-pointer items-start gap-3 rounded-xl border border-stone-200 p-4 dark:border-stone-700" :class="selectedAddress === String(address.id) ? 'ring-2 ring-[var(--brand-primary)]' : ''">
                                <input v-model="selectedAddress" type="radio" name="saved_address_id" :value="String(address.id)" form="cart-checkout" class="mt-1" />
                                <span class="text-sm">
                                    <span class="block font-semibold">{{ address.nickname || address.address.full_name }} <span v-if="address.is_default" class="text-xs text-emerald-600">· Default</span></span>
                                    <span class="block">{{ address.address.full_name }}<template v-if="address.address.company"> · {{ address.address.company }}</template></span>
                                    <span class="block">{{ address.address.address_line_1 }}<template v-if="address.address.address_line_2">, {{ address.address.address_line_2 }}</template></span>
                                    <span class="block">{{ address.address.city }}, {{ address.address.region }} {{ address.address.postal_code }} · US</span>
                                </span>
                            </label>
                            <label class="flex items-center gap-3 rounded-xl border border-stone-200 p-4 dark:border-stone-700">
                                <input v-model="selectedAddress" type="radio" name="saved_address_id" value="" form="cart-checkout" />
                                <span class="font-medium text-sm">Enter a shipping address</span>
                            </label>
                        </div>
                        <div v-if="!selectedAddress" class="mt-4 space-y-4">
                            <div class="grid gap-4 sm:grid-cols-2">
                                <label v-for="field in addressFields" :key="field.key" :class="['text-sm font-medium', field.wide ? 'sm:col-span-2' : '']">
                                    {{ field.label }}<span v-if="field.required" class="text-red-600"> *</span>
                                    <input v-model="newAddress[field.key]" :name="`address[${field.key}]`" :required="field.required" :autocomplete="field.autocomplete" form="cart-checkout" class="mt-1 h-11 w-full rounded-xl border bg-transparent px-3" />
                                </label>
                                <label class="text-sm font-medium">Country<input value="United States" readonly class="mt-1 h-11 w-full rounded-xl border bg-transparent px-3" /></label>
                                <input type="hidden" name="address[country_code]" value="US" form="cart-checkout" />
                                <label class="text-sm font-medium sm:col-span-2">Delivery instructions<textarea v-model="newAddress.delivery_instructions" name="address[delivery_instructions]" form="cart-checkout" rows="2" class="mt-1 w-full rounded-xl border bg-transparent p-3" /></label>
                            </div>
                            <label class="flex items-center gap-2 text-sm font-medium"><input v-model="saveAddress" type="checkbox" name="save_address" value="1" form="cart-checkout" /> Save this address for future purchases</label>
                            <label v-if="saveAddress" class="block text-sm font-medium">Address nickname (optional)<input v-model="nickname" name="nickname" form="cart-checkout" maxlength="80" placeholder="Home, Work, etc." class="mt-1 h-11 w-full rounded-xl border bg-transparent px-3" /></label>
                        </div>
                        <div v-if="shippingErrors.length" role="alert" class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800"><p v-for="[key, error] in shippingErrors" :key="key">{{ error }}</p></div>
                        <Link href="/account/addresses" class="mt-4 inline-block text-sm font-medium underline">Manage saved addresses</Link>
                    </section>
                    <section v-if="shippingQuotesEnabled && requiresShipping && !pickup" class="rounded-3xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
                        <h2 class="text-xl font-semibold">Shipping method</h2>
                        <p v-if="shippingPreviewEnabled" class="mt-2 text-sm text-stone-500">Preview only. Physical payment is disabled while shipping integration is being tested.</p>
                        <p v-if="page.props.errors?.shipping || page.props.errors?.shipping_method || page.props.errors?.quoted_total_cents" role="alert" class="mt-3 text-sm text-red-600">{{ page.props.errors?.shipping || page.props.errors?.shipping_method || page.props.errors?.quoted_total_cents }}</p>
                        <p v-if="quoteLoading" role="status" class="mt-3 text-sm">Calculating shipping…</p>
                        <p v-else-if="quoteError" role="alert" class="mt-3 text-sm text-red-600">{{ quoteError }}</p>
                        <p v-else-if="!region.trim()" class="mt-3 text-sm">Enter a shipping state to see rates.</p>
                        <label v-for="method in methods" :key="method.code" class="mt-3 flex items-center gap-3 rounded-xl border p-4">
                            <input v-model="methodCode" type="radio" :value="method.code" />
                            <span class="flex-1"><span class="block font-semibold">{{ method.name }}</span><span v-if="method.min_days !== null && method.max_days !== null" class="text-sm text-stone-500">{{ method.min_days }}–{{ method.max_days }} business days</span></span>
                            <strong>{{ method.cost_cents === 0 ? 'Free' : formatPrice(method.cost_cents) }}</strong>
                        </label>
                    </section>
                </section>

                <aside class="lg:sticky lg:top-24 lg:self-start">
                    <div
                        class="rounded-3xl border border-stone-200 bg-white p-6 shadow-sm dark:border-stone-800 dark:bg-stone-900"
                    >
                        <h2 class="text-xl font-semibold">
                            Order Summary
                        </h2>

                        <div
                            class="mt-5 flex justify-between border-b border-stone-200 pb-4 text-sm dark:border-stone-800"
                        >
                            <span class="text-stone-500">
                                {{ totalQuantity() }}
                                {{ totalQuantity() === 1 ? 'item' : 'items' }}
                            </span>

                            <span class="font-medium">
                                {{ formatPrice(cartTotalCents) }}
                            </span>
                        </div>

                        <div v-if="shippingQuotesEnabled && requiresShipping && !pickup" class="mt-4 flex justify-between text-sm">
                            <span>Estimated shipping</span><strong>{{ chosenMethod ? formatPrice(chosenMethod.cost_cents) : 'Not calculated' }}</strong>
                        </div>
                        <div v-if="pickup" class="mt-4 flex justify-between text-sm"><span>Local pickup</span><strong>FREE</strong></div>
                        <div class="mt-4 flex justify-between">
                            <span class="font-semibold">
                                {{ shippingQuotesEnabled && requiresShipping && !pickup ? 'Estimated total' : 'Total' }}
                            </span>

                            <span class="text-2xl font-semibold">
                                {{ shippingQuotesEnabled && requiresShipping && !pickup && !chosenMethod ? '—' : formatPrice(cartTotalCents + (pickup ? 0 : (chosenMethod?.cost_cents ?? 0))) }}
                            </span>
                        </div>

                        <p v-if="inventoryError || page.props.errors?.cart" role="alert" class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ page.props.errors?.cart || inventoryError }}</p>
                        <form
                            id="cart-checkout"
                            method="POST"
                            action="/cart/checkout"
                            class="mt-6"
                        >
                            <input
                                type="hidden"
                                name="_token"
                                :value="csrfToken"
                            />

                            <template v-if="pickup">
                                <input type="hidden" name="pickup_location_id" :value="pickupId" />
                                <input type="hidden" name="quoted_total_cents" :value="cartTotalCents" />
                            </template>
                            <template v-else-if="shippingEnabled && requiresShipping && chosenMethod">
                                <input type="hidden" name="shipping_method" :value="chosenMethod.code" />
                                <input type="hidden" name="quoted_total_cents" :value="cartTotalCents + chosenMethod.cost_cents" />
                            </template>
                            <Button
                                type="submit"
                                class="w-full"
                                :disabled="!cartItems.length || !!inventoryError || !addressReady || (pickup ? !pickupReady : (requiresShipping && (shippingPreviewEnabled || (shippingEnabled && (!chosenMethod || quoteLoading || !!quoteError)))))"
                            >
                                Continue to Checkout
                            </Button>
                        </form>

                        <p
                            class="mt-4 flex gap-2 text-xs leading-5 text-stone-500"
                        >
                            <ShieldCheck
                                class="h-4 w-4 shrink-0"
                            />
                            Secure payment processing through Stripe.
                        </p>
                    </div>
                </aside>
            </div>
        </main>
    </PublicPageLayout>
</template>