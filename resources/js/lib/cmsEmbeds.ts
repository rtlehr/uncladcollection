import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
export type EmbedSettings=Record<string,string|number|null>;
export type EmbedProvider={label:string;enabled:boolean;pattern:string;prefix:string;example:string};
export const embedDefaults=():EmbedSettings=>({provider:'youtube',url:'',title:'',ratio:'16:9',height:450,click_to_load:1,autoplay:0});
export function useEmbedProviders(){const page=usePage();return computed(()=> (page.props.cms_embed_providers??{}) as Record<string,EmbedProvider>);}
export function embedSource(s:EmbedSettings,providers:Record<string,EmbedProvider>):string|null {
 const key=String(s.provider),p=providers[key];if(!p?.enabled)return null;
 const url=String(s.url??'');const match=new RegExp('^(?:'+p.pattern+')$').exec(url);
 if(!match||match[0]!==url)return null;
 let id=match.slice(1).find(Boolean);
 if(!id)return null;
 if(key==='soundcloud')id=encodeURIComponent('https://soundcloud.com/'+id);
 if(key==='calendar'){try{id=encodeURIComponent(decodeURIComponent(id));}catch{return null;}}
 let src=p.prefix+id;
 // Autoplay is opt-in and only enabled following a visitor click.
 const params=new URLSearchParams();
 if(key==='youtube'){
  const query=new URL(url).searchParams;
  const time=query.get('start')??query.get('t');
  if(time!==null)params.set('start',String(Number(time.replace(/s$/,''))));
 }
 if(Number(s.autoplay)===1&&Number(s.click_to_load)!==0&&(key==='youtube'||key==='vimeo'))params.set('autoplay','1');
 if(params.size)src+='?'+params.toString();
 return src;
}
