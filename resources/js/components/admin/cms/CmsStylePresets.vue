<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Dialog, DialogContent, DialogTitle, DialogDescription } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import CmsDesignTransfer from './CmsDesignTransfer.vue';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
import CmsStylePanel from './CmsStylePanel.vue';
import type { CmsStyle, CmsDevice } from '@/lib/cmsStyle';
type Design = { desktop: CmsStyle; tablet: CmsStyle; mobile: CmsStyle };
type Scope = 'Section'|'Column'|'Block';
type Preset = { id: number; name: string; scope: Scope; design: Design; is_shared:boolean };
const props = defineProps<{scope: Scope; design: Design; targetId?:string; linkedId?:number; canManageShared:boolean; canUseAssetLibrary:boolean}>();
const emit = defineEmits<{apply:[design: Design, linkedId?:number]; detach:[]; changed:[id:number,design:Design]; loaded:[presets:Preset[]];saveDesign:[]}>();
const presets = ref<Preset[]>([]);
const modal = ref(false);
const mode = ref<'save'|'manage'>('manage');
function openSave(){mode.value='save'; selected.value=null; name.value=''; message.value=''; error.value=''; sharedDraft.value=null; modal.value=true;}
function switchToDesign(){modal.value=false;emit('saveDesign');}
function openManage(){mode.value='manage';modal.value=true;}
function choose(id:number,action:'apply'|'link'){if(busy.value)return;selected.value=id;confirm.value=action;}
const clipboard = ref<{scope:Scope; design:Design}|null>(null);
const selected = ref<number|null>(null);
const name = ref('');
const busy = ref(false);
const message = ref('');
const error = ref('');
const confirm = ref<'apply'|'link'|'paste'|'delete'|'update'|'shared-edit'|'share'|null>(null);
const confirmOpen = computed({get:()=>confirm.value!==null,set:(v:boolean)=>{if(!v)confirm.value=null;}});
const filtered = computed(()=>presets.value.filter(p=>p.scope===props.scope));
const chosen = computed(()=>filtered.value.find(p=>p.id===selected.value));
const linked = computed(()=>filtered.value.find(p=>p.id===props.linkedId));
const editable = computed(()=>!!chosen.value && (!chosen.value.is_shared||props.canManageShared));
const clone = (value: Design):Design => JSON.parse(JSON.stringify(value));
const sharedDraft=ref<Design|null>(null);
const editDevice=ref<CmsDevice>('desktop');
const scopeOrTargetChanged=()=>{selected.value=props.linkedId??null;name.value=linked.value?.name??'';message.value='';error.value='';confirm.value=null;sharedDraft.value=null;};
watch(()=>[props.scope,props.targetId],scopeOrTargetChanged);
watch(()=>props.linkedId, id=>{if(id!==undefined)selected.value=id;});
watch(selected,()=>{name.value=chosen.value?.name??'';sharedDraft.value=null;});
async function request(method='GET', id?:number, body?:unknown, suffix='') {
    const headers:Record<string,string>={Accept:'application/json','Content-Type':'application/json'};
    const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));
    if(token)headers['X-XSRF-TOKEN']=decodeURIComponent(token.slice('XSRF-TOKEN='.length));
    const meta=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if(meta)headers['X-CSRF-TOKEN']=meta;
    const response=await fetch('/admin/cms-style-presets'+(id===undefined?'':`/${id}`)+suffix,{method,headers,credentials:'same-origin',body:body===undefined?undefined:JSON.stringify(body)});
    const data=await response.json().catch(()=>null);
    if(!response.ok)throw new Error(Object.values(data?.errors??{}).flat().join(' ')||data?.message||`Request failed (${response.status}).`);
    return data;
}
async function run(action:()=>Promise<void>) {busy.value=true;error.value='';message.value='';try{await action();}catch(e){error.value=e instanceof Error?e.message:'Request failed.';}finally{busy.value=false;}}
function cache(){emit('loaded',presets.value.filter(p=>p.is_shared));}
function upsert(p:Preset){presets.value=[...presets.value.filter(x=>x.id!==p.id),p].sort((a,b)=>a.name.localeCompare(b.name));cache();if(p.is_shared)emit('changed',p.id,clone(p.design));}
async function load(refresh=false){await run(async()=>{presets.value=(await request()).presets;cache();if(refresh)for(const p of presets.value)if(p.is_shared)emit('changed',p.id,clone(p.design));if(props.linkedId&&!selected.value){selected.value=props.linkedId;}if(chosen.value)name.value=chosen.value.name;});}
onMounted(()=>load());
function copy(){clipboard.value={scope:props.scope,design:clone(props.design)};message.value='Style copied for this editor session.';}
async function save(update=false,designOverride?:Design){
    const scope=props.scope;const current=chosen.value;const title=name.value.trim();const design=clone(designOverride??props.design);const target=props.targetId;
    if(!title||update&&!editable.value)return;
    await run(async()=>{const p:Preset=await request(update?'PUT':'POST',update?current?.id:undefined,{name:title,scope,design});upsert(p);if(props.scope===scope&&props.targetId===target){selected.value=p.id;name.value=p.name;sharedDraft.value=null;}message.value=p.is_shared?'Shared style saved. Published linked elements use the new design.':'Style preset saved.';});
}
function beginSharedEdit(){if(chosen.value?.is_shared&&props.canManageShared){sharedDraft.value=clone(chosen.value.design);editDevice.value='desktop';}}
function updateSharedDraft(value:CmsStyle){if(sharedDraft.value)sharedDraft.value={...sharedDraft.value,[editDevice.value]:value};}
async function execute(){
    const action=confirm.value;confirm.value=null;
    if(action==='apply'&&chosen.value){emit('apply',clone(chosen.value.design));message.value='Independent style applied. Save the page draft to keep it.';}
    else if(action==='link'&&chosen.value){
        const preset=chosen.value,target=props.targetId,scope=props.scope;
        if(!preset.is_shared&&!props.canManageShared)return;
        await run(async()=>{
            let current:Preset;
            if(!preset.is_shared){current=await request('POST',preset.id,undefined,'/share');upsert(current);}
            else {presets.value=(await request()).presets;cache();const found=presets.value.find(p=>p.id===preset.id&&p.is_shared&&p.scope===scope);if(!found)throw new Error('Shared style is no longer available.');current=found;emit('changed',current.id,clone(current.design));}
            if(props.targetId===target&&props.scope===scope){emit('apply',clone(current.design),current.id);message.value='Style linked. Save and publish the page to make the link live.';}
        });
    }
    else if(action==='paste'&&clipboard.value?.scope===props.scope){emit('apply',clone(clipboard.value.design));message.value='Independent style pasted. Save the draft to keep it.';}
    else if(action==='share'&&chosen.value&&props.canManageShared){const id=chosen.value.id;await run(async()=>{const p:Preset=await request('POST',id,undefined,'/share');upsert(p);message.value='Shared style enabled.';});}
    else if(action==='update'){await save(true);}
    else if(action==='shared-edit'&&sharedDraft.value){await save(true,sharedDraft.value);}
    else if(action==='delete'&&chosen.value&&!chosen.value.is_shared){const id=chosen.value.id;await run(async()=>{await request('DELETE',id);presets.value=presets.value.filter(p=>p.id!==id);cache();selected.value=null;message.value='Preset deleted. Previously applied styles are unchanged.';});}
}
const dialogTitle=computed(()=>confirm.value==='share'?'Enable shared style?':confirm.value==='link'?'Link to shared style?':confirm.value==='delete'?'Delete saved style?':confirm.value==='update'||confirm.value==='shared-edit'?'Update saved style?':'Replace current style?');
const dialogDescription=computed(()=>confirm.value==='share'?'This makes the preset available for linked use. Shared presets cannot be deleted.':confirm.value==='link'?'This links the element to the preset. If it is not already shared, it will become a shared preset and cannot be deleted. The page link takes effect publicly only after publishing.':(confirm.value==='update'||confirm.value==='shared-edit')&&chosen.value?.is_shared?'This immediately updates the design of all linked elements, including published pages and historical revision previews. Content and local visibility are unchanged.':confirm.value==='delete'||confirm.value==='update'?'Previously applied independent copies will not change.':'This replaces the selected element’s desktop and responsive styles as an independent copy and removes any existing link. Content, visibility and column widths remain unchanged.');
defineExpose({openSave,openManage,choose,copy:()=>copy(),paste:()=>{if(!busy.value&&clipboard.value?.scope===props.scope)confirm.value='paste';},list:presets,clipboardScope:computed(()=>clipboard.value?.scope)});
</script>
<template>
    <Dialog v-model:open="modal">
      <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-xl" :aria-busy="busy" :show-close-button="!busy" @escape-key-down="busy ? $event.preventDefault() : undefined" @pointer-down-outside="busy ? $event.preventDefault() : undefined">
        <DialogTitle>{{mode==='save'?'Save '+scope.toLowerCase():'Manage '+scope.toLowerCase()+' styles'}}</DialogTitle>
        <DialogDescription>Styles preserve content, column widths and visibility.</DialogDescription>
        <div class="mt-3 space-y-2">
            <div v-if="mode==='save' && scope==='Section'" class="flex flex-wrap gap-2"><Button type="button" size="sm" :disabled="busy">Style only</Button><Button type="button" size="sm" variant="outline" :disabled="busy" @click="switchToDesign">Complete design</Button></div>
            <div v-if="mode==='manage' && linkedId" class="space-y-2 rounded border p-2 text-xs">
                <p class="font-medium">Linked style: {{linked?.name??`#${linkedId}`}}</p>
                <p>{{linked?'This element follows the shared preset on all devices.':'Shared style not found. The saved snapshot is retained; detach before saving.'}}</p>
                <Button type="button" size="sm" variant="outline" :disabled="busy" @click="emit('detach')">Detach and keep current style</Button>
            </div>
            <p class="text-xs text-muted-foreground">Copy styles for independent customization, or link to a shared preset for website-wide updates. Styles include responsive overrides; content, column widths and device visibility are not copied.</p>
            <div v-if="mode==='manage'" class="flex flex-wrap gap-2"><Button type="button" size="sm" variant="outline" @click="copy">Copy style</Button><Button type="button" size="sm" variant="outline" :disabled="clipboard?.scope!==scope||busy" @click="confirm='paste'">Paste style</Button></div>
            <label class="block text-xs">{{mode==='save'?'Update existing (optional)':'Saved '+scope.toLowerCase()+' styles'}}<select v-model="selected" class="mt-1 w-full rounded border bg-background p-2" :disabled="busy"><option :value="null">Choose a preset</option><option v-for="p in filtered" :key="p.id" :value="p.id">{{p.name}}{{p.is_shared?' (Shared)':''}}</option></select></label>
            <Button v-if="mode==='manage'" type="button" variant="outline" class="w-full" :disabled="!chosen||busy" @click="confirm='apply'">Apply as independent copy</Button>
            <Button v-if="mode==='manage'" type="button" variant="outline" class="w-full" :disabled="!chosen||busy||chosen.id===linkedId||(!chosen.is_shared&&!canManageShared)" @click="confirm='link'">Link to selected style</Button>
            <p v-if="chosen?.is_shared" class="text-xs text-muted-foreground">Shared style updates affect live pages immediately. Shared presets are protected from deletion.</p>
            <p v-if="!canManageShared" class="text-xs text-muted-foreground">Publishing permission is required to enable or update shared styles.</p>
            <label class="block text-xs">Preset name<input v-model="name" maxlength="120" :disabled="busy" class="mt-1 w-full rounded border bg-background p-2" /></label>
            <Button type="button" variant="outline" class="w-full" :disabled="!name.trim()||busy||!!sharedDraft" @click="save()">Save as new</Button>
            <Button type="button" variant="outline" class="w-full" :disabled="!editable||!name.trim()||busy||!!sharedDraft" @click="confirm='update'">Update selected preset from current style</Button>
            <Button v-if="chosen && !chosen.is_shared && canManageShared" type="button" variant="outline" class="w-full" :disabled="busy" @click="confirm='share'">Enable sharing for selected style</Button>
            <Button v-if="mode==='manage' && chosen?.is_shared&&canManageShared&&!sharedDraft" type="button" variant="outline" class="w-full" :disabled="busy" @click="beginSharedEdit">Edit shared style directly</Button>
            <div v-if="sharedDraft" class="space-y-2 rounded border p-2">
                <p class="text-sm font-medium">Editing shared preset: {{chosen?.name}}</p>
                <p class="text-xs text-muted-foreground">Changes here are separate from the page draft. Save shared style to apply them immediately to linked elements.</p>
                <label class="block text-xs">Device<select v-model="editDevice" class="mt-1 w-full rounded border bg-background p-2" :disabled="busy"><option value="desktop">Desktop</option><option value="tablet">Tablet</option><option value="mobile">Mobile</option></select></label>
                <CmsStylePanel :key="`${chosen?.id}-${editDevice}`" :scope="scope" :model-value="sharedDraft[editDevice]" :inherited-style="editDevice==='desktop'?undefined:sharedDraft.desktop" :can-use-asset-library="canUseAssetLibrary" @update:model-value="updateSharedDraft" />
                <Button type="button" class="w-full" :disabled="busy||!name.trim()" @click="confirm='shared-edit'">Save shared style</Button>
                <Button type="button" variant="outline" class="w-full" :disabled="busy" @click="sharedDraft=null">Cancel shared style edit</Button>
            </div>
            <Button v-if="mode==='manage'" type="button" variant="outline" class="w-full" :disabled="!chosen||chosen.is_shared||busy" @click="confirm='delete'">Delete selected preset</Button>
            <Button type="button" variant="ghost" size="sm" :disabled="busy" @click="load(true)">Refresh presets</Button>
   <CmsDesignTransfer kind="style" :selected-id="chosen?.id" :disabled="busy" @imported="load(true)" />
            <p v-if="message" role="status" class="text-xs">{{message}}</p><p v-if="error" role="alert" class="text-xs text-destructive">{{error}}</p>
            <div class="flex justify-end"><Button type="button" variant="outline" :disabled="busy" @click="modal=false">{{message&&!error?'Done':'Cancel'}}</Button></div>
        </div>
      </DialogContent>
    </Dialog>
        <p v-if="!modal && error" role="alert" class="text-xs text-destructive">{{error}}</p>
        <p v-if="!modal && message" role="status" class="text-xs">{{message}}</p>
        <ConfirmActionDialog v-model:open="confirmOpen" :title="dialogTitle" :description="dialogDescription" :destructive="confirm==='delete'" @confirm="execute" />

</template>
