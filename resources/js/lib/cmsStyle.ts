import type { CSSProperties } from 'vue';
export type CmsStyle = Record<string, string | number>;
export function cmsStyle(style?: CmsStyle): CSSProperties {
    const s = style ?? {};
    const out: Record<string, string | number> = {};
    for (const key of ['backgroundColor','color','borderColor']) {
        if (/^#[0-9a-f]{6}$/i.test(String(s[key] ?? ''))) out[key] = s[key];
    }
    for (const key of ['fontSize','maxWidth','minHeight','borderWidth','borderRadius','gap', ...['padding','margin'].flatMap(k=>['Top','Right','Bottom','Left'].map(side=>k+side))]) {
        if (typeof s[key] === 'number' && Number.isFinite(s[key]) && Number(s[key]) >= 0) out[key] = `${s[key]}px`;
    }
    if (s.borderWidth !== undefined) out.borderStyle = ['solid','dashed','dotted','double'].includes(String(s.borderStyle)) ? s.borderStyle : 'solid';
    if (['left','center','right'].includes(String(s.textAlign))) out.textAlign = s.textAlign;
    if ([400,500,600,700].includes(Number(s.fontWeight))) out.fontWeight = Number(s.fontWeight);
    if (typeof s.opacity === 'number') out.opacity = Math.min(100,Math.max(10,s.opacity))/100;
    const shadows: Record<string,string> = {none:'none',small:'0 1px 3px #0002',medium:'0 4px 12px #0003',large:'0 12px 28px #0004'};
    if (Object.prototype.hasOwnProperty.call(shadows,String(s.shadow))) out.boxShadow = shadows[String(s.shadow)];
    const color = (key: string, fallback: string) => /^#[0-9a-f]{6}$/i.test(String(s[key] ?? '')) ? String(s[key]) : fallback;
    const mode = String(s.backgroundMode ?? 'auto');
    let background = '';
    if (mode === 'gradient') {
        const angle = Math.min(360, Math.max(0, Number(s.gradientAngle ?? 135) || 0));
        background = `linear-gradient(${angle}deg, ${color('gradientStart','#253749')}, ${color('gradientEnd','#64748b')})`;
    } else if ((mode === 'auto' || mode === 'image') && /^(https:\/\/[^\s\\"'()]+|\/(?!\/)[^\s\\"'()]*)$/i.test(String(s.backgroundImage ?? ''))) {
        background = `url("${s.backgroundImage}")`;
    }
    if (background) {
        const alpha = Math.round(Math.min(100, Math.max(0, Number(s.overlayOpacity ?? 0) || 0)) * 255 / 100).toString(16).padStart(2,'0');
        const overlay = `${color('overlayColor','#000000')}${alpha}`;
        out.backgroundImage = alpha === '00' ? background : `linear-gradient(${overlay}, ${overlay}), ${background}`;
        out.backgroundRepeat = 'no-repeat';
        const size = mode === 'gradient' ? '100% 100%' : ['cover','contain','auto'].includes(String(s.backgroundSize)) ? String(s.backgroundSize) : 'cover';
        const position = mode === 'gradient' ? 'center' : ['center','top','bottom','left','right'].includes(String(s.backgroundPosition)) ? String(s.backgroundPosition) : 'center';
        out.backgroundSize = alpha === '00' ? size : `100% 100%, ${size}`;
        out.backgroundPosition = alpha === '00' ? position : `center, ${position}`;
    } else if (mode !== 'auto') out.backgroundImage = 'none';
    return out as CSSProperties;
}

export type CmsDevice = 'desktop' | 'tablet' | 'mobile';
export function cmsDeviceForWidth(width: number): CmsDevice {
    return width < 768 ? 'mobile' : width < 1024 ? 'tablet' : 'desktop';
}
export type CmsDeviceOverride = { style?: CmsStyle; hidden?: boolean; columns?: 'row' | 'stack'; widths?: number[] };
export type CmsResponsive = Partial<Record<CmsDevice, CmsDeviceOverride>>;
export type CmsDesignNode = { style_preset_id?: number; style?: CmsStyle; responsive?: CmsResponsive };
// Tablet and mobile each inherit the desktop base, not one another.
export function effectiveCmsStyle(node: CmsDesignNode, device: CmsDevice): CmsStyle {
    return { ...node.style, ...(device === 'desktop' ? {} : node.responsive?.[device]?.style) };
}
export function cmsHidden(node: CmsDesignNode, device: CmsDevice): boolean {
    return node.responsive?.[device]?.hidden === true;
}
export function cmsColumns(section: CmsDesignNode & { columns: { width: number }[] }, device: CmsDevice, visible: boolean[] = section.columns.map(() => true)): string {
    const override = device === 'desktop' ? undefined : section.responsive?.[device];
    if ((override?.columns ?? (device === 'mobile' ? 'stack' : 'row')) === 'stack') return 'minmax(0,1fr)';
    const widths = override?.widths ?? section.columns.map(c => c.width);
    return widths.filter((_,i) => visible[i]).map(w => `minmax(0, ${Math.max(1,Number(w)||1)}fr)`).join(' ') || 'minmax(0,1fr)';
}

// Layout alignment applies to the content container, not the editor controls.
export function cmsLayoutAlignment(style: CmsStyle, scope: 'section' | 'column' | 'block'): CSSProperties {
    const align = (key: string) => ['start','center','end','stretch'].includes(String(style[key])) ? String(style[key]) : undefined;
    const horizontal = align('horizontalAlign');
    const vertical = align('verticalAlign');
    if (scope === 'section') return { alignItems: vertical, justifyItems: horizontal } as CSSProperties;
    return { alignItems: horizontal, justifyContent: vertical === 'stretch' ? 'start' : vertical } as CSSProperties;
}

// Keep explicit margins inside the available width, even on narrow screens.
function cmsAvailableWidth(style: CmsStyle): string {
    const left = Math.max(0, Number(style.marginLeft) || 0);
    const right = Math.max(0, Number(style.marginRight) || 0);
    return `calc(100% - min(${left}px, 20%) - min(${right}px, 20%))`;
}
export function cmsContentBox(style: CmsStyle): CSSProperties {
    const available = cmsAvailableWidth(style);
    return { ...cmsStyle(style), boxSizing:'border-box', minWidth:0,
        maxWidth:style.maxWidth === undefined ? available : `min(${available}, ${Number(style.maxWidth)}px)`,
        ...(style.marginLeft === undefined ? {} : {marginLeft:`min(${Number(style.marginLeft)}px, 20%)`}),
        ...(style.marginRight === undefined ? {} : {marginRight:`min(${Number(style.marginRight)}px, 20%)`}),
        overflowWrap:'anywhere' };
}
// Keep the section background separate from its content width.
export function cmsSectionOuter(style: CmsStyle): CSSProperties {
    const mode = style.sectionWidth ?? 'contained';
    const width = Number(style.contentMaxWidth ?? 1200);
    const available = cmsAvailableWidth(style);
    return { ...cmsContentBox(style), width:available,
        maxWidth:mode === 'contained' ? `min(${available}, ${Math.min(Number(style.maxWidth ?? width),width)}px)` : available,
        marginLeft:style.marginLeft === undefined ? 'auto' : `min(${Number(style.marginLeft)}px, 20%)`,
        marginRight:style.marginRight === undefined ? 'auto' : `min(${Number(style.marginRight)}px, 20%)`,
        ...(mode === 'contained' ? {paddingLeft:'16px',paddingRight:'16px',paddingTop:'12px',paddingBottom:'12px', ...Object.fromEntries(['paddingLeft','paddingRight','paddingTop','paddingBottom'].filter(key=>style[key]!==undefined).map(key=>[key,`${style[key]}px`]))} : {}) };
}
export function cmsSectionInner(style: CmsStyle): CSSProperties {
    return {width:'100%',minWidth:0,boxSizing:'border-box', ...(style.sectionWidth === 'bleed' ? {maxWidth:`min(100%, ${Number(style.contentMaxWidth ?? 1200)}px)`,marginInline:'auto'} : {maxWidth:'100%'})};
}
