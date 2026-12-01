import { usePage } from '@inertiajs/vue3';

export type MarketplaceFeature = 'store' | 'creative_studio' | 'blog' | 'wish_lists' | 'collections' | 'asset_licensing' | 'advertising' | 'marketing' | 'marketplace_intelligence' | 'ai_integration' | 'ai_image_analysis' | 'ai_content_studio' | 'ai_search_analysis' | 'support_tickets' | 'page_help' | 'customer_registration' | 'customer_notifications';

export function useMarketplaceFeatures() {
    const page = usePage();
    function enabled(feature: MarketplaceFeature): boolean {
        const features = page.props.features as Record<string, boolean> | undefined;
        if (feature.startsWith('ai_')) {
            return features?.ai_integration === true && features?.[feature] === true;
        }
        return features?.[feature] !== false;
    }
    return { enabled };
}
