<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive, computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
import { ref } from 'vue';
type Row={id:number;form_name:string;form_revision:number;status:string;read_at:string|null;created_at:string};
const props=defineProps<{submissions:{data:Row[];total:number;prev_page_url:string|null;next_page_url:string|null};forms:{id:number;name:string}[];statuses:string[];filters:Record<string,string|number|boolean|null>;canManage:boolean;canExport:boolean}>();
const base='/admin/cms-forms/submissions';
const filters=reactive({form:String(props.filters.form??''),status:String(props.filters.status??''),q:String(props.filters.q??''),from:String(props.filters.from??''),to:String(props.filters.to??''),unread:!!Number(props.filters.unread??0)});
function params(){return Object.fromEntries(Object.entries({...filters,unread:filters.unread?'1':''}).filter(([,v])=>v!==''));}
function search(){router.get(base,params(),{preserveState:true,preserveScroll:true});}
function reset(){Object.assign(filters,{form:'',status:'',q:'',from:'',to:'',unread:false});search();}
const exportUrl=computed(()=>base+'/export?'+new URLSearchParams(Object.fromEntries(Object.entries(props.filters).filter(([,v])=>v!==null&&v!==''&&v!==false).map(([k,v])=>[k,String(v===true?1:v)]))).toString());
const confirmExport=ref(false);const format=ref('csv');
function download(){confirmExport.value=false;window.location.assign(format.value==='excel'?exportUrl.value.replace('/export?','/excel?'):exportUrl.value);}
const label=(s:string)=>s.replaceAll('_',' ');
</script>
<template><Head title="Form Submissions"/><AppLayout><div class="space-y-5 p-6">
<h1 class="text-2xl font-semibold">Form Submissions</h1><p class="text-muted-foreground">Review incoming responses. Unread indicators are shared across authorized staff.</p>
<form class="grid gap-3 rounded-lg border p-4 md:grid-cols-3" @submit.prevent="search">
<label class="space-y-1 text-sm">Form<select v-model="filters.form" class="block w-full rounded border bg-background p-2"><option value="">All forms</option><option v-for="f in forms" :key="f.id" :value="String(f.id)">{{f.name}}</option></select></label>
<label class="space-y-1 text-sm">Status<select v-model="filters.status" class="block w-full rounded border bg-background p-2"><option value="">All statuses</option><option v-for="s in statuses" :key="s" :value="s">{{label(s)}}</option></select></label>
<label class="space-y-1 text-sm">Search answers or form name<Input v-model="filters.q" maxlength="150"/></label>
<label class="space-y-1 text-sm">From<Input v-model="filters.from" type="date"/></label><label class="space-y-1 text-sm">To<Input v-model="filters.to" type="date"/></label>
<label class="flex items-center gap-2"><input v-model="filters.unread" type="checkbox"/> Unread only</label>
<div class="flex gap-2"><Button type="submit">Apply filters</Button><Button type="button" variant="outline" @click="reset">Reset</Button></div>
<p v-if="$page.props.errors && Object.keys($page.props.errors).length" class="text-sm text-destructive">{{Object.values($page.props.errors).join(' ')}}</p>
</form>
<div class="flex items-center justify-between gap-3"><p>{{submissions.total}} submissions</p><Button v-if="canExport" variant="outline" @click="format='csv';confirmExport=true">Export filtered CSV</Button><Button v-if="canExport" variant="outline" @click="format='excel';confirmExport=true">Export Excel</Button></div>
<div class="overflow-x-auto rounded border"><table class="w-full text-left text-sm"><thead class="bg-muted"><tr><th class="p-3">Submission</th><th class="p-3">Form</th><th class="p-3">Status</th><th class="p-3">Received</th><th class="p-3">Action</th></tr></thead><tbody><tr v-for="s in submissions.data" :key="s.id" class="border-t"><td class="p-3">#{{s.id}} <span v-if="!s.read_at" class="ml-1 font-semibold text-amber-600">Unread</span></td><td class="p-3">{{s.form_name}}<div class="text-muted-foreground">Revision {{s.form_revision}}</div></td><td class="p-3 capitalize">{{label(s.status)}}</td><td class="p-3">{{new Date(s.created_at).toLocaleString()}}</td><td class="p-3"><Link :href="`${base}/${s.id}`" class="underline">View</Link></td></tr><tr v-if="!submissions.data.length"><td colspan="5" class="p-6 text-center text-muted-foreground">No matching submissions.</td></tr></tbody></table></div>
<div class="flex gap-4"><Link v-if="submissions.prev_page_url" :href="submissions.prev_page_url" class="underline">Previous</Link><Link v-if="submissions.next_page_url" :href="submissions.next_page_url" class="underline">Next</Link></div>
<ConfirmActionDialog v-model:open="confirmExport" title="Export submitted information?" description="The exported file contains personal information from all matching submissions. Store it securely." confirm-label="Download" @confirm="download"/>
</div></AppLayout></template>
