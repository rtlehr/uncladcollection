<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/Components/Shared/PageHeader.vue';
defineProps<{reservations:{data:{id:number;order_id:number;order_number:string;order_status:string;sku:string;quantity:number;customer:string|null;created_at:string}[];prev_page_url:string|null;next_page_url:string|null}}>();
</script>
<template>
<Head title="Inventory reservations" />
<div class="space-y-6 p-6">
<PageHeader title="Inventory reservations" description="Outstanding checkout holds. Open an order to verify payment or cancel an unpaid checkout." />
<Link href="/admin/orders" class="underline">Back to orders</Link>
<div class="overflow-x-auto rounded-xl border"><table class="w-full text-sm"><thead><tr class="border-b text-left"><th class="p-3">Order</th><th class="p-3">Customer</th><th class="p-3">SKU</th><th class="p-3">Reserved</th><th class="p-3">Status</th><th class="p-3">Created</th></tr></thead><tbody>
<tr v-for="r in reservations.data" :key="r.id" class="border-b"><td class="p-3"><Link :href="`/admin/orders/${r.order_id}`" class="underline">{{ r.order_number }}</Link></td><td class="p-3">{{ r.customer || '—' }}</td><td class="p-3">{{ r.sku }}</td><td class="p-3">{{ r.quantity }}</td><td class="p-3">{{ r.order_status }}</td><td class="p-3">{{ r.created_at }}</td></tr>
<tr v-if="!reservations.data.length"><td colspan="6" class="p-5">No outstanding reservations.</td></tr></tbody></table></div>
<div class="flex gap-4"><Link v-if="reservations.prev_page_url" :href="reservations.prev_page_url" class="underline">Previous</Link><Link v-if="reservations.next_page_url" :href="reservations.next_page_url" class="underline">Next</Link></div>
</div>
</template>
