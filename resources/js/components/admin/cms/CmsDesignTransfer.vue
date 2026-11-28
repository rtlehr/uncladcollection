<script setup lang="ts">
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
const props=defineProps<{kind:'template'|'style'; selectedId?:number|null; disabled?:boolean}>();
const emit=defineEmits<{imported:[]}>();
const busy=ref(false), error=ref(''), message=ref(''), name=ref('');
const pending=ref<{format:string;version:number;kind:string;item:{name:string;scope:string}}|null>(null);
const endpoint=()=>props.kind==='template'?'/admin/cms-templates':'/admin/cms-style-presets';
watch(()=>props.kind,()=>{pending.value=null;name.value='';});
async function request(path:string,body?:unknown){
 const headers:Record<string,string>={Accept:'application/json','Content-Type':'application/json'};
 const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));if(token)headers['X-XSRF-TOKEN']=decodeURIComponent(token.slice('XSRF-TOKEN='.length));
 const meta=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');if(meta)headers['X-CSRF-TOKEN']=meta;
 const response=await fetch(endpoint()+path,{method:body===undefined?'GET':'POST',headers,credentials:'same-origin',body:body===undefined?undefined:JSON.stringify(body)});
 const data=await response.json().catch(()=>null);if(!response.ok)throw new Error(Object.values(data?.errors??{}).flat().join(' ')||data?.message||`Request failed (${response.status}).`);return data;
}
async function run(fn:()=>Promise<void>){busy.value=true;error.value='';message.value='';try{await fn();}catch(e){error.value=e instanceof Error?e.message:'Transfer failed.';}finally{busy.value=false;}}
async function download(){if(!props.selectedId)return;await run(async()=>{const data=await request(`/${props.selectedId}/export`);const url=URL.createObjectURL(new Blob([JSON.stringify(data,null,2)],{type:'application/json'}));const a=document.createElement('a');a.href=url;a.download=`cms-${props.kind}-${props.selectedId}.json`;a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);message.value='Independent design exported.';});}
async function readFile(event:Event){const input=event.target as HTMLInputElement;const file=input.files?.[0];input.value='';if(!file)return;pending.value=null;await run(async()=>{if(file.size>2*1024*1024)throw new Error('Choose a JSON file no larger than 2 MB.');const data=JSON.parse(await file.text());if(data?.format!=='cms-design'||data?.version!==1||data?.kind!==props.kind||typeof data?.item?.name!=='string')throw new Error('Choose a compatible CMS design file.');pending.value=data;name.value=data.item.name;});}
async function importFile(){if(!pending.value||!name.value.trim())return;await run(async()=>{await request('/import',{package:pending.value,name:name.value.trim()});pending.value=null;message.value='Imported as an independent saved design.';emit('imported');});}
</script>
<template>
 <details class="space-y-2 rounded border p-3">
  <summary class="cursor-pointer text-sm font-medium">Import / export JSON</summary>
  <p class="text-xs text-muted-foreground">Exports are independent snapshots. Images and links retain their URLs; media files are not transferred. Check them on the destination website.</p>
  <Button type="button" variant="outline" class="w-full" :disabled="disabled||busy||!selectedId" @click="download">Export selected {{kind}}</Button>
  <label class="block text-xs">Import JSON file<input type="file" accept=".json,application/json" :disabled="disabled||busy" class="mt-1 block w-full text-xs" @change="readFile" /></label>
  <div v-if="pending" class="space-y-2">
   <p class="text-xs">Imported scope: {{pending.item.scope}}</p>
   <label class="block text-xs">Save as<input v-model="name" maxlength="120" class="mt-1 w-full rounded border bg-background p-2" /></label>
   <p class="text-xs text-muted-foreground">Creates a new library item only. Existing designs and live pages will not change. Use a unique name.</p>
   <Button type="button" :disabled="disabled||busy||!name.trim()" @click="importFile">Import as new</Button>
   <Button type="button" variant="ghost" :disabled="busy" @click="pending=null">Cancel</Button>
  </div>
  <p v-if="message" role="status" class="text-xs">{{message}}</p><p v-if="error" role="alert" class="text-xs text-destructive">{{error}}</p>
 </details>
</template>
