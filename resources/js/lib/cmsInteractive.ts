export type InteractiveSettings = Record<string,string|number|null>;
export type InteractiveItem = {label:string;html:string};
export const interactiveType = (type:string) => ['faq','accordion','tabs'].includes(type);
export function interactiveDefaults(type:string):InteractiveSettings {
    return {items:JSON.stringify([{label:type==='faq'?'Frequently asked question':type==='tabs'?'First tab':'First panel',html:'<p>Enter your content here.</p>'}]),initial:'first',multiple:0,icon:'chevron',label_color:'',body_color:'',label_background:'',body_background:'',label_size:16,body_size:14,gap:8};
}
export function interactiveItems(settings:InteractiveSettings):InteractiveItem[] {
    try { const items:unknown=JSON.parse(String(settings.items??'[]')); return Array.isArray(items)?items.filter((i):i is InteractiveItem=>!!i&&typeof i.label==='string'&&typeof i.html==='string').slice(0,20):[]; } catch {return [];}
}
