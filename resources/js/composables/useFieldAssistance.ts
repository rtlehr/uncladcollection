import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

export function useFieldAssistance(feature = 'field_assistance') {
    const page = usePage();
    return computed(() => {
        const features = page.props.features as Record<string, boolean> | undefined;
        const auth = page.props.auth as { user?: { permissions?: string[] } } | undefined;
        const impersonation = page.props.impersonation as { active?: boolean } | undefined;
        const availability = page.props.ai_assistance as Record<string, boolean> | undefined;
        return availability?.[feature] === true && impersonation?.active !== true && features?.ai_integration === true && features?.ai_content_studio === true && auth?.user?.permissions?.includes('manage_ai_content') === true;
    });
}
