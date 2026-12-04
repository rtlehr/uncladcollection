<script lang="ts">
import PublicBlankLayout from '@/layouts/PublicBlankLayout.vue';

export default {
    layout: PublicBlankLayout,
};
</script>

<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PublicPageLayout from '@/components/Public/PublicPageLayout.vue';

defineProps<{
    sessionId: string;
}>();
</script>

<template>
    <Head title="Checkout Complete" />

    <PublicPageLayout>
        <section class="mx-auto max-w-2xl px-4 py-16 sm:px-8 sm:py-24">
            <div class="rounded-lg border border-stone-200 bg-white p-8 text-center dark:border-stone-800 dark:bg-stone-900">
                <h1 class="text-3xl font-semibold">
                    Checkout submitted
                </h1>

                <p class="mt-4 text-muted-foreground">
                    Your order has been submitted. Payment confirmation may take a moment.
                </p>

                <p class="mt-2 text-sm text-muted-foreground">
                    View your orders for payment status, digital access and physical fulfillment updates.
                </p>

                <div class="mt-6 flex flex-wrap justify-center gap-3">
                    <Link
                        href="/account/orders"
                        class="inline-flex min-h-11 items-center justify-center rounded-md bg-[var(--brand-primary)] px-5 py-2 font-medium text-white transition hover:opacity-90"
                    >
                        View My Orders
                    </Link>
                    <Link href="/images" class="inline-flex min-h-11 items-center justify-center rounded-md border border-stone-300 px-5 py-2 font-medium transition hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">
                        Continue Shopping
                    </Link>
                </div>
            </div>
        </section>
    </PublicPageLayout>
</template>
