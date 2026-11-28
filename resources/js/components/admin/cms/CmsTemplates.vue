<script setup lang="ts" generic="S extends {columns: {blocks: unknown[]}[]}">
import { computed, onMounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
type Scope='page'|'section';
type Layout={schema_version:number;sections:S[]};
type Template={id:number;name:string;description:string|null;scope:Scope;layout:Layout};
const props=defineProps<{layout:Layout;section?:S;valid:boolean}>();
const emit=defineEmits<{apply:[layout:Layout,scope:Scope]}>();
const templates=ref<Template[]>([]) as import('vue').Ref<Template[]>;
const scope=ref<Scope>('page');
const selected=ref<number|null>(null),name=ref(''),description=ref(''),busy=ref(false),error=ref(''),message=ref('');
const action=ref<'apply'|'update'|'delete'|null>(null);
const open=computed({get:()=>action.value!==null,set:(v:boolean)=>{if(!v)action.value=null;}});
const filtered=computed(()=>templates.value.filter(t=>t.scope===scope.value));
const chosen=computed(()=>filtered.value.find(t=>t.id===selected.value));
const snapshot=computed<Layout|null>(()=>scope.value==='page'?props.layout:props.section?{schema_version:1,sections:[props.section]}:null);
const count=(layout:Layout)=>layout.sections.reduce((n,s)=>n+s.columns.reduce((m,c)=>m+c.blocks.length,0),0);
const canApply=computed(()=>!!chosen.value&&(scope.value==='page'||(props.layout.sections.length+chosen.value.layout.sections.length<=50&&count(props.layout)+count(chosen.value.layout)<=500)));
watch(scope,()=>{selected.value=null;name.value='';description.value='';});
watch(selected,()=>{name.value=chosen.value?.name??'';description.value=chosen.value?.description??'';});
async function request(method='GET',id?:number,body?:unknown){
 const headers:Record<string,string>={Accept:'application/json','Content-Type':'application/json'};
 const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));if(token)headers['X-XSRF-TOKEN']=decodeURIComponent(token.slice('XSRF-TOKEN='.length));
 const meta=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');if(meta)headers['X-CSRF-TOKEN']=meta;
 const response=await fetch('/admin/cms-templates'+(id===undefined?'':`/${id}`),{method,headers,credentials:'same-origin',body:body===undefined?undefined:JSON.stringify(body)});
 const data=await response.json().catch(()=>null);if(!response.ok)throw new Error(Object.values(data?.errors??{}).flat().join(' ')||data?.message||`Request failed (${response.status}).`);return data;
}
async function run(fn:()=>Promise<void>){busy.value=true;error.value='';message.value='';try{await fn();}catch(e){error.value=e instanceof Error?e.message:'Request failed.';}finally{busy.value=false;}}
async function load(){await run(async()=>{templates.value=(await request()).templates;});}
onMounted(load);
async function save(update=false,duplicate=false){const current=chosen.value;const layout=duplicate?current?.layout:snapshot.value; if(!layout||!name.value.trim()||(!duplicate&&!props.valid)||update&&!current)return;
 const data={name:name.value.trim(),description:description.value,scope:scope.value,layout};await run(async()=>{const t:Template=await request(update?'PUT':'POST',update?current?.id:undefined,data);templates.value=[...templates.value.filter(x=>x.id!==t.id),t].sort((a,b)=>a.name.localeCompare(b.name));selected.value=t.id;message.value='Template saved.';});}
async function execute(){const op=action.value;action.value=null;const t=chosen.value;if(!t)return;if(op==='apply'&&canApply.value){emit('apply',t.layout,t.scope);message.value='Template inserted. Save your draft to keep it.';}else if(op==='update')await save(true);else if(op==='delete')await run(async()=>{await request('DELETE',t.id);templates.value=templates.value.filter(x=>x.id!==t.id);selected.value=null;message.value='Template deleted. Existing pages are unchanged.';});}
</script>
<template>
 <details class="rounded-lg border p-3">
  <summary class="cursor-pointer text-sm font-medium">Page &amp; section templates</summary>
  <div class="mt-3 space-y-2">
   <p class="text-xs text-muted-foreground">Save layouts, content and responsive styles for reuse. Page templates replace the working layout; section templates append a new section.</p>
   <label class="block text-xs">Template type<select v-model="scope" :disabled="busy" class="mt-1 w-full rounded border bg-background p-2"><option value="page">Page</option><option value="section">Section</option></select></label>
   <label class="block text-xs">Saved templates<select v-model="selected" :disabled="busy" class="mt-1 w-full rounded border bg-background p-2"><option :value="null">Choose template</option><option v-for="t in filtered" :key="t.id" :value="t.id">{{t.name}}</option></select></label>
   <p v-if="chosen" class="text-xs text-muted-foreground">{{chosen.layout.sections.length}} sections · {{count(chosen.layout)}} blocks</p>
   <Button type="button" variant="outline" class="w-full" :disabled="busy||!canApply" @click="action='apply'">{{scope==='page'?'Apply page template':'Insert section'}}</Button>
   <label class="block text-xs">Name<input v-model="name" maxlength="120" class="mt-1 w-full rounded border bg-background p-2" /></label>
   <label class="block text-xs">Description<textarea v-model="description" maxlength="500" class="mt-1 w-full rounded border bg-background p-2" /></label>
   <p v-if="scope==='section'&&!section" class="text-xs">Select a column in the section to save.</p>
   <Button type="button" variant="outline" class="w-full" :disabled="busy||!snapshot||!valid||!name.trim()" @click="save()">Save current {{scope}} as new</Button>
   <Button type="button" variant="outline" class="w-full" :disabled="busy||!chosen||!snapshot||!valid||!name.trim()" @click="action='update'">Update from current layout</Button>
   <Button type="button" variant="outline" class="w-full" :disabled="busy||!chosen||!name.trim()||name.trim()===chosen.name" @click="save(false,true)">Duplicate saved template</Button>
   <Button type="button" variant="outline" class="w-full" :disabled="busy||!chosen" @click="action='delete'">Delete template</Button>
   <Button type="button" size="sm" variant="ghost" :disabled="busy" @click="load">Refresh templates</Button>
   <p v-if="message" role="status" class="text-xs">{{message}}</p><p v-if="error" role="alert" class="text-xs text-destructive">{{error}}</p>
  </div>
  <ConfirmActionDialog v-model:open="open" :title="action==='delete'?'Delete template?':action==='update'?'Update template?':scope==='page'?'Replace working page layout?':'Insert saved section?'" :description="action==='delete'||action==='update'?'Existing pages created from this template will not change.':scope==='page'?'This replaces your current working layout. The live page is unchanged.':'A separate copy will be appended to the page.'" :destructive="action==='delete'||(action==='apply'&&scope==='page')" @confirm="execute" />
 </details>
</template>
