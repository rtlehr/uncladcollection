<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import PageHeader from '@/components/Shared/PageHeader.vue';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
import { Button } from '@/components/ui/button';
type Location = {id:number;name:string;address:string;hours:string|null;instructions:string|null;is_active:boolean|number};
type Product = {id:number;title:string;pickup_enabled:boolean|number};
const props=defineProps<{locations:Location[];products:{data:Product[];prev_page_url:string|null;next_page_url:string|null};search:string;enabled:boolean}>();
const editing=ref(false), id=ref<number|null>(null), confirm=ref(false), search=ref(props.search);
const form=useForm({name:'',address:'',hours:'',instructions:'',is_active:true});
const assignment=useForm({pickup_enabled:false});
const selected=ref<Product|null>(null);
function edit(l?:Location){id.value=l?.id??null;form.clearErrors();Object.assign(form,{name:l?.name??'',address:l?.address??'',hours:l?.hours??'',instructions:l?.instructions??'',is_active:l?Boolean(l.is_active):true});editing.value=true;}
function save(){const options={preserveScroll:true,onSuccess:()=>{editing.value=false;},onFinish:()=>{confirm.value=false;}};id.value?form.put(`/admin/assets/pickup/${id.value}`,options):form.post('/admin/assets/pickup',options);}
function assign(){if(!selected.value)return;assignment.patch(`/admin/assets/${selected.value.id}/pickup`,{preserveScroll:true,onFinish:()=>{selected.value=null;}});}
function find(){router.get('/admin/assets/pickup',{search:search.value},{preserveState:true,preserveScroll:true});}
const field='block w-full rounded-md border bg-background px-3 py-2 text-sm';
</script>
<template>
<Head title="Local pickup" />
<div class="space-y-6 p-6">
<PageHeader title="Local pickup" description="Manage pickup locations and physical product eligibility." />
<Link href="/admin/assets/shipping" class="underline text-sm">Back to Shipping Management</Link>
<p class="rounded-lg border p-3 text-sm">Local pickup is {{ enabled?'enabled':'disabled' }} for this installation. All physical items must qualify for pickup at a single location. Location addresses and instructions are shown to customers.</p>
<section class="space-y-4"><div class="flex justify-between"><h2 class="text-lg font-semibold">Pickup locations</h2><Button @click="edit()">Add location</Button></div>
<div v-for="l in locations" :key="l.id" class="flex justify-between gap-3 rounded-xl border p-4"><div><h3 class="font-semibold">{{ l.name }} · {{ l.is_active?'Active':'Inactive' }}</h3><p class="whitespace-pre-line text-sm">{{ l.address }}</p><p class="text-sm">{{ l.hours }}</p><p class="whitespace-pre-line text-sm">{{ l.instructions }}</p></div><Button variant="outline" @click="edit(l)">Edit</Button></div>
<form v-if="editing" class="space-y-3 rounded-xl border p-4" @submit.prevent="confirm=true"><label class="block text-sm">Name<input v-model="form.name" required maxlength="120" :class="field" /></label><label class="block text-sm">Public pickup address<textarea v-model="form.address" required maxlength="500" :class="field" /></label><label class="block text-sm">Business hours<input v-model="form.hours" maxlength="500" :class="field" /></label><label class="block text-sm">Pickup instructions<textarea v-model="form.instructions" maxlength="2000" :class="field" /></label><label class="flex gap-2"><input v-model="form.is_active" type="checkbox" /> Active location</label><p v-for="(error,key) in form.errors" :key="key" class="text-sm text-red-600">{{ error }}</p><div class="flex gap-2"><Button type="submit" :disabled="form.processing">Save location</Button><Button type="button" variant="outline" @click="editing=false">Cancel</Button></div></form></section>
<section class="space-y-3"><h2 class="text-lg font-semibold">Product eligibility</h2><form class="flex flex-wrap gap-2" @submit.prevent="find"><input v-model="search" placeholder="Search products" class="rounded-md border bg-background px-3"/><Button>Search</Button><Button type="button" variant="outline" @click="search='';find()">Clear filters</Button></form><div v-for="p in products.data" :key="p.id" class="flex items-center justify-between rounded-lg border p-3"><div>{{ p.title }}<p class="text-sm text-muted-foreground">{{ p.pickup_enabled?'Pickup available':'Shipping only' }}</p></div><Button variant="outline" :disabled="assignment.processing" @click="selected=p;assignment.pickup_enabled=!p.pickup_enabled">{{ p.pickup_enabled?'Disable pickup':'Enable pickup' }}</Button></div><div class="flex gap-4"><Link v-if="products.prev_page_url" :href="products.prev_page_url" preserve-state>Previous</Link><Link v-if="products.next_page_url" :href="products.next_page_url" preserve-state>Next</Link></div><p v-for="(error,key) in assignment.errors" :key="key" class="text-sm text-red-600">{{ error }}</p></section>
<ConfirmActionDialog v-model:open="confirm" title="Save pickup location?" description="Changes apply to future orders. Existing pickup orders retain their original location details." confirm-label="Save location" :loading="form.processing" @confirm="save" />
<ConfirmActionDialog :open="selected!==null" @update:open="v=>{if(!v)selected=null}" title="Change pickup eligibility?" :description="`Update pickup availability for ${selected?.title??'this product'}?`" confirm-label="Save eligibility" :loading="assignment.processing" @confirm="assign" />
</div>
</template>
