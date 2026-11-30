<script setup lang="ts">
import {Head,Link,router,useForm} from '@inertiajs/vue3';
import {ref} from 'vue';
import CmsImageField from '@/components/admin/cms/CmsImageField.vue';
import type {CmsResource} from '@/lib/cmsResources';
import {resourceSize} from '@/lib/cmsResources';
type Doc=CmsResource&{id:number;filename:string;download_count:number};
const props=defineProps<{documents:{data:Doc[];links:{url:string|null;label:string;active:boolean}[]};search:string}>();
const search=ref(props.search),editing=ref<number|null>(null),fileKey=ref(0);
const form=useForm({title:'',description:'',category:'',thumbnail_url:'',access:'public',enabled:false,file:null as File|null});
function edit(d:Doc){editing.value=d.id;form.title=d.title;form.description=d.description??'';form.category=d.category??'';form.thumbnail_url=d.thumbnail_url??'';form.access=d.access;form.enabled=d.enabled;form.file=null;form.clearErrors();fileKey.value++;}
function reset(){editing.value=null;form.reset();form.clearErrors();fileKey.value++;}
function save(){form.post(editing.value?`/admin/cms-documents/${editing.value}`:'/admin/cms-documents',{forceFormData:true,preserveScroll:true,onSuccess:reset});}
function filter(){router.get('/admin/cms-documents',{search:search.value},{preserveState:true});}
</script>
<template><Head title="Document Library"/><div class="space-y-5 p-6">
 <h1 class="text-2xl font-semibold">Document Library</h1><p class="text-muted-foreground">Manage reusable resources. Enabled documents are available by their direct download link according to access settings, even before a page is published. Changes apply to all linked pages immediately.</p>
 <form class="space-y-3 rounded border p-4" @submit.prevent="save"><h2 class="font-semibold">{{editing?'Edit document':'Upload document'}}</h2>
  <label class="block text-sm">Title<input v-model="form.title" required maxlength="200" class="w-full rounded border bg-background p-2"/></label>
  <label class="block text-sm">Description<textarea v-model="form.description" maxlength="2000" class="w-full rounded border bg-background p-2"/></label>
  <label class="block text-sm">Category<input v-model="form.category" maxlength="100" class="w-full rounded border bg-background p-2"/></label>
  <details class="rounded border p-2"><summary class="cursor-pointer text-sm">Optional public thumbnail</summary><CmsImageField v-model="form.thumbnail_url" block-type="resources" :can-use-asset-library="false"/></details>
  <label class="block text-sm">Access<select v-model="form.access" class="w-full rounded border bg-background p-2"><option value="public">Public</option><option value="verified">Signed-in verified accounts only</option></select></label>
  <label class="flex gap-2 text-sm"><input v-model="form.enabled" type="checkbox"/> Enable downloads</label>
  <label class="block text-sm">{{editing?'Replace file (optional)':'File'}}<input :key="fileKey" type="file" :required="!editing" accept=".pdf,.docx,.xlsx,.txt" class="block w-full rounded border p-2" @change="form.file=($event.target as HTMLInputElement).files?.[0]??null"/></label>
  <p class="text-xs text-muted-foreground">PDF, DOCX, XLSX or TXT, up to 10 MB. Do not upload confidential documents with public access.</p>
  <p v-for="(message,key) in form.errors" :key="key" class="text-sm text-destructive">{{message}}</p>
  <div class="flex gap-2"><button type="submit" :disabled="form.processing" class="rounded border px-3 py-2">{{editing?'Save changes':'Upload'}}</button><button v-if="editing" type="button" class="rounded border px-3 py-2" @click="reset">Cancel</button></div>
 </form>
 <form class="flex gap-2" @submit.prevent="filter"><input v-model="search" maxlength="200" placeholder="Search title or category" class="flex-1 rounded border bg-background p-2"/><button class="rounded border px-3">Search</button></form>
 <article v-for="d in documents.data" :key="d.id" class="flex flex-wrap items-center justify-between gap-3 rounded border p-4"><div class="min-w-0 space-y-1 break-words"><h2 class="font-medium">{{d.title}}</h2><p class="text-sm text-muted-foreground">{{d.category||'Uncategorized'}} · {{d.extension.toUpperCase()}} · {{resourceSize(d.size)}} · {{d.enabled?'Enabled':'Disabled'}} · {{d.access==='public'?'Public':'Verified accounts'}} · {{d.download_count}} download requests</p><p v-if="d.description" class="text-sm">{{d.description}}</p></div><div class="flex gap-3"><a v-if="d.enabled" :href="`/cms-documents/${d.public_id}/download`" class="underline">Download</a><button type="button" class="underline" @click="edit(d)">Edit / replace</button></div></article>
 <p v-if="!documents.data.length" class="text-muted-foreground">No documents found.</p>
 <nav class="flex flex-wrap gap-2" aria-label="Document pages"><template v-for="(link,i) in documents.links" :key="i"><Link v-if="link.url" :href="link.url" class="rounded border px-2 py-1" :aria-current="link.active?'page':undefined">{{link.label.replace('&laquo;','«').replace('&raquo;','»')}}</Link></template></nav>
</div></template>
