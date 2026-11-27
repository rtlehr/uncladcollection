import { usePage } from '@inertiajs/vue3'
import type { SharedData } from '@/types/auth'

export function useSiteSettings() {
    const page = usePage<SharedData>()

    return {
        get siteName() { return page.props.site?.name || 'Marketplace Platform' },
        get tagline() { return page.props.site?.tagline ?? '' },
        get theme() { return page.props.site?.theme ?? 'professional' },
        get contactEmail() { return page.props.site?.contact_email ?? '' },
    }
}
