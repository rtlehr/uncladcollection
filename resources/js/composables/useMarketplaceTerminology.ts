import { usePage } from '@inertiajs/vue3';
import type { SharedData } from '@/types/auth';

const defaults = {
    marketplace_name: 'Marketplace',
    item_singular: 'Asset',
    item_plural: 'Assets',
    creator_name: 'Creator',
    collections_name: 'Collections',
    blog_name: 'Stories',
    browse_label: 'Browse Marketplace',
    read_blog_label: 'Read Stories',
} as const;

export function useMarketplaceTerminology() {
    const page = usePage<SharedData>();
    return (key: keyof typeof defaults): string => {
        const value = page.props.site?.terminology?.[key];
        return typeof value === 'string' && value.trim() ? value.trim() : defaults[key];
    };
}
