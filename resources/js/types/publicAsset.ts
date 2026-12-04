import type { MediaPresentationFile } from '@/types/mediaPresentation';

export type PublicAssetFile = MediaPresentationFile;

export interface PublicAssetPricingTier { id: number; minimum_quantity: number; maximum_quantity: number | null; pricing_type: 'fixed_unit_price' | 'percentage_off'; unit_price_cents: number | null; percentage_off: number | null; currency: string; }

export interface PublicAssetOffering {
    id: number;
    name: string;
    description: string | null;
    keywords: string[];
    price_cents: number;
    currency: string;
    download_limit: number | null;
    expires_after_days: number | null;
    include_all_active_files: boolean;
    license_type: { id: number; name: string; slug: string; description: string | null };
    files: PublicAssetFile[];
    total_size_bytes: number;
    pricing_tiers: PublicAssetPricingTier[];
}

export interface PublicInventory {
    tracked: boolean; valid: boolean; groups: string[];
    variants: { selections: Record<string, string> | []; active: boolean; mode: string; available: number | null }[];
}

export interface PublicAsset {
    inventory?: PublicInventory;
    description_html?: string | null;
    product_specifications?: string | null;
    keywords: string[];
    id: number;
    uuid: string;
    title: string;
    slug: string;
    description: string | null;
    asset_type: string;
    asset_type_label: string;
    photographer: string | null;
    is_ai_generated: boolean;
    allows_quantity: boolean;
    fulfillment_type: 'digital' | 'physical' | 'hybrid';
    collects_shipping_address: boolean;
    shipping_address_required: boolean;
    views_count: number;
    downloads_count: number;
    favorites_count: number;
    is_favoritable: boolean;
    is_favorited: boolean;
    favorite_url: string;
    unfavorite_url: string;
    published_at: string | null;
    collection: { id: number; name: string; slug: string } | null;
    presentation_url: string | null;
    preview: PublicAssetFile | null;
    poster: PublicAssetFile | null;
    files: PublicAssetFile[];
    formats: string[];
    legacy_image_url: string | null;
    configurations: PublicAssetConfigurationGroup[];
}

export interface RelatedPublicAsset {
    id: number;
    title: string;
    slug: string;
    href: string;
    asset_type: string;
    asset_type_label: string;
    preview_url: string | null;
    formats: string[];
    reason: string | null;
    relevance_score: number | null;
}


export interface PublicAssetConfigurationValue { id: number; label: string; value: string; description: string | null; swatch_color: string | null; image_url: string | null; is_default: boolean; price_adjustment_cents: number; currency: string; }
export interface PublicAssetConfigurationGroup { id: number; name: string; code: string; display_type: string; is_required: boolean; allows_multiple: boolean; placeholder: string | null; help_text: string | null; minimum_value: number | null; maximum_value: number | null; step_value: number | null; values: PublicAssetConfigurationValue[]; }
