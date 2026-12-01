<script setup lang="ts">
import AiAssistButton from '@/components/ai/AiAssistButton.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onBeforeUnmount, ref, watch } from 'vue';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
import CmsDynamicBlock, { type DynamicItem } from '@/components/admin/cms/CmsDynamicBlock.vue';
import CmsHomepageBlock from '@/components/admin/cms/CmsHomepageBlock.vue';
import CmsWebsiteBlock from '@/components/Public/CmsWebsiteBlock.vue';
import CmsWebsiteFields from '@/components/admin/cms/CmsWebsiteFields.vue';
import {websiteBlocks,websiteBlockType} from '@/lib/cmsWebsiteBlocks';
import CmsStandardBlock from '@/components/admin/cms/CmsStandardBlock.vue';
import CmsImageField from '@/components/admin/cms/CmsImageField.vue';
import CmsRichTextModal from '@/components/admin/cms/CmsRichTextModal.vue';
import CmsElementToolbar from '@/components/admin/cms/CmsElementToolbar.vue';
import { templateRequest } from '@/lib/cmsTemplateLibrary';
import CmsTemplates from '@/components/admin/cms/CmsTemplates.vue';
import CmsStylePresets from '@/components/admin/cms/CmsStylePresets.vue';
import CmsStylePanel from '@/components/admin/cms/CmsStylePanel.vue';
import { cmsLayoutAlignment, cmsContentBox, cmsSectionOuter, cmsSectionInner, effectiveCmsStyle, cmsHidden, cmsColumns, type CmsStyle, type CmsDevice, type CmsDesignNode, type CmsDeviceOverride } from '@/lib/cmsStyle';
import { Button } from '@/components/ui/button';
import CmsFormBlock from '@/components/Public/CmsFormBlock.vue';
import CmsFormFields from '@/components/admin/cms/CmsFormFields.vue';
import CmsEmbedBlock from '@/components/Public/CmsEmbedBlock.vue';
import CmsEmbedFields from '@/components/admin/cms/CmsEmbedFields.vue';
import {embedDefaults} from '@/lib/cmsEmbeds';
import CmsResourcesBlock from '@/components/Public/CmsResourcesBlock.vue';
import CmsResourcesFields from '@/components/admin/cms/CmsResourcesFields.vue';
import {resourceDefaults} from '@/lib/cmsResources';
import CmsLocationsBlock from '@/components/Public/CmsLocationsBlock.vue';
import CmsLocationsFields from '@/components/admin/cms/CmsLocationsFields.vue';
import {locationDefaults} from '@/lib/cmsLocations';
import CmsEventsBlock from '@/components/Public/CmsEventsBlock.vue';
import CmsEventsFields from '@/components/admin/cms/CmsEventsFields.vue';
import {eventDefaults} from '@/lib/cmsEvents';
import CmsCountdownBlock from '@/components/Public/CmsCountdownBlock.vue';
import CmsCountdownFields from '@/components/admin/cms/CmsCountdownFields.vue';
import {countdownDefaults} from '@/lib/cmsCountdown';
import CmsPricingBlock from '@/components/Public/CmsPricingBlock.vue';
import CmsPricingFields from '@/components/admin/cms/CmsPricingFields.vue';
import {pricingDefaults} from '@/lib/cmsPricing';
import CmsTestimonialsBlock from '@/components/Public/CmsTestimonialsBlock.vue';
import CmsTestimonialsFields from '@/components/admin/cms/CmsTestimonialsFields.vue';
import {testimonialDefaults} from '@/lib/cmsTestimonials';
import CmsGalleryBlock from '@/components/Public/CmsGalleryBlock.vue';
import {galleryType,galleryDefaults} from '@/lib/cmsGallery';
import CmsGalleryFields from '@/components/admin/cms/CmsGalleryFields.vue';
import CmsInteractiveBlock from '@/components/Public/CmsInteractiveBlock.vue';
import CmsInteractiveFields from '@/components/admin/cms/CmsInteractiveFields.vue';
import { interactiveType, interactiveDefaults } from '@/lib/cmsInteractive';
import CmsBlockLibrary from '@/components/admin/cms/CmsBlockLibrary.vue';
import { normalizeColumnWidths } from '@/lib/cmsColumnWidths';

type Block = CmsDesignNode & { id: string; type: string; settings: Record<string, string | number | null> | [] };
type Column = CmsDesignNode & { id: string; width: number; blocks: Block[] };
type Section = CmsDesignNode & { shared_section_id?:number; id: string; columns: Column[] };
type Layout = { schema_version: number; sections: Section[] };
type Revision = { id:number; revision:number; state:string; created_at:string; author:string|null; created_by_user_id:number|null };
type Publication = { isFooter:boolean; isHomepage:boolean; canPublish:boolean; live:boolean; published:{id:number;revision:number}|null; history:Revision[]; url:string };
type Definition = { label: string; category: string; available: boolean };
const props = defineProps<{ publicPage: { title: string; slug: string; page_type: string }; draft: { id: number; revision: number; layout: Layout } | null; catalog: Record<string, Definition>; dynamicContent: Record<string, DynamicItem[]>; statistics: Record<string,number|null> | []; canUseAssetLibrary: boolean; canManageSharedStyles:boolean; publication:Publication }>();
const clone = <T,>(value: T): T => JSON.parse(JSON.stringify(value));
const form = useForm({ expected_draft_id: props.draft?.id ?? null, layout: clone(props.draft?.layout ?? { schema_version: 1, sections: [] }) as Layout });
const selectedColumn = ref<string | null>(null);
const selectedBlock = ref<string | null>(null);
const devices: CmsDevice[] = ['desktop','tablet','mobile'];
const device = ref<CmsDevice>('desktop');
const showHidden = ref(true);
const designScope = ref<'Section'|'Column'|'Block'>('Section');
const columns = computed(() => form.layout.sections.flatMap(s => s.columns));
const column = computed(() => columns.value.find(c => c.id === selectedColumn.value));
const block = computed(() => column.value?.blocks.find(b => b.id === selectedBlock.value));
const section = computed(() => form.layout.sections.find(s => s.columns.some(c => c.id === selectedColumn.value)));
const designTarget = computed(() => designScope.value === 'Section' ? section.value : designScope.value === 'Column' ? column.value : block.value);
const currentOverride = computed(() => designTarget.value?.responsive?.[device.value]);
const editingStyle = computed(() => device.value === 'desktop' ? designTarget.value?.style : currentOverride.value?.style);
const presetDesign = computed(() => ({desktop:designTarget.value?.style ?? {}, tablet:designTarget.value?.responsive?.tablet?.style ?? {}, mobile:designTarget.value?.responsive?.mobile?.style ?? {}}));
type PresetDesign = {desktop:CmsStyle;tablet:CmsStyle;mobile:CmsStyle};
function writeDesign(target:CmsDesignNode,value:PresetDesign) {
    target.style=clone(value.desktop);
    target.responsive={...target.responsive,tablet:{...target.responsive?.tablet,style:clone(value.tablet)},mobile:{...target.responsive?.mobile,style:clone(value.mobile)}};
}
function applyPresetDesign(value:PresetDesign, linkedId?:number) {
    const target=designTarget.value;
    if(!target)return;
    writeDesign(target,value);
    if(linkedId!==undefined)target.style_preset_id=linkedId; else delete target.style_preset_id;
}
function detachStyle(){if(designTarget.value)delete designTarget.value.style_preset_id;}
const sharedDesigns = new Map<number,PresetDesign>();
function updateLinkedDesign(id:number,design:PresetDesign){
    sharedDesigns.set(id,clone(design));
    for(const s of form.layout.sections){
        if(s.style_preset_id===id)writeDesign(s,design);
        for(const c of s.columns){
            if(c.style_preset_id===id)writeDesign(c,design);
            for(const b of c.blocks)if(b.style_preset_id===id)writeDesign(b,design);
        }
    }
}
function cacheSharedStyles(presets:{id:number;design:PresetDesign}[]){
    sharedDesigns.clear();for(const p of presets)sharedDesigns.set(p.id,clone(p.design));
}
function hydrateTemplateNode(node:CmsDesignNode){const design=node.style_preset_id===undefined?undefined:sharedDesigns.get(node.style_preset_id);if(design)writeDesign(node,design);}
function updateOverride(target: CmsDesignNode, patch: Partial<CmsDeviceOverride>) {
    target.responsive = { ...target.responsive, [device.value]: { ...target.responsive?.[device.value], ...patch } };
}
function updateDesign(value: CmsStyle) {
    if (!designTarget.value || designTarget.value.style_preset_id) return;
    if (device.value === 'desktop') designTarget.value.style = value;
    else updateOverride(designTarget.value, {style:value});
}
function setHidden(value:boolean) { if (designTarget.value) updateOverride(designTarget.value,{hidden:value}); }
function resetDevice() {
    if (!designTarget.value?.responsive) return;
    const target=designTarget.value;
    const next = {...target.responsive};
    const style=next[device.value]?.style;
    if(target.style_preset_id && style!==undefined)next[device.value]={style}; else delete next[device.value];
    target.responsive = next;
}
function setColumnMode(event: Event) {
    if (!section.value || device.value === 'desktop') return;
    const value = (event.target as HTMLSelectElement).value;
    const next = {...section.value.responsive?.[device.value]};
    if (value === 'row' || value === 'stack') next.columns = value; else delete next.columns;
    section.value.responsive = {...section.value.responsive, [device.value]:next};
}
function setDeviceWidths(enabled: boolean) {
    if (!section.value || device.value === 'desktop') return;
    const next = {...section.value.responsive?.[device.value]};
    if (enabled) next.widths = section.value.columns.map(c=>c.width); else delete next.widths;
    section.value.responsive = {...section.value.responsive, [device.value]:next};
}
const deviceWidths = computed(() => device.value === 'desktop' ? undefined : section.value?.responsive?.[device.value]?.widths);
function updateDeviceWidth(index:number,event:Event) {
    if (!section.value || !deviceWidths.value) return;
    const widths = [...deviceWidths.value]; widths[index] = Number((event.target as HTMLInputElement).value); updateOverride(section.value,{widths});
}
const resolvedStyle = (node:CmsDesignNode) => effectiveCmsStyle(node,device.value);
const hidden = (node:CmsDesignNode) => cmsHidden(node,device.value);
const visible = (node:CmsDesignNode) => showHidden.value || !hidden(node);
function gridColumns(s:Section) { return cmsColumns(s,device.value,s.columns.map(visible)); }

const widthIssues = computed(() => form.layout.sections.flatMap((s,index) => {
    const issues: {section:Section; index:number; device:CmsDevice; total:number}[] = [];
    const check = (widths:number[], d:CmsDevice) => {
        const total=widths.reduce((sum,w)=>sum+w,0);
        if(widths.length!==s.columns.length || widths.some(w=>!Number.isInteger(w)||w<1||w>100) || total!==100)
            issues.push({section:s,index,device:d,total});
    };
    check(s.columns.map(c=>c.width),'desktop');
    for(const d of devices){const widths=s.responsive?.[d]?.widths;if(widths)check(widths,d);}
    return issues;
}));
const validWidths = computed(() => widthIssues.value.length===0);
const outlineOpen=ref(false);
async function navigateSection(s:Section,d?:CmsDevice){
    if(d)device.value=d;
    if(hidden(s)||s.columns.some(c=>hidden(c)))showHidden.value=true;
    selectSection(s);
    await nextTick();
    document.getElementById('cms-section-'+s.id)?.scrollIntoView({block:'start',behavior:'auto'});
}
const leaveOpen=ref(false);
function backToPages(event:MouseEvent){
    if(event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
    event.preventDefault();
    if(form.isDirty)leaveOpen.value=true;else router.visit('/admin/public-pages');
}
function leaveBuilder(){leaveOpen.value=false;router.visit('/admin/public-pages');}
function beforeUnload(event:BeforeUnloadEvent){if(form.isDirty){event.preventDefault();event.returnValue='';}}
let stopDirtyWatch:(()=>void)|undefined;
onMounted(()=>{stopDirtyWatch=watch(()=>form.isDirty,dirty=>{
    if(dirty)window.addEventListener('beforeunload',beforeUnload);else window.removeEventListener('beforeunload',beforeUnload);
},{immediate:true});});
onBeforeUnmount(()=>{stopDirtyWatch?.();window.removeEventListener('beforeunload',beforeUnload);});

const destination = ref('');
function moveToColumn() { const source=column.value; const b=block.value; const target=columns.value.find(c=>c.id===destination.value); if(section.value?.shared_section_id||form.layout.sections.some(s=>s.shared_section_id&&s.columns.some(c=>c.id===target?.id))||!source||!b||!target||source.id===target.id||target.blocks.length>=50)return; source.blocks=source.blocks.filter(x=>x.id!==b.id); target.blocks.push(b); select(target,b); destination.value=''; }
const count = computed(() => columns.value.reduce((n, c) => n + c.blocks.length, 0));
const path = `/admin/public-pages/${props.publicPage.slug}/builder`;
const savedRevision = ref(props.draft?.revision ?? null);
const patterns = [[100], [50,50], [34,33,33], [25,25,25,25], [33,67], [67,33]];
const pattern = ref(0);
function id() { return crypto.randomUUID(); }
function select(c: Column, b?: Block) { destination.value = ''; selectedColumn.value = c.id; selectedBlock.value = b?.id ?? null; designScope.value = b ? 'Block' : 'Column'; }
function applyTemplate(value: Layout, scope: 'page'|'section', sharedId?:number, replaceId?:string, templateKey?:string) {
    const sections = clone(value.sections);
    if(scope==='section' && sections[0]) { if(sharedId!==undefined)sections[0].shared_section_id=sharedId;else delete sections[0].shared_section_id; }
    for (const s of sections) { s.id=id(); hydrateTemplateNode(s); for(const c of s.columns){c.id=id();hydrateTemplateNode(c);for(const b of c.blocks){b.id=id();hydrateTemplateNode(b);}} }
    if(replaceId&&!form.layout.sections.some(s=>s.id===replaceId&&!s.shared_section_id))return;
    const next=scope==='page'?sections:replaceId?form.layout.sections.flatMap(s=>s.id===replaceId?sections:[s]):[...form.layout.sections,...sections];
    if(next.length>50 || next.reduce((n,s)=>n+s.columns.reduce((m,c)=>m+c.blocks.length,0),0)>500) return;
    form.layout.sections=next;
    selectedColumn.value=null; selectedBlock.value=null; designScope.value='Section';
    if(sections[0]?.columns[0])select(sections[0].columns[0]);
    if(templateKey) void templateRequest('/application','POST',{key:templateKey}).catch(error=>console.warn('Template usage not recorded',error));
}
function refreshSharedSection(value: Layout, sharedId:number) {
    const source=value.sections[0];if(!source)return;
    form.layout.sections=form.layout.sections.map(s=>{
        if(s.shared_section_id!==sharedId)return s;
        const copy=clone(source);copy.id=s.id;copy.shared_section_id=sharedId;
        for(const c of copy.columns){c.id=id();for(const b of c.blocks)b.id=id();}
        return copy;
    });
    selectedColumn.value=null;selectedBlock.value=null;designScope.value='Section';
}
function detachSection(){const s=section.value;if(!s?.shared_section_id)return;removal.value={title:'Detach shared section?',action:()=>{delete s.shared_section_id;}};removeOpen.value=true;}
function addSection() {
    if (form.layout.sections.length >= 50) return;
    const section = { id: id(), columns: patterns[pattern.value].map(width => ({ id: id(), width, blocks: [] as Block[] })) };
    form.layout.sections.push(section); select(section.columns[0]);
}
function addBlock(type: string) {
    if (section.value?.shared_section_id || !column.value || !props.catalog[type]?.available || count.value >= 500 || column.value.blocks.length >= 50) return;
    const defaults: Record<string, Block['settings']> = { heading: {text:'New heading',level:2,align:'left'}, text:{text:'Enter your text here.',align:'left'}, spacer:{height:32}, divider:[], rich_text:{html:'<p>Enter your text here.</p>'}, image:{src:'',alt:'',caption:'',width:100,align:'center'}, button:{label:'Learn more',url:'/',variant:'primary',align:'center'}, video:{src:'',caption:''}, hero:{title:'Welcome',description:'',src:'',height:320,align:'center'}, card:{title:'New card',description:'',src:'',align:'left'}, call_to_action:{title:'Learn more',description:'',label:'Get started',url:'/',align:'center'}, featured_products:{limit:6}, featured_collections:{limit:6}, latest_articles:{limit:3}, marketplace_search:{placeholder:'Search the marketplace…'}, statistics:[], advertisement:{placement:'homepage-below-hero'} };
    if (websiteBlockType(type)) defaults[type]=websiteBlocks[type].defaults;
    if(type==='form') defaults[type]={form_id:null};
    if (type==='external_embed') defaults[type]=embedDefaults();
    if (type==='resources') defaults[type]=resourceDefaults();
    if (type==='locations') defaults[type]=locationDefaults();
    if (type==='events') defaults[type]=eventDefaults();
    if (type==='countdown') defaults[type]=countdownDefaults();
    if (type==='pricing_table') defaults[type]=pricingDefaults();
    if (type==='testimonials') defaults[type]=testimonialDefaults();
    if (galleryType(type)) defaults[type]=galleryDefaults();
    if (interactiveType(type)) defaults[type]=interactiveDefaults(type);
    if (!(type in defaults)) return;
    const b = { id: id(), type, settings: clone(defaults[type]) }; column.value.blocks.push(b); selectedBlock.value = b.id; designScope.value = 'Block';
}
function move<T>(items: T[], index: number, offset: number) { const to = index + offset; if (to < 0 || to >= items.length) return; const item = items.splice(index,1)[0]; items.splice(to,0,item); }
const maxColumns = 4;
function editableSection(s:Section) { return !s.shared_section_id && form.layout.sections.some(x=>x.id===s.id); }
function changeColumnWidths(s:Section, transform:(widths:number[])=>number[]) {
    const base=transform(s.columns.map(c=>c.width));
    const overrides=devices.map(d=>({d,widths:s.responsive?.[d]?.widths})).filter(x=>x.widths!==undefined);
    return () => {
        s.columns.forEach((c,i)=>{c.width=base[i];});
        for(const {d,widths} of overrides) {
            if(widths) s.responsive={...s.responsive,[d]:{...s.responsive?.[d],widths:transform([...widths])}};
        }
    };
}
function focusColumn(c:Column) { select(c); designScope.value='Section'; }
function addColumn(s:Section) {
    if(!editableSection(s)||s.columns.length>=maxColumns)return;
    const apply=changeColumnWidths(s,w=>normalizeColumnWidths([...w,100/w.length]));
    const c:Column={id:id(),width:1,blocks:[]};
    s.columns.push(c); apply(); focusColumn(c);
}
function duplicateColumn(s:Section,c:Column) {
    const index=s.columns.findIndex(x=>x.id===c.id);
    if(!editableSection(s)||index<0||s.columns.length>=maxColumns||count.value+c.blocks.length>500)return;
    const apply=changeColumnWidths(s,w=>{w.splice(index+1,0,w[index]);return normalizeColumnWidths(w);});
    const copy=clone(c); copy.id=id(); for(const b of copy.blocks)b.id=id();
    s.columns.splice(index+1,0,copy);apply();focusColumn(copy);
}
function moveColumn(s:Section,c:Column,offset:number) {
    const index=s.columns.findIndex(x=>x.id===c.id);
    if(!editableSection(s)||index<0||index+offset<0||index+offset>=s.columns.length)return;
    const apply=changeColumnWidths(s,w=>{move(w,index,offset);return w;});
    move(s.columns,index,offset);apply();focusColumn(c);
}
function evenColumnWidths(s:Section) {
    if(!editableSection(s))return;
    if(device.value==='desktop') {
        const widths=normalizeColumnWidths(s.columns.map(()=>1));
        s.columns.forEach((c,i)=>{c.width=widths[i];});
    } else {
        updateOverride(s,{widths:normalizeColumnWidths(s.columns.map(()=>1))});
    }
}
function removeColumn(s:Section,c:Column) {
    if(!editableSection(s)||s.columns.length<=1)return;
    removal.value={title:'Remove column?',description:`This removes the column and its ${c.blocks.length} content block(s) from the working draft. Remaining widths will be adjusted.`,action:()=>{
        const index=s.columns.findIndex(x=>x.id===c.id);
        if(!editableSection(s)||index<0||s.columns.length<=1)return;
        const apply=changeColumnWidths(s,w=>{w.splice(index,1);return normalizeColumnWidths(w);});
        s.columns.splice(index,1);apply();focusColumn(s.columns[Math.min(index,s.columns.length-1)]);
    }};removeOpen.value=true;
}
function duplicate(b: Block) { if (!column.value || count.value >= 500 || column.value.blocks.length >= 50) return; const copy = {...clone(b),id:id()}; column.value.blocks.splice(column.value.blocks.indexOf(b)+1,0,copy); selectedBlock.value=copy.id; designScope.value='Block'; }
const removal = ref<{ title: string; description?: string; action: () => void } | null>(null);
const removeOpen = ref(false);
function removeSection(s: Section) { removal.value = {title:'Remove section?', action:()=>{form.layout.sections=form.layout.sections.filter(x=>x.id!==s.id); if(s.columns.some(c=>c.id===selectedColumn.value)){selectedColumn.value=null;selectedBlock.value=null;designScope.value='Section';}}}; removeOpen.value=true; }
function removeBlock(c: Column,b: Block) { removal.value={title:'Remove block?',action:()=>{c.blocks=c.blocks.filter(x=>x.id!==b.id);if(selectedBlock.value===b.id){selectedBlock.value=null;designScope.value='Column';}}};removeOpen.value=true; }
function confirmRemove(){removal.value?.action();removeOpen.value=false;removal.value=null;}
function setting(b: Block, key: string) { return (b.settings as Record<string,string|number|null>)[key] ?? ''; }
function descriptionHtml(text:string) { return '<p>'+text.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/\r?\n/g,'<br>')+'</p>'; }
function updateRichText(value: string) { if (block.value?.type === 'rich_text') (block.value.settings as Record<string,string|number|null>).html = value; }
function updateImage(value: string) { if (block.value && ['image','hero','card'].includes(block.value.type)) (block.value.settings as Record<string,string|number|null>).src = value; }
const standardTypes = ['rich_text','image','button','video','hero','card','call_to_action'];
const contentTitles: Record<string, string> = {
    heading: 'Heading content', text: 'Text content', rich_text: 'Rich text editor',
    image: 'Image selection & editing', video: 'Video content', hero: 'Hero content',
    button: 'Button content & link', card: 'Card content', call_to_action: 'Message & button',
    featured_products: 'Product configuration', featured_collections: 'Collection configuration',
    latest_articles: 'Article configuration', marketplace_search: 'Search configuration',
    statistics: 'Statistics configuration', advertisement: 'Advertising configuration',
    spacer: 'Spacer height', divider: 'Divider appearance',
};
const contentTitle = computed(() => block.value ? contentTitles[block.value.type] ?? `${props.catalog[block.value.type]?.label ?? block.value.type} content` : 'Block content');
function selectSection(s: Section) { if (s.columns[0]) { select(s.columns[0]); designScope.value = 'Section'; } }

type ToolbarScope='Section'|'Column'|'Block';
const expandedToolbar=ref<string|null>(null);
function toggleToolbar(key:string){expandedToolbar.value=expandedToolbar.value===key?null:key;}
type SavedStyle={id:number;name:string;is_shared:boolean;scope:ToolbarScope};
type SavedTemplate={id:number;name:string;is_shared:boolean;scope:'page'|'section'};
const styleManager=ref<{list:SavedStyle[];clipboardScope?:ToolbarScope;openSave:()=>void;openManage:()=>void;choose:(id:number,action:'apply'|'link')=>void;copy:()=>void;paste:()=>void}|null>(null);
const templateManager=ref<{list:SavedTemplate[];openSave:(id:string)=>void;choose:(id:number,target:string,link:boolean)=>void}|null>(null);
const sectionDesigns=computed(()=>templateManager.value?.list.filter(t=>t.scope==='section')??[]);
function stylesFor(scope:ToolbarScope){return styleManager.value?.list.filter(p=>p.scope===scope)??[];}
function canPasteStyle(scope:ToolbarScope){return styleManager.value?.clipboardScope===scope;}
function saveSectionDesign(){if(section.value&&!section.value.shared_section_id)templateManager.value?.openSave(section.value.id);}
function saveSectionStyle(){if(section.value&&!section.value.shared_section_id)styleManager.value?.openSave();}
async function toolbarAction(s:Section,c:Column|undefined,b:Block|undefined,action:'saveStyle'|'manage'|'copy'|'paste'|'loadStyle'|'loadDesign',presetId?:number,linked=false){
    if(s.shared_section_id)return;
    if(b&&c)select(c,b);else if(c)select(c);else selectSection(s);
    await nextTick();
    if(action==='loadDesign'&&presetId!==undefined)templateManager.value?.choose(presetId,s.id,linked);
    else if(action==='loadStyle'&&presetId!==undefined)styleManager.value?.choose(presetId,linked?'link':'apply');
    else if(action==='saveStyle')styleManager.value?.openSave();
    else if(action==='manage')styleManager.value?.openManage();
    else if(action==='copy')styleManager.value?.copy();
    else if(action==='paste')styleManager.value?.paste();
}
function sectionBlockCount(s:Section){return s.columns.reduce((n,c)=>n+c.blocks.length,0);}
function duplicateSection(s:Section){if(s.shared_section_id||form.layout.sections.length>=50||count.value+sectionBlockCount(s)>500)return;const copy=clone(s);copy.id=id();for(const c of copy.columns){c.id=id();for(const b of c.blocks)b.id=id();}form.layout.sections.splice(form.layout.sections.indexOf(s)+1,0,copy);selectSection(copy);}
function duplicateCanvasBlock(c:Column,b:Block){select(c,b);duplicate(b);}

function update(key: string, event: Event, numeric=false) { if(!block.value)return; const val=(event.target as HTMLInputElement).value; (block.value.settings as Record<string,string|number|null>)[key]=numeric?Number(val):val; }
const publishOpen=ref(false);
const publishAction=ref<'publish'|'unpublish'|'restore'>('publish');
const revisionId=ref<number|null>(null);
const publicationBusy=ref(false);
const hasUnpublishedChanges=computed(()=>!!props.draft && (!props.publication.published || props.draft.revision>props.publication.published.revision));
const publicationLabel=computed(()=>props.publication.live ? (props.publication.published ? (hasUnpublishedChanges.value?'Published · unpublished changes':'Published CMS layout') : 'Published legacy page') : 'Not publicly available');
function askPublication(action:'publish'|'unpublish'|'restore', revision?:number){publishAction.value=action;revisionId.value=revision??null;publishOpen.value=true;}
function syncDraft(page:any){const draft=page.props.draft as typeof props.draft;if(draft){form.expected_draft_id=draft.id;form.layout=clone(draft.layout);savedRevision.value=draft.revision;form.defaults();form.clearErrors();}}
function executePublication(){
    const action=publishAction.value;
    const data=action==='publish'?{expected_draft_id:form.expected_draft_id}:action==='unpublish'?{expected_published_id:props.publication.published?.id??null}:{expected_draft_id:form.expected_draft_id,revision_id:revisionId.value};
    publicationBusy.value=true;
    router.post(`${path}/${action}`,data,{preserveScroll:true,onSuccess:(page)=>{if(action==='restore'){syncDraft(page);selectedColumn.value=null;selectedBlock.value=null;designScope.value='Section';}publishOpen.value=false;},onError:(errors)=>{form.setError('layout',String(Object.values(errors)[0]??'Action failed.'));publishOpen.value=false;},onFinish:()=>{publicationBusy.value=false;}});
}
function save(){form.put(path,{preserveScroll:true,onSuccess:(page)=>{const draft=page.props.draft as typeof props.draft;if(draft){form.expected_draft_id=draft.id;form.layout=clone(draft.layout);savedRevision.value=draft.revision;form.defaults();}}});}
</script>

<template>
    <Head :title="`Page Builder – ${publicPage.title}`" />
    <div class="space-y-4 p-4 lg:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><a href="/admin/public-pages" class="text-sm underline" @click="backToPages">Back to Public Pages</a><h1 class="text-2xl font-semibold">Page Builder: {{ publicPage.title }}</h1><p class="text-sm text-muted-foreground">{{ savedRevision ? `Draft revision ${savedRevision}` : 'New layout' }} · {{ form.isDirty ? 'Unsaved changes' : 'No unsaved changes' }}</p></div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-sm text-muted-foreground">{{ publicationLabel }}</span>
                <span v-if="publication.isFooter" class="text-sm font-medium">Active footer · change in Site Settings before unpublishing</span>
                <span v-if="publication.isHomepage" class="text-sm font-medium">Active homepage · change in Site Settings before unpublishing</span>
                <a v-if="publication.live" :href="publication.url" target="_blank" rel="noopener" class="text-sm underline">View live page ↗</a>
                <Button v-if="publication.canPublish" :disabled="form.isDirty || form.processing || publicationBusy || !savedRevision || (publication.live && !hasUnpublishedChanges)" @click="askPublication('publish')">Publish saved draft</Button>
                <Button v-if="publication.canPublish && publication.live && publication.published && !publication.isHomepage && !publication.isFooter" variant="outline" :disabled="publicationBusy || form.processing || form.isDirty" @click="askPublication('unpublish')">Unpublish</Button>
            </div>
            <a v-if="savedRevision" :href="`${path}/preview`" target="_blank" rel="noopener" class="rounded border px-3 py-2 text-sm">Preview saved draft ↗</a>
            <Button :disabled="form.processing || publicationBusy || !form.isDirty || !validWidths" @click="save">{{ form.processing ? 'Saving…' : 'Save draft' }}</Button>
        </div>
        <p class="rounded-lg border bg-muted/30 p-3 text-sm">Saving changes only updates the working draft. {{ publication.isHomepage ? 'Publishing updates the active homepage.' : publication.isFooter ? 'Publishing updates the active footer.' : 'Publishing makes the saved layout live at its own URL.' }} <span v-if="form.isDirty && savedRevision">Preview saved draft does not include your unsaved changes.</span></p>
        <div v-if="widthIssues.length" role="alert" class="space-y-1 rounded-md border border-destructive p-3 text-sm text-destructive">
            <p class="font-medium">Correct column widths before saving. Each layout must total 100%, with whole-number widths from 1 to 100.</p>
            <button v-for="(issue,i) in widthIssues" :key="i" type="button" class="block text-left underline" @click="navigateSection(issue.section,issue.device)">Section {{ issue.index+1 }} · {{ issue.device }} · total {{ issue.total }}% — edit layout</button>
        </div>
        <div v-if="Object.keys(form.errors).length" role="alert" class="rounded-md border border-destructive p-3 text-sm text-destructive"><p v-for="(error,key) in form.errors" :key="key">{{ key }}: {{ error }}</p></div>
        <div class="grid gap-4 xl:grid-cols-[210px_minmax(0,1fr)_260px]" :class="{'pointer-events-none opacity-70':form.processing || publicationBusy}">
            <aside class="space-y-4 rounded-lg border p-3">
                <h2 class="font-semibold">Layout &amp; blocks</h2>
                <CmsStylePresets ref="styleManager" :scope="designScope" :design="presetDesign" :target-id="designTarget?.id" :linked-id="designTarget?.style_preset_id" :can-manage-shared="canManageSharedStyles" :can-use-asset-library="canUseAssetLibrary" @apply="applyPresetDesign" @detach="detachStyle" @changed="updateLinkedDesign" @loaded="cacheSharedStyles" @save-design="saveSectionDesign" />
                <CmsTemplates ref="templateManager" :layout="form.layout" :section="section" :valid="validWidths" :can-manage-shared="canManageSharedStyles" @apply="applyTemplate" @changed="refreshSharedSection" @save-style="saveSectionStyle" />
                <label class="block text-sm">Section layout<select v-model.number="pattern" class="mt-1 w-full rounded border bg-background p-2"><option v-for="(p,i) in patterns" :key="i" :value="i">{{ p.join(' / ') }}%</option></select></label>
                <Button class="w-full" variant="outline" :disabled="form.layout.sections.length>=50" @click="addSection">Add section</Button>
                <p class="text-xs text-muted-foreground">{{ form.layout.sections.length }}/50 sections · {{ count }}/500 blocks. <span v-if="column">{{ column.blocks.length }}/50 blocks in selected column.</span><span v-else> Select a column to add blocks.</span></p>
                <div v-if="form.layout.sections.length" class="rounded-md border p-2">
                    <button type="button" class="flex w-full items-center justify-between text-left text-sm font-medium" :aria-expanded="outlineOpen" @click="outlineOpen=!outlineOpen">Page outline <span aria-hidden="true">{{ outlineOpen?'−':'+' }}</span></button>
                    <div v-if="outlineOpen" class="mt-2 max-h-64 space-y-1 overflow-y-auto">
                        <button v-for="(s,i) in form.layout.sections" :key="s.id" type="button" class="w-full rounded px-2 py-1 text-left text-xs hover:bg-muted" :class="section?.id===s.id?'bg-muted font-semibold':''" :aria-current="section?.id===s.id?'true':undefined" @click="navigateSection(s)">Section {{ i+1 }} · {{ sectionBlockCount(s) }} blocks<span v-if="s.shared_section_id"> · Shared</span><span v-if="hidden(s)"> · Hidden</span><span v-if="s.columns.flatMap(c=>c.blocks).length" class="block truncate text-muted-foreground">{{ s.columns.flatMap(c=>c.blocks).slice(0,3).map(b=>catalog[b.type]?.label??b.type).join(' · ') }}</span></button>
                    </div>
                </div>
                <CmsBlockLibrary :catalog="catalog" :disabled-reason="!column ? 'Select a column first.' : section?.shared_section_id ? 'Detach the shared section before adding blocks.' : count>=500 ? 'Page block limit reached.' : column.blocks.length>=50 ? 'Column block limit reached.' : ''" @add="addBlock" />
            </aside>
            <main class="min-w-0 space-y-3 rounded-lg border bg-muted/20 p-3">
                <div class="flex flex-wrap justify-center gap-1"><Button v-for="d in devices" :key="d" size="sm" :variant="device===d?'default':'outline'" :aria-pressed="device===d" @click="device=d">{{ d }}</Button></div>
                <label class="flex items-center justify-center gap-2 text-xs"><input v-model="showHidden" type="checkbox" /> Show hidden elements for editing</label>
                <div class="mx-auto space-y-3" :style="{maxWidth:device==='mobile'?'375px':device==='tablet'?'768px':'100%'}">
                    <p v-if="!form.layout.sections.length" class="rounded-lg border border-dashed p-8 text-center text-muted-foreground">Add your first section to start designing.</p>
                    <section v-for="(s,si) in form.layout.sections" :key="s.id" :id="'cms-section-'+s.id" v-show="visible(s)" class="scroll-mt-4 space-y-2 rounded-lg border bg-background p-2" :class="hidden(s)?'border-dashed':''">
                        <div class="flex flex-wrap items-center justify-between gap-1"><button type="button" class="text-xs font-medium" :class="section?.id===s.id && designScope==='Section'?'text-primary underline':''" @click="selectSection(s)">Section {{ si+1 }} · {{ s.shared_section_id ? "Shared section" : "Edit section" }} <span v-if="hidden(s)" class="text-muted-foreground">· Hidden on {{ device }}</span></button><CmsElementToolbar scope="Section" :expanded="expandedToolbar==='Section:'+s.id" @toggle="toggleToolbar('Section:'+s.id)" :styles="stylesFor('Section')" :can-paste="canPasteStyle('Section')" :can-manage-shared="canManageSharedStyles" :locked="!!s.shared_section_id" :designs="sectionDesigns" :linked="!!(s.shared_section_id||s.style_preset_id)" :can-duplicate="form.layout.sections.length<50 && count+sectionBlockCount(s)<=500" :can-previous="si>0" :can-next="si<form.layout.sections.length-1" :can-remove="true" @duplicate="duplicateSection(s)" @previous="move(form.layout.sections,si,-1)" @next="move(form.layout.sections,si,1)" @remove="removeSection(s)" @save-style="toolbarAction(s,undefined,undefined,'saveStyle')" @manage="toolbarAction(s,undefined,undefined,'manage')" @copy="toolbarAction(s,undefined,undefined,'copy')" @paste="toolbarAction(s,undefined,undefined,'paste')" @load-style="(id,linked)=>toolbarAction(s,undefined,undefined,'loadStyle',id,linked)" @load-design="(id,linked)=>toolbarAction(s,undefined,undefined,'loadDesign',id,linked)"/></div>
                        <div :style="cmsSectionOuter(resolvedStyle(s))"><div class="grid min-w-0 gap-4" :style="{...cmsSectionInner(resolvedStyle(s)),gap: resolvedStyle(s).gap === undefined ? undefined : `${resolvedStyle(s).gap}px`, gridTemplateColumns:gridColumns(s), minHeight: resolvedStyle(s).minHeight === undefined ? undefined : 'inherit', ...cmsLayoutAlignment(resolvedStyle(s),'section')}">
                            <div v-for="c in s.columns" :key="c.id" v-show="visible(c)" class="min-w-0 space-y-2 rounded border border-dashed p-2" :class="selectedColumn===c.id?'border-primary ring-1 ring-primary':''">
                                <div class="flex flex-wrap items-center justify-between gap-1"><button type="button" class="text-left text-xs text-muted-foreground" @click="select(c)">Select column · {{ c.width }}% <span v-if="hidden(c)">· Hidden on {{ device }}</span></button><CmsElementToolbar scope="Column" :expanded="expandedToolbar==='Column:'+c.id" @toggle="toggleToolbar('Column:'+c.id)" :styles="stylesFor('Column')" :can-paste="canPasteStyle('Column')" :can-manage-shared="canManageSharedStyles" :locked="!!s.shared_section_id" :linked="!!c.style_preset_id" :can-duplicate="s.columns.length<4 && count+c.blocks.length<=500" :can-previous="s.columns.indexOf(c)>0" :can-next="s.columns.indexOf(c)<s.columns.length-1" :can-remove="s.columns.length>1" @duplicate="duplicateColumn(s,c)" @previous="moveColumn(s,c,-1)" @next="moveColumn(s,c,1)" @remove="removeColumn(s,c)" @save-style="toolbarAction(s,c,undefined,'saveStyle')" @manage="toolbarAction(s,c,undefined,'manage')" @copy="toolbarAction(s,c,undefined,'copy')" @paste="toolbarAction(s,c,undefined,'paste')" @load-style="(id,linked)=>toolbarAction(s,c,undefined,'loadStyle',id,linked)" @load-design="(id,linked)=>toolbarAction(s,c,undefined,'loadDesign',id,linked)"/></div>
                                <div class="flex min-w-0 flex-col gap-3" :style="{...cmsContentBox(resolvedStyle(c)), ...cmsLayoutAlignment(resolvedStyle(c),'column')}"><div v-for="(b,bi) in c.blocks" :key="b.id" v-show="visible(b)" class="space-y-1 rounded border p-2" :class="selectedBlock===b.id?'ring-2 ring-primary':''">
                                    <div class="flex flex-wrap items-center justify-between gap-1"><button type="button" class="text-left text-xs font-medium" @click="select(c,b)">{{ catalog[b.type]?.label ?? b.type }} <span v-if="hidden(b)" class="text-muted-foreground">· Hidden on {{ device }}</span></button><CmsElementToolbar scope="Block" :expanded="expandedToolbar==='Block:'+b.id" @toggle="toggleToolbar('Block:'+b.id)" :styles="stylesFor('Block')" :can-paste="canPasteStyle('Block')" :can-manage-shared="canManageSharedStyles" :locked="!!s.shared_section_id" :linked="!!b.style_preset_id" :can-duplicate="!!catalog[b.type]?.available && count<500 && c.blocks.length<50" :can-previous="bi>0" :can-next="bi<c.blocks.length-1" :can-remove="true" @duplicate="duplicateCanvasBlock(c,b)" @previous="move(c.blocks,bi,-1)" @next="move(c.blocks,bi,1)" @remove="removeBlock(c,b)" @save-style="toolbarAction(s,c,b,'saveStyle')" @manage="toolbarAction(s,c,b,'manage')" @copy="toolbarAction(s,c,b,'copy')" @paste="toolbarAction(s,c,b,'paste')" @load-style="(id,linked)=>toolbarAction(s,c,b,'loadStyle',id,linked)" @load-design="(id,linked)=>toolbarAction(s,c,b,'loadDesign',id,linked)"/></div>
                                    <div class="cms-preview-content" :style="{...cmsContentBox(resolvedStyle(b)), ...(resolvedStyle(b).horizontalAlign || resolvedStyle(b).verticalAlign ? {display:'flex',flexDirection:'column', ...cmsLayoutAlignment(resolvedStyle(b),'block')} : {})}"><p v-if="!catalog[b.type]?.available" class="text-xs text-muted-foreground">Feature unavailable — saved configuration retained.</p>
                                    <component v-else-if="b.type==='heading'" :is="`h${setting(b,'level')}`" class="break-words font-semibold" :style="{textAlign: String(resolvedStyle(b).textAlign || setting(b,'align') || 'left') as 'left' | 'center' | 'right',fontSize: resolvedStyle(b).fontSize ? `${resolvedStyle(b).fontSize}px` : `${Math.max(14,34-Number(setting(b,'level'))*4)}px`,fontWeight: resolvedStyle(b).fontWeight === undefined ? undefined : Number(resolvedStyle(b).fontWeight)}">{{ setting(b,'text') }}</component>
                                    <p v-else-if="b.type==='text'" class="whitespace-pre-wrap break-words" :style="{textAlign: String(resolvedStyle(b).textAlign || setting(b,'align') || 'left') as 'left' | 'center' | 'right',fontSize: resolvedStyle(b).fontSize ? `${resolvedStyle(b).fontSize}px` : undefined,fontWeight: resolvedStyle(b).fontWeight === undefined ? undefined : Number(resolvedStyle(b).fontWeight)}">{{ setting(b,'text') }}</p>
                                    <div v-else-if="b.type==='spacer'" class="bg-muted/30" :style="{height:`${setting(b,'height')}px`}" />
                                    <hr v-else-if="b.type==='divider'" />
                                    <CmsHomepageBlock v-else-if="['marketplace_search','statistics','advertisement'].includes(b.type)" :type="b.type" :settings="b.settings as Record<string,string|number|null>" :statistics="Array.isArray(statistics)?{}:statistics" :device="device" />
                                    <CmsFormBlock v-else-if="b.type==='form'" :settings="b.settings as Record<string,string|number|null>" :device="device" preview />
                                    <CmsCountdownBlock v-else-if="b.type==='countdown'" :settings="b.settings as Record<string,string|number|null>" :device="device" preview />
                                    <CmsPricingBlock v-else-if="b.type==='pricing_table'" :settings="b.settings as Record<string,string|number|null>" :device="device" preview />
                                    <CmsEmbedBlock v-else-if="b.type==='external_embed'" :settings="b.settings as Record<string,string|number|null>" preview />
                                    <CmsResourcesBlock v-else-if="b.type==='resources'" :settings="b.settings as Record<string,string|number|null>" :device="device" preview />
                                    <CmsLocationsBlock v-else-if="b.type==='locations'" :settings="b.settings as Record<string,string|number|null>" :device="device" preview />
                                    <CmsEventsBlock v-else-if="b.type==='events'" :settings="b.settings as Record<string,string|number|null>" :device="device" preview />
                                    <CmsTestimonialsBlock v-else-if="b.type==='testimonials'" :settings="b.settings as Record<string,string|number|null>" :device="device" preview />
                                    <CmsGalleryBlock v-else-if="galleryType(b.type)" :type="b.type" :settings="b.settings as Record<string,string|number|null>" :device="device" />
                                    <CmsInteractiveBlock v-else-if="interactiveType(b.type)" :type="b.type" :settings="b.settings as Record<string,string|number|null>" :block-id="b.id" />
                                    <CmsWebsiteBlock v-else-if="websiteBlockType(b.type)" :type="b.type" :settings="b.settings as Record<string,string|number|null>" />
                                    <CmsStandardBlock v-else-if="standardTypes.includes(b.type)" :type="b.type" :settings="b.settings as Record<string,string|number|null>" :device="device" />
                                    <CmsDynamicBlock v-else-if="catalog[b.type]?.category==='dynamic'" :items="dynamicContent[b.type] ?? []" :limit="Number(setting(b,'limit'))" :device="device" />
                                    </div>
                                </div>
                                <p v-if="!c.blocks.length" class="py-5 text-center text-xs text-muted-foreground">Empty column</p></div>
                            </div>
                        </div></div>
                    </section>
                </div>
            </main>
            <aside class="space-y-3 rounded-lg border p-3">
                <h2 class="font-semibold">Design settings</h2>
                <p v-if="section" class="rounded-md bg-muted/40 p-2 text-xs" aria-live="polite">Section {{ form.layout.sections.indexOf(section)+1 }}<span v-if="column && designScope!=='Section'"> › Column {{ section.columns.indexOf(column)+1 }}</span><span v-if="block && designScope==='Block'"> › {{ catalog[block.type]?.label??block.type }}</span><span class="block capitalize text-muted-foreground">{{ device }} design</span></p>
                <div v-if="section?.shared_section_id" class="space-y-2 rounded border p-3">
                    <h3 class="font-semibold">Linked shared section</h3><p class="text-xs text-muted-foreground">Content and design follow the shared template. Detach to edit this instance, or update the shared template from an independent section.</p>
                    <Button variant="outline" @click="detachSection">Detach and keep current content</Button>
                </div>
                <template v-else>
                <label class="block text-sm">Edit design for<select v-model="designScope" class="mt-1 w-full rounded border bg-background p-2"><option value="Section" :disabled="!section">Section</option><option value="Column" :disabled="!column">Column</option><option value="Block" :disabled="!block">Block</option></select></label>
                <p v-if="!designTarget" class="text-sm text-muted-foreground">Select a section, column or block to edit its content and design.</p>
                <details v-if="block && designScope==='Block'" :key="`content-${block.id}`" class="rounded-lg border p-3" open><summary class="cursor-pointer font-semibold">{{ contentTitle }}</summary><div class="mt-3 space-y-3">
                <template v-if="block">
                    <CmsFormFields v-if="block.type==='form'" :key="block.id" :settings="block.settings as Record<string,string|number|null>" @change="(key,value)=>{if(block)(block.settings as Record<string,string|number|null>)[key]=value}"/>
                    <CmsCountdownFields v-if="block.type==='countdown'" :key="block.id" :settings="block.settings as Record<string,string|number|null>" @change="(key,value)=>{if(block)(block.settings as Record<string,string|number|null>)[key]=value}"/>
                    <CmsPricingFields v-if="block.type==='pricing_table'" :key="block.id" :settings="block.settings as Record<string,string|number|null>" @change="(key,value)=>{if(block)(block.settings as Record<string,string|number|null>)[key]=value}"/>
                    <CmsEmbedFields v-if="block.type==='external_embed'" :key="block.id" :settings="block.settings as Record<string,string|number|null>" @change="(key,value)=>{if(block)(block.settings as Record<string,string|number|null>)[key]=value}"/>
                    <CmsResourcesFields v-if="block.type==='resources'" :key="block.id" :settings="block.settings as Record<string,string|number|null>" @change="(key,value)=>{if(block)(block.settings as Record<string,string|number|null>)[key]=value}"/>
                    <CmsLocationsFields v-if="block.type==='locations'" :key="block.id" :settings="block.settings as Record<string,string|number|null>" @change="(key,value)=>{if(block)(block.settings as Record<string,string|number|null>)[key]=value}"/>
                    <CmsEventsFields v-if="block.type==='events'" :key="block.id" :settings="block.settings as Record<string,string|number|null>" :can-use-asset-library="canUseAssetLibrary" @change="(key,value)=>{if(block)(block.settings as Record<string,string|number|null>)[key]=value}"/>
                    <CmsTestimonialsFields v-if="block.type==='testimonials'" :key="block.id" :settings="block.settings as Record<string,string|number|null>" :can-use-asset-library="canUseAssetLibrary" @change="(key,value)=>{if(block)(block.settings as Record<string,string|number|null>)[key]=value}"/>
                    <CmsGalleryFields v-if="galleryType(block.type)" :key="block.id" :type="block.type" :settings="block.settings as Record<string,string|number|null>" :can-use-asset-library="canUseAssetLibrary" @change="(key,value)=>{if(block)(block.settings as Record<string,string|number|null>)[key]=value}"/>
                    <CmsInteractiveFields :can-use-asset-library="canUseAssetLibrary" v-if="interactiveType(block.type)" :key="block.id" :type="block.type" :settings="block.settings as Record<string,string|number|null>" @change="(key,value)=>{if(block)(block.settings as Record<string,string|number|null>)[key]=value}"/>
                    <CmsWebsiteFields v-if="websiteBlockType(block.type)" :key="block.id" :type="block.type" :settings="block.settings as Record<string,string|number|null>" @change="(key,value)=>{if(block)(block.settings as Record<string,string|number|null>)[key]=value}"/>
                    <label v-if="['heading','text'].includes(block.type)" class="block text-sm">Text<textarea :value="setting(block,'text')" rows="5" :maxlength="block.type==='heading'?500:20000" class="mt-1 w-full rounded border bg-background p-2" @input="update('text',$event)" /></label>
                    <AiAssistButton v-if="['heading','text'].includes(block.type)" :key="block.id+'-ai-text'" :context-key="block.id" :model-value="String(setting(block,'text'))" :field="block.type==='heading'?'CMS heading':'CMS text block'" :max-length="block.type==='heading'?500:20000" :single-line="block.type==='heading'" :allowed-actions="['generate','rewrite','proofread','shorten','expand']" :disabled="form.processing || publicationBusy" @update:model-value="v=>{if(block)(block.settings as Record<string,string|number|null>).text=v}" />
                    <label v-if="block.type==='heading'" class="block text-sm">Heading level<select :value="setting(block,'level')" class="mt-1 w-full rounded border bg-background p-2" @change="update('level',$event,true)"><option v-for="n in 6" :key="n" :value="n">H{{ n }}</option></select></label>
                    <label v-if="block.type==='spacer'" class="block text-sm">Height (px)<input type="number" min="0" max="400" :value="setting(block,'height')" class="mt-1 w-full rounded border bg-background p-2" @input="update('height',$event,true)" /></label>
                    <label v-if="catalog[block.type]?.category==='dynamic'" class="block text-sm">Item limit<input type="number" min="1" max="24" :value="setting(block,'limit')" class="mt-1 w-full rounded border bg-background p-2" @input="update('limit',$event,true)" /></label>
                    <CmsRichTextModal :can-use-asset-library="canUseAssetLibrary" v-if="block.type==='rich_text'" :key="block.id" :model-value="String(setting(block,'html'))" @update:model-value="updateRichText" />
                    <label v-if="['hero','card','call_to_action'].includes(block.type)" class="block text-sm">Title<input :value="setting(block,'title')" maxlength="500" class="mt-1 w-full rounded border bg-background p-2" @input="update('title',$event)" /></label>
                    <AiAssistButton v-if="['hero','card','call_to_action'].includes(block.type)" :key="block.id+'-ai-title'" :context-key="block.id" :model-value="String(setting(block,'title'))" :field="'CMS '+block.type+' title'" :max-length="500" single-line :allowed-actions="['generate','rewrite','proofread','shorten','expand']" :disabled="form.processing || publicationBusy" @update:model-value="v=>{if(block)(block.settings as Record<string,string|number|null>).title=v}" />
                    <CmsRichTextModal v-if="['hero','card','call_to_action'].includes(block.type)" :key="block.id+'-description'" title="Edit description" :model-value="String((block.settings as Record<string,string|number|null>).description_html ?? descriptionHtml(String(setting(block,'description'))))" :can-use-asset-library="canUseAssetLibrary" @update:model-value="v=>{if(block)(block.settings as Record<string,string|number|null>).description_html=v}" />
                    <details v-if="['image','video','hero','card'].includes(block.type)" :open="['image','video'].includes(block.type)" class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Images &amp; media</summary><div class="mt-2 space-y-2">
                    <CmsImageField v-if="['image','hero','card'].includes(block.type)" :key="block.id" :model-value="String(setting(block,'src'))" :block-type="block.type" :can-use-asset-library="canUseAssetLibrary" @update:model-value="updateImage" :ai-alt="block.type==='image'" :ai-caption="block.type==='image'" @ai-alt="v=>{if(block?.type==='image')(block.settings as Record<string,string|number|null>).alt=v}" @ai-caption="v=>{if(block?.type==='image')(block.settings as Record<string,string|number|null>).caption=v}" />
                    <label v-if="['image','video','hero','card'].includes(block.type)" class="block text-sm">Media URL<input :value="setting(block,'src')" maxlength="2048" class="mt-1 w-full rounded border bg-background p-2" placeholder="/storage/image.png or https://…" @input="update('src',$event)" /></label>
                    <label v-if="block.type==='image'" class="block text-sm">Alternative text<input :value="setting(block,'alt')" maxlength="500" class="mt-1 w-full rounded border bg-background p-2" @input="update('alt',$event)" /></label>
                    <label v-if="['image','video'].includes(block.type)" class="block text-sm">Caption<input :value="setting(block,'caption')" maxlength="500" class="mt-1 w-full rounded border bg-background p-2" @input="update('caption',$event)" /></label>
                    <label v-if="block.type==='image'" class="block text-sm">Image width (%)<input type="number" min="10" max="100" :value="setting(block,'width')" class="mt-1 w-full rounded border bg-background p-2" @input="update('width',$event,true)" /></label>
                    </div></details>
                    <template v-if="block.type==='hero'">
                        <label class="block text-sm">Eyebrow<input :value="setting(block,'eyebrow')" maxlength="500" class="mt-1 w-full rounded border bg-background p-2" @input="update('eyebrow',$event)" /></label>
                    <AiAssistButton v-if="block.type==='hero'" :key="block.id+'-ai-eyebrow'" :context-key="block.id" :model-value="String(setting(block,'eyebrow'))" :field="'CMS hero eyebrow'" :max-length="500" single-line :allowed-actions="['generate','rewrite','proofread','shorten','expand']" :disabled="form.processing || publicationBusy" @update:model-value="v=>{if(block)(block.settings as Record<string,string|number|null>).eyebrow=v}" />
                        <label class="block text-sm">Marketplace search<select :value="Number(setting(block,'show_search'))||0" class="mt-1 w-full rounded border bg-background p-2" @change="update('show_search',$event,true)"><option :value="0">Hide</option><option :value="1">Show when Store is enabled</option></select></label>
                        <details class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Hero buttons</summary><div v-for="key in ['primary','secondary']" :key="key" class="mt-2 space-y-2">
                            <label class="block text-sm">{{ key }} label<input :value="setting(block,key+'_label')" maxlength="120" class="mt-1 w-full rounded border bg-background p-2" @input="update(key+'_label',$event)" /></label>
                            <AiAssistButton :key="block.id+'-ai-'+key" :context-key="block.id+'-'+key" :model-value="String(setting(block,key+'_label'))" :field="'CMS hero '+key+' button label'" :max-length="120" single-line :allowed-actions="['generate','rewrite','proofread','shorten']" :disabled="form.processing || publicationBusy" @update:model-value="v=>{if(block)(block.settings as Record<string,string|number|null>)[key+'_label']=v}" />
                            <label class="block text-sm">{{ key }} URL<input :value="setting(block,key+'_url')" maxlength="2048" class="mt-1 w-full rounded border bg-background p-2" @input="update(key+'_url',$event)" /></label>
                            <label class="block text-sm">Required feature<select :value="setting(block,key+'_feature')" class="mt-1 w-full rounded border bg-background p-2" @change="update(key+'_feature',$event)"><option value="">None</option><option value="store">Store</option><option value="blog">Blog</option></select></label>
                        </div></details>
                    </template>
                    <label v-if="block.type==='marketplace_search'" class="block text-sm">Search placeholder<input :value="setting(block,'placeholder')" maxlength="120" class="mt-1 w-full rounded border bg-background p-2" @input="update('placeholder',$event)" /></label>
                    <AiAssistButton v-if="block.type==='marketplace_search'" :key="block.id+'-ai-placeholder'" :context-key="block.id" :model-value="String(setting(block,'placeholder'))" :field="'CMS search placeholder'" :max-length="120" single-line :allowed-actions="['generate','rewrite','proofread','shorten','expand']" :disabled="form.processing || publicationBusy" @update:model-value="v=>{if(block)(block.settings as Record<string,string|number|null>).placeholder=v}" />
                    <label v-if="block.type==='advertisement'" class="block text-sm">Placement code<input :value="setting(block,'placement')" maxlength="100" class="mt-1 w-full rounded border bg-background p-2" @input="update('placement',$event)" /></label>
                    <label v-if="block.type==='hero'" class="block text-sm">Minimum height (px)<input type="number" min="120" max="800" :value="setting(block,'height')" class="mt-1 w-full rounded border bg-background p-2" @input="update('height',$event,true)" /></label>
                    <label v-if="['button','call_to_action'].includes(block.type)" class="block text-sm">Button label<input :value="setting(block,'label')" maxlength="120" class="mt-1 w-full rounded border bg-background p-2" @input="update('label',$event)" /></label>
                    <AiAssistButton v-if="['button','call_to_action'].includes(block.type)" :key="block.id+'-ai-label'" :context-key="block.id" :model-value="String(setting(block,'label'))" :field="'CMS call to action button label'" :max-length="120" single-line :allowed-actions="['generate','rewrite','proofread','shorten','expand']" :disabled="form.processing || publicationBusy" @update:model-value="v=>{if(block)(block.settings as Record<string,string|number|null>).label=v}" />
                    <label v-if="['button','call_to_action'].includes(block.type)" class="block text-sm">Destination URL<input :value="setting(block,'url')" maxlength="2048" class="mt-1 w-full rounded border bg-background p-2" @input="update('url',$event)" /></label>
                    <label v-if="block.type==='button'" class="block text-sm">Style<select :value="setting(block,'variant')" class="mt-1 w-full rounded border bg-background p-2" @change="update('variant',$event)"><option value="primary">Primary</option><option value="outline">Outline</option></select></label>
                    <label v-if="['heading','text','image','button','hero','card','call_to_action'].includes(block.type)" class="block text-sm">Alignment<select :value="setting(block,'align') || 'left'" class="mt-1 w-full rounded border bg-background p-2" @change="update('align',$event)"><option v-for="a in ['left','center','right']" :key="a" :value="a">{{ a }}</option></select></label>
                    <p v-if="block.type==='statistics'" class="text-sm text-muted-foreground">Statistics are calculated automatically from current website data. Use the design controls to customize their appearance.</p>
                    <p v-if="block.type==='divider'" class="text-sm text-muted-foreground">This block displays a horizontal divider. Use the design controls below to customize its appearance.</p>
                </template>
                </div></details>
                <details v-if="section && designScope!=='Block'" :key="`layout-${section.id}-${designScope}`" class="rounded-lg border p-3" open><summary class="cursor-pointer font-semibold">{{ designScope === 'Column' ? 'Column layout' : 'Section layout' }}</summary><div class="mt-3 space-y-3">
                <template v-if="section">
                    <p class="text-sm font-medium">Column widths (%)</p>
                    <div v-for="(c,i) in section.columns" :key="c.id" class="space-y-2 rounded border p-2" :class="selectedColumn===c.id?'border-primary':''">
                        <label class="flex items-center justify-between gap-2 text-sm"><span>Column {{ i+1 }} · {{ c.blocks.length }} blocks</span><input v-model.number="c.width" type="number" min="1" max="100" class="w-16 rounded border bg-background p-1" /></label>
                        <div class="flex flex-wrap gap-1">
                            <Button type="button" size="sm" variant="outline" :disabled="i===0" @click="moveColumn(section,c,-1)">← Left</Button>
                            <Button type="button" size="sm" variant="outline" :disabled="i===section.columns.length-1" @click="moveColumn(section,c,1)">Right →</Button>
                            <Button type="button" size="sm" variant="outline" :disabled="section.columns.length>=maxColumns || count+c.blocks.length>500" @click="duplicateColumn(section,c)">Duplicate</Button>
                            <Button type="button" size="sm" variant="outline" :disabled="section.columns.length<=1" @click="removeColumn(section,c)">Remove</Button>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button type="button" variant="outline" :disabled="section.columns.length>=maxColumns" @click="addColumn(section)">+ Add column</Button>
                        <Button type="button" variant="outline" @click="evenColumnWidths(section)">Distribute {{ device }} widths evenly</Button>
                    </div>
                    <p class="text-xs text-muted-foreground">{{ section.columns.length }}/{{ maxColumns }} columns. Adding, duplicating or removing adjusts base and custom device widths. Moving preserves the widths attached to each column.</p>
                    <p class="text-xs text-muted-foreground">Base widths must total 100%.</p>
                    <template v-if="device !== 'desktop'">
                        <label class="block text-sm">{{ device }} column layout<select :value="section.responsive?.[device]?.columns ?? ''" class="mt-1 w-full rounded border bg-background p-2" @change="setColumnMode"><option value="">Default ({{ device === 'mobile' ? 'stack' : 'row' }})</option><option value="row">Side by side</option><option value="stack">Stack vertically</option></select></label>
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" :checked="!!deviceWidths" @change="setDeviceWidths(($event.target as HTMLInputElement).checked)" /> Custom {{ device }} column widths</label>
                        <label v-for="(width,i) in deviceWidths ?? []" :key="i" class="flex items-center justify-between gap-2 text-sm">Column {{ i+1 }}<input :value="width" type="number" min="1" max="100" class="w-20 rounded border bg-background p-1" @input="updateDeviceWidth(i,$event)" /></label>
                        <p v-if="deviceWidths" class="text-xs text-muted-foreground">Custom widths apply to side-by-side layouts and must total 100%.</p>
                    </template>
                </template>
                <p v-if="!validWidths" class="text-sm text-destructive">Correct base and device column widths before saving.</p>
                </div></details>
                <details v-show="!!designTarget" class="rounded-lg border p-3" open><summary class="cursor-pointer font-semibold">Design &amp; appearance</summary><div class="mt-3 space-y-3">
                <details v-if="designTarget" class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Device visibility &amp; overrides</summary><div class="mt-2 space-y-2">
                    <p class="text-sm font-medium capitalize">Editing {{ device }} design</p>
                    <p class="text-xs text-muted-foreground">{{ device === 'desktop' ? 'Base styles apply to all devices unless overridden.' : 'Inherited desktop values are displayed until you customize them.' }}</p>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" :checked="!!currentOverride?.hidden" @change="setHidden(($event.target as HTMLInputElement).checked)" /> Hide on {{ device }}</label>
                    <button type="button" class="text-xs underline" @click="resetDevice">{{ device === 'desktop' ? 'Reset desktop visibility' : designTarget.style_preset_id ? 'Reset device layout and visibility' : 'Reset device overrides' }}</button>
                </div></details>
                <p v-if="designTarget?.style_preset_id" class="rounded border p-2 text-xs text-muted-foreground">Design is linked to a shared style. Use the element’s folder menu to manage saved styles to update all linked elements, or detach to customize only this element.</p>
                <CmsStylePanel v-if="designTarget && !designTarget.style_preset_id" :key="designTarget.id + designScope + device" :scope="designScope" :model-value="editingStyle" :inherited-style="device === 'desktop' ? undefined : designTarget.style" :can-use-asset-library="canUseAssetLibrary" @update:model-value="updateDesign" />
                </div></details>
                <details v-if="block && column && designScope==='Block'" :key="`actions-${block.id}`" class="rounded-lg border p-3"><summary class="cursor-pointer font-semibold">Block actions</summary><div class="mt-3 space-y-3">
                    <label class="block text-sm">Move to another column<select v-model="destination" class="mt-1 w-full rounded border bg-background p-2"><option value="">Choose column</option><template v-for="s in form.layout.sections.filter(s=>!s.shared_section_id)" :key="s.id"><option v-for="c in s.columns.filter(c=>c.id!==selectedColumn)" :key="c.id" :value="c.id" :disabled="c.blocks.length>=50">Section {{ form.layout.sections.indexOf(s)+1 }} · Column {{ s.columns.indexOf(c)+1 }}</option></template></select></label>
                    <Button variant="outline" :disabled="!destination || destination===selectedColumn" @click="moveToColumn">Move block</Button>
                </div></details>
                <p v-if="!validWidths && designScope==='Block'" class="text-sm text-destructive">Correct base and device column widths in Section or Column layout before saving.</p>
                </template>
            </aside>
        </div>
        <details class="rounded border p-4">
            <summary class="cursor-pointer font-medium">Revision history ({{ publication.history.length }})</summary>
            <div v-for="r in publication.history" :key="r.id" class="flex flex-wrap items-center gap-3 border-b py-3 text-sm">
                <span class="font-medium">Revision {{ r.revision }} · {{ r.state }}</span>
                <span v-if="r.id===publication.published?.id && publication.live" class="font-medium">Live</span>
                <span v-if="r.id===form.expected_draft_id">Current draft</span>
                <span class="text-muted-foreground">{{ r.author ?? 'Unknown author' }} · {{ new Date(r.created_at).toLocaleString() }}</span>
                <a :href="`${path}/preview?revision=${r.id}`" target="_blank" rel="noopener" class="underline">Preview ↗</a>
                <Button variant="outline" size="sm" :disabled="form.isDirty || form.processing || publicationBusy || r.id===form.expected_draft_id" @click="askPublication('restore',r.id)">Restore as draft</Button>
            </div>
            <p v-if="!publication.history.length" class="text-sm text-muted-foreground">No saved revisions yet.</p>
        </details>
        <ConfirmActionDialog v-model:open="leaveOpen" title="Leave Page Builder?" description="Unsaved layout changes will be lost. Your last saved draft and published page will remain unchanged." confirm-label="Discard changes and leave" destructive @confirm="leaveBuilder" />
        <ConfirmActionDialog v-model:open="publishOpen" :title="publishAction==='restore'?'Restore revision?':publishAction==='publish'?'Publish saved draft?':'Unpublish page?'" :description="publishAction==='restore'?'Creates a new working draft; the live page is unchanged.':publishAction==='publish'?'Makes the saved CMS layout publicly available. If this is the active homepage, the root URL will also update.':'Removes this page from public availability without deleting its revisions.'" :confirm-label="publishAction==='restore'?'Restore draft':publishAction==='publish'?'Publish':'Unpublish'" :destructive="publishAction==='unpublish'" :loading="publicationBusy" @confirm="executePublication" />
        <ConfirmActionDialog v-model:open="removeOpen" :title="removal?.title??'Remove?'" :description="removal?.description ?? (removal?.title==='Detach shared section?'?'This retains the current content and design but stops future shared updates after you save and publish.':'This removes the content from your working layout only. Save the draft to keep the change.')" :confirm-label="removal?.title==='Detach shared section?'?'Detach':'Remove'" :destructive="removal?.title!=='Detach shared section?'" @confirm="confirmRemove" />
    </div>
</template>
