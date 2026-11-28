<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
import type { CmsStyle } from '@/lib/cmsStyle';
type Design = { desktop: CmsStyle; tablet: CmsStyle; mobile: CmsStyle };
type Scope = 'Section'|'Column'|'Block';
type Preset = { id: number; name: string; scope: Scope; design: Design };
const props = defineProps<{scope: Scope; design: Design}>();
const emit = defineEmits<{apply:[design: Design]}>();
const presets = ref<Preset[]>([]);
const clipboard = ref<{scope:Scope; design:Design}|null>(null);
const selected = ref<number|null>(null);
const name = ref('');
const busy = ref(false);
const message = ref('');
const error = ref('');
const confirm = ref<'apply'|'paste'|'delete'|'update'|null>(null);
const confirmOpen = computed({get:()=>confirm.value!==null,set:(v:boolean)=>{if(!v)confirm.value=null;}});
const filtered = computed(()=>presets.value.filter(p=>p.scope===props.scope));
const chosen = computed(()=>filtered.value.find(p=>p.id===selected.value));
const clone = (value: Design):Design => JSON.parse(JSON.stringify(value));
watch(()=>props.scope,()=>{selected.value=null;name.value='';message.value='';error.value='';confirm.value=null;});
watch(selected,()=>{name.value=chosen.value?.name??'';});
async function request(method='GET', id?:number, body?:unknown) {
    const headers:Record<string,string>={Accept:'application/json','Content-Type':'application/json'};
    const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));
    if(token)headers['X-XSRF-TOKEN']=decodeURIComponent(token.slice('XSRF-TOKEN='.length));
    const meta=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if(meta)headers['X-CSRF-TOKEN']=meta;
    const response=await fetch('/admin/cms-style-presets'+(id===undefined?'':`/${id}`),{method,headers,credentials:'same-origin',body:body===undefined?undefined:JSON.stringify(body)});
    const data=await response.json().catch(()=>null);
    if(!response.ok)throw new Error(Object.values(data?.errors??{}).flat().join(' ')||data?.message||`Request failed (${response.status}).`);
    return data;
}
async function run(action:()=>Promise<void>) {busy.value=true;error.value='';message.value='';try{await action();}catch(e){error.value=e instanceof Error?e.message:'Request failed.';}finally{busy.value=false;}}
async function load(){await run(async()=>{presets.value=(await request()).presets;});}
onMounted(load);
function copy(){clipboard.value={scope:props.scope,design:clone(props.design)};message.value='Style copied for this editor session.';}
async function save(update=false){const scope=props.scope;const current=chosen.value;const title=name.value.trim();const design=clone(props.design);if(!title||update&&!current)return;await run(async()=>{const p:Preset=await request(update?'PUT':'POST',update?current?.id:undefined,{name:title,scope,design});presets.value=[...presets.value.filter(x=>x.id!==p.id),p].sort((a,b)=>a.name.localeCompare(b.name));if(props.scope===scope)selected.value=p.id;message.value='Style preset saved.';});}
async function execute(){const action=confirm.value;confirm.value=null;if(action==='apply'&&chosen.value){emit('apply',clone(chosen.value.design));message.value='Style applied. Save the page draft to keep it.';}else if(action==='paste'&&clipboard.value?.scope===props.scope){emit('apply',clone(clipboard.value.design));message.value='Style pasted. Save the page draft to keep it.';}else if(action==='update'){await save(true);}else if(action==='delete'&&chosen.value){const id=chosen.value.id;await run(async()=>{await request('DELETE',id);presets.value=presets.value.filter(p=>p.id!==id);selected.value=null;message.value='Preset deleted. Previously applied styles are unchanged.';});}}
</script>
<template>
    <details class="rounded-lg border p-3">
        <summary class="cursor-pointer font-medium text-sm">Saved styles &amp; copy/paste</summary>
        <div class="mt-3 space-y-2">
            <p class="text-xs text-muted-foreground">Styles include desktop, tablet and mobile overrides. Content, column widths and visibility are not copied. Applying replaces the selected {{scope.toLowerCase()}} design only.</p>
            <div class="flex flex-wrap gap-2"><Button type="button" size="sm" variant="outline" @click="copy">Copy style</Button><Button type="button" size="sm" variant="outline" :disabled="clipboard?.scope!==scope" @click="confirm='paste'">Paste style</Button></div>
            <label class="block text-xs">Saved {{scope.toLowerCase()}} styles<select v-model="selected" class="mt-1 w-full rounded border bg-background p-2" :disabled="busy"><option :value="null">Choose a preset</option><option v-for="p in filtered" :key="p.id" :value="p.id">{{p.name}}</option></select></label>
            <Button type="button" variant="outline" class="w-full" :disabled="!chosen||busy" @click="confirm='apply'">Apply saved style</Button>
            <label class="block text-xs">Preset name<input v-model="name" maxlength="120" class="mt-1 w-full rounded border bg-background p-2" /></label>
            <Button type="button" variant="outline" class="w-full" :disabled="!name.trim()||busy" @click="save()">Save current style as new</Button>
            <Button type="button" variant="outline" class="w-full" :disabled="!chosen||!name.trim()||busy" @click="confirm='update'">Update selected preset from current style</Button>
            <Button type="button" variant="outline" class="w-full" :disabled="!chosen||busy" @click="confirm='delete'">Delete selected preset</Button>
            <Button type="button" variant="ghost" size="sm" :disabled="busy" @click="load">Refresh presets</Button>
            <p v-if="message" role="status" class="text-xs">{{message}}</p><p v-if="error" role="alert" class="text-xs text-destructive">{{error}}</p>
        </div>
        <ConfirmActionDialog v-model:open="confirmOpen" :title="confirm==='delete'?'Delete saved style?':confirm==='update'?'Update saved style?':'Replace current style?'" :description="confirm==='delete'||confirm==='update'?'Previously applied copies will not change.':'This replaces desktop and responsive styling on the selected element. Content and layout remain unchanged.'" :destructive="confirm==='delete'" @confirm="execute" />
    </details>
</template>
