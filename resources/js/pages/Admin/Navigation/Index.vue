<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
import CmsNavigationMenu from '@/components/Public/CmsNavigationMenu.vue';
type Item={id:string;parent:string|null;label:string;kind:string;target:string;feature:string|null;audience:string;permission:string|null;device:string;new_tab:boolean};
const props=defineProps<{draft:Item[];published:boolean;active:boolean;revision:number;hasChanges:boolean;pages:{id:number;title:string;status:string}[];features:string[];destinations:Record<string,string>;canPublish:boolean}>();
const form=useForm({items:JSON.parse(JSON.stringify(props.draft)) as Item[],revision:props.revision,action:'save'});
const pending=ref(''); const confirmOpen=ref(false); const mobile=ref(false);
const groups=computed(()=>form.items.filter(i=>i.kind==='group'&&!i.parent));
const selected=ref<string|null>(null);
const item=computed(()=>form.items.find(i=>i.id===selected.value));
const drag=ref<string|null>(null);
function add(){const id=crypto.randomUUID();form.items.push({id,parent:null,label:'New link',kind:'builtin',target:'home',feature:null,audience:'all',permission:null,device:'all',new_tab:false});selected.value=id;}
function duplicate(){if(!item.value||form.items.length>=100)return;const copy={...item.value,id:crypto.randomUUID(),label:item.value.label+' copy'};form.items.push(copy);selected.value=copy.id;}
function move(id:string,delta:number){const i=form.items.findIndex(x=>x.id===id);const j=i+delta;if(j<0||j>=form.items.length)return;[form.items[i],form.items[j]]=[form.items[j],form.items[i]];}
function drop(id:string){const i=form.items.findIndex(x=>x.id===drag.value),j=form.items.findIndex(x=>x.id===id);if(i>=0&&j>=0&&i!==j){const [x]=form.items.splice(i,1);form.items.splice(j,0,x);}drag.value=null;}
function changeKind(){if(!item.value)return;const i=item.value;i.target=i.kind==='builtin'?'home':'';if(i.kind==='group')i.parent=null;else form.items.forEach(x=>{if(x.parent===i.id)x.parent=null;});}
function ask(action:string){pending.value=action;confirmOpen.value=true;}
function submit(action:string){form.action=action;form.put('/admin/navigation',{preserveScroll:true,preserveState:false,onFinish:()=>{confirmOpen.value=false;}});}
function confirm(){if(pending.value==='remove'){const id=selected.value;form.items=form.items.filter(x=>x.id!==id);form.items.forEach(x=>{if(x.parent===id)x.parent=null;});selected.value=null;confirmOpen.value=false;}else submit(pending.value);}
const preview=computed(()=>{const node=(i:Item)=>({id:i.id,label:i.label,href:i.kind==='group'?null:'#',device:i.device,new_tab:false});return form.items.filter(i=>!i.parent).map(i=>({...node(i),children:form.items.filter(x=>x.parent===i.id).map(node)}));});
</script>
<template>
<Head title="Navigation Manager" />
<AppLayout><div class="space-y-5 p-6">
<Link href="/admin/site-settings" class="text-sm underline">Back to Site Settings</Link>
<h1 class="text-2xl font-semibold">Navigation Manager</h1>
<p class="text-sm text-muted-foreground">{{ active?'Custom navigation active':'Original navigation active' }} · {{ hasChanges?'Saved draft not published':'Saved draft matches publication' }} · {{ form.isDirty?'Unsaved edits':'No unsaved edits' }}</p>
<div class="flex flex-wrap gap-2"><button class="rounded border px-3 py-2" :disabled="form.processing" @click="submit('save')">Save draft</button><button v-if="canPublish" class="rounded border px-3 py-2" :disabled="form.processing||form.isDirty" @click="ask('publish')">Publish saved draft</button><button v-if="canPublish&&active" class="rounded border px-3 py-2" :disabled="form.processing" @click="ask('legacy')">Restore original navigation</button></div>
<p v-for="(error,key) in form.errors" :key="key" role="alert" class="text-sm text-destructive">{{ error }}</p>
<div class="grid gap-4 lg:grid-cols-2">
<section class="space-y-2 rounded-lg border p-4"><div class="flex justify-between"><h2 class="font-semibold">Menu items</h2><button class="rounded border px-2" :disabled="form.items.length>=100" @click="add">Add item</button></div>
<p class="text-xs text-muted-foreground">Drag items to reorder or use the arrows. Assign a dropdown parent in the editor.</p>
<div v-for="i in form.items" :key="i.id" draggable="true" @dragstart="drag=i.id" @dragover.prevent @drop.prevent="drop(i.id)" class="flex items-center gap-2 rounded border p-2" :class="selected===i.id?'ring-2 ring-primary':''"><button class="flex-1 text-left" @click="selected=i.id">{{ i.parent?'↳ ':'' }}{{ i.label }} <span class="text-xs text-muted-foreground">{{ i.kind }}</span></button><button aria-label="Move up" @click="move(i.id,-1)">↑</button><button aria-label="Move down" @click="move(i.id,1)">↓</button></div></section>
<section class="space-y-3 rounded-lg border p-4"><h2 class="font-semibold">Item settings</h2><template v-if="item">
<label class="grid gap-1 text-sm">Label<input v-model="item.label" maxlength="80" class="rounded border bg-background p-2" /></label>
<label class="grid gap-1 text-sm">Destination type<select v-model="item.kind" class="rounded border bg-background p-2" @change="changeKind"><option value="builtin">Website feature</option><option value="page">Public page</option><option value="url">Custom URL</option><option value="group">Dropdown group</option></select></label>
<label v-if="item.kind==='builtin'" class="grid gap-1 text-sm">Destination<select v-model="item.target" class="rounded border bg-background p-2"><option v-for="(path,key) in destinations" :key="key" :value="key">{{ key }} ({{ path }})</option></select></label>
<label v-if="item.kind==='page'" class="grid gap-1 text-sm">Page<select v-model="item.target" class="rounded border bg-background p-2"><option v-for="p in pages" :key="p.id" :value="String(p.id)">{{ p.title }} ({{ p.status }})</option></select></label>
<label v-if="item.kind==='url'" class="grid gap-1 text-sm">URL<input v-model="item.target" class="rounded border bg-background p-2" placeholder="/path or https://example.com" /></label>
<label v-if="item.kind!=='group'" class="grid gap-1 text-sm">Dropdown parent<select v-model="item.parent" class="rounded border bg-background p-2"><option :value="null">Top level</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.label }}</option></select></label>
<label class="grid gap-1 text-sm">Required feature<select v-model="item.feature" class="rounded border bg-background p-2"><option :value="null">None</option><option v-for="f in features" :key="f">{{ f }}</option></select></label>
<label class="grid gap-1 text-sm">Audience<select v-model="item.audience" class="rounded border bg-background p-2"><option value="all">Everyone</option><option value="guest">Guests</option><option value="authenticated">Signed-in users</option></select></label>
<label class="grid gap-1 text-sm">Required permission (optional)<input v-model="item.permission" class="rounded border bg-background p-2" placeholder="Permission key" /></label>
<label class="grid gap-1 text-sm">Device<select v-model="item.device" class="rounded border bg-background p-2"><option value="all">All devices</option><option value="desktop">Desktop only</option><option value="mobile">Mobile only</option></select></label>
<label class="flex gap-2 text-sm"><input v-model="item.new_tab" type="checkbox" /> Open in new tab</label>
<div class="flex gap-2"><button class="rounded border px-3 py-2" @click="duplicate">Duplicate</button><button class="rounded border px-3 py-2 text-destructive" @click="ask('remove')">Remove</button></div>
</template><p v-else class="text-sm text-muted-foreground">Select an item to edit it.</p></section></div>
<section class="space-y-3 rounded-lg border p-4"><div class="flex justify-between"><h2 class="font-semibold">Layout preview</h2><button class="rounded border px-2" @click="mobile=!mobile">{{ mobile?'Show desktop':'Show mobile' }}</button></div><p class="text-xs text-muted-foreground">Draft structure only; live visibility rules apply when published. Links are placeholders.</p><nav :class="mobile?'grid max-w-xs gap-2':'flex flex-wrap gap-4'" @click="($event.target as HTMLElement).closest('a') && $event.preventDefault()"><CmsNavigationMenu :items="preview" :mobile="mobile" /></nav></section>
<ConfirmActionDialog v-model:open="confirmOpen" :title="pending==='remove'?'Remove menu item?':pending==='legacy'?'Restore original navigation?':'Publish navigation?'" :description="pending==='remove'?'Children of a removed dropdown become top-level items.':pending==='legacy'?'Your saved custom navigation will be retained.':'The saved custom menu will replace the public primary navigation.'" :loading="form.processing" :destructive="pending==='remove'" @confirm="confirm" />
</div></AppLayout>
</template>
