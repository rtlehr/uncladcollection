<script setup lang="ts">
import { computed, ref } from 'vue';
import { Search, X, ChevronDown, ChevronRight, Plus, FileText, Image as ImageIcon, Video, ArrowRight, LayoutGrid, BookOpen, Globe2, Share2, ShieldCheck, Clock3, Mail, Megaphone, BarChart3, ShoppingCart, Images, Boxes } from '@lucide/vue';
import { Button } from '@/components/ui/button';
type Definition = { label:string; category:string; available:boolean; requires?:string[]; description?:string; library_category?:string; keywords?:string[] };
const props=defineProps<{catalog:Record<string,Definition>;disabledReason:string}>();
const emit=defineEmits<{add:[type:string]}>();
const groups=[{id:'basic',label:'Basic Content',icon:FileText},{id:'presentation',label:'Design & Presentation',icon:LayoutGrid},{id:'website',label:'Website Components',icon:Globe2},{id:'advanced',label:'Advanced & Interactive',icon:Boxes},{id:'dynamic',label:'Marketplace & Dynamic Content',icon:ShoppingCart}];
const meta:Record<string,{group:string;description:string;icon:typeof FileText;keywords:string}>={
 external_embed:{group:'presentation',description:'Privacy-conscious embeds from approved external providers.',icon:Video,keywords:'embed youtube vimeo spotify soundcloud calendar audio video iframe'},
 resources:{group:'presentation',description:'Reusable downloadable documents, file information and controlled links.',icon:FileText,keywords:'downloads resources documents brochures pdf word excel'},
 locations:{group:'presentation',description:'Location cards, external directions and privacy-conscious maps.',icon:Globe2,keywords:'map location address directions business facility'},
 events:{group:'presentation',description:'Event cards with dates, locations, images and registration links.',icon:Clock3,keywords:'calendar event upcoming registration meeting workshop'},
 countdown:{group:'presentation',description:'Live countdown to a fixed date and time with expiration actions.',icon:Clock3,keywords:'timer countdown deadline promotion launch event'},
 pricing_table:{group:'presentation',description:'Pricing plans, included features and call-to-action links.',icon:BookOpen,keywords:'pricing price plans subscriptions packages comparison membership'},
 testimonials:{group:'presentation',description:'Genuine customer quotations, optional ratings and portraits.',icon:BookOpen,keywords:'reviews customer feedback stars quotes'},
 gallery:{group:'advanced',description:'Responsive grid or masonry image gallery with lightbox.',icon:Images,keywords:'photos portfolio pictures'},
 carousel:{group:'advanced',description:'Browse images with arrows and thumbnails.',icon:Images,keywords:'slider slideshow photos'},
 faq:{group:'advanced',description:'Expandable questions and rich text answers.',icon:BookOpen,keywords:'questions answers help faq'},
 accordion:{group:'advanced',description:'Expandable panels for detailed content.',icon:LayoutGrid,keywords:'collapse expand panels'},
 tabs:{group:'advanced',description:'Switch between labeled content panels.',icon:LayoutGrid,keywords:'tabs panels switch'},
 heading:{group:'basic',description:'Titles and section headings.',icon:FileText,keywords:'title h1 h2 typography'},
 text:{group:'basic',description:'Simple paragraphs and plain text.',icon:FileText,keywords:'paragraph copy'},
 rich_text:{group:'basic',description:'Formatted text, lists and links.',icon:BookOpen,keywords:'html editor paragraph'},
 image:{group:'basic',description:'A single image with optional caption.',icon:ImageIcon,keywords:'photo picture media'},
 video:{group:'basic',description:'Video from a supported media URL.',icon:Video,keywords:'movie player media'},
 button:{group:'basic',description:'A clickable link styled as a button.',icon:ArrowRight,keywords:'link action'},
 divider:{group:'basic',description:'Separate content with a horizontal line.',icon:FileText,keywords:'rule separator line'},
 spacer:{group:'basic',description:'Add vertical space between blocks.',icon:LayoutGrid,keywords:'gap height spacing'},
 hero:{group:'presentation',description:'A prominent banner with heading and actions.',icon:ImageIcon,keywords:'banner cover welcome'},
 card:{group:'presentation',description:'A compact image, title and description.',icon:LayoutGrid,keywords:'tile content'},
 call_to_action:{group:'presentation',description:'Encourage visitors to take an action.',icon:ArrowRight,keywords:'cta promotion button'},
 brand_logo:{group:'website',description:'Use the configured website logo.',icon:ImageIcon,keywords:'brand identity'},
 social_media:{group:'website',description:'Configured social media accounts.',icon:Share2,keywords:'social facebook instagram links'},
 copyright:{group:'website',description:'Website name and automatic copyright year.',icon:ShieldCheck,keywords:'legal footer year'},
 contact_information:{group:'website',description:'Email, telephone and business address.',icon:Mail,keywords:'contact phone email address'},
 business_hours:{group:'website',description:'Opening hours and closed days.',icon:Clock3,keywords:'schedule opening time'},
 navigation_links:{group:'website',description:'Automatic or custom navigation links.',icon:Globe2,keywords:'menu footer links'},
 legal_links:{group:'website',description:'Links to published legal pages.',icon:ShieldCheck,keywords:'privacy terms footer'},
 marketplace_search:{group:'dynamic',description:'Search available marketplace assets.',icon:Search,keywords:'store products search'},
 statistics:{group:'dynamic',description:'Live website content statistics.',icon:BarChart3,keywords:'metrics counts totals'},
 advertisement:{group:'dynamic',description:'A configured advertising placement.',icon:Megaphone,keywords:'ads promotion campaign'},
 featured_products:{group:'dynamic',description:'A list of featured marketplace products.',icon:ShoppingCart,keywords:'store assets items'},
 featured_collections:{group:'dynamic',description:'A list of featured collections.',icon:Images,keywords:'gallery albums assets'},
 latest_articles:{group:'dynamic',description:'Recently published blog articles.',icon:BookOpen,keywords:'blog news posts'},
};
const query=ref('');const showUnavailable=ref(false);const openGroups=ref<string[]>(['basic']);
const entries=computed(()=>Object.entries(props.catalog).map(([type,definition])=>({type,definition,group:definition.library_category??meta[type]?.group??(groups.some(g=>g.id===definition.category)?definition.category:'advanced'),description:definition.description??meta[type]?.description??'',icon:meta[type]?.icon??Boxes,keywords:[meta[type]?.keywords??'',...(definition.keywords??[])].join(' ')})));
const tokens=computed(()=>query.value.trim().toLowerCase().split(/\s+/).filter(Boolean));
const matching=computed(()=>entries.value.filter(e=>{const hay=[e.type.replaceAll('_',' '),e.definition.label,e.description,e.keywords,groups.find(g=>g.id===e.group)?.label,...(e.definition.requires??[])].join(' ').toLowerCase();return (showUnavailable.value||e.definition.available)&&tokens.value.every(t=>hay.includes(t));}));
const grouped=computed(()=>groups.map(g=>({...g,items:matching.value.filter(e=>(groups.some(x=>x.id===e.group)?e.group:'advanced')===g.id)})).filter(g=>g.items.length));
const unavailableCount=computed(()=>entries.value.filter(e=>!e.definition.available).length);
function expanded(id:string){return !!tokens.value.length||openGroups.value.includes(id);}
function toggle(id:string){if(tokens.value.length)return;openGroups.value=openGroups.value.includes(id)?openGroups.value.filter(x=>x!==id):[...openGroups.value,id];}
function add(type:string){if(!props.disabledReason&&props.catalog[type]?.available)emit('add',type);}
</script>
<template>
 <div class="space-y-2">
  <h3 class="text-sm font-semibold">Block library</h3>
  <div class="relative"><Search class="pointer-events-none absolute left-2 top-2.5 size-4 text-muted-foreground"/><input v-model="query" type="search" aria-label="Search available blocks" placeholder="Search blocks…" class="w-full rounded-md border bg-background py-2 pl-8 pr-8 text-sm"/><button v-if="query" type="button" class="absolute right-2 top-2.5 rounded" aria-label="Clear block search" @click="query=''"><X class="size-4"/></button></div>
  <label v-if="unavailableCount" class="flex items-start gap-2 text-xs text-muted-foreground"><input v-model="showUnavailable" type="checkbox" class="mt-0.5"/> Show disabled blocks ({{ unavailableCount }})</label>
  <p class="text-xs text-muted-foreground" aria-live="polite">{{ matching.length }} {{ matching.length===1?'block':'blocks' }}{{ query.trim()?' found':' available to browse' }}</p>
  <p v-if="disabledReason" class="rounded border bg-muted/30 p-2 text-xs text-muted-foreground">{{ disabledReason }}</p>
  <p v-if="!grouped.length" class="rounded border border-dashed p-3 text-xs text-muted-foreground">No matching blocks. Try another search or show disabled blocks.</p>
  <div v-for="group in grouped" :key="group.id" class="rounded-md border">
   <button type="button" class="flex w-full items-center gap-2 p-2 text-left text-xs font-medium hover:bg-muted/40" :aria-expanded="expanded(group.id)" :aria-disabled="!!tokens.length" @click="toggle(group.id)"><component :is="group.icon" class="size-4 shrink-0 text-muted-foreground"/><span class="flex-1 break-words">{{ group.label }}</span><span class="text-muted-foreground">{{ group.items.length }}</span><ChevronDown v-if="expanded(group.id)" class="size-3 shrink-0"/><ChevronRight v-else class="size-3 shrink-0"/></button>
   <div v-if="expanded(group.id)" class="space-y-1 border-t p-1.5">
    <Button v-for="item in group.items" :key="item.type" type="button" variant="outline" class="h-auto w-full items-start justify-start gap-2 whitespace-normal px-2 py-2 text-left" :disabled="!!disabledReason || !item.definition.available" @click="add(item.type)">
     <component :is="item.icon" class="mt-0.5 size-4 shrink-0 text-muted-foreground"/><span class="min-w-0 flex-1 space-y-0.5"><span class="block break-words text-xs font-medium">{{ item.definition.label }}</span><span v-if="item.description" class="block break-words text-[11px] font-normal leading-snug text-muted-foreground">{{ item.description }}</span><span v-if="!item.definition.available" class="block text-[11px] font-normal text-muted-foreground">Feature disabled</span></span><Plus class="mt-0.5 size-3 shrink-0"/>
    </Button>
   </div>
  </div>
 </div>
</template>
