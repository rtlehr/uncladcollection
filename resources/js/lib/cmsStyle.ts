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
    if (s.borderWidth !== undefined) out.borderStyle = 'solid';
    if (['left','center','right'].includes(String(s.textAlign))) out.textAlign = s.textAlign;
    if ([400,500,600,700].includes(Number(s.fontWeight))) out.fontWeight = Number(s.fontWeight);
    if (typeof s.opacity === 'number') out.opacity = Math.min(100,Math.max(10,s.opacity))/100;
    const shadows: Record<string,string> = {none:'none',small:'0 1px 3px #0002',medium:'0 4px 12px #0003',large:'0 12px 28px #0004'};
    if (Object.prototype.hasOwnProperty.call(shadows,String(s.shadow))) out.boxShadow = shadows[String(s.shadow)];
    if (/^(https:\/\/[^\s\\"'()]+|\/(?!\/)[^\s\\"'()]*)$/i.test(String(s.backgroundImage ?? ''))) {
        out.backgroundImage = `url("${s.backgroundImage}")`;
        out.backgroundRepeat = 'no-repeat'; out.backgroundSize = ['cover','contain','auto'].includes(String(s.backgroundSize)) ? s.backgroundSize : 'cover';
        out.backgroundPosition = ['center','top','bottom','left','right'].includes(String(s.backgroundPosition)) ? s.backgroundPosition : 'center';
    }
    return out as CSSProperties;
}
