<script lang="ts">
import PublicBlankLayout from '@/layouts/PublicBlankLayout.vue'; 

export default {
    layout: PublicBlankLayout,
};
</script>

<script setup lang="ts">
import { useMarketplaceTerminology } from '@/composables/useMarketplaceTerminology';
const term = useMarketplaceTerminology();
import { useMarketplaceFeatures } from '@/composables/useMarketplaceFeatures';
const { enabled: featureEnabled } = useMarketplaceFeatures();

import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, BookOpen, Image as ImageIcon, ShieldCheck, Users } from '@lucide/vue';
import { computed } from 'vue';
import { normalizeHomepageOrder } from '@/lib/homepageLayout';
import PublicAdPlacement from '@/components/Advertising/PublicAdPlacement.vue';
import HomepageDiscoverySections from '@/components/Discovery/HomepageDiscoverySections.vue';
import PublicCTA from '@/components/Public/PublicCTA.vue';
import PublicHomeHero from '@/components/Public/PublicHomeHero.vue';
import PublicPageLayout from '@/components/Public/PublicPageLayout.vue';
import PublicSectionHeading from '@/components/Public/PublicSectionHeading.vue';
import type {
    HomeArticle,
    HomeCollection,
    HomeHeroCampaign,
    HomeDiscoveryCollectionPlacement,
    HomeHeroImage,
    HomeImage,
    HomeStatistics,
    PublicSiteSettings,
} from '@/types/home';
import type { HomepageDiscoverySection } from '@/types/homeDiscovery';
import type { RelatedPublicAsset } from '@/types/publicAsset';
 

















const props = defineProps<{
    siteSettings: PublicSiteSettings;
    heroImage: HomeHeroImage | null;
    heroCampaign: HomeHeroCampaign | null;
    featuredCollections: HomeCollection[];
    discoveryCollectionPlacements: Record<string, HomeDiscoveryCollectionPlacement[]>;
    featuredImages: HomeImage[];
    recommendedAssets: RelatedPublicAsset[];
    trendingAssets: RelatedPublicAsset[];
    homepageDiscoverySections: HomepageDiscoverySection[];
    latestArticles: HomeArticle[];
    statistics: HomeStatistics;
}>();

const general = computed(() => props.siteSettings.general ?? {});
const homepage = computed(() => props.siteSettings.homepage ?? {});
const sectionOrder = computed(() => normalizeHomepageOrder(homepage.value.section_order));
const seo = computed(() => props.siteSettings.seo ?? {});

const siteName = computed(() =>
    stringSetting(general.value.site_name, 'Marketplace Platform'),
);

const siteTagline = computed(() =>
    stringSetting(
        general.value.site_tagline,
        'Explore our website and discover what we offer.',
    ),
);

function stringSetting(value: unknown, fallback: string): string {
    return typeof value === 'string' && value.trim()
        ? value
        : fallback;
}

function booleanSetting(value: unknown, fallback = true): boolean {
    if (typeof value === 'boolean') {
        return value;
    }

    if (typeof value === 'string') {
        return value === 'true' || value === '1';
    }

    return fallback;
}

function articleImage(article: HomeArticle): string | null {
    return article.icon_image_url
        ?? article.header_image_url
        ?? article.featured_image_url;
}

function formatDate(date: string | null): string {
    if (!date) {
        return '';
    }

    return new Date(date).toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
}

function formatNumber(value: number): string {
    return Number(value ?? 0).toLocaleString();
}

function collectionHref(collection: HomeCollection): string {
    return `/images?collection_id=${collection.id}`;
}
</script>

<template>
    <Head>
        <link
            v-if="booleanSetting(homepage.show_hero) && heroImage?.image_url"
            rel="preload"
            as="image"
            :href="heroImage.image_url"
            fetchpriority="high"
        />
    </Head>
    <Head>
        <title>{{ stringSetting(seo.default_meta_title, siteName) }}</title>
        <meta
            name="description"
            :content="stringSetting(seo.default_meta_description, siteTagline)"
        />
    </Head>

    <PublicPageLayout>
        <PublicHomeHero
            v-if="booleanSetting(homepage.show_hero)"
            :eyebrow="stringSetting(homepage.hero_eyebrow, 'Authentic media. Thoughtful stories.')"
            :title="stringSetting(homepage.hero_title, 'Welcome to our website.')"
            :description="stringSetting(homepage.hero_description, siteTagline)"
            :hero-image="heroImage"
            :campaign="heroCampaign"
            :primary-label="stringSetting(homepage.hero_primary_button_label, term('browse_label'))"
            :primary-href="stringSetting(homepage.hero_primary_button_url, '/images')"
            :secondary-label="stringSetting(homepage.hero_secondary_button_label, term('read_blog_label'))"
            :secondary-href="stringSetting(homepage.hero_secondary_button_url, '/blog')"
        />

        <PublicAdPlacement v-if="booleanSetting(homepage.show_advertisement)" placement="homepage-below-hero" class="mx-auto max-w-[1200px] px-5 py-6 sm:px-8 lg:px-12" />



        <template v-for="section in sectionOrder" :key="section">
        <section
            v-if="section === 'statistics' && featureEnabled('store') && featureEnabled('blog') && booleanSetting(homepage.show_statistics)"
            class="border-b border-stone-200 bg-white dark:border-stone-800 dark:bg-stone-900"
        >
            <div class="mx-auto grid max-w-[1440px] divide-y divide-stone-200 px-5 sm:grid-cols-2 sm:divide-x sm:divide-y-0 sm:px-8 lg:grid-cols-4 lg:px-12 dark:divide-stone-800">
                <div class="px-4 py-8 sm:px-7">
                    <div class="text-3xl font-semibold tracking-tight">{{ formatNumber(statistics.images) }}+</div>
                    <div class="mt-1 text-sm text-stone-500 dark:text-stone-400">Licensed assets</div>
                </div>
                <div v-if="featureEnabled('collections')" class="px-4 py-8 sm:px-7">
                    <div class="text-3xl font-semibold tracking-tight">{{ formatNumber(statistics.collections) }}</div>
                    <div class="mt-1 text-sm text-stone-500 dark:text-stone-400">Curated collections</div>
                </div>
                <div class="px-4 py-8 sm:px-7">
                    <div class="text-3xl font-semibold tracking-tight">{{ formatNumber(statistics.articles) }}</div>
                    <div class="mt-1 text-sm text-stone-500 dark:text-stone-400">Community articles</div>
                </div>
                <div class="px-4 py-8 sm:px-7">
                    <div class="text-3xl font-semibold tracking-tight">{{ formatNumber(statistics.downloads) }}</div>
                    <div class="mt-1 text-sm text-stone-500 dark:text-stone-400">Licensed downloads</div>
                </div>
            </div>
        </section>

        <section v-else-if="section === 'about' && booleanSetting(homepage.show_about)" class="public-deferred-section mx-auto max-w-[1440px] px-5 py-20 sm:px-8 lg:px-12 lg:py-28">
            <div class="grid gap-12 lg:grid-cols-[0.78fr_1.22fr] lg:items-start">
                <PublicSectionHeading
                    :eyebrow="stringSetting(homepage.about_eyebrow, 'About us')"
                    :title="stringSetting(homepage.why_title, 'Made for a community that deserves better representation')"
                    :description="stringSetting(homepage.why_description, 'A thoughtful source for natural, respectful digital media and stories.')"
                />

                <div class="grid gap-4 sm:grid-cols-2">
                    <article class="rounded-3xl border border-stone-200 bg-white p-6 shadow-sm dark:border-stone-800 dark:bg-stone-900">
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-[color-mix(in_srgb,var(--brand-accent)_14%,transparent)] text-[var(--brand-accent)]">
                            <ShieldCheck class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <h3 class="mt-5 text-lg font-semibold">{{ stringSetting(homepage.about_card_1_title, 'Respectful by design') }}</h3>
                        <p class="mt-2 text-sm leading-7 text-stone-600 dark:text-stone-400">
                            {{ stringSetting(homepage.about_card_1_description, 'Carefully selected content for our audience.') }}
                        </p>
                    </article>

                    <article class="rounded-3xl border border-stone-200 bg-white p-6 shadow-sm dark:border-stone-800 dark:bg-stone-900">
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-[color-mix(in_srgb,var(--brand-secondary)_14%,transparent)] text-[var(--brand-secondary)]">
                            <ImageIcon class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <h3 class="mt-5 text-lg font-semibold">{{ stringSetting(homepage.about_card_2_title, 'Purpose-built licensing') }}</h3>
                        <p class="mt-2 text-sm leading-7 text-stone-600 dark:text-stone-400">
                            {{ stringSetting(homepage.about_card_2_description, 'Clear options for digital publishing, organizations, clubs, resorts, and campaigns.') }}
                        </p>
                    </article>

                    <article class="rounded-3xl border border-stone-200 bg-white p-6 shadow-sm dark:border-stone-800 dark:bg-stone-900">
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-[color-mix(in_srgb,var(--brand-primary)_12%,transparent)] text-[var(--brand-primary)] dark:text-stone-100">
                            <Users class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <h3 class="mt-5 text-lg font-semibold">{{ stringSetting(homepage.about_card_3_title, 'Community perspective') }}</h3>
                        <p class="mt-2 text-sm leading-7 text-stone-600 dark:text-stone-400">
                            {{ stringSetting(homepage.about_card_3_description, 'Creative media and stories shaped around our community.') }}
                        </p>
                    </article>

                    <article class="rounded-3xl border border-stone-200 bg-white p-6 shadow-sm dark:border-stone-800 dark:bg-stone-900">
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-[color-mix(in_srgb,var(--brand-accent)_14%,transparent)] text-[var(--brand-accent)]">
                            <BookOpen class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <h3 class="mt-5 text-lg font-semibold">{{ stringSetting(homepage.about_card_4_title, 'More than stock media') }}</h3>
                        <p class="mt-2 text-sm leading-7 text-stone-600 dark:text-stone-400">
                            {{ stringSetting(homepage.about_card_4_description, 'Stories, guidance, advocacy, ideas, and resources alongside the marketplace.') }}
                        </p>
                    </article>
                </div>
            </div>
        </section>

        <section
            v-else-if="section === 'collections' && featureEnabled('collections') && booleanSetting(homepage.show_featured_collections) && featuredCollections.length"
            class="bg-[color-mix(in_srgb,var(--brand-secondary)_7%,white)] py-20 dark:bg-[color-mix(in_srgb,var(--brand-secondary)_12%,#0c0a09)] lg:py-28"
        >
            <div class="mx-auto max-w-[1440px] px-5 sm:px-8 lg:px-12">
                <div class="flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
                    <PublicSectionHeading
                        :eyebrow="stringSetting(homepage.collections_eyebrow, 'Curated collections')"
                        :title="stringSetting(homepage.collections_title, 'Explore media with purpose')"
                        :description="stringSetting(homepage.collections_description, 'Browse carefully organized collections created for editorial, educational, community, and marketing use.')"
                    />

                    <Link href="/images" class="inline-flex shrink-0 items-center gap-2 text-sm font-semibold text-[var(--brand-accent)]">
                        {{ term('browse_label') }}
                        <ArrowRight class="h-4 w-4" aria-hidden="true" />
                    </Link>
                </div>

                <div class="mt-10 grid gap-6 lg:grid-cols-3">
                    <Link
                        v-for="collection in featuredCollections"
                        :key="collection.id"
                        :href="collectionHref(collection)"
                        class="group overflow-hidden rounded-3xl border border-stone-200 bg-white shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl dark:border-stone-800 dark:bg-stone-900"
                    >
                        <div class="overflow-hidden bg-stone-200 dark:bg-stone-800">
                            <img
                                v-if="collection.cover_image?.thumbnail_url || collection.cover_image?.icon_url"
                                :src="collection.cover_image.thumbnail_url ?? collection.cover_image.icon_url ?? ''"
                                :alt="collection.cover_image.title"
                                loading="lazy"
                                decoding="async"
                                class="aspect-[16/10] w-full object-cover transition duration-500 group-hover:scale-105"
                            />
                            <div
                                v-else
                                class="aspect-[16/10] bg-[linear-gradient(135deg,color-mix(in_srgb,var(--brand-secondary)_55%,white),color-mix(in_srgb,var(--brand-primary)_75%,black))]"
                            />
                        </div>

                        <div class="p-6">
                            <div class="text-xs font-semibold uppercase tracking-wider text-stone-500">
                                {{ collection.images_count }} assets
                            </div>
                            <h3 class="mt-2 text-2xl font-semibold transition group-hover:text-[var(--brand-accent)]">
                                {{ collection.name }}
                            </h3>
                            <p class="mt-3 line-clamp-3 text-sm leading-7 text-stone-600 dark:text-stone-400">
                                {{ collection.description || 'Explore this curated collection.' }}
                            </p>
                        </div>
                    </Link>
                </div>
            </div>
        </section>

        <HomepageDiscoverySections v-else-if="section === 'discovery' && featureEnabled('store') && booleanSetting(homepage.show_discovery)" :sections="homepageDiscoverySections.filter(section => featureEnabled('collections') || !['primary_collections', 'secondary_collections'].includes(section.key))" />

        <section
            v-else-if="section === 'articles' && featureEnabled('blog') && booleanSetting(homepage.show_latest_articles) && latestArticles.length"
            class="border-y border-stone-200 bg-white py-20 dark:border-stone-800 dark:bg-stone-900 lg:py-28"
        >
            <div class="mx-auto max-w-[1440px] px-5 sm:px-8 lg:px-12">
                <div class="flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
                    <PublicSectionHeading
                        :eyebrow="stringSetting(homepage.articles_eyebrow, 'Ideas and experiences')"
                        :title="stringSetting(homepage.articles_title, 'Stories from the community')"
                        :description="stringSetting(homepage.articles_description, 'Read our latest articles and perspectives.')"
                    />

                    <Link href="/blog" class="inline-flex shrink-0 items-center gap-2 text-sm font-semibold text-[var(--brand-accent)]">
                        {{ term('read_blog_label') }}
                        <ArrowRight class="h-4 w-4" aria-hidden="true" />
                    </Link>
                </div>

                <div class="mt-10 grid gap-6 lg:grid-cols-3">
                    <Link
                        v-for="article in latestArticles"
                        :key="article.id"
                        :href="`/blog/${article.slug}`"
                        class="group overflow-hidden rounded-3xl border border-stone-200 bg-stone-50 transition duration-300 hover:-translate-y-1 hover:shadow-xl dark:border-stone-800 dark:bg-stone-950"
                    >
                        <div class="overflow-hidden bg-stone-200 dark:bg-stone-800">
                            <img
                                v-if="articleImage(article)"
                                :src="articleImage(article) ?? ''"
                                :alt="article.title"
                                loading="lazy"
                                decoding="async"
                                class="aspect-[16/9] w-full object-cover transition duration-500 group-hover:scale-105"
                            />
                            <div v-else class="flex aspect-[16/9] items-center justify-center">
                                <BookOpen class="h-8 w-8 text-stone-400" aria-hidden="true" />
                            </div>
                        </div>

                        <div class="p-6">
                            <div class="flex flex-wrap items-center gap-2 text-xs text-stone-500">
                                <span
                                    v-if="article.categories?.[0]"
                                    class="font-semibold uppercase tracking-wide text-[var(--brand-accent)]"
                                >
                                    {{ article.categories[0].name }}
                                </span>
                                <span v-if="article.categories?.[0]">•</span>
                                <span>{{ formatDate(article.published_at) }}</span>
                            </div>

                            <h3 class="mt-3 line-clamp-2 text-xl font-semibold transition group-hover:text-[var(--brand-accent)]">
                                {{ article.title }}
                            </h3>

                            <p v-if="article.excerpt" class="mt-3 line-clamp-3 text-sm leading-7 text-stone-600 dark:text-stone-400">
                                {{ article.excerpt }}
                            </p>

                            <div class="mt-5 text-sm font-medium">
                                {{ article.author?.name ?? siteName }}
                            </div>
                        </div>
                    </Link>
                </div>
            </div>
        </section>

        <PublicCTA
            v-else-if="section === 'cta' && booleanSetting(homepage.show_cta) && featureEnabled('store') && featureEnabled('customer_registration')"
            :title="stringSetting(homepage.cta_title, 'Find the right asset. Tell a better story.')"
            :description="stringSetting(homepage.cta_description, 'Create an account to save favorites, build your library, and stay connected with new assets and stories.')"
            :primary-label="stringSetting(homepage.cta_button_label, 'Create an Account')"
            primary-href="/register"
            :secondary-label="term('browse_label')"
            secondary-href="/images"
        />
        </template>
    </PublicPageLayout>
</template>
