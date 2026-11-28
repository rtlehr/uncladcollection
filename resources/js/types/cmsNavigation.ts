export type NavigationDeviceStyle = {
    text_color?: string | null; background_color?: string | null;
    hover_color?: string | null; hover_background?: string | null;
    dropdown_color?: string | null; dropdown_background?: string | null;
    font_size?: number | null; font_weight?: string | null; font_family?: string | null;
    gap?: number | null; padding_x?: number | null; padding_y?: number | null;
    radius?: number | null; alignment?: string | null;
};
export type NavigationAppearance = { desktop?: NavigationDeviceStyle; mobile?: NavigationDeviceStyle };
