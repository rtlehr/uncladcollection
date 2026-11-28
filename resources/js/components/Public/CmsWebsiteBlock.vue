<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Camera, Globe2, Video, AtSign, Pin } from '@lucide/vue';
import { useMarketplaceFeatures } from '@/composables/useMarketplaceFeatures';
import { useMarketplaceTerminology } from '@/composables/useMarketplaceTerminology';
import { websiteBlocks, type WebsiteSettings } from '@/lib/cmsWebsiteBlocks';
const props=defineProps<{type:string;settings:WebsiteSettings;interactive?:boolean}>();
const page=usePage(); const {enabled}=useMarketplaceFeatures();const term=useMarketplaceTerminology();
const site=computed(()=> (page.props.site??{}) as Record<string,any>);
const navigation=computed(()=> (page.props.public_page_navigation??{}) as Record<string,{label:string;href:string}[]>);
const config=computed(()=>({...websiteBlocks[props.type]?.defaults,...props.settings}));
const value=(key:string)=>String(config.value[key]??'');
const safe=(url:unknown)=>typeof url==='string'&&/^(https:\/\/[^\s\\]+|\/(?!\/)[^\s\\]*)$/i.test(url)?url:'';
const name=computed(()=>String(site.value.name||'Website'));
const logoUrl=(url:unknown)=>{const allowed=safe(url);if(allowed)return allowed;if(typeof url==='string'&&typeof window!=='undefined'){try{const parsed=new URL(url);if(parsed.origin===window.location.origin&&['http:','https:'].includes(parsed.protocol))return url;}catch{ /* invalid URL */ }}return '';};
const logo=computed(()=>logoUrl(({light:site.value.logo_light_url,dark:site.value.logo_dark_url,full:site.value.logo_full_url,icon:site.value.logo_icon_url} as Record<string,unknown>)[value('variant')]||site.value.logo_url||site.value.logo_dark_url||site.value.logo_light_url));
const social=computed(()=>[{label:'Instagram',href:safe(site.value.social?.instagram_url),icon:Camera},{label:'Facebook',href:safe(site.value.social?.facebook_url),icon:Globe2},{label:'YouTube',href:safe(site.value.social?.youtube_url),icon:Video},{label:'X',href:safe(site.value.social?.x_account_url),icon:AtSign},{label:'Pinterest',href:safe(site.value.social?.pinterest_url),icon:Pin}].filter(x=>x.href));
const email=computed(()=>{const address=value('email')||String(site.value.contact_email||'');return value('show_email')==='1'&&/^[^\s@?&#]+@[^\s@?&#]+$/.test(address)?address:'';});
const links=computed(()=>{
 const source=props.type==='legal_links'?'footer_legal':value('source');
 if(source==='custom')return value('links').split(/\r?\n/).map(line=>{const i=line.indexOf('|');return i<0?{label:'',href:''}:{label:line.slice(0,i).trim(),href:safe(line.slice(i+1).trim())};}).filter(x=>x.label&&x.href);
 if(source==='marketplace')return [...(enabled('store')?[{label:term('marketplace_name'),href:'/images'}]:[]),...(enabled('blog')?[{label:term('blog_name'),href:'/blog'}]:[]),...(navigation.value.footer_resources??[]).filter(x=>safe(x.href))];
 return (navigation.value[source]??[]).filter(x=>safe(x.href));
});
const justify=computed(()=>value('align')==='center'?'center':value('align')==='right'?'flex-end':'flex-start');
const flexStyle=computed(()=>({display:'flex',flexWrap:'wrap' as const,flexDirection:value('orientation')==='vertical'?'column' as const:'row' as const,gap:`${Number(value('gap'))}px`,justifyContent:justify.value,alignItems:value('orientation')==='vertical'?justify.value:'center'}));
const copyright=computed(()=>value('text').replaceAll('{year}',String(new Date().getFullYear())).replaceAll('{site}',name.value));
</script>
<template>
 <div v-if="type==='brand_logo'" class="flex" :style="{justifyContent:justify}">
  <component :is="interactive&&value('link_home')==='1'?'a':'span'" :href="interactive&&value('link_home')==='1'?'/':undefined" class="max-w-full"><img v-if="logo" :src="logo" :alt="`${name} logo`" :style="{width:`${value('width')}px`,maxWidth:'100%',height:'auto'}"/><span v-else class="text-xl font-semibold">{{name}}</span></component>
 </div>
 <div v-else-if="type==='social_media'" :style="flexStyle">
  <component v-for="item in social" :key="item.label" :is="interactive?'a':'span'" :href="interactive?item.href:undefined" target="_blank" rel="noopener noreferrer" :aria-label="item.label" class="inline-flex items-center gap-2 hover:underline"><component :is="item.icon" :style="{width:`${value('size')}px`,height:`${value('size')}px`}"/><span v-if="value('show_labels')==='1'">{{item.label}}</span></component>
  <p v-if="!social.length&&!interactive" class="text-xs opacity-70">No social accounts configured.</p>
 </div>
 <p v-else-if="type==='copyright'" class="whitespace-pre-wrap" :style="{textAlign:value('align') as 'left'|'center'|'right'}">{{copyright}}</p>
 <div v-else-if="type==='contact_information'" class="space-y-1 break-words">
  <p v-if="email"><component :is="interactive?'a':'span'" :href="interactive?`mailto:${email}`:undefined" class="hover:underline">{{email}}</component></p>
  <p v-if="value('phone')">{{value('phone')}}</p><p v-if="value('address')" class="whitespace-pre-wrap">{{value('address')}}</p>
  <p v-if="!email&&!value('phone')&&!value('address')&&!interactive" class="text-xs opacity-70">Add contact information or configure a public email.</p>
 </div>
 <p v-else-if="type==='business_hours'" class="whitespace-pre-wrap">{{value('hours')||(!interactive?'Enter business hours.':'')}}</p>
 <nav v-else-if="type==='navigation_links'||type==='legal_links'" :aria-label="type==='legal_links'?'Legal links':'Website links'" :style="flexStyle">
  <component v-for="(item,i) in links" :key="`${item.href}-${i}`" :is="interactive?'a':'span'" :href="interactive?item.href:undefined" class="break-words hover:underline">{{item.label}}</component>
  <p v-if="!links.length&&!interactive" class="text-xs opacity-70">No available links. Configure the source or publish pages assigned to it.</p>
 </nav>
</template>
