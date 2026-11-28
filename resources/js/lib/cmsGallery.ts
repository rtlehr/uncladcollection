export type GallerySettings = Record<string,string|number|null>;
export type GalleryImage = {src:string;alt:string;caption:string};
export const galleryType = (type:string) => ['gallery','carousel'].includes(type);
export function galleryDefaults():GallerySettings {return {items:'[]',mode:'grid',desktop_columns:3,tablet_columns:2,mobile_columns:1,gap:12,ratio:'landscape',lightbox:1,captions:1,thumbnails:1};}
export function galleryItems(settings:GallerySettings):GalleryImage[]{try{const items=JSON.parse(String(settings.items??'[]'));return Array.isArray(items)?items.slice(0,40).filter(i=>i&&typeof i==='object').map(i=>({src:String(i.src??''),alt:String(i.alt??''),caption:String(i.caption??'')})):[];}catch{return [];}}
export const gallerySafeUrl=(url:string)=>/^(https:\/\/[^\s\\]+|\/(?!\/)[^\s\\]*)$/i.test(url);
