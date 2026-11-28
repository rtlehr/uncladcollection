import type { NavigationAppearance, NavigationDeviceStyle } from '@/types/cmsNavigation';

export function resolveNavigationAppearance(appearance: NavigationAppearance | undefined, mobile: boolean): NavigationDeviceStyle {
    const defined = (style?: NavigationDeviceStyle) => Object.fromEntries(Object.entries(style ?? {}).filter(([, value]) => value != null)) as NavigationDeviceStyle;
    return { ...defined(appearance?.desktop), ...(mobile ? defined(appearance?.mobile) : {}) };
}

export const navigationDefaults = (mobile: boolean): NavigationDeviceStyle => ({
    gap: mobile ? 4 : 32,
    padding_x: mobile ? 16 : 8,
    padding_y: mobile ? 12 : 8,
    radius: mobile ? 12 : 6,
    font_weight: '500',
    font_size: mobile ? 16 : 14,
});
