<script setup lang="ts" generic="S extends {shared_section_id?: number; columns: {blocks: unknown[]}[]}">
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Dialog, DialogContent, DialogTitle, DialogDescription } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import CmsDesignTransfer from './CmsDesignTransfer.vue';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
type Scope='page'|'section';
type Layout={schema_version:number;sections:S[]};
type Template={id:number;name:string;description:string|null;scope:Scope;is_shared:boolean;layout:Layout};
const props=defineProps<{layout:Layout;section?:S;valid:boolean;canManageShared:boolean}>();
const emit=defineEmits<{apply:[layout:Layout,scope:Scope,sharedId?:number, replaceId?:string];changed:[layout:Layout,id:number];saveStyle:[]}>();
const templates=ref<Template[]>([]) as import('vue').Ref<Template[]>;
const scope=ref<Scope>('page');
type Starter={id:string;name:string;description:string;layout:Layout};
const starters=ref<Starter[]>([]) as import('vue').Ref<Starter[]>;
const starterId=ref('');
const starter=computed(()=>starters.value.find(t=>t.id===starterId.value));
const modal=ref(false),replaceId=ref<string|undefined>(), contextual=ref(false);
function openManager(){contextual.value=false;replaceId.value=undefined;scope.value='page';modal.value=true;}
function switchToStyle(){modal.value=false;emit('saveStyle');}
async function openSave(id:string){contextual.value=true;replaceId.value=id;scope.value='section';await nextTick();selected.value=null;name.value='';description.value='';message.value='';error.value='';modal.value=true;}
async function choose(id:number,target:string,link=false){if(busy.value)return;contextual.value=true;replaceId.value=target;scope.value='section';await nextTick();selected.value=id;action.value=link?'link':'apply';}
const selected=ref<number|null>(null),name=ref(''),description=ref(''),busy=ref(false),error=ref(''),message=ref('');
const action=ref<'starter'|'apply'|'link'|'share'|'update'|'delete'|null>(null);
const open=computed({get:()=>action.value!==null,set:(v:boolean)=>{if(!v)action.value=null;}});
const filtered=computed(()=>templates.value.filter(t=>t.scope===scope.value));
const chosen=computed(()=>filtered.value.find(t=>t.id===selected.value));
const snapshot=computed<Layout|null>(()=>scope.value==='page'?props.layout:props.section?{schema_version:1,sections:[props.section]}:null);
const count=(layout:Layout)=>layout.sections.reduce((n,s)=>n+s.columns.reduce((m,c)=>m+c.blocks.length,0),0);
const canApply=computed(()=>!!chosen.value&&(scope.value==='page'||(props.layout.sections.length+chosen.value.layout.sections.length-(replaceId.value?1:0)<=50&&count(props.layout)+count(chosen.value.layout)-(replaceId.value&&props.section?count({schema_version:1,sections:[props.section]}):0)<=500)));
watch(scope,()=>{selected.value=null;name.value='';description.value='';});
watch(selected,()=>{name.value=chosen.value?.name??'';description.value=chosen.value?.description??'';});
async function request(method='GET',id?:number,body?:unknown,suffix=''){
 const headers:Record<string,string>={Accept:'application/json','Content-Type':'application/json'};
 const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));if(token)headers['X-XSRF-TOKEN']=decodeURIComponent(token.slice('XSRF-TOKEN='.length));
 const meta=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');if(meta)headers['X-CSRF-TOKEN']=meta;
 const response=await fetch('/admin/cms-templates'+(id===undefined?'':`/${id}`)+suffix,{method,headers,credentials:'same-origin',body:body===undefined?undefined:JSON.stringify(body)});
 const data=await response.json().catch(()=>null);if(!response.ok)throw new Error(Object.values(data?.errors??{}).flat().join(' ')||data?.message||`Request failed (${response.status}).`);return data;
}
async function run(fn:()=>Promise<void>){busy.value=true;error.value='';message.value='';try{await fn();}catch(e){error.value=e instanceof Error?e.message:'Request failed.';}finally{busy.value=false;}}
async function load(){await run(async()=>{const data=await request();templates.value=data.templates;starters.value=data.footerStarters??[];});}
onMounted(load);
async function save(update=false,duplicate=false){const current=chosen.value;const layout=duplicate?current?.layout:snapshot.value; if(!layout||!name.value.trim()||(!duplicate&&!props.valid)||update&&!current)return;
 const data={name:name.value.trim(),description:description.value,scope:scope.value,layout};await run(async()=>{const t:Template=await request(update?'PUT':'POST',update?current?.id:undefined,data);templates.value=[...templates.value.filter(x=>x.id!==t.id),t].sort((a,b)=>a.name.localeCompare(b.name));selected.value=t.id;if(t.is_shared)emit('changed',t.layout,t.id);message.value='Template saved.';});}
async function execute(){const op=action.value;action.value=null;if(op==='starter'){if(starter.value){emit('apply',starter.value.layout,'page');message.value='Starter applied. Save your draft to keep it.';modal.value=false;}return;}const t=chosen.value;if(!t)return;if((op==='apply'||op==='link')&&canApply.value){emit('apply',t.layout,t.scope,op==='link'?t.id:undefined,replaceId.value);message.value='Template applied. Save your draft to keep it.';}else if(op==='share')await run(async()=>{const updated:Template=await request('POST',t.id,{},'/share');templates.value=templates.value.map(x=>x.id===updated.id?updated:x);message.value='Shared section enabled.';});else if(op==='update')await save(true);else if(op==='delete')await run(async()=>{await request('DELETE',t.id);templates.value=templates.value.filter(x=>x.id!==t.id);selected.value=null;message.value='Template deleted. Existing pages are unchanged.';});}
defineExpose({openManager,openSave,choose,list:templates});
</script>
<template>
 <Button type="button" variant="outline" class="w-full" @click="openManager">Page &amp; section templates</Button>
 <Dialog v-model:open="modal">
  <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-xl" :aria-busy="busy" :show-close-button="!busy" @escape-key-down="busy ? $event.preventDefault() : undefined" @pointer-down-outside="busy ? $event.preventDefault() : undefined">
   <DialogTitle>{{contextual?'Save section design':'Page & section templates'}}</DialogTitle>
   <DialogDescription>Reuse layouts, content and responsive styles.</DialogDescription>
  <div class="mt-3 space-y-2">
   <div v-if="contextual" class="flex flex-wrap gap-2"><Button type="button" size="sm" variant="outline" :disabled="busy" @click="switchToStyle">Style only</Button><Button type="button" size="sm" :disabled="busy">Complete design</Button></div>
   <p class="text-xs text-muted-foreground">{{contextual?'Save this section’s content, columns and responsive styles.':'Page templates replace the working layout; section templates append a new section.'}}</p>
   <label v-if="!contextual" class="block text-xs">Template type<select v-model="scope" :disabled="busy" class="mt-1 w-full rounded border bg-background p-2"><option value="page">Page</option><option value="section">Section</option></select></label>
   <div v-if="!contextual && scope==='page' && starters.length" class="space-y-2 rounded border p-3">
    <h3 class="text-sm font-semibold">Built-in footer templates</h3>
    <label class="block text-xs">Starter design<select v-model="starterId" :disabled="busy" class="mt-1 w-full rounded border bg-background p-2"><option value="">Choose a footer design</option><option v-for="t in starters" :key="t.id" :value="t.id">{{t.name}}</option></select></label>
    <p v-if="starter" class="text-xs text-muted-foreground">{{starter.description}}</p>
    <Button type="button" variant="outline" class="w-full" :disabled="busy||!starter" @click="action='starter'">Apply starter design</Button>
    <p class="text-xs text-muted-foreground">Replaces the working page layout only. Save a customized version as your own template.</p>
   </div>
   <label class="block text-xs">{{contextual?'Update existing (optional)':'Saved templates'}}<select v-model="selected" :disabled="busy" class="mt-1 w-full rounded border bg-background p-2"><option :value="null">Choose template</option><option v-for="t in filtered" :key="t.id" :value="t.id">{{t.name}}{{t.is_shared?' (Shared)':''}}</option></select></label>
   <p v-if="chosen" class="text-xs text-muted-foreground">{{chosen.layout.sections.length}} sections · {{count(chosen.layout)}} blocks</p>
   <Button v-if="!contextual" type="button" variant="outline" class="w-full" :disabled="busy||!canApply" @click="action='apply'">{{scope==='page'?'Apply page template':'Insert section'}}</Button>
   <Button v-if="!contextual && chosen?.is_shared && scope==='section'" type="button" variant="outline" class="w-full" :disabled="busy||!canApply" @click="action='link'">Insert linked shared section</Button>
   <Button v-if="scope==='section' && chosen && !chosen.is_shared && canManageShared" type="button" variant="outline" class="w-full" :disabled="busy" @click="action='share'">Enable sharing</Button>
   <p v-if="chosen?.is_shared" class="text-xs text-muted-foreground">To edit centrally, insert an independent copy, edit it, select that section, then update this shared template. Changes affect all linked live pages immediately.</p>
   <label class="block text-xs">Name<input v-model="name" maxlength="120" class="mt-1 w-full rounded border bg-background p-2" /></label>
   <label class="block text-xs">Description<textarea v-model="description" maxlength="500" class="mt-1 w-full rounded border bg-background p-2" /></label>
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
  </DialogContent>
 </Dialog>
 <p v-if="!modal && error" role="alert" class="text-xs text-destructive">{{error}}</p>
 <p v-if="!modal && message" role="status" class="text-xs">{{message}}</p>
  <ConfirmActionDialog v-model:open="open" :title="action==='share'?'Enable shared section?':action==='link'?'Insert linked section?':action==='delete'?'Delete template?':action==='update'?'Update template?':scope==='page'?'Replace working page layout?':replaceId?'Replace selected section?':'Insert saved section?'" :description="action==='share'?'Future updates can affect all linked published pages.':action==='link'?(replaceId?'Replaces the selected section with linked content and design.':'This section follows the shared template, including content and design.'):action==='update'&&chosen?.is_shared?'This immediately updates every linked page, including published pages.':action==='delete'||action==='update'?'Existing pages created from this template will not change.':scope==='page'?'This replaces your current working layout. The live page is unchanged.':replaceId?'This replaces the selected section and its content in the working draft.':'A separate copy will be appended to the page.'" :disabled="((action==='apply'||action==='link')&&!canApply)||(action==='starter'&&!starter)" :destructive="action==='starter'||action==='delete'||(action==='apply'&&(scope==='page'||!!replaceId))||(action==='link'&&!!replaceId)" @confirm="execute" />

</template>
