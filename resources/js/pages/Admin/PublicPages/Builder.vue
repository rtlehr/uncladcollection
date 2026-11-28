<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
import CmsDynamicBlock, { type DynamicItem } from '@/components/admin/cms/CmsDynamicBlock.vue';
import CmsStandardBlock from '@/components/admin/cms/CmsStandardBlock.vue';
import CmsImageField from '@/components/admin/cms/CmsImageField.vue';
import CmsRichText from '@/components/admin/cms/CmsRichText.vue';
import CmsTemplates from '@/components/admin/cms/CmsTemplates.vue';
import CmsStylePresets from '@/components/admin/cms/CmsStylePresets.vue';
import CmsStylePanel from '@/components/admin/cms/CmsStylePanel.vue';
import { cmsLayoutAlignment, cmsStyle, effectiveCmsStyle, cmsHidden, cmsColumns, type CmsStyle, type CmsDevice, type CmsDesignNode, type CmsDeviceOverride } from '@/lib/cmsStyle';
import { Button } from '@/components/ui/button';

type Block = CmsDesignNode & { id: string; type: string; settings: Record<string, string | number | null> | [] };
type Column = CmsDesignNode & { id: string; width: number; blocks: Block[] };
type Section = CmsDesignNode & { id: string; columns: Column[] };
type Layout = { schema_version: number; sections: Section[] };
type Definition = { label: string; category: string; available: boolean };
const props = defineProps<{ publicPage: { title: string; slug: string; page_type: string }; draft: { id: number; revision: number; layout: Layout } | null; catalog: Record<string, Definition>; dynamicContent: Record<string, DynamicItem[]>; canUseAssetLibrary: boolean }>();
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
function applyPresetDesign(value: {desktop:CmsStyle;tablet:CmsStyle;mobile:CmsStyle}) {
    const target=designTarget.value;
    if(!target)return;
    target.style={...value.desktop};
    target.responsive={...target.responsive,tablet:{...target.responsive?.tablet,style:{...value.tablet}},mobile:{...target.responsive?.mobile,style:{...value.mobile}}};
}
function updateOverride(target: CmsDesignNode, patch: Partial<CmsDeviceOverride>) {
    target.responsive = { ...target.responsive, [device.value]: { ...target.responsive?.[device.value], ...patch } };
}
function updateDesign(value: CmsStyle) {
    if (!designTarget.value) return;
    if (device.value === 'desktop') designTarget.value.style = value;
    else updateOverride(designTarget.value, {style:value});
}
function setHidden(value:boolean) { if (designTarget.value) updateOverride(designTarget.value,{hidden:value}); }
function resetDevice() {
    if (!designTarget.value?.responsive) return;
    const next = {...designTarget.value.responsive}; delete next[device.value]; designTarget.value.responsive = next;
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

const validWidths = computed(() => form.layout.sections.every(s => s.columns.every(c => Number.isInteger(c.width) && c.width >= 1 && c.width <= 100) && s.columns.reduce((sum,c) => sum+c.width,0) === 100 && devices.every(d => { const w=s.responsive?.[d]?.widths; return !w || (w.length===s.columns.length && w.every(n=>Number.isInteger(n)&&n>=1&&n<=100) && w.reduce((a,b)=>a+b,0)===100); })));
const destination = ref('');
function moveToColumn() { const source=column.value; const b=block.value; const target=columns.value.find(c=>c.id===destination.value); if(!source||!b||!target||source.id===target.id||target.blocks.length>=50)return; source.blocks=source.blocks.filter(x=>x.id!==b.id); target.blocks.push(b); select(target,b); destination.value=''; }
const count = computed(() => columns.value.reduce((n, c) => n + c.blocks.length, 0));
const groups = computed(() => [...new Set(Object.values(props.catalog).map(d => d.category))]);
const path = `/admin/public-pages/${props.publicPage.slug}/builder`;
const savedRevision = ref(props.draft?.revision ?? null);
const patterns = [[100], [50,50], [34,33,33], [25,25,25,25], [33,67], [67,33]];
const pattern = ref(0);
function id() { return crypto.randomUUID(); }
function select(c: Column, b?: Block) { destination.value = ''; selectedColumn.value = c.id; selectedBlock.value = b?.id ?? null; designScope.value = b ? 'Block' : 'Column'; }
function applyTemplate(value: Layout, scope: 'page'|'section') {
    const sections = clone(value.sections);
    for (const s of sections) { s.id=id(); for(const c of s.columns){c.id=id();for(const b of c.blocks)b.id=id();} }
    const next=scope==='page'?sections:[...form.layout.sections,...sections];
    if(next.length>50 || next.reduce((n,s)=>n+s.columns.reduce((m,c)=>m+c.blocks.length,0),0)>500) return;
    form.layout.sections=next;
    selectedColumn.value=null; selectedBlock.value=null; designScope.value='Section';
    if(sections[0]?.columns[0])select(sections[0].columns[0]);
}
function addSection() {
    if (form.layout.sections.length >= 50) return;
    const section = { id: id(), columns: patterns[pattern.value].map(width => ({ id: id(), width, blocks: [] as Block[] })) };
    form.layout.sections.push(section); select(section.columns[0]);
}
function addBlock(type: string) {
    if (!column.value || !props.catalog[type]?.available || count.value >= 500 || column.value.blocks.length >= 50) return;
    const defaults: Record<string, Block['settings']> = { heading: {text:'New heading',level:2,align:'left'}, text:{text:'Enter your text here.',align:'left'}, spacer:{height:32}, divider:[], rich_text:{html:'<p>Enter your text here.</p>'}, image:{src:'',alt:'',caption:'',width:100,align:'center'}, button:{label:'Learn more',url:'/',variant:'primary',align:'center'}, video:{src:'',caption:''}, hero:{title:'Welcome',description:'',src:'',height:320,align:'center'}, card:{title:'New card',description:'',src:'',align:'left'}, call_to_action:{title:'Learn more',description:'',label:'Get started',url:'/',align:'center'}, featured_products:{limit:6}, featured_collections:{limit:6}, latest_articles:{limit:3} };
    if (!(type in defaults)) return;
    const b = { id: id(), type, settings: clone(defaults[type]) }; column.value.blocks.push(b); selectedBlock.value = b.id; designScope.value = 'Block';
}
function move<T>(items: T[], index: number, offset: number) { const to = index + offset; if (to < 0 || to >= items.length) return; const item = items.splice(index,1)[0]; items.splice(to,0,item); }
function duplicate(b: Block) { if (!column.value || count.value >= 500 || column.value.blocks.length >= 50) return; const copy = {...clone(b),id:id()}; column.value.blocks.splice(column.value.blocks.indexOf(b)+1,0,copy); selectedBlock.value=copy.id; }
const removal = ref<{ title: string; action: () => void } | null>(null);
const removeOpen = ref(false);
function removeSection(s: Section) { removal.value = {title:'Remove section?', action:()=>{form.layout.sections=form.layout.sections.filter(x=>x.id!==s.id); if(s.columns.some(c=>c.id===selectedColumn.value)){selectedColumn.value=null;selectedBlock.value=null;}}}; removeOpen.value=true; }
function removeBlock(c: Column,b: Block) { removal.value={title:'Remove block?',action:()=>{c.blocks=c.blocks.filter(x=>x.id!==b.id);if(selectedBlock.value===b.id)selectedBlock.value=null;}};removeOpen.value=true; }
function confirmRemove(){removal.value?.action();removeOpen.value=false;removal.value=null;}
function setting(b: Block, key: string) { return (b.settings as Record<string,string|number|null>)[key] ?? ''; }
function updateRichText(value: string) { if (block.value?.type === 'rich_text') (block.value.settings as Record<string,string|number|null>).html = value; }
function updateImage(value: string) { if (block.value && ['image','hero','card'].includes(block.value.type)) (block.value.settings as Record<string,string|number|null>).src = value; }
const standardTypes = ['rich_text','image','button','video','hero','card','call_to_action'];
function update(key: string, event: Event, numeric=false) { if(!block.value)return; const val=(event.target as HTMLInputElement).value; (block.value.settings as Record<string,string|number|null>)[key]=numeric?Number(val):val; }
function save(){form.put(path,{preserveScroll:true,onSuccess:(page)=>{const draft=page.props.draft as typeof props.draft;if(draft){form.expected_draft_id=draft.id;form.layout=clone(draft.layout);savedRevision.value=draft.revision;form.defaults();}}});}
</script>

<template>
    <Head :title="`Page Builder – ${publicPage.title}`" />
    <div class="space-y-4 p-4 lg:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><Link href="/admin/public-pages" class="text-sm underline">Back to Public Pages</Link><h1 class="text-2xl font-semibold">Page Builder: {{ publicPage.title }}</h1><p class="text-sm text-muted-foreground">{{ savedRevision ? `Draft revision ${savedRevision}` : 'New layout' }} · {{ form.isDirty ? 'Unsaved changes' : 'No unsaved changes' }}</p></div>
            <Button :disabled="form.processing || !form.isDirty || !validWidths" @click="save">{{ form.processing ? 'Saving…' : 'Save draft' }}</Button>
        </div>
        <p class="rounded-lg border bg-muted/30 p-3 text-sm">Experimental draft editor. Saving does not change your live page, existing page content or homepage. Dynamic blocks show current public content when available.</p>
        <div v-if="Object.keys(form.errors).length" role="alert" class="rounded-md border border-destructive p-3 text-sm text-destructive"><p v-for="(error,key) in form.errors" :key="key">{{ key }}: {{ error }}</p></div>
        <div class="grid gap-4 xl:grid-cols-[210px_minmax(0,1fr)_260px]" :class="{'pointer-events-none opacity-70':form.processing}">
            <aside class="space-y-4 rounded-lg border p-3">
                <h2 class="font-semibold">Layout &amp; blocks</h2>
                <CmsTemplates :layout="form.layout" :section="section" :valid="validWidths" @apply="applyTemplate" />
                <label class="block text-sm">Section layout<select v-model.number="pattern" class="mt-1 w-full rounded border bg-background p-2"><option v-for="(p,i) in patterns" :key="i" :value="i">{{ p.join(' / ') }}%</option></select></label>
                <Button class="w-full" variant="outline" :disabled="form.layout.sections.length>=50" @click="addSection">Add section</Button>
                <p class="text-xs text-muted-foreground">Select a column to add blocks. {{ count }}/500 blocks.</p>
                <div v-for="group in groups" :key="group" class="space-y-2"><h3 class="text-sm font-medium capitalize">{{ group }}</h3><template v-for="(definition,type) in catalog" :key="type"><Button v-if="definition.category===group" variant="outline" class="w-full justify-start" :disabled="!column || !definition.available || count>=500 || column.blocks.length>=50" @click="addBlock(type)">{{ definition.label }}{{ definition.available ? '' : ' (off)' }}</Button></template></div>
            </aside>
            <main class="min-w-0 space-y-3 rounded-lg border bg-muted/20 p-3">
                <div class="flex flex-wrap justify-center gap-1"><Button v-for="d in devices" :key="d" size="sm" :variant="device===d?'default':'outline'" @click="device=d">{{ d }}</Button></div>
                <label class="flex items-center justify-center gap-2 text-xs"><input v-model="showHidden" type="checkbox" /> Show hidden elements for editing</label>
                <div class="mx-auto space-y-3" :style="{maxWidth:device==='mobile'?'375px':device==='tablet'?'768px':'100%'}">
                    <p v-if="!form.layout.sections.length" class="rounded-lg border border-dashed p-8 text-center text-muted-foreground">Add your first section to start designing.</p>
                    <section v-for="(s,si) in form.layout.sections" :key="s.id" v-show="visible(s)" class="space-y-2 rounded-lg border bg-background p-2" :class="hidden(s)?'border-dashed':''">
                        <div class="flex flex-wrap items-center justify-between gap-1"><span class="text-xs font-medium">Section {{ si+1 }} <span v-if="hidden(s)" class="text-muted-foreground">· Hidden on {{ device }}</span></span><div class="flex gap-1"><Button size="sm" variant="ghost" :disabled="si===0" @click="move(form.layout.sections,si,-1)">↑</Button><Button size="sm" variant="ghost" :disabled="si===form.layout.sections.length-1" @click="move(form.layout.sections,si,1)">↓</Button><Button size="sm" variant="ghost" @click="removeSection(s)">Remove</Button></div></div>
                        <div :style="cmsStyle(resolvedStyle(s))"><div class="grid gap-2" :style="{gap: resolvedStyle(s).gap === undefined ? undefined : `${resolvedStyle(s).gap}px`, gridTemplateColumns:gridColumns(s), minHeight: resolvedStyle(s).minHeight === undefined ? undefined : 'inherit', ...cmsLayoutAlignment(resolvedStyle(s),'section')}">
                            <div v-for="c in s.columns" :key="c.id" v-show="visible(c)" class="min-w-0 space-y-2 rounded border border-dashed p-2" :class="selectedColumn===c.id?'border-primary ring-1 ring-primary':''">
                                <button type="button" class="w-full text-left text-xs text-muted-foreground" @click="select(c)">Select column · {{ c.width }}% <span v-if="hidden(c)">· Hidden on {{ device }}</span></button>
                                <div class="flex flex-col gap-2" :style="{...cmsStyle(resolvedStyle(c)), ...cmsLayoutAlignment(resolvedStyle(c),'column')}"><div v-for="(b,bi) in c.blocks" :key="b.id" v-show="visible(b)" class="space-y-1 rounded border p-2" :class="selectedBlock===b.id?'ring-2 ring-primary':''">
                                    <button type="button" class="w-full text-left text-xs font-medium" @click="select(c,b)">{{ catalog[b.type]?.label ?? b.type }} <span v-if="hidden(b)" class="text-muted-foreground">· Hidden on {{ device }}</span></button>
                                    <div class="cms-preview-content" :style="{...cmsStyle(resolvedStyle(b)), ...(resolvedStyle(b).horizontalAlign || resolvedStyle(b).verticalAlign ? {display:'flex',flexDirection:'column', ...cmsLayoutAlignment(resolvedStyle(b),'block')} : {})}"><p v-if="!catalog[b.type]?.available" class="text-xs text-muted-foreground">Feature unavailable — saved configuration retained.</p>
                                    <component v-else-if="b.type==='heading'" :is="`h${setting(b,'level')}`" class="break-words font-semibold" :style="{textAlign: String(resolvedStyle(b).textAlign || setting(b,'align') || 'left') as 'left' | 'center' | 'right',fontSize: resolvedStyle(b).fontSize ? `${resolvedStyle(b).fontSize}px` : `${Math.max(14,34-Number(setting(b,'level'))*4)}px`,fontWeight: resolvedStyle(b).fontWeight === undefined ? undefined : Number(resolvedStyle(b).fontWeight)}">{{ setting(b,'text') }}</component>
                                    <p v-else-if="b.type==='text'" class="whitespace-pre-wrap break-words text-sm" :style="{textAlign: String(resolvedStyle(b).textAlign || setting(b,'align') || 'left') as 'left' | 'center' | 'right',fontSize: resolvedStyle(b).fontSize ? `${resolvedStyle(b).fontSize}px` : undefined,fontWeight: resolvedStyle(b).fontWeight === undefined ? undefined : Number(resolvedStyle(b).fontWeight)}">{{ setting(b,'text') }}</p>
                                    <div v-else-if="b.type==='spacer'" class="bg-muted/30" :style="{height:`${setting(b,'height')}px`}" />
                                    <hr v-else-if="b.type==='divider'" />
                                    <CmsStandardBlock v-else-if="standardTypes.includes(b.type)" :type="b.type" :settings="b.settings as Record<string,string|number|null>" />
                                    <CmsDynamicBlock v-else-if="catalog[b.type]?.category==='dynamic'" :items="dynamicContent[b.type] ?? []" :limit="Number(setting(b,'limit'))" :device="device" />
                                    </div><div class="flex flex-wrap gap-1"><Button size="sm" variant="ghost" :disabled="bi===0" @click="move(c.blocks,bi,-1)">↑</Button><Button size="sm" variant="ghost" :disabled="bi===c.blocks.length-1" @click="move(c.blocks,bi,1)">↓</Button><Button size="sm" variant="ghost" @click="removeBlock(c,b)">Remove</Button></div>
                                </div>
                                <p v-if="!c.blocks.length" class="py-5 text-center text-xs text-muted-foreground">Empty column</p></div>
                            </div>
                        </div></div>
                    </section>
                </div>
            </main>
            <aside class="space-y-3 rounded-lg border p-3">
                <details class="rounded-lg border p-3" open><summary class="cursor-pointer font-semibold">Layout settings</summary><div class="mt-3 space-y-3">
                <template v-if="section">
                    <p class="text-sm font-medium">Column widths (%)</p>
                    <label v-for="(c,i) in section.columns" :key="c.id" class="flex items-center justify-between gap-2 text-sm">Column {{ i+1 }}<input v-model.number="c.width" type="number" min="1" max="100" class="w-20 rounded border bg-background p-1" /></label>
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
                <details class="rounded-lg border p-3" open><summary class="cursor-pointer font-semibold">Design settings</summary><div class="mt-3 space-y-3">
                <label class="block text-sm">Edit design for<select v-model="designScope" class="mt-1 w-full rounded border bg-background p-2"><option value="Section" :disabled="!section">Section</option><option value="Column" :disabled="!column">Column</option><option value="Block" :disabled="!block">Block</option></select></label>
                <div v-if="designTarget" class="space-y-2 rounded border p-2">
                    <p class="text-sm font-medium capitalize">Editing {{ device }} design</p>
                    <p class="text-xs text-muted-foreground">{{ device === 'desktop' ? 'Base styles apply to all devices unless overridden.' : 'Inherited desktop values are displayed until you customize them.' }}</p>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" :checked="!!currentOverride?.hidden" @change="setHidden(($event.target as HTMLInputElement).checked)" /> Hide on {{ device }}</label>
                    <button type="button" class="text-xs underline" @click="resetDevice">{{ device === 'desktop' ? 'Reset desktop visibility' : 'Reset device overrides' }}</button>
                </div>
                <CmsStylePresets v-show="!!designTarget" :scope="designScope" :design="presetDesign" @apply="applyPresetDesign" />
                <CmsStylePanel v-if="designTarget" :key="designTarget.id + designScope + device" :scope="designScope" :model-value="editingStyle" :inherited-style="device === 'desktop' ? undefined : designTarget.style" :can-use-asset-library="canUseAssetLibrary" @update:model-value="updateDesign" />
                </div></details>
                <details class="rounded-lg border p-3"><summary class="cursor-pointer font-semibold">Block settings</summary><div class="mt-3 space-y-3">
                <template v-if="block">
                    <p class="text-sm font-medium">{{ catalog[block.type]?.label }}</p>
                    <label v-if="['heading','text'].includes(block.type)" class="block text-sm">Text<textarea :value="setting(block,'text')" rows="5" :maxlength="block.type==='heading'?500:20000" class="mt-1 w-full rounded border bg-background p-2" @input="update('text',$event)" /></label>
                    <label v-if="block.type==='heading'" class="block text-sm">Heading level<select :value="setting(block,'level')" class="mt-1 w-full rounded border bg-background p-2" @change="update('level',$event,true)"><option v-for="n in 6" :key="n" :value="n">H{{ n }}</option></select></label>
                    <label v-if="block.type==='spacer'" class="block text-sm">Height (px)<input type="number" min="0" max="400" :value="setting(block,'height')" class="mt-1 w-full rounded border bg-background p-2" @input="update('height',$event,true)" /></label>
                    <label v-if="catalog[block.type]?.category==='dynamic'" class="block text-sm">Item limit<input type="number" min="1" max="24" :value="setting(block,'limit')" class="mt-1 w-full rounded border bg-background p-2" @input="update('limit',$event,true)" /></label>
                    <CmsRichText v-if="block.type==='rich_text'" :key="block.id" :model-value="String(setting(block,'html'))" @update:model-value="updateRichText" />
                    <label v-if="['hero','card','call_to_action'].includes(block.type)" class="block text-sm">Title<input :value="setting(block,'title')" maxlength="500" class="mt-1 w-full rounded border bg-background p-2" @input="update('title',$event)" /></label>
                    <label v-if="['hero','card','call_to_action'].includes(block.type)" class="block text-sm">Description<textarea :value="setting(block,'description')" maxlength="2000" rows="4" class="mt-1 w-full rounded border bg-background p-2" @input="update('description',$event)" /></label>
                    <details v-if="['image','video','hero','card'].includes(block.type)" class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Images &amp; media</summary><div class="mt-2 space-y-2">
                    <label v-if="['image','video','hero','card'].includes(block.type)" class="block text-sm">Media URL<input :value="setting(block,'src')" maxlength="2048" class="mt-1 w-full rounded border bg-background p-2" placeholder="/storage/image.png or https://…" @input="update('src',$event)" /></label>
                    <CmsImageField v-if="['image','hero','card'].includes(block.type)" :key="block.id" :model-value="String(setting(block,'src'))" :block-type="block.type" :can-use-asset-library="canUseAssetLibrary" @update:model-value="updateImage" />
                    <label v-if="block.type==='image'" class="block text-sm">Alternative text<input :value="setting(block,'alt')" maxlength="500" class="mt-1 w-full rounded border bg-background p-2" @input="update('alt',$event)" /></label>
                    <label v-if="['image','video'].includes(block.type)" class="block text-sm">Caption<input :value="setting(block,'caption')" maxlength="500" class="mt-1 w-full rounded border bg-background p-2" @input="update('caption',$event)" /></label>
                    <label v-if="block.type==='image'" class="block text-sm">Image width (%)<input type="number" min="10" max="100" :value="setting(block,'width')" class="mt-1 w-full rounded border bg-background p-2" @input="update('width',$event,true)" /></label>
                    </div></details>
                    <label v-if="block.type==='hero'" class="block text-sm">Minimum height (px)<input type="number" min="120" max="800" :value="setting(block,'height')" class="mt-1 w-full rounded border bg-background p-2" @input="update('height',$event,true)" /></label>
                    <label v-if="['button','call_to_action'].includes(block.type)" class="block text-sm">Button label<input :value="setting(block,'label')" maxlength="120" class="mt-1 w-full rounded border bg-background p-2" @input="update('label',$event)" /></label>
                    <label v-if="['button','call_to_action'].includes(block.type)" class="block text-sm">Destination URL<input :value="setting(block,'url')" maxlength="2048" class="mt-1 w-full rounded border bg-background p-2" @input="update('url',$event)" /></label>
                    <label v-if="block.type==='button'" class="block text-sm">Style<select :value="setting(block,'variant')" class="mt-1 w-full rounded border bg-background p-2" @change="update('variant',$event)"><option value="primary">Primary</option><option value="outline">Outline</option></select></label>
                    <label v-if="['heading','text','image','button','hero','card','call_to_action'].includes(block.type)" class="block text-sm">Alignment<select :value="setting(block,'align') || 'left'" class="mt-1 w-full rounded border bg-background p-2" @change="update('align',$event)"><option v-for="a in ['left','center','right']" :key="a" :value="a">{{ a }}</option></select></label>
                    <label class="block text-sm">Move to another column<select v-model="destination" class="mt-1 w-full rounded border bg-background p-2"><option value="">Choose column</option><template v-for="(s,si) in form.layout.sections" :key="s.id"><option v-for="c in s.columns.filter(c=>c.id!==selectedColumn)" :key="c.id" :value="c.id" :disabled="c.blocks.length>=50">Section {{ si+1 }} · Column {{ s.columns.indexOf(c)+1 }}</option></template></select></label>
                    <Button variant="outline" :disabled="!destination || destination===selectedColumn" @click="moveToColumn">Move block</Button>
                    <Button variant="outline" :disabled="!catalog[block.type]?.available || count>=500 || (column?.blocks.length??0)>=50" @click="duplicate(block)">Duplicate block</Button>
                </template>
                <p v-else class="text-sm text-muted-foreground">Select a block to edit its settings.</p>
                </div></details>
            </aside>
        </div>
        <ConfirmActionDialog v-model:open="removeOpen" :title="removal?.title??'Remove?'" description="This removes the content from your working layout only. Save the draft to keep the change." confirm-label="Remove" destructive @confirm="confirmRemove" />
    </div>
</template>
