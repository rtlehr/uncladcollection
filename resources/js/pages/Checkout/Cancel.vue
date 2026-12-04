<script lang="ts">
import PublicBlankLayout from '@/layouts/PublicBlankLayout.vue';

export default {
    layout: PublicBlankLayout,
};
</script>

<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PublicPageLayout from '@/components/Public/PublicPageLayout.vue';
</script>

<template>
    <Head title="Payment Cancelled" />

    <PublicPageLayout>
        <section class="mx-auto max-w-2xl px-4 py-16 sm:px-8 sm:py-24">
            <div class="rounded-lg border border-stone-200 bg-white p-8 text-center dark:border-stone-800 dark:bg-stone-900">
                <h1 class="text-3xl font-semibold">
                    Payment Cancelled
                </h1>

                <p class="mt-4 text-muted-foreground">
                    Checkout was not completed. Check your orders for the latest payment status before trying again.
                </p>

                <div class="mt-6 flex flex-wrap justify-center gap-3">
                    <Link
                        href="/cart"
                        class="inline-flex min-h-11 items-center justify-center rounded-md bg-[var(--brand-primary)] px-5 py-2 font-medium text-white transition hover:opacity-90"
                    >
                        Return to Cart
                    </Link>
                </div>
            </div>
        </section>
    </PublicPageLayout>
</template>
