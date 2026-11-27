export const homepageSections = [
    { key: 'statistics', label: 'Statistics' },
    { key: 'about', label: 'About / value cards' },
    { key: 'collections', label: 'Featured collections' },
    { key: 'discovery', label: 'Marketplace discovery' },
    { key: 'articles', label: 'Latest articles' },
    { key: 'cta', label: 'Closing call to action' },
] as const;

export type HomepageSection = typeof homepageSections[number]['key'];

export function normalizeHomepageOrder(value: unknown): HomepageSection[] {
    if (typeof value === 'string') {
        try { value = JSON.parse(value); } catch { value = []; }
    }
    const defaults = homepageSections.map(section => section.key);
    const result: HomepageSection[] = [];
    if (Array.isArray(value)) {
        for (const key of value) {
            if (defaults.includes(key) && !result.includes(key)) result.push(key);
        }
    }
    return [...result, ...defaults.filter(key => !result.includes(key))];
}
