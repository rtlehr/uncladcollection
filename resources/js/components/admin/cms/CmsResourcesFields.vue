<script setup lang="ts">
import {computed,onMounted,ref,watch} from 'vue';
import {resourceCatalog,resourceIds,type CmsResource,type ResourceSettings} from '@/lib/cmsResources';
const props=defineProps<{settings:ResourceSettings}>();const emit=defineEmits<{change:[key:string,value:string|number|null]}>();
const ids=computed(()=>resourceIds(props.settings));const catalog=ref<CmsResource[]>([]),selected=ref<CmsResource[]>([]),search=ref(''),choice=ref(''),error=ref('');
let catalogSeq=0,selectedSeq=0;
async function load(){const seq=++catalogSeq;try{const rows=await resourceCatalog([],true,search.value);if(seq===catalogSeq){catalog.value=rows;choice.value='';error.value='';}}catch{if(seq===catalogSeq)error.value='Unable to load the Document Library.';}}
async function loadSelected(){const seq=++selectedSeq;try{const rows=ids.value.length?await resourceCatalog(ids.value,true):[];if(seq===selectedSeq)selected.value=rows;}catch{if(seq===selectedSeq)error.value='Unable to load selected documents.';}}
onMounted(()=>{void load();void loadSelected();});watch(()=>props.settings.items,()=>void loadSelected());
const name=(id:string)=>selected.value.find(d=>d.public_id===id)?.title??'Unavailable document';
const save=(a:string[])=>emit('change','items',JSON.stringify(a));
function add(){if(choice.value&&!ids.value.includes(choice.value)&&ids.value.length<30){save([...ids.value,choice.value]);choice.value='';}}
function move(i:number,d:number){const a=[...ids.value],j=i+d;if(j<0||j>=a.length)return;[a[i],a[j]]=[a[j],a[i]];save(a);}
const val=(e:Event)=>(e.target as HTMLInputElement).value;
const columns=[{key:'desktop_columns',label:'Desktop columns',max:4},{key:'tablet_columns',label:'Tablet columns',max:3},{key:'mobile_columns',label:'Mobile columns',max:2}];
</script>
<template><div class="space-y-3">
 <a href="/admin/cms-documents" target="_blank" rel="noopener" class="text-sm underline">Open Document Library</a>
 <div class="flex gap-1"><input v-model="search" maxlength="200" placeholder="Search title or category" class="min-w-0 flex-1 rounded border bg-background p-2 text-sm" @keydown.enter.prevent="load"/><button type="button" class="rounded border px-2 text-sm" @click="load">Search / refresh</button></div>
 <label class="block text-sm">Choose a document<select v-model="choice" class="w-full rounded border bg-background p-2"><option value="">Select a document</option><option v-for="d in catalog.filter(d=>!ids.includes(d.public_id))" :key="d.public_id" :value="d.public_id">{{d.title}}{{d.enabled?'':' (disabled)'}}</option></select></label>
 <button type="button" class="w-full rounded border p-2 text-sm" :disabled="!choice||ids.length>=30" @click="add">Add document ({{ids.length}}/30)</button>
 <p v-if="error" class="text-sm text-destructive">{{error}}</p>
 <div v-for="(id,i) in ids" :key="id" class="flex items-center gap-2 rounded border p-2 text-sm"><span class="min-w-0 flex-1 break-words">{{name(id)}}</span><button type="button" :disabled="i===0" aria-label="Move up" @click="move(i,-1)">↑</button><button type="button" :disabled="i===ids.length-1" aria-label="Move down" @click="move(i,1)">↓</button><button type="button" class="text-destructive" @click="save(ids.filter(x=>x!==id))">Remove</button></div>
 <label class="block text-sm">Layout<select :value="settings.layout" class="w-full rounded border bg-background p-2" @change="emit('change','layout',val($event))"><option value="cards">Cards</option><option value="list">List</option><option value="compact">Compact links</option></select></label>
 <label class="block text-sm">Download button label<input :value="settings.button_label" maxlength="120" class="w-full rounded border bg-background p-2" @input="emit('change','button_label',val($event))"/></label>
 <template v-if="settings.layout==='cards'"><label v-for="c in columns" :key="c.key" class="block text-sm">{{c.label}}<select :value="settings[c.key]" class="w-full rounded border bg-background p-2" @change="emit('change',c.key,Number(val($event)))"><option v-for="n in c.max" :key="n" :value="n">{{n}}</option></select></label></template>
 <p class="text-xs text-muted-foreground">Disabled or restricted documents are omitted for visitors without access. Document changes take effect immediately across all linked pages.</p>
</div></template>
