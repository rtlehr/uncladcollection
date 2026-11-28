<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { Globe, FileText, AlertCircle, Menu, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
import CmsNavigationMenu from '@/components/Public/CmsNavigationMenu.vue';
import { resolveNavigationAppearance, navigationDefaults } from '@/lib/cmsNavigationAppearance';
import type { NavigationAppearance, NavigationDeviceStyle } from '@/types/cmsNavigation';
type Item={id:string;parent:string|null;label:string;kind:string;target:string;feature:string|null;audience:string;permission:string|null;device:string;new_tab:boolean;icon?:string|null};
type Page={id:number;title:string;status:string;live:boolean;draft_id:number|null;published_id:number|null;can_publish:boolean;can_unpublish:boolean;homepage:boolean};
const props=defineProps<{draft:Item[];published:boolean;active:boolean;revision:number;hasChanges:boolean;pages:Page[];features:string[];destinations:Record<string,string>;canPublish:boolean;appearance?:NavigationAppearance;icons?:string[]}>();
function appearanceCopy(): NavigationAppearance { return { desktop:{...props.appearance?.desktop}, mobile:{...props.appearance?.mobile} }; }
const form=useForm({appearance:appearanceCopy(),items:JSON.parse(JSON.stringify(props.draft)) as Item[],revision:props.revision,action:'save'});
const appearanceDevice=ref<'desktop'|'mobile'>('desktop');
const appearanceStyle=computed(()=>form.appearance[appearanceDevice.value]??{});
const effectiveStyle=computed(()=>resolveNavigationAppearance(form.appearance, appearanceDevice.value==='mobile'));
const previewOpen=ref(true);
const page=usePage();
const site=computed(()=>(page.props.site??{}) as {name?:string;logo_url?:string;logo_dark_url?:string;logo_light_url?:string});
const inherited=(key:keyof NavigationDeviceStyle)=>appearanceDevice.value==='mobile' && form.appearance.desktop?.[key]!=null && appearanceStyle.value[key]==null;
function fieldPlaceholder(key:keyof NavigationDeviceStyle){
    const value=effectiveStyle.value[key]??navigationDefaults(appearanceDevice.value==='mobile')[key];
    return value==null?'Theme default':`${value}${inherited(key)?' (inherited)':' (default)'}`;
}
function swatch(key:keyof NavigationDeviceStyle){const value=effectiveStyle.value[key];return typeof value==='string'&&/^#[0-9a-f]{6}$/i.test(value)?value:'#000000';}

const colorFields: {key:keyof NavigationDeviceStyle;label:string}[]=[{key:'text_color',label:'Text color'},{key:'background_color',label:'Menu background'},{key:'hover_color',label:'Hover text'},{key:'hover_background',label:'Hover background'},{key:'dropdown_color',label:'Dropdown text'},{key:'dropdown_background',label:'Dropdown background'}];
const numberFields: {key:keyof NavigationDeviceStyle;label:string;min:number;max:number}[]=[{key:'font_size',label:'Font size (px)',min:10,max:24},{key:'gap',label:'Item gap (px)',min:0,max:40},{key:'padding_x',label:'Horizontal padding (px)',min:0,max:24},{key:'padding_y',label:'Vertical padding (px)',min:4,max:24},{key:'radius',label:'Corner radius (px)',min:0,max:24}];
function setAppearance(key:keyof NavigationDeviceStyle,value:string|number|null){form.appearance[appearanceDevice.value]={...appearanceStyle.value,[key]:value};}
function resetAppearance(){form.appearance[appearanceDevice.value]={};}
const pending=ref(''); const confirmOpen=ref(false); const mobile=ref(false);
const groups=computed(()=>form.items.filter(i=>i.kind==='group'&&!i.parent));
const selected=ref<string|null>(null);
const item=computed(()=>form.items.find(i=>i.id===selected.value));
const drag=ref<string|null>(null);
function add(){const id=crypto.randomUUID();form.items.push({id,parent:null,label:'New link',kind:'builtin',target:'home',feature:null,audience:'all',permission:null,device:'all',new_tab:false,icon:null});selected.value=id;}
function duplicate(){if(!item.value||form.items.length>=100)return;const copy={...item.value,id:crypto.randomUUID(),label:item.value.label+' copy'};form.items.push(copy);selected.value=copy.id;}
function move(id:string,delta:number){const i=form.items.findIndex(x=>x.id===id);const j=i+delta;if(j<0||j>=form.items.length)return;[form.items[i],form.items[j]]=[form.items[j],form.items[i]];}
function drop(id:string){const i=form.items.findIndex(x=>x.id===drag.value),j=form.items.findIndex(x=>x.id===id);if(i>=0&&j>=0&&i!==j){const [x]=form.items.splice(i,1);form.items.splice(j,0,x);}drag.value=null;}
function changeKind(){if(!item.value)return;const i=item.value;i.target=i.kind==='builtin'?'home':'';if(i.kind==='group')i.parent=null;else form.items.forEach(x=>{if(x.parent===i.id)x.parent=null;});}
function ask(action:string){pending.value=action;confirmOpen.value=true;}
function submit(action:string){form.action=action;form.put('/admin/navigation',{preserveScroll:true,preserveState:true,onSuccess:()=>{form.items=JSON.parse(JSON.stringify(props.draft));form.appearance=appearanceCopy();form.revision=props.revision;form.action='save';form.defaults();if(!form.items.some(i=>i.id===selected.value))selected.value=null;},onFinish:()=>{form.action='save';confirmOpen.value=false;}});}
function confirm(){if(pending.value==='remove'){const id=selected.value;form.items=form.items.filter(x=>x.id!==id);form.items.forEach(x=>{if(x.parent===id)x.parent=null;});selected.value=null;confirmOpen.value=false;}else submit(pending.value);}
const pageLookup=computed(()=>new Map(props.pages.map(p=>[String(p.id),p])));
function pageFor(i:Item){return i.kind==='page'?pageLookup.value.get(i.target):undefined;}
const publication=useForm({action:'publish',expected_id:0});
const publicationPage=ref<Page|null>(null);
const publicationOpen=ref(false);
function pageHint(p:Page){return p.homepage?'Published · active homepage (protected)':p.live?(p.can_unpublish?'Published · click to unpublish':'Published'):(p.can_publish?'Not public · click to publish saved draft':'Not public · manage in Public Pages');}
function askPublication(p:Page){if(!p.can_publish&&!p.can_unpublish)return;publication.clearErrors();publicationPage.value=p;publication.action=p.live?'unpublish':'publish';publication.expected_id=(p.live?p.published_id:p.draft_id)!;publicationOpen.value=true;}
function submitPublication(){if(!publicationPage.value)return;publication.post(`/admin/navigation/pages/${publicationPage.value.id}/publication`,{preserveScroll:true,preserveState:true,onSuccess:()=>{publicationOpen.value=false;publicationPage.value=null;},onError:()=>{publicationOpen.value=false;}});}
const preview=computed(()=>{const node=(i:Item)=>({id:i.id,label:i.label,href:i.kind==='group'?null:'#',device:i.device,new_tab:false,icon:i.icon});return form.items.filter(i=>!i.parent).map(i=>({...node(i),children:form.items.filter(x=>x.parent===i.id).map(node)}));});
</script>
<template>
<div class="space-y-5">
<p class="text-sm text-muted-foreground">{{ active?'Custom navigation active':'Original navigation active' }} · {{ hasChanges?'Saved draft not published':'Saved draft matches publication' }} · {{ form.isDirty?'Unsaved edits':'No unsaved edits' }}</p>
<div class="flex flex-wrap gap-2"><button class="rounded border px-3 py-2" :disabled="form.processing" @click="submit('save')">Save draft</button><button v-if="canPublish" class="rounded border px-3 py-2" :disabled="form.processing||form.isDirty" @click="ask('publish')">Publish saved draft</button><button v-if="canPublish&&active" class="rounded border px-3 py-2" :disabled="form.processing" @click="ask('legacy')">Restore original navigation</button></div>
<p v-for="(error,key) in form.errors" :key="key" role="alert" class="text-sm text-destructive">{{ error }}</p>
<p v-for="(error,key) in publication.errors" :key="key" role="alert" class="text-sm text-destructive">{{ error }}</p>
<div class="flex flex-wrap gap-3 text-xs text-muted-foreground"><span class="flex items-center gap-1"><Globe class="size-4 text-green-600"/> Published page</span><span class="flex items-center gap-1"><FileText class="size-4 text-amber-600"/> Not public</span></div>
<div class="grid gap-4 lg:grid-cols-2">
<section class="space-y-2 rounded-lg border p-4"><div class="flex justify-between"><h2 class="font-semibold">Menu items</h2><button class="rounded border px-2" :disabled="form.items.length>=100" @click="add">Add item</button></div>
<p class="text-xs text-muted-foreground">Drag items to reorder or use the arrows. Assign a dropdown parent in the editor.</p>
<div v-for="i in form.items" :key="i.id" draggable="true" @dragstart="drag=i.id" @dragover.prevent @drop.prevent="drop(i.id)" class="flex items-center gap-2 rounded border p-2" :class="selected===i.id?'ring-2 ring-primary':''"><button class="flex-1 text-left" @click="selected=i.id">{{ i.parent?'↳ ':'' }}{{ i.label }} <span class="text-xs text-muted-foreground">{{ i.kind }}</span></button><template v-if="i.kind==='page'"><template v-if="pageFor(i)"><button v-if="pageFor(i)!.can_publish||pageFor(i)!.can_unpublish" type="button" class="shrink-0 rounded p-1 hover:bg-muted" :disabled="publication.processing||form.processing" :title="pageHint(pageFor(i)!)" :aria-label="pageHint(pageFor(i)!)+' '+i.label" @click.stop="askPublication(pageFor(i)!)"><Globe v-if="pageFor(i)!.live" class="size-4 text-green-600"/><FileText v-else class="size-4 text-amber-600"/></button><span v-else class="shrink-0 p-1" :title="pageHint(pageFor(i)!)" :aria-label="pageHint(pageFor(i)!)" role="img"><Globe v-if="pageFor(i)!.live" class="size-4 text-green-600"/><FileText v-else class="size-4 text-amber-600"/></span></template><span v-else title="No linked page selected or page missing" aria-label="No linked page selected or page missing" role="img"><AlertCircle class="size-4 text-muted-foreground"/></span></template><button aria-label="Move up" @click="move(i.id,-1)">↑</button><button aria-label="Move down" @click="move(i.id,1)">↓</button></div></section>
<section class="space-y-3 rounded-lg border p-4"><h2 class="font-semibold">Item settings</h2><template v-if="item">
<label class="grid gap-1 text-sm">Label<input v-model="item.label" maxlength="80" class="rounded border bg-background p-2" /></label>
<label class="grid gap-1 text-sm">Destination type<select v-model="item.kind" class="rounded border bg-background p-2" @change="changeKind"><option value="builtin">Website feature</option><option value="page">Public page</option><option value="url">Custom URL</option><option value="group">Dropdown group</option></select></label>
<label v-if="item.kind==='builtin'" class="grid gap-1 text-sm">Destination<select v-model="item.target" class="rounded border bg-background p-2"><option v-for="(path,key) in destinations" :key="key" :value="key">{{ key }} ({{ path }})</option></select></label>
<label v-if="item.kind==='page'" class="grid gap-1 text-sm">Page<select v-model="item.target" class="rounded border bg-background p-2"><option v-for="p in pages" :key="p.id" :value="String(p.id)">{{ p.title }} ({{ p.live ? 'published' : 'not public' }})</option></select></label>
<label v-if="item.kind==='url'" class="grid gap-1 text-sm">URL<input v-model="item.target" class="rounded border bg-background p-2" placeholder="/path or https://example.com" /></label>
<label v-if="item.kind!=='group'" class="grid gap-1 text-sm">Dropdown parent<select v-model="item.parent" class="rounded border bg-background p-2"><option :value="null">Top level</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.label }}</option></select></label>
<label class="grid gap-1 text-sm">Required feature<select v-model="item.feature" class="rounded border bg-background p-2"><option :value="null">None</option><option v-for="f in features" :key="f">{{ f }}</option></select></label>
<label class="grid gap-1 text-sm">Menu icon<select v-model="item.icon" class="rounded border bg-background p-2"><option :value="null">No icon</option><option v-for="icon in icons" :key="icon" :value="icon">{{ icon }}</option></select></label>
<label class="grid gap-1 text-sm">Audience<select v-model="item.audience" class="rounded border bg-background p-2"><option value="all">Everyone</option><option value="guest">Guests</option><option value="authenticated">Signed-in users</option></select></label>
<label class="grid gap-1 text-sm">Required permission (optional)<input v-model="item.permission" class="rounded border bg-background p-2" placeholder="Permission key" /></label>
<label class="grid gap-1 text-sm">Device<select v-model="item.device" class="rounded border bg-background p-2"><option value="all">All devices</option><option value="desktop">Desktop only</option><option value="mobile">Mobile only</option></select></label>
<label class="flex gap-2 text-sm"><input v-model="item.new_tab" type="checkbox" /> Open in new tab</label>
<div class="flex gap-2"><button class="rounded border px-3 py-2" @click="duplicate">Duplicate</button><button class="rounded border px-3 py-2 text-destructive" @click="ask('remove')">Remove</button>
</div>
</template><p v-else class="text-sm text-muted-foreground">Select an item to edit it.</p></section></div>
<details class="space-y-3 rounded-lg border p-4" open>
<summary class="cursor-pointer font-semibold">Navigation appearance</summary>
<div class="flex flex-wrap items-center gap-2"><button v-for="device in (['desktop','mobile'] as const)" :key="device" type="button" class="rounded border px-3 py-2 capitalize" :aria-pressed="appearanceDevice===device" :class="appearanceDevice===device?'bg-muted font-semibold':''" @click="appearanceDevice=device;mobile=device==='mobile'">{{ device }}</button><button type="button" class="ml-auto rounded border px-3 py-2 text-sm" @click="resetAppearance">Reset {{ appearanceDevice }} styles</button></div>
<p class="text-xs text-muted-foreground">Mobile inherits desktop values unless overridden. Inherited values appear in the controls as placeholders; clearing an override restores inheritance. Black color swatches with no explicit or inherited color represent the native picker fallback, not a saved color. Changes are only live after saving and publishing.</p>
<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
<label v-for="field in colorFields" :key="field.key" class="grid gap-1 text-sm">{{ field.label }}<span class="flex items-center gap-2"><input type="color" class="h-9 w-12 rounded border bg-background" :aria-label="field.label" :value="swatch(field.key)" @input="setAppearance(field.key,($event.target as HTMLInputElement).value)"/><input type="text" maxlength="7" class="min-w-0 flex-1 rounded border bg-background p-1 text-xs" :aria-label="field.label+' hex value'" :value="appearanceStyle[field.key]??''" :placeholder="fieldPlaceholder(field.key)" @change="setAppearance(field.key,($event.target as HTMLInputElement).value||null)" /><button type="button" class="ml-auto rounded border px-2 py-1 text-xs" @click="setAppearance(field.key,null)">Clear</button></span></label>
<label v-for="field in numberFields" :key="field.key" class="grid gap-1 text-sm">{{ field.label }}<input type="number" class="rounded border bg-background p-2" :min="field.min" :max="field.max" :value="appearanceStyle[field.key]??''" :placeholder="fieldPlaceholder(field.key)" @input="setAppearance(field.key,($event.target as HTMLInputElement).value===''?null:Number(($event.target as HTMLInputElement).value))" /></label>
<label class="grid gap-1 text-sm">Font weight<select class="rounded border bg-background p-2" :value="appearanceStyle.font_weight??''" @change="setAppearance('font_weight',($event.target as HTMLSelectElement).value||null)"><option value="">{{ fieldPlaceholder('font_weight') }}</option><option v-for="w in ['400','500','600','700']" :key="w">{{ w }}</option></select></label>
<label class="grid gap-1 text-sm">Font family<select class="rounded border bg-background p-2" :value="appearanceStyle.font_family??''" @change="setAppearance('font_family',($event.target as HTMLSelectElement).value||null)"><option value="">{{ fieldPlaceholder('font_family') }}</option><option value="inherit">Theme font</option><option value="sans">Sans-serif</option><option value="serif">Serif</option><option value="mono">Monospace</option></select></label>
<label class="grid gap-1 text-sm">Item alignment<select class="rounded border bg-background p-2" :value="appearanceStyle.alignment??''" @change="setAppearance('alignment',($event.target as HTMLSelectElement).value||null)"><option value="">{{ fieldPlaceholder('alignment') }}</option><option value="start">Start</option><option value="center">Center</option><option value="end">End</option></select></label>
</div></details>
<section class="space-y-3 rounded-lg border p-4">
<div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Layout preview</h2><button type="button" class="rounded border px-2" @click="mobile=!mobile;appearanceDevice=mobile?'mobile':'desktop';previewOpen=true">{{ mobile?'Show desktop':'Show mobile' }}</button></div>
<p class="text-xs text-muted-foreground">Draft menu appearance using the public menu renderer. Account controls are illustrative; live visibility rules apply when published. Links are placeholders.</p>
<div v-if="mobile" class="mx-auto w-full max-w-[400px] overflow-hidden rounded-xl border border-stone-300 bg-background shadow-sm dark:border-stone-700">
<div class="flex h-16 items-center justify-between gap-3 border-b border-stone-200 px-4 dark:border-stone-800">
<div class="flex min-w-0 items-center gap-3"><img v-if="site.logo_dark_url||site.logo_url||site.logo_light_url" :src="site.logo_dark_url||site.logo_url||site.logo_light_url" :class="site.logo_light_url?'dark:hidden':''" class="h-8 max-w-[150px] object-contain" alt=""/><img v-if="site.logo_light_url" :src="site.logo_light_url" class="hidden h-8 max-w-[150px] object-contain dark:block" alt=""/><span v-if="!(site.logo_dark_url||site.logo_url||site.logo_light_url)" class="truncate text-lg font-semibold tracking-tight">{{ site.name||'Marketplace Platform' }}</span></div>
<button type="button" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-stone-300 dark:border-stone-700" :aria-expanded="previewOpen" aria-label="Toggle preview navigation" @click="previewOpen=!previewOpen"><X v-if="previewOpen" class="size-5"/><Menu v-else class="size-5"/></button>
</div>
<div v-if="previewOpen" class="max-h-[480px] overflow-y-auto bg-stone-50 px-4 py-4 shadow-xl dark:bg-stone-950">
<nav class="grid gap-1" aria-label="Mobile draft navigation preview" @click="($event.target as HTMLElement).closest('a') && $event.preventDefault()"><CmsNavigationMenu :items="preview" mobile :appearance="form.appearance"/><div class="my-2 h-px bg-stone-200 dark:bg-stone-800"/><span class="flex min-h-12 items-center rounded-xl px-4 py-3 font-medium">Log in</span><span class="flex min-h-12 items-center justify-center rounded-full bg-[var(--brand-primary)] px-5 py-3 text-center font-medium text-white">Join the community</span></nav>
</div><div class="flex min-h-24 items-center justify-center bg-background p-4 text-xs text-muted-foreground">Website content</div>
</div>
<nav v-else class="flex flex-wrap items-center gap-8 text-sm font-medium" @click="($event.target as HTMLElement).closest('a') && $event.preventDefault()"><CmsNavigationMenu :items="preview" :appearance="form.appearance" /></nav>
</section>
<ConfirmActionDialog v-model:open="confirmOpen" :title="pending==='remove'?'Remove menu item?':pending==='legacy'?'Restore original navigation?':'Publish navigation?'" :description="pending==='remove'?'Children of a removed dropdown become top-level items.':pending==='legacy'?'Your saved custom navigation will be retained.':'The saved custom menu will replace the public primary navigation.'" :loading="form.processing" :destructive="pending==='remove'" @confirm="confirm" />
<ConfirmActionDialog v-model:open="publicationOpen" :title="publication.action==='publish'?'Publish page?':'Unpublish page?'" :description="publication.action==='publish'?`Publish the saved draft of ${publicationPage?.title ?? 'this page'}? This makes the page publicly available. Navigation draft changes remain unsaved.`:`Unpublish ${publicationPage?.title ?? 'this page'}? The page and its link in live navigation will no longer be public. Saved revisions will be retained.`" :confirm-label="publication.action==='publish'?'Publish page':'Unpublish page'" :loading="publication.processing" :destructive="publication.action==='unpublish'" @confirm="submitPublication" />
</div>
</template>
