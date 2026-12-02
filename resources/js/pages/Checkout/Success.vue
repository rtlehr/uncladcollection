<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    sessionId: string;
}>();
</script>

<template>
    <Head title="Checkout Complete" />

    <div class="mx-auto max-w-2xl p-8">
        <div class="rounded-lg border bg-card p-8 text-center">
            <h1 class="text-3xl font-semibold">
                Checkout submitted
            </h1>

            <p class="mt-4 text-muted-foreground">
                Your order has been submitted. Payment confirmation may take a moment.
            </p>

            <p class="mt-2 text-sm text-muted-foreground">
                View your orders for payment status, digital access and physical fulfillment updates.
            </p>

            <div class="mt-6">
                <Link
                    href="/account/orders"
                    class="rounded-md border px-4 py-2 hover:bg-muted"
                >
                    View My Orders
                </Link>
            </div>
        </div>
    </div>
</template>