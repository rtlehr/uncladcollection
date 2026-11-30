<script setup lang="ts" generic="S extends {shared_section_id?: number; columns: {blocks: unknown[]}[]}">
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Dialog, DialogContent, DialogTitle, DialogDescription } from '@/components/ui/dialog';
import CmsTemplateTags from '@/components/admin/cms/CmsTemplateTags.vue';
import { Button } from '@/components/ui/button';
import ImagePickerDialog, { type LibraryImage } from '@/components/admin/ImagePickerDialog.vue';
import CmsTemplatePreview from './CmsTemplatePreview.vue';
import CmsDesignTransfer from './CmsDesignTransfer.vue';
import { templateRequest, filterTemplates, detachTemplate, type LibraryMetadata } from '@/lib/cmsTemplateLibrary';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
type Scope='page'|'section';
type Layout={schema_version:number;sections:S[]};
type Template=LibraryMetadata & {id:number;name:string;description:string|null;scope:Scope;is_shared:boolean;layout:Layout};
const props=defineProps<{layout:Layout;section?:S;valid:boolean;canManageShared:boolean}>();
const emit=defineEmits<{apply:[layout:Layout,scope:Scope,sharedId?:number, replaceId?:string,templateKey?:string];changed:[layout:Layout,id:number];saveStyle:[]}>();
const templates=ref<Template[]>([]) as import('vue').Ref<Template[]>;
const scope=ref<Scope>('page');
type Starter=LibraryMetadata & {key:string;scope:Scope;id:string;name:string;description:string;category?:string;layout:Layout};
const starters=ref<Starter[]>([]) as import('vue').Ref<Starter[]>;
const starterId=ref('');
const search=ref('');
const source=ref<'all'|'saved'|'built-in'|'shared'>('all');
const category=ref(''), tag=ref(''), favoritesOnly=ref(false), sort=ref('name');
const categories=ref<{id:number;name:string}[]>([]), categoryId=ref<number|null>(null), selectedTags=ref<string[]>([]), thumbnailId=ref<number|null>(null), thumbnailUrl=ref<string|null>(null), addFavorite=ref(false), picker=ref(false), fileInput=ref<HTMLInputElement|null>(null);
function resetMetadata(t?:Template){categoryId.value=t?.category_id??null;selectedTags.value=[...(t?.tags??[])];thumbnailId.value=t?.thumbnail_media_id??null;thumbnailUrl.value=t?.thumbnail_url??null;addFavorite.value=false;}
function chooseImage(image:LibraryImage){picker.value=false;thumbnailId.value=image.id;thumbnailUrl.value=image.public_url;}
function upload(event:Event){const input=event.target as HTMLInputElement;const file=input.files?.[0];input.value='';if(!file||busy.value)return;void run(async()=>{const body=new FormData();body.append('image',file);const headers:Record<string,string>={Accept:'application/json'};const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));if(token)headers['X-XSRF-TOKEN']=decodeURIComponent(token.slice('XSRF-TOKEN='.length));const meta=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');if(meta)headers['X-CSRF-TOKEN']=meta;const response=await fetch('/admin/cms-media',{method:'POST',headers,body,credentials:'same-origin'});const data=await response.json();if(!response.ok)throw new Error(data?.errors?.image?.[0]??data?.message??'Upload failed.');chooseImage(data);});}
const favorites=ref<string[]>([]), usage=ref<Record<string,number>>({});
const options=computed(()=>[...new Set([...starters.value,...templates.value].filter(t=>t.scope===scope.value).map(t=>t.category).filter((v):v is string=>!!v))].sort());
const tags=computed(()=>[...new Set(templates.value.filter(t=>t.scope===scope.value).flatMap(t=>t.tags??[]))].sort());
const filters=computed(()=>({search:search.value,category:category.value,tag:tag.value,favoritesOnly:favoritesOnly.value,sort:sort.value}));
const savedKey=(t:Template)=>`saved:${t.id}`;
const visibleStarters=computed(()=>['all','built-in'].includes(source.value)?filterTemplates(starters.value.filter(t=>t.scope===scope.value),filters.value,t=>t.key,favorites.value,usage.value):[]);
const visibleSaved=computed(()=>source.value==='built-in'?[]:filterTemplates(filtered.value.filter(t=>source.value!=='shared'||t.is_shared),filters.value,savedKey,favorites.value,usage.value));
async function toggleFavorite(key:string){await run(async()=>{const favorite=!favorites.value.includes(key);await templateRequest('/favorite','POST',{key,favorite});favorites.value=favorite?[...favorites.value,key]:favorites.value.filter(k=>k!==key);if(!favorite&&favoritesOnly.value){selected.value=null;starterId.value='';}});}
watch([category,tag,favoritesOnly],()=>{if(!contextual.value){selected.value=null;starterId.value='';}});
function selectSaved(id:number){starterId.value='';selected.value=id;}
function selectStarter(id:string){selected.value=null;starterId.value=id;}
watch(search,()=>{if(!contextual.value){selected.value=null;starterId.value='';}});
watch(source,()=>{selected.value=null;starterId.value='';});
const starter=computed(()=>starters.value.find(t=>t.key===starterId.value&&t.scope===scope.value));
const modal=ref(false),replaceId=ref<string|undefined>(), contextual=ref(false);
function openManager(){resetMetadata();contextual.value=false;replaceId.value=undefined;scope.value='page';starterId.value='';selected.value=null;search.value='';source.value='all';category.value='';tag.value='';favoritesOnly.value=false;sort.value='name';modal.value=true;void load();}
function switchToStyle(){modal.value=false;emit('saveStyle');}
async function openSave(id:string){contextual.value=true;replaceId.value=id;scope.value='section';await nextTick();selected.value=null;name.value='';description.value='';message.value='';error.value='';resetMetadata();modal.value=true;void load();}
async function choose(id:number,target:string,link=false){if(busy.value)return;contextual.value=true;replaceId.value=target;scope.value='section';await nextTick();selected.value=id;action.value=link?'link':'apply';}
const selected=ref<number|null>(null),name=ref(''),description=ref(''),busy=ref(false),error=ref(''),message=ref('');
const action=ref<'starter'|'apply'|'link'|'share'|'update'|'delete'|null>(null);
const open=computed({get:()=>action.value!==null,set:(v:boolean)=>{if(!v)action.value=null;}});
const filtered=computed(()=>templates.value.filter(t=>t.scope===scope.value));
const chosen=computed(()=>filtered.value.find(t=>t.id===selected.value));
const snapshot=computed<Layout|null>(()=>scope.value==='page'?props.layout:props.section?{schema_version:1,sections:[props.section]}:null);
const count=(layout:Layout)=>layout.sections.reduce((n,s)=>n+s.columns.reduce((m,c)=>m+c.blocks.length,0),0);
const canApplyStarter=computed(()=>!!starter.value&&(scope.value==='page'||(props.layout.sections.length+starter.value.layout.sections.length<=50&&count(props.layout)+count(starter.value.layout)<=500)));
const canApply=computed(()=>!!chosen.value&&(scope.value==='page'||(props.layout.sections.length+chosen.value.layout.sections.length-(replaceId.value?1:0)<=50&&count(props.layout)+count(chosen.value.layout)-(replaceId.value&&props.section?count({schema_version:1,sections:[props.section]}):0)<=500)));
watch(scope,()=>{category.value='';tag.value='';starterId.value='';selected.value=null;name.value='';description.value='';resetMetadata();});
watch(selected,()=>{name.value=chosen.value?.name??'';description.value=chosen.value?.description??'';resetMetadata(chosen.value);});
async function request(method='GET',id?:number,body?:unknown,suffix=''){
 const headers:Record<string,string>={Accept:'application/json','Content-Type':'application/json'};
 const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));if(token)headers['X-XSRF-TOKEN']=decodeURIComponent(token.slice('XSRF-TOKEN='.length));
 const meta=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');if(meta)headers['X-CSRF-TOKEN']=meta;
 const response=await fetch('/admin/cms-templates'+(id===undefined?'':`/${id}`)+suffix,{method,headers,credentials:'same-origin',body:body===undefined?undefined:JSON.stringify(body)});
 const data=await response.json().catch(()=>null);if(!response.ok)throw new Error(Object.values(data?.errors??{}).flat().join(' ')||data?.message||`Request failed (${response.status}).`);return data;
}
async function run(fn:()=>Promise<void>){busy.value=true;error.value='';message.value='';try{await fn();}catch(e){error.value=e instanceof Error?e.message:'Request failed.';}finally{busy.value=false;}}
async function load(){if(busy.value)return;await run(async()=>{const data=await request();templates.value=data.templates;categories.value=data.categories??[];favorites.value=data.favorites??[];usage.value=data.usage??{};starters.value=[...(data.pageStarters??[]).map((t:Starter)=>({...t,key:`page:${t.id}`,scope:'page' as const})),...(data.footerStarters??[]).map((t:Starter)=>({...t,key:`footer:${t.id}`,category:'Footer',scope:'page' as const})),...(data.sectionStarters??[]).map((t:Starter)=>({...t,key:`section:${t.id}`,scope:'section' as const}))];});}
onMounted(load);
async function save(update=false,duplicate=false){const current=chosen.value;const layout=duplicate&&current?detachTemplate(current.layout):snapshot.value; if(!layout||!name.value.trim()||(!duplicate&&!props.valid)||update&&!current)return;
 const data={name:name.value.trim(),description:description.value,scope:scope.value,layout,category_id:categoryId.value,tags:selectedTags.value,thumbnail_media_id:thumbnailId.value,...(!update?{favorite:addFavorite.value}:{})};await run(async()=>{const t:Template=await request(update?'PUT':'POST',update?current?.id:undefined,data);templates.value=[...templates.value.filter(x=>x.id!==t.id),t].sort((a,b)=>a.name.localeCompare(b.name));starterId.value='';selected.value=t.id;if(!update&&data.favorite)favorites.value=[...new Set([...favorites.value,savedKey(t)])];resetMetadata(t);if(t.is_shared)emit('changed',t.layout,t.id);message.value='Template saved.';});}
async function execute(){const op=action.value;action.value=null;if(op==='starter'){if(starter.value&&canApplyStarter.value){emit('apply',starter.value.layout,starter.value.scope,undefined,undefined,starter.value.key);message.value='Starter applied. Save your draft to keep it.';modal.value=false;}return;}const t=chosen.value;if(!t)return;if((op==='apply'||op==='link')&&canApply.value){emit('apply',t.layout,t.scope,op==='link'?t.id:undefined,replaceId.value,savedKey(t));message.value='Template applied. Save your draft to keep it.';}else if(op==='share')await run(async()=>{const updated:Template=await request('POST',t.id,{},'/share');templates.value=templates.value.map(x=>x.id===updated.id?updated:x);message.value='Shared section enabled.';});else if(op==='update')await save(true);else if(op==='delete')await run(async()=>{await request('DELETE',t.id);templates.value=templates.value.filter(x=>x.id!==t.id);selected.value=null;message.value='Template deleted. Existing pages are unchanged.';});}
defineExpose({openManager,openSave,choose,list:templates});
</script>
<template>
 <Button type="button" variant="outline" class="w-full" @click="openManager">Page &amp; section templates</Button>
 <Dialog v-model:open="modal">
  <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-4xl" :aria-busy="busy" :show-close-button="!busy" @escape-key-down="busy ? $event.preventDefault() : undefined" @pointer-down-outside="busy ? $event.preventDefault() : undefined">
   <DialogTitle>{{contextual?'Save section design':'Page & section templates'}}</DialogTitle>
   <DialogDescription>Reuse layouts, content and responsive styles.</DialogDescription>
  <div class="mt-3 space-y-2">
   <div v-if="contextual" class="flex flex-wrap gap-2"><Button type="button" size="sm" variant="outline" :disabled="busy" @click="switchToStyle">Style only</Button><Button type="button" size="sm" :disabled="busy">Complete design</Button></div>
   <p class="text-xs text-muted-foreground">{{contextual?'Save this section’s content, columns and responsive styles.':'Page templates replace the working layout; section templates append a new section.'}}</p>
   <label v-if="!contextual" class="block text-xs">Template type<select v-model="scope" :disabled="busy" class="mt-1 w-full rounded border bg-background p-2"><option value="page">Page</option><option value="section">Section</option></select></label>
   <div v-if="!contextual" class="space-y-3 rounded border p-3">
    <div class="grid gap-2 sm:grid-cols-2">
     <label class="block text-xs">Search templates<input v-model="search" :disabled="busy" placeholder="Search names, descriptions and tags" class="mt-1 w-full rounded border bg-background p-2" /></label>
     <label class="block text-xs">Library filter<select v-model="source" :disabled="busy" class="mt-1 w-full rounded border bg-background p-2"><option value="all">All templates</option><option value="saved">Saved templates</option><option value="built-in">Built-in templates</option><option value="shared">Shared templates</option></select></label>
    </div>
    <div class="grid gap-2 sm:grid-cols-3">
     <label class="text-xs">Category<select v-model="category" class="mt-1 w-full rounded border bg-background p-2"><option value="">All categories</option><option v-for="c in options" :key="c">{{c}}</option></select></label>
     <label class="text-xs">Tag<select v-model="tag" class="mt-1 w-full rounded border bg-background p-2"><option value="">All tags</option><option v-for="t in tags" :key="t">{{t}}</option></select></label>
     <label class="text-xs">Sort<select v-model="sort" class="mt-1 w-full rounded border bg-background p-2"><option value="name">Name</option><option value="category">Category</option><option value="created">Newest created</option><option value="updated">Recently updated</option><option value="usage">Most applied</option></select></label>
    </div>
    <label class="flex items-center gap-2 text-sm"><input v-model="favoritesOnly" type="checkbox"/> My favorites only</label>
    <a href="/admin/cms-templates/manage" target="_blank" rel="noopener" class="text-sm underline">Manage template library (opens new tab)</a>
    <p class="text-xs text-muted-foreground">{{visibleSaved.length+visibleStarters.length}} matching templates · Structure previews show layout, not live content.</p>
    <div v-if="visibleStarters.length" class="space-y-2">
     <h3 class="text-sm font-semibold">Built-in {{scope==='page'?'page':'section'}} templates</h3>
     <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
      <div v-for="t in visibleStarters" :key="t.key" class="space-y-1"><button type="button" :disabled="busy" :aria-pressed="starterId===t.key" class="w-full space-y-2 rounded border p-2 text-left hover:border-primary focus-visible:ring-2 focus-visible:ring-primary" :class="starterId===t.key?'border-primary ring-1 ring-primary':''" @click="selectStarter(t.key)">
       <CmsTemplatePreview :layout="t.layout"/><span class="block text-sm font-medium">{{t.name}}</span><span class="block text-xs text-muted-foreground">{{t.description}}</span><span v-if="t.category" class="block text-xs font-medium">{{t.category}}</span><span class="block text-xs">{{t.layout.sections.length}} sections · {{count(t.layout)}} blocks</span>
      </button><Button type="button" size="sm" variant="ghost" :disabled="busy" :aria-pressed="favorites.includes(t.key)" @click="toggleFavorite(t.key)">{{favorites.includes(t.key)?'★ Favorited':'☆ Favorite'}} · {{usage[t.key]??0}} applied</Button></div>
     </div>
    </div>
    <div v-if="visibleSaved.length" class="space-y-2">
     <h3 class="text-sm font-semibold">Saved templates</h3>
     <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
      <div v-for="t in visibleSaved" :key="t.id" class="space-y-1"><button type="button" :disabled="busy" :aria-pressed="selected===t.id" class="w-full space-y-2 rounded border p-2 text-left hover:border-primary focus-visible:ring-2 focus-visible:ring-primary" :class="selected===t.id?'border-primary ring-1 ring-primary':''" @click="selectSaved(t.id)">
       <img v-if="t.thumbnail_url" :src="t.thumbnail_url" alt="Template thumbnail" class="h-28 w-full rounded object-cover"/><CmsTemplatePreview v-else :layout="t.layout"/><span class="block text-sm font-medium">{{t.name}}{{t.is_shared?' (Shared)':''}}</span><span class="block text-xs text-muted-foreground">{{t.description}}</span><span v-if="t.category" class="block text-xs font-medium">{{t.category}}</span><span v-if="t.tags?.length" class="block text-xs text-muted-foreground">{{t.tags.join(', ')}}</span><span class="block text-xs">{{t.layout.sections.length}} sections · {{count(t.layout)}} blocks</span>
      </button><Button type="button" size="sm" variant="ghost" :disabled="busy" :aria-pressed="favorites.includes(savedKey(t))" @click="toggleFavorite(savedKey(t))">{{favorites.includes(savedKey(t))?'★ Favorited':'☆ Favorite'}} · {{usage[savedKey(t)]??0}} applied</Button></div>
     </div>
    </div>
    <p v-if="!visibleSaved.length&&!visibleStarters.length" class="text-sm text-muted-foreground">No matching templates. Change the filter or save a new template below.</p>
    <Button v-if="starter" type="button" variant="outline" class="w-full" :disabled="busy||!canApplyStarter" @click="action='starter'">{{scope==='page'?'Apply':'Insert'}} {{starter.name}}</Button>
   </div>
   <label v-if="contextual" class="block text-xs">Update existing (optional)<select v-model="selected" :disabled="busy" class="mt-1 w-full rounded border bg-background p-2"><option :value="null">Choose template</option><option v-for="t in filtered" :key="t.id" :value="t.id">{{t.name}}{{t.is_shared?' (Shared)':''}}</option></select></label>
   <p v-if="chosen" class="text-xs text-muted-foreground">{{chosen.layout.sections.length}} sections · {{count(chosen.layout)}} blocks</p>
   <Button v-if="!contextual" type="button" variant="outline" class="w-full" :disabled="busy||!canApply" @click="action='apply'">{{scope==='page'?'Apply page template':'Insert section'}}</Button>
   <Button v-if="!contextual && chosen?.is_shared && scope==='section'" type="button" variant="outline" class="w-full" :disabled="busy||!canApply" @click="action='link'">Insert linked shared section</Button>
   <Button v-if="scope==='section' && chosen && !chosen.is_shared && canManageShared" type="button" variant="outline" class="w-full" :disabled="busy" @click="action='share'">Enable sharing</Button>
   <p v-if="chosen?.is_shared" class="text-xs text-muted-foreground">To edit centrally, insert an independent copy, edit it, select that section, then update this shared template. Changes affect all linked live pages immediately.</p>
   <label class="block text-xs">Name<input v-model="name" maxlength="120" class="mt-1 w-full rounded border bg-background p-2" /></label>
   <label class="block text-xs">Description<textarea v-model="description" maxlength="500" class="mt-1 w-full rounded border bg-background p-2" /></label>
   <fieldset :disabled="busy" class="space-y-2 rounded border p-3">
    <legend class="px-1 text-xs font-medium">Optional template details</legend>
    <label class="block text-xs">Category<select v-model="categoryId" class="mt-1 w-full rounded border bg-background p-2"><option :value="null">Uncategorized</option><option v-for="c in categories" :key="c.id" :value="c.id">{{c.name}}</option></select></label>
    <p v-if="!categories.length" class="text-xs text-muted-foreground">Create categories in the Template Library administration page.</p>
    <CmsTemplateTags :key="selected ?? 0" v-model="selectedTags" :existing="templates.flatMap(t=>t.tags??[])" :disabled="busy"/>
    <p class="text-xs font-medium">Custom thumbnail</p>
    <img v-if="thumbnailUrl" :src="thumbnailUrl" alt="Selected thumbnail" class="max-h-36 w-full object-contain"/>
    <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="upload"/>
    <div class="flex flex-wrap gap-2"><Button type="button" size="sm" variant="outline" @click="picker=true">Select CMS image</Button><Button type="button" size="sm" variant="outline" @click="fileInput?.click()">Upload</Button><Button type="button" size="sm" variant="ghost" :disabled="!thumbnailId" @click="thumbnailId=null;thumbnailUrl=null">Remove</Button></div>
    <p class="text-xs text-muted-foreground">Uses public CMS media. Do not upload private images.</p>
    <label class="flex items-center gap-2 text-xs"><input v-model="addFavorite" type="checkbox"/> Add new template to my favorites</label>
   </fieldset>
   <p v-if="scope==='section'&&!section" class="text-xs">Select a column in the section to save.</p>
   <Button type="button" variant="outline" class="w-full" :disabled="busy||!snapshot||!valid||!name.trim()" @click="save()">Save current {{scope}} as new</Button>
   <Button type="button" variant="outline" class="w-full" :disabled="busy||!chosen||!snapshot||!valid||!name.trim()||(chosen.is_shared&&(!canManageShared||!!section?.shared_section_id))" @click="action='update'">Update from current layout</Button>
   <Button v-if="!contextual" type="button" variant="outline" class="w-full" :disabled="busy||!chosen||!name.trim()||name.trim()===chosen.name" @click="save(false,true)">Duplicate saved template</Button>
   <Button v-if="!contextual" type="button" variant="outline" class="w-full" :disabled="busy||!chosen||chosen.is_shared" @click="action='delete'">Delete template</Button>
   <Button type="button" size="sm" variant="ghost" :disabled="busy" @click="load">Refresh templates</Button>
   <CmsDesignTransfer kind="template" :selected-id="chosen?.id" :disabled="busy" @imported="load()" />
   <p v-if="message" role="status" class="text-xs">{{message}}</p><p v-if="error" role="alert" class="text-xs text-destructive">{{error}}</p>
   <div class="flex justify-end"><Button type="button" variant="outline" :disabled="busy" @click="modal=false">{{message&&!error?'Done':'Cancel'}}</Button></div>
  </div>
   <ImagePickerDialog :open="picker" endpoint="/admin/cms-media" heading="Choose thumbnail" @close="picker=false" @select="chooseImage"/>
  </DialogContent>
 </Dialog>
 <p v-if="!modal && error" role="alert" class="text-xs text-destructive">{{error}}</p>
 <p v-if="!modal && message" role="status" class="text-xs">{{message}}</p>
  <ConfirmActionDialog v-model:open="open" :title="action==='share'?'Enable shared section?':action==='link'?'Insert linked section?':action==='delete'?'Delete template?':action==='update'?'Update template?':scope==='page'?'Replace working page layout?':replaceId?'Replace selected section?':'Insert saved section?'" :description="action==='share'?'Future updates can affect all linked published pages.':action==='link'?(replaceId?'Replaces the selected section with linked content and design.':'This section follows the shared template, including content and design.'):action==='update'&&chosen?.is_shared?'This immediately updates every linked page, including published pages.':action==='delete'||action==='update'?'Existing pages created from this template will not change.':scope==='page'?'This replaces your current working layout. The live page is unchanged.':replaceId?'This replaces the selected section and its content in the working draft.':'A separate copy will be appended to the page.'" :disabled="((action==='apply'||action==='link')&&!canApply)||(action==='starter'&&!canApplyStarter)" :destructive="(action==='starter'&&scope==='page')||action==='delete'||(action==='apply'&&(scope==='page'||!!replaceId))||(action==='link'&&!!replaceId)" @confirm="execute" />

</template>
