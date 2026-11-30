<script setup lang="ts">
import { computed, ref } from 'vue';
import RichTextEditorV2 from '@/components/admin/RichTextEditorV2.vue';
import ConfirmActionDialog from '@/components/Shared/ConfirmActionDialog.vue';
import { Dialog, DialogContent, DialogTitle, DialogDescription } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
const props=withDefaults(defineProps<{modelValue:string; title?:string; maxLength?:number; canUseAssetLibrary?:boolean}>(),{title:'Edit content',maxLength:20000});
const emit=defineEmits<{'update:modelValue':[value:string]}>();
const open=ref(false), full=ref(false), discard=ref(false), draft=ref('');
const initial=ref('');
const summary=computed(()=>props.modelValue.replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim().slice(0,160));
function start(){initial.value=props.modelValue;draft.value=props.modelValue;full.value=false;open.value=true;}
function close(){if(draft.value!==initial.value)discard.value=true;else open.value=false;}
function apply(){if(draft.value.length>props.maxLength)return;emit('update:modelValue',draft.value);open.value=false;}
</script>
<template>
 <div class="space-y-2 rounded border p-2">
  <p class="break-words text-sm text-muted-foreground">{{summary||'No text content yet.'}}</p>
  <Button type="button" variant="outline" class="w-full" @click="start">{{title}}</Button>
  <Dialog :open="open" @update:open="v=>{if(!v)close()}">
   <DialogContent :show-close-button="false" :class="full?'h-[96dvh] w-[98vw] max-w-none sm:max-w-none':'max-h-[90dvh] w-[94vw] max-w-[94vw] sm:max-w-5xl'" class="flex flex-col overflow-hidden" @pointer-down-outside.prevent @escape-key-down.prevent>
    <div class="flex items-center justify-between gap-2"><DialogTitle>{{title}}</DialogTitle><Button type="button" variant="outline" size="sm" @click="full=!full">{{full?'Restore size':'Full screen'}}</Button></div>
    <DialogDescription>Edit formatted content, then apply it to your working draft.</DialogDescription>
    <div class="min-h-0 flex-1 overflow-y-auto"><RichTextEditorV2 v-if="open" v-model="draft" cms ai-assist :ai-field="title" :ai-max-length="maxLength" :can-use-asset-library="canUseAssetLibrary" /></div>
    <div class="flex flex-wrap items-center justify-end gap-2"><p class="mr-auto text-xs" :class="draft.length>maxLength?'text-destructive':'text-muted-foreground'">{{draft.length}} / {{maxLength}} HTML characters</p><Button type="button" variant="outline" @click="close">Cancel</Button><Button type="button" :disabled="draft.length>maxLength" @click="apply">Apply Content</Button></div>
   </DialogContent>
  </Dialog>
  <ConfirmActionDialog v-model:open="discard" title="Discard content changes?" description="Your changes in this editor will not be applied." confirm-label="Discard changes" destructive @confirm="discard=false;open=false" />
 </div>
</template>
