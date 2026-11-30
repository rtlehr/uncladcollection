<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import CmsRichText from '@/components/admin/cms/CmsRichText.vue';
import CmsFormBlock from '@/components/Public/CmsFormBlock.vue';
import CmsEmbedBlock from '@/components/Public/CmsEmbedBlock.vue';
import CmsResourcesBlock from '@/components/Public/CmsResourcesBlock.vue';
import CmsLocationsBlock from '@/components/Public/CmsLocationsBlock.vue';
import CmsEventsBlock from '@/components/Public/CmsEventsBlock.vue';
import CmsCountdownBlock from '@/components/Public/CmsCountdownBlock.vue';
import CmsPricingBlock from '@/components/Public/CmsPricingBlock.vue';
import CmsTestimonialsBlock from '@/components/Public/CmsTestimonialsBlock.vue';
import CmsGalleryBlock from '@/components/Public/CmsGalleryBlock.vue';
import {galleryType} from '@/lib/cmsGallery';
import CmsInteractiveBlock from '@/components/Public/CmsInteractiveBlock.vue';
import { interactiveType } from '@/lib/cmsInteractive';
import CmsWebsiteBlock from '@/components/Public/CmsWebsiteBlock.vue';
import {websiteBlockType} from '@/lib/cmsWebsiteBlocks';
import CmsHomepageBlock from '@/components/admin/cms/CmsHomepageBlock.vue';
import CmsStandardBlock from '@/components/admin/cms/CmsStandardBlock.vue';
import { cmsContentBox, cmsSectionOuter, cmsSectionInner, cmsLayoutAlignment, effectiveCmsStyle, cmsHidden, cmsColumns, type CmsDesignNode, type CmsDevice } from '@/lib/cmsStyle';
import type { DynamicItem } from '@/components/admin/cms/CmsDynamicBlock.vue';
type Block = CmsDesignNode & { id: string; type: string; settings: Record<string,string|number|null> };
type Column = CmsDesignNode & { id:string; width:number; blocks:Block[] };
type Section = CmsDesignNode & { id:string; columns:Column[] };
const props=defineProps<{ preview?:boolean; revision?:number; layout:{sections:Section[]}; catalog:Record<string,{available:boolean;category:string}>; dynamicContent:Record<string,DynamicItem[]>; statistics:Record<string,number|null> | [] }>();
const width=ref(1280);
const resize=()=>{width.value=window.innerWidth;};
onMounted(()=>{resize();window.addEventListener('resize',resize);});
onUnmounted(()=>window.removeEventListener('resize',resize));
const device=computed<CmsDevice>(()=>width.value<768?'mobile':width.value<1024?'tablet':'desktop');
const visible=(n:CmsDesignNode)=>!cmsHidden(n,device.value);
const style=(n:CmsDesignNode)=>effectiveCmsStyle(n,device.value);
const columns=(s:Section)=>cmsColumns(s,device.value,s.columns.map(visible));
const homepageBlocks=['marketplace_search','statistics','advertisement'];
const standard=['rich_text','image','video','hero','card'];
const value=(b:Block,key:string)=>String(b.settings[key]??'');
const safeUrl=(url:string)=>/^(https:\/\/[^\s\\]+|\/(?!\/)[^\s\\]*)$/i.test(url)?url:undefined;
const items=(b:Block)=>(props.dynamicContent[b.type]??[]).slice(0,Math.max(1,Math.min(24,Number(b.settings.limit)||1)));
const sectionVisible=(s:Section)=>{
    if(!visible(s)) return false;
    const blocks=s.columns.filter(visible).flatMap(c=>c.blocks.filter(visible));
    if (!props.preview && blocks.length && blocks.every(b=>b.type==='advertisement')) return false;
    const lists=blocks.filter(b=>catalogCategory(b)==='dynamic');
    return style(s).emptyMode!=='hide_dynamic' || lists.length===0 || lists.some(b=>props.catalog[b.type]?.available && items(b).length>0);
};
const catalogCategory=(b:Block)=>props.catalog[b.type]?.category;
</script>
<template>
    <div class="w-full min-w-0 max-w-full">
        <section v-for="s in layout.sections.filter(sectionVisible)" :key="s.id" class="mx-auto w-full" :style="cmsSectionOuter(style(s))">
            <div class="grid min-w-0 gap-4" :style="{...cmsSectionInner(style(s)),gridTemplateColumns:columns(s),gap:style(s).gap===undefined?undefined:`${style(s).gap}px`,minHeight:style(s).minHeight===undefined?undefined:'inherit',...cmsLayoutAlignment(style(s),'section')}">
                <div v-for="c in s.columns.filter(visible)" :key="c.id" class="flex min-w-0 flex-col gap-3" :style="{...cmsContentBox(style(c)),...cmsLayoutAlignment(style(c),'column')}">
                    <div v-for="b in c.blocks.filter(b=>visible(b)&&catalog[b.type]?.available&&(preview||b.type!=='advertisement'))" :key="b.id" class="min-w-0" :style="{...cmsContentBox(style(b)),...(style(b).horizontalAlign||style(b).verticalAlign?{display:'flex',flexDirection:'column',...cmsLayoutAlignment(style(b),'block')}: {})}">
                        <component v-if="b.type==='heading'" :is="`h${b.settings.level}`" class="break-words font-semibold" :style="{textAlign:String(style(b).textAlign||b.settings.align||'left') as 'left'|'center'|'right',fontSize:`${style(b).fontSize??Math.max(14,34-Number(b.settings.level)*4)}px`,fontWeight:style(b).fontWeight as number|undefined}">{{ value(b,'text') }}</component>
                        <p v-else-if="b.type==='text'" class="whitespace-pre-wrap break-words" :style="{textAlign:String(style(b).textAlign||b.settings.align||'left') as 'left'|'center'|'right'}">{{ value(b,'text') }}</p>
                        <div v-else-if="b.type==='spacer'" :style="{height:`${b.settings.height}px`}" />
                        <hr v-else-if="b.type==='divider'" />
                        <div v-else-if="b.type==='button' || b.type==='call_to_action'" :style="{textAlign:String(b.settings.align||'left') as 'left'|'center'|'right'}" class="space-y-2">
                            <template v-if="b.type==='call_to_action'"><h2 class="text-xl font-semibold">{{ value(b,'title') }}</h2><CmsRichText v-if="b.settings.description_html != null" :model-value="value(b,'description_html')" readonly/><p v-else>{{ value(b,'description') }}</p></template>
                            <a :href="safeUrl(value(b,'url'))" class="inline-block rounded px-4 py-2" :class="b.settings.variant==='outline'?'border':'bg-[var(--brand-primary)] text-white'">{{ value(b,'label') }}</a>
                        </div>
                        <CmsHomepageBlock v-else-if="homepageBlocks.includes(b.type)" :type="b.type" :settings="b.settings" :statistics="Array.isArray(statistics)?{}:statistics" interactive />
                        <CmsFormBlock v-else-if="b.type==='form'" :settings="b.settings" :device="device" :preview="preview"/>
                        <CmsEmbedBlock v-else-if="b.type==='external_embed'" :settings="b.settings" :preview="preview" />
                        <CmsResourcesBlock v-else-if="b.type==='resources'" :settings="b.settings" :device="device" :preview="preview" />
                        <CmsLocationsBlock v-else-if="b.type==='locations'" :settings="b.settings" :device="device" :preview="preview" />
                        <CmsEventsBlock v-else-if="b.type==='events'" :settings="b.settings" :device="device" :preview="preview" />
                        <CmsCountdownBlock v-else-if="b.type==='countdown'" :settings="b.settings" :device="device" :preview="preview" />
                        <CmsPricingBlock v-else-if="b.type==='pricing_table'" :settings="b.settings" :device="device" :preview="preview" />
                        <CmsTestimonialsBlock v-else-if="b.type==='testimonials'" :settings="b.settings" :device="device" :preview="preview" />
                        <CmsGalleryBlock v-else-if="galleryType(b.type)" :type="b.type" :settings="b.settings" :device="device" interactive />
                        <CmsInteractiveBlock v-else-if="interactiveType(b.type)" :type="b.type" :settings="b.settings" :block-id="b.id" />
                        <CmsWebsiteBlock v-else-if="websiteBlockType(b.type)" :type="b.type" :settings="b.settings" interactive />
                        <CmsStandardBlock v-else-if="standard.includes(b.type)" :type="b.type" :settings="b.settings" interactive />
                        <div v-else-if="catalog[b.type]?.category==='dynamic' && items(b).length" class="grid gap-3" :style="{gridTemplateColumns:`repeat(${device==='mobile'?1:device==='tablet'?2:3},minmax(0,1fr))`}">
                            <a v-for="item in items(b)" :key="item.id" :href="item.url" class="overflow-hidden rounded border"><img v-if="item.image_url" :src="item.image_url" alt="" loading="lazy" class="aspect-video w-full object-cover"/><p class="p-3">{{ item.title }}</p></a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
