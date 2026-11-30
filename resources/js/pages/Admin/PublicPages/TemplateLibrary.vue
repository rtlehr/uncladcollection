<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import CmsTemplateTags from '@/components/admin/cms/CmsTemplateTags.vue';
import { Button } from '@/components/ui/button';
import CmsTemplatePreview from '@/components/admin/cms/CmsTemplatePreview.vue';
import CmsDesignTransfer from '@/components/admin/cms/CmsDesignTransfer.vue';
import ImagePickerDialog, { type LibraryImage } from '@/components/admin/ImagePickerDialog.vue';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
import { templateRequest, filterTemplates, detachTemplate, type LibraryMetadata } from '@/lib/cmsTemplateLibrary';

type Item = LibraryMetadata & { id: number; name: string; description: string | null; scope: 'page' | 'section'; is_shared: boolean; layout: { sections: unknown[] } };
type Category = { id: number; name: string };
const props=defineProps<{canManageShared:boolean}>();
const templates=ref<Item[]>([]), categories=ref<Category[]>([]), favorites=ref<string[]>([]), usage=ref<Record<string,number>>({});
const selected=ref<number|null>(null), categoryEdit=ref<number|null>(null), categoryName=ref(''), scope=ref(''), search=ref(''), category=ref(''), tag=ref(''), sort=ref('name'), favoritesOnly=ref(false);
const name=ref(''), description=ref(''), categoryId=ref<number|null>(null), selectedTags=ref<string[]>([]), thumbnailId=ref<number|null>(null), thumbnailUrl=ref<string|null>(null);
const busy=ref(false), error=ref(''), message=ref(''), picker=ref(false), fileInput=ref<HTMLInputElement|null>(null);
const key=(t:Item)=>`saved:${t.id}`;
const chosen=computed(()=>templates.value.find(t=>t.id===selected.value));
const editable=computed(()=>!!chosen.value&&(!chosen.value.is_shared||props.canManageShared));
const allTags=computed(()=>[...new Set(templates.value.flatMap(t=>t.tags??[]))].sort());
const visible=computed(()=>filterTemplates(templates.value.filter(t=>!scope.value||t.scope===scope.value),{search:search.value,category:category.value,tag:tag.value,sort:sort.value,favoritesOnly:favoritesOnly.value},key,favorites.value,usage.value));
function select(t:Item){selected.value=t.id;name.value=t.name;description.value=t.description??'';categoryId.value=t.category_id??null;selectedTags.value=[...(t.tags??[])];thumbnailId.value=t.thumbnail_media_id??null;thumbnailUrl.value=t.thumbnail_url??null;}
async function refresh(){const data=await templateRequest();templates.value=data.templates;categories.value=data.categories;favorites.value=data.favorites;usage.value=data.usage;const current=chosen.value;if(current)select(current);else selected.value=null;}
async function run(fn:()=>Promise<void>){if(busy.value)return;busy.value=true;error.value='';message.value='';try{await fn();}catch(e){error.value=e instanceof Error?e.message:'Request failed.';}finally{busy.value=false;}}
onMounted(()=>run(refresh));
function metadata(){return {name:name.value.trim(),description:description.value,category_id:categoryId.value,tags:selectedTags.value,thumbnail_media_id:thumbnailId.value};}
function save(){if(!editable.value)return;void run(async()=>{await templateRequest(`/${selected.value}/metadata`,'PATCH',metadata());await refresh();message.value='Template details saved.';});}
function duplicate(){const t=chosen.value;if(!t)return;void run(async()=>{const created=await templateRequest('','POST',{...metadata(),scope:t.scope,layout:detachTemplate(t.layout)});selected.value=created.id;await refresh();message.value='Independent copy created.';});}
function saveCategory(){void run(async()=>{await templateRequest('/categories'+(categoryEdit.value===null?'':`/${categoryEdit.value}`),categoryEdit.value===null?'POST':'PUT',{name:categoryName.value.trim()});categoryEdit.value=null;categoryName.value='';category.value='';await refresh();message.value='Category saved.';});}
function editCategory(c:Category){categoryEdit.value=c.id;categoryName.value=c.name;}
const removal=ref<{kind:'category'|'template';id:number;name:string}|null>(null);
const confirmOpen=computed({get:()=>!!removal.value,set:(value:boolean)=>{if(!value)removal.value=null;}});
function remove(){const target=removal.value;removal.value=null;if(!target)return;void run(async()=>{await templateRequest(target.kind==='category'?`/categories/${target.id}`:`/${target.id}`,'DELETE');category.value='';if(categoryEdit.value===target.id&&target.kind==='category'){categoryEdit.value=null;categoryName.value='';}await refresh();message.value='Deleted.';});}
function favorite(t:Item){void run(async()=>{const k=key(t), value=!favorites.value.includes(k);await templateRequest('/favorite','POST',{key:k,favorite:value});favorites.value=value?[...favorites.value,k]:favorites.value.filter(x=>x!==k);});}
function chooseImage(image:LibraryImage){picker.value=false;thumbnailId.value=image.id;thumbnailUrl.value=image.public_url;}
function upload(event:Event){const input=event.target as HTMLInputElement;const file=input.files?.[0];input.value='';if(!file)return;void run(async()=>{const body=new FormData();body.append('image',file);const headers:Record<string,string>={Accept:'application/json'};const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));if(token)headers['X-XSRF-TOKEN']=decodeURIComponent(token.slice('XSRF-TOKEN='.length));const meta=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');if(meta)headers['X-CSRF-TOKEN']=meta;const response=await fetch('/admin/cms-media',{method:'POST',headers,body,credentials:'same-origin'});const data=await response.json();if(!response.ok)throw new Error(data?.errors?.image?.[0]??data?.message??'Upload failed.');chooseImage(data);message.value='Image uploaded. Save template details to use it.';});}
</script>
<template>
 <Head title="Template Library"/>
 <AppLayout>
  <div class="space-y-5 p-6">
   <div class="flex flex-wrap items-center justify-between gap-3"><div><h1 class="text-2xl font-semibold">Template Library</h1><p class="text-sm text-muted-foreground">Organize saved pages and sections. Apply designs from the Page Builder.</p></div><Button variant="outline" as-child><Link href="/admin/public-pages">Public Pages</Link></Button></div>
   <p v-if="error" role="alert" class="text-sm text-destructive">{{error}}</p><p v-if="message" role="status" class="text-sm">{{message}}</p>
   <div class="space-y-3 rounded border p-4">
    <h2 class="font-semibold">Custom categories</h2>
    <div class="flex flex-wrap items-end gap-2"><label class="text-sm">{{categoryEdit===null?'New category':'Rename category'}}<input v-model="categoryName" maxlength="80" class="block rounded border bg-background p-2"/></label><Button type="button" :disabled="busy||!categoryName.trim()" @click="saveCategory">Save category</Button><Button v-if="categoryEdit!==null" variant="ghost" @click="categoryEdit=null;categoryName=''">Cancel</Button></div>
    <div v-for="c in categories" :key="c.id" class="flex items-center gap-2 border-t py-2"><span class="flex-1">{{c.name}}</span><Button size="sm" variant="outline" :disabled="busy" @click="editCategory(c)">Rename</Button><Button size="sm" variant="ghost" :disabled="busy" @click="removal={kind:'category',id:c.id,name:c.name}">Delete</Button></div>
   </div>
   <div class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
    <div class="space-y-3 rounded border p-4">
     <h2 class="font-semibold">Saved templates</h2>
     <div class="grid gap-2 sm:grid-cols-2">
      <label class="text-xs">Search<input v-model="search" placeholder="Name, description, category or tag" class="block w-full rounded border bg-background p-2"/></label>
      <label class="text-xs">Type<select v-model="scope" class="block w-full rounded border bg-background p-2"><option value="">All types</option><option value="page">Page</option><option value="section">Section</option></select></label>
      <label class="text-xs">Category<select v-model="category" class="block w-full rounded border bg-background p-2"><option value="">All categories</option><option v-for="c in categories" :key="c.id" :value="c.name">{{c.name}}</option></select></label>
      <label class="text-xs">Tag<select v-model="tag" class="block w-full rounded border bg-background p-2"><option value="">All tags</option><option v-for="t in allTags" :key="t">{{t}}</option></select></label>
      <label class="text-xs">Sort<select v-model="sort" class="block w-full rounded border bg-background p-2"><option value="name">Name</option><option value="category">Category</option><option value="created">Newest created</option><option value="updated">Recently updated</option><option value="usage">Most applied</option></select></label>
      <label class="flex items-center gap-2 text-sm"><input v-model="favoritesOnly" type="checkbox"/> My favorites only</label>
     </div>
     <p class="text-xs text-muted-foreground">{{visible.length}} matching templates</p>
     <div class="grid gap-3 sm:grid-cols-2"><div v-for="t in visible" :key="t.id" class="space-y-1"><button type="button" :disabled="busy" :aria-pressed="selected===t.id" class="w-full space-y-2 rounded border p-3 text-left" :class="selected===t.id?'ring-2 ring-primary':''" @click="select(t)"><img v-if="t.thumbnail_url" :src="t.thumbnail_url" alt="Template thumbnail" class="h-32 w-full rounded object-cover"/><CmsTemplatePreview v-else :layout="t.layout"/><span class="block font-medium">{{t.name}}</span><span class="block text-xs">{{t.scope}} · {{t.category??'Uncategorized'}}{{t.is_shared?' · Shared':''}}</span><span class="block text-xs text-muted-foreground">{{(t.tags??[]).join(', ')}}</span></button><Button size="sm" variant="ghost" :disabled="busy" :aria-pressed="favorites.includes(key(t))" @click="favorite(t)">{{favorites.includes(key(t))?'★ Favorited':'☆ Favorite'}} · {{usage[key(t)]??0}} applied</Button></div></div>
    </div>
    <div class="space-y-3 rounded border p-4">
     <h2 class="font-semibold">Template details</h2>
     <p v-if="!chosen" class="text-sm text-muted-foreground">Select a saved template to edit or duplicate. Built-in designs are available in the Page Builder.</p>
     <template v-else>
      <p v-if="!editable" class="text-xs">Publishing permission is required to modify shared templates. You may still duplicate this design.</p>
      <label class="block text-xs">Name<input v-model="name" maxlength="120" class="block w-full rounded border bg-background p-2"/></label>
      <label class="block text-xs">Description<textarea v-model="description" maxlength="500" class="block w-full rounded border bg-background p-2"/></label>
      <label class="block text-xs">Category<select v-model="categoryId" class="block w-full rounded border bg-background p-2"><option :value="null">Uncategorized</option><option v-for="c in categories" :key="c.id" :value="c.id">{{c.name}}</option></select></label>
      <CmsTemplateTags :key="selected ?? 0" v-model="selectedTags" :existing="allTags" :disabled="busy"/>
      <div class="space-y-2"><p class="text-sm font-medium">Thumbnail</p><img v-if="thumbnailUrl" :src="thumbnailUrl" alt="Selected thumbnail" class="max-h-36 w-full object-contain"/><input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="upload"/><div class="flex flex-wrap gap-2"><Button size="sm" variant="outline" :disabled="busy" @click="picker=true">Select CMS image</Button><Button size="sm" variant="outline" :disabled="busy" @click="fileInput?.click()">Upload</Button><Button size="sm" variant="ghost" :disabled="busy||!thumbnailId" @click="thumbnailId=null;thumbnailUrl=null">Remove</Button></div><p class="text-xs text-muted-foreground">Images use public CMS media. Do not upload private images.</p></div>
      <Button class="w-full" :disabled="busy||!editable||!name.trim()" @click="save">Save details</Button>
      <Button class="w-full" variant="outline" :disabled="busy||!name.trim()||name.trim()===chosen.name" @click="duplicate">Duplicate with new name</Button>
      <Button class="w-full" variant="outline" :disabled="busy||chosen.is_shared" @click="removal={kind:'template',id:chosen.id,name:chosen.name}">Delete template</Button>
     </template>
     <CmsDesignTransfer kind="template" :selected-id="selected" :disabled="busy" @imported="run(refresh)"/>
    </div>
   </div>
   <ImagePickerDialog :open="picker" endpoint="/admin/cms-media" heading="Choose thumbnail" @close="picker=false" @select="chooseImage"/>
   <ConfirmActionDialog v-model:open="confirmOpen" :title="`Delete ${removal?.name??'item'}?`" :description="removal?.kind==='category'?'Templates will remain available and become uncategorized.':'Existing pages created from this template will not change.'" destructive @confirm="remove"/>
  </div>
 </AppLayout>
</template>
