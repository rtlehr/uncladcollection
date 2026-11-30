export async function templateRequest(path = '', method = 'GET', body?: unknown) {
    const headers: Record<string, string> = { Accept: 'application/json', 'Content-Type': 'application/json' };
    const token = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='));
    if (token) headers['X-XSRF-TOKEN'] = decodeURIComponent(token.slice('XSRF-TOKEN='.length));
    const meta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (meta) headers['X-CSRF-TOKEN'] = meta;
    const response = await fetch('/admin/cms-templates' + path, { method, headers, credentials: 'same-origin', body: body === undefined ? undefined : JSON.stringify(body) });
    const data = await response.json().catch(() => null);
    if (!response.ok) throw new Error(Object.values(data?.errors ?? {}).flat().join(' ') || data?.message || `Request failed (${response.status}).`);
    return data;
}
export type LibraryMetadata = { category?: string | null; category_id?: number | null; tags?: string[]; thumbnail_media_id?: number | null; thumbnail_url?: string | null; created_at?: string; updated_at?: string };
export type LibraryFilter = { search: string; category: string; tag: string; favoritesOnly: boolean; sort: string };
export function filterTemplates<T extends LibraryMetadata & { name: string; description: string | null }>(items: T[], filter: LibraryFilter, key: (item: T) => string, favorites: string[], usage: Record<string, number>) {
    return items.filter(t => `${t.name} ${t.description ?? ''} ${t.category ?? ''} ${(t.tags ?? []).join(' ')}`.toLowerCase().includes(filter.search.trim().toLowerCase()) && (!filter.category || t.category === filter.category) && (!filter.tag || t.tags?.includes(filter.tag)) && (!filter.favoritesOnly || favorites.includes(key(t)))).sort((a,b) => {
        const name = a.name.localeCompare(b.name);
        if (filter.sort === 'category') return (a.category ?? '').localeCompare(b.category ?? '') || name;
        if (filter.sort === 'created') return (b.created_at ?? '').localeCompare(a.created_at ?? '') || name;
        if (filter.sort === 'updated') return (b.updated_at ?? '').localeCompare(a.updated_at ?? '') || name;
        if (filter.sort === 'usage') return (usage[key(b)] ?? 0) - (usage[key(a)] ?? 0) || name;
        return name;
    });
}

// Copies are snapshots rather than references to installation-wide linked designs.
export function detachTemplate<T>(value: T): T {
    if (Array.isArray(value)) return value.map(detachTemplate) as T;
    if (value !== null && typeof value === 'object') return Object.fromEntries(Object.entries(value).filter(([key]) => key !== 'style_preset_id' && key !== 'shared_section_id').map(([key, item]) => [key, detachTemplate(item)])) as T;
    return value;
}
