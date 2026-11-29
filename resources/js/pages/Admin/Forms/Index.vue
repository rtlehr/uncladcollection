<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
defineProps<{canViewSubmissions:boolean;forms:{id:number;name:string;revision:number;published_revision:number|null;archived_at:string|null}[]}>();
const create=useForm({name:''});
</script>
<template>
<Head title="Form Manager" />
<AppLayout><div class="space-y-5 p-6">
 <h1 class="text-2xl font-semibold">Form Manager</h1><p class="text-muted-foreground">Create reusable forms and manage saved and published definitions. Published forms can receive public submissions.</p>
 <Link v-if="canViewSubmissions" href="/admin/cms-forms/submissions" class="underline">All submissions</Link>
 <form class="flex flex-wrap items-end gap-2" @submit.prevent="create.post('/admin/cms-forms')"><label class="space-y-1">New form name<Input v-model="create.name" maxlength="150" required /></label><Button :disabled="create.processing">Create form</Button><p v-if="create.errors.name" class="text-sm text-destructive">{{create.errors.name}}</p></form>
 <div v-for="f in forms" :key="f.id" class="flex flex-wrap items-center justify-between gap-3 rounded border p-4"><div><p class="font-medium">{{f.name}}</p><p class="text-sm text-muted-foreground">{{f.archived_at?'Archived':f.published_revision===null?'Draft':f.published_revision===f.revision?'Published':'Published · unpublished changes'}} · Revision {{f.revision}}</p></div><div class="flex gap-3"><Link v-if="canViewSubmissions" :href="`/admin/cms-forms/submissions?form=${f.id}`" class="underline">Submissions</Link><Link :href="`/admin/cms-forms/${f.id}`" class="underline">Edit form</Link></div></div>
 <p v-if="!forms.length" class="text-muted-foreground">No forms yet.</p>
</div></AppLayout>
</template>
