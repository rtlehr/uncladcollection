<script setup lang="ts">
import { useMarketplaceTerminology } from '@/composables/useMarketplaceTerminology';
const term = useMarketplaceTerminology();
import { useMarketplaceFeatures } from '@/composables/useMarketplaceFeatures';
const { enabled: featureEnabled } = useMarketplaceFeatures();

import { Link, usePage } from '@inertiajs/vue3';
import { Menu, X } from '@lucide/vue';
import {
    computed,
    onBeforeUnmount,
    ref,
    watch,
} from 'vue';

import NotificationBell from '@/components/Notifications/NotificationBell.vue';
import PageHelpPanel from '@/components/PageHelp/PageHelpPanel.vue';
import CmsNavigationMenu from '@/components/Public/CmsNavigationMenu.vue';
import PublicCartMenu from '@/components/Public/PublicCartMenu.vue';
import { login, register } from '@/routes';

const page = usePage();
const mobileMenuOpen = ref(false);
const cmsMenu = computed(() => page.props.cms_navigation as InstanceType<typeof CmsNavigationMenu>['$props']['items'] | null | undefined);

const cmsAppearance = computed(() => page.props.cms_navigation_appearance as import('@/types/cmsNavigation').NavigationAppearance | undefined);

const pageHelp = computed(() => page.props.page_help as any);

const site = computed(
    () => (page.props.site ?? {}) as Record<string, any>,
);

const authUser = computed(() => (page.props.auth as any)?.user);
const isAuthenticated = computed(() => Boolean(authUser.value));
const canAccessAdmin = computed(() => authUser.value?.permissions?.includes('view_admin') ?? false);

const siteName = computed(
    () => site.value.name || 'Marketplace Platform',
);

const publicNavigation = computed(
    () =>
        (page.props.public_page_navigation ?? {}) as Record<
            string,
            Array<{
                label: string;
                href: string;
            }>
        >,
);

const headerPages = computed(
    () => publicNavigation.value.header ?? [],
);

function closeMenu(): void {
    mobileMenuOpen.value = false;
}

function handleEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        closeMenu();
    }
}

watch(mobileMenuOpen, (open) => {
    document.body.style.overflow = open ? 'hidden' : '';

    if (open) {
        document.addEventListener('keydown', handleEscape);
    } else {
        document.removeEventListener('keydown', handleEscape);
    }
});

onBeforeUnmount(() => {
    document.body.style.overflow = '';
    document.removeEventListener('keydown', handleEscape);
});
</script>

<template>
    <header
        class="public-glass sticky top-0 z-50 border-b border-stone-200/80 dark:border-stone-800 dark:bg-stone-950/95"
    >
        <div
            class="mx-auto flex h-16 max-w-[1440px] items-center justify-between gap-3 px-4 sm:h-18 sm:px-8 lg:px-12"
        >
            <Link
                href="/"
                class="flex min-w-0 items-center gap-3"
                :aria-label="`${siteName} home`"
                @click="closeMenu"
            >
                <img
                    v-if="site.logo_dark_url || site.logo_light_url || site.logo_url"
                    :src="site.logo_dark_url || site.logo_url || site.logo_light_url"
                    :class="site.logo_light_url ? 'dark:hidden' : ''"
                    :alt="`${siteName} logo`"
                    class="h-8 max-w-[150px] object-contain sm:h-10 sm:max-w-52"
                />
                <img v-if="site.logo_light_url" :src="site.logo_light_url" :alt="`${siteName} logo`" class="hidden h-8 max-w-52 object-contain dark:block sm:h-10" />

                <span
                    v-if="!(site.logo_dark_url || site.logo_light_url || site.logo_url)"
                    class="truncate text-lg font-semibold tracking-tight sm:text-xl"
                >
                    {{ siteName }}
                </span>
            </Link>

            <nav
                class="hidden items-center gap-8 text-sm font-medium lg:flex"
                :class="cmsMenu != null && cmsAppearance?.desktop?.alignment ? 'min-w-0 flex-1' : ''"
                aria-label="Primary navigation"
            >
                <CmsNavigationMenu v-if="cmsMenu != null" :items="cmsMenu" :appearance="cmsAppearance" />
                <template v-else>
                <Link
                    v-if="featureEnabled('store')" href="/images"
                    class="transition hover:text-[var(--brand-accent)]"
                >
                    {{ term('marketplace_name') }}
                </Link>

                <Link
                    v-if="featureEnabled('blog')" href="/blog"
                    class="transition hover:text-[var(--brand-accent)]"
                >
                    {{ term('blog_name') }}
                </Link>

                <div
                    v-if="headerPages.length"
                    class="ml-2 flex items-center gap-8"
                >
                    <Link
                        v-for="item in headerPages"
                        :key="item.href"
                        :href="item.href"
                        class="transition hover:text-[var(--brand-accent)]"
                    >
                        {{ item.label }}
                    </Link>
                </div>
                </template>
            </nav>

            <div class="hidden items-center gap-3 lg:flex">
                <PublicCartMenu v-if="featureEnabled('asset_licensing')" />

                <Link
                    v-if="canAccessAdmin"
                    href="/admin"
                    class="px-3 py-2 text-sm font-medium"
                >
                    Administration
                </Link>

                <Link
                    v-if="isAuthenticated"
                    href="/account"
                    class="inline-flex h-10 items-center rounded-full border border-stone-300 px-5 text-sm font-medium dark:border-stone-700"
                >
                    My Account
                </Link>

                <template v-else>
                    <Link
                        :href="login()"
                        class="px-3 py-2 text-sm font-medium"
                    >
                        Log in
                    </Link>

                    <Link
                        v-if="featureEnabled('customer_registration')"
                        :href="register()"
                        class="inline-flex h-10 items-center rounded-full bg-[var(--brand-primary)] px-5 text-sm font-medium text-white"
                    >
                        Join the community
                    </Link>
                </template>

                <NotificationBell v-if="isAuthenticated" />

                <PageHelpPanel
                    v-if="pageHelp"
                    :help="pageHelp"
                    public-style
                />
            </div>

            <div class="flex shrink-0 items-center gap-2 lg:hidden">
                <PublicCartMenu v-if="featureEnabled('asset_licensing')" compact />

                <button
                    type="button"
                    class="public-touch-target inline-flex h-11 w-11 items-center justify-center rounded-full border border-stone-300 dark:border-stone-700"
                    :aria-expanded="mobileMenuOpen"
                    aria-controls="public-mobile-navigation"
                    aria-label="Toggle navigation"
                    @click="mobileMenuOpen = !mobileMenuOpen"
                >
                    <X
                        v-if="mobileMenuOpen"
                        class="h-5 w-5"
                    />

                    <Menu
                        v-else
                        class="h-5 w-5"
                    />
                </button>

                <NotificationBell v-if="isAuthenticated" />
                
                <PageHelpPanel
                    v-if="pageHelp"
                    :help="pageHelp"
                    public-style
                />
            </div>
        </div>

        <div
            v-if="mobileMenuOpen"
            id="public-mobile-navigation"
            class="public-mobile-menu fixed inset-x-0 top-16 z-50 max-h-[calc(100dvh-4rem)] overflow-y-auto border-t border-stone-200 bg-stone-50 px-4 py-4 shadow-xl sm:top-18 sm:px-8 lg:hidden dark:border-stone-800 dark:bg-stone-950"
        >
            <nav
                class="grid gap-1"
                aria-label="Mobile navigation"
            >
                <CmsNavigationMenu v-if="cmsMenu != null" :items="cmsMenu" :appearance="cmsAppearance" mobile @navigate="closeMenu" />
                <template v-else>
                <Link
                    v-if="featureEnabled('store')" href="/images"
                    class="flex min-h-12 items-center rounded-xl px-4 py-3 font-medium hover:bg-stone-100 dark:hover:bg-stone-900"
                    @click="closeMenu"
                >
                    {{ term('marketplace_name') }}
                </Link>

                <Link
                    v-if="featureEnabled('blog')" href="/blog"
                    class="flex min-h-12 items-center rounded-xl px-4 py-3 font-medium hover:bg-stone-100 dark:hover:bg-stone-900"
                    @click="closeMenu"
                >
                    {{ term('blog_name') }}
                </Link>

                <Link
                    v-if="isAuthenticated && featureEnabled('wish_lists')"
                    href="/account/wish-lists"
                    class="flex min-h-12 items-center rounded-xl px-4 py-3 font-medium hover:bg-stone-100 dark:hover:bg-stone-900"
                    @click="closeMenu"
                >
                    Wish Lists
                </Link>

                <Link
                    v-for="item in headerPages"
                    :key="item.href"
                    :href="item.href"
                    class="flex min-h-12 items-center rounded-xl px-4 py-3 font-medium hover:bg-stone-100 dark:hover:bg-stone-900"
                    @click="closeMenu"
                >
                    {{ item.label }}
                </Link>

                </template>
                <Link
                    v-if="featureEnabled('asset_licensing')" href="/cart"
                    class="flex min-h-12 items-center rounded-xl px-4 py-3 font-medium hover:bg-stone-100 dark:hover:bg-stone-900"
                    @click="closeMenu"
                >
                    Shopping Cart
                </Link>

                <div
                    class="my-2 h-px bg-stone-200 dark:bg-stone-800"
                />

                <Link
                    v-if="canAccessAdmin"
                    href="/admin"
                    class="flex min-h-12 items-center rounded-xl px-4 py-3 font-medium hover:bg-stone-100 dark:hover:bg-stone-900"
                    @click="closeMenu"
                >
                    Administration
                </Link>

                <Link
                    v-if="isAuthenticated"
                    href="/account"
                    class="flex min-h-12 items-center justify-center rounded-full bg-[var(--brand-primary)] px-5 py-3 text-center font-medium text-white"
                    @click="closeMenu"
                >
                    My Account
                </Link>

                <template v-else>
                    <Link
                        :href="login()"
                        class="flex min-h-12 items-center rounded-xl px-4 py-3 font-medium"
                        @click="closeMenu"
                    >
                        Log in
                    </Link>

                    <Link
                        v-if="featureEnabled('customer_registration')"
                        :href="register()"
                        class="flex min-h-12 items-center justify-center rounded-full bg-[var(--brand-primary)] px-5 py-3 text-center font-medium text-white"
                        @click="closeMenu"
                    >
                        Join the community
                    </Link>
                </template>
            </nav>
        </div>
    </header>
</template>