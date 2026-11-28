<script setup lang="ts">
import { ref, watch, onBeforeUnmount } from 'vue';
import { FolderOpen, Save, Copy, Trash2, ArrowUp, ArrowDown, ArrowLeft, ArrowRight, Ellipsis, Link2, ClipboardCopy, ClipboardPaste, ChevronLeft, ChevronRight } from '@lucide/vue';
import { DropdownMenu, DropdownMenuTrigger, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
type Saved = {id:number;name:string;is_shared:boolean};
const props=defineProps<{expanded:boolean;scope:'Section'|'Column'|'Block';styles:Saved[];designs?:Saved[];locked?:boolean;canManageShared:boolean;canDuplicate:boolean;canPrevious:boolean;canNext:boolean;canRemove:boolean;canPaste:boolean;linked?:boolean}>();
const emit=defineEmits<{loadStyle:[id:number,linked:boolean];loadDesign:[id:number,linked:boolean];saveStyle:[];manage:[];copy:[];paste:[];duplicate:[];previous:[];next:[];remove:[];toggle:[]}>();
const open=ref(false);const actionsOpen=ref(false);let timer:ReturnType<typeof setTimeout>|undefined;
function cancelClose(){if(timer!==undefined)clearTimeout(timer);}
function enter(e:PointerEvent){if(e.pointerType==='mouse'){cancelClose();open.value=true;}}
function leave(e:PointerEvent){if(e.pointerType==='mouse'){cancelClose();timer=setTimeout(()=>{open.value=false;},250);}}
watch(()=>props.expanded, expanded=>{if(!expanded){cancelClose();open.value=false;actionsOpen.value=false;}});
onBeforeUnmount(cancelClose);
</script>
<template>
 <div v-if="scope==='Section' || !locked || linked" class="ml-auto flex max-w-full min-w-0 items-center justify-end gap-1 text-foreground" @click.stop>
  <Transition name="toolbar-slide">
   <div v-if="expanded" class="toolbar-slide-grid min-w-0" :inert="!expanded">
    <div class="flex min-w-0 flex-wrap items-center justify-end gap-0.5 overflow-hidden">
  <DropdownMenu v-if="!locked" v-model:open="open" :modal="false">
   <DropdownMenuTrigger as-child><button type="button" class="rounded p-1 hover:bg-accent" :title="`Load ${scope.toLowerCase()} design or style`" :aria-label="`Load ${scope.toLowerCase()} design or style`" @pointerenter="enter" @pointerleave="leave"><FolderOpen class="size-4"/></button></DropdownMenuTrigger>
   <DropdownMenuContent align="end" class="w-60" @pointerenter="cancelClose" @pointerleave="leave" @close-auto-focus="cancelClose">
    <template v-if="scope==='Section'">
     <DropdownMenuLabel>Saved designs</DropdownMenuLabel>
     <DropdownMenuItem v-if="!designs?.length" disabled>No saved section designs</DropdownMenuItem>
     <template v-for="d in designs" :key="d.id">
      <DropdownMenuItem class="break-words" @select="emit('loadDesign',d.id,false)">{{d.name}} <span v-if="d.is_shared" class="text-xs text-muted-foreground">· Copy</span></DropdownMenuItem>
      <DropdownMenuItem v-if="d.is_shared" class="pl-5 text-xs break-words" @select="emit('loadDesign',d.id,true)"><Link2/>Link {{d.name}}</DropdownMenuItem>
     </template>
     <DropdownMenuSeparator/>
    </template>
    <DropdownMenuLabel>Saved styles</DropdownMenuLabel>
    <DropdownMenuItem v-if="!styles.length" disabled>No saved styles</DropdownMenuItem>
    <template v-for="s in styles" :key="s.id">
     <DropdownMenuItem class="break-words" @select="emit('loadStyle',s.id,false)">{{s.name}} <span v-if="s.is_shared" class="text-xs text-muted-foreground">· Copy</span></DropdownMenuItem>
     <DropdownMenuItem v-if="s.is_shared||canManageShared" class="pl-5 text-xs break-words" @select="emit('loadStyle',s.id,true)"><Link2/>Link {{s.name}}</DropdownMenuItem>
    </template>
    <DropdownMenuSeparator/><DropdownMenuItem @select="emit('copy')"><ClipboardCopy/>Copy style</DropdownMenuItem><DropdownMenuItem :disabled="!canPaste" @select="emit('paste')"><ClipboardPaste/>Paste style</DropdownMenuItem><DropdownMenuItem @select="emit('manage')">Manage saved styles</DropdownMenuItem>
   </DropdownMenuContent>
  </DropdownMenu>
  <button v-if="!locked" type="button" class="rounded p-1 hover:bg-accent" :title="`Save ${scope.toLowerCase()}${scope==='Section'?' design or style':' style'}`" :aria-label="`Save ${scope.toLowerCase()}${scope==='Section'?' design or style':' style'}`" @click="emit('saveStyle')"><Save class="size-4"/></button>
  <DropdownMenu v-if="scope!=='Section' && !locked" v-model:open="actionsOpen" :modal="false">
   <DropdownMenuTrigger as-child><button type="button" class="rounded p-1 hover:bg-accent" :title="`${scope} actions`" :aria-label="`${scope} actions`"><Ellipsis class="size-4"/></button></DropdownMenuTrigger>
   <DropdownMenuContent align="end">
    <DropdownMenuItem :disabled="!canPrevious" @select="emit('previous')"><component :is="scope==='Column'?ArrowLeft:ArrowUp"/>Move {{scope==='Column'?'left':'up'}}</DropdownMenuItem>
    <DropdownMenuItem :disabled="!canNext" @select="emit('next')"><component :is="scope==='Column'?ArrowRight:ArrowDown"/>Move {{scope==='Column'?'right':'down'}}</DropdownMenuItem>
    <DropdownMenuItem :disabled="!canDuplicate" @select="emit('duplicate')"><Copy/>Duplicate</DropdownMenuItem>
    <DropdownMenuItem @select="emit('copy')"><ClipboardCopy/>Copy style</DropdownMenuItem><DropdownMenuItem :disabled="!canPaste" @select="emit('paste')"><ClipboardPaste/>Paste style</DropdownMenuItem>
   </DropdownMenuContent>
  </DropdownMenu>
  <template v-if="scope==='Section'">
   <button v-if="!locked" type="button" class="rounded p-1 hover:bg-accent disabled:opacity-30" title="Duplicate section" aria-label="Duplicate section" :disabled="!canDuplicate" @click="emit('duplicate')"><Copy class="size-4"/></button>
   <button type="button" class="rounded p-1 hover:bg-accent disabled:opacity-30" title="Move section up" aria-label="Move section up" :disabled="!canPrevious" @click="emit('previous')"><ArrowUp class="size-4"/></button>
   <button type="button" class="rounded p-1 hover:bg-accent disabled:opacity-30" title="Move section down" aria-label="Move section down" :disabled="!canNext" @click="emit('next')"><ArrowDown class="size-4"/></button>
   <button type="button" class="rounded p-1 hover:bg-accent hover:text-destructive" title="Remove section" aria-label="Remove section" @click="emit('remove')"><Trash2 class="size-4"/></button>
  </template>
  <button v-if="scope!=='Section' && !locked" type="button" class="rounded p-1 hover:bg-accent hover:text-destructive disabled:opacity-30" :title="`Remove ${scope.toLowerCase()}`" :aria-label="`Remove ${scope.toLowerCase()}`" :disabled="!canRemove" @click="emit('remove')"><Trash2 class="size-4"/></button>
  <Link2 v-if="linked" class="size-4 text-muted-foreground" aria-label="Linked element"/>
    </div>
   </div>
  </Transition>
  <button type="button" class="shrink-0 rounded p-1 hover:bg-accent focus-visible:outline focus-visible:outline-2" :title="`${expanded?'Hide':'Show'} ${scope.toLowerCase()} actions`" :aria-label="`${expanded?'Hide':'Show'} ${scope.toLowerCase()} actions`" :aria-expanded="expanded" @click="emit('toggle')">
   <component :is="expanded ? ChevronRight : ChevronLeft" class="size-4"/>
  </button>
 </div>
</template>

<style scoped>
.toolbar-slide-grid { display: grid; grid-template-columns: minmax(0, 1fr); }
.toolbar-slide-enter-active, .toolbar-slide-leave-active { transition: grid-template-columns 180ms ease, opacity 180ms ease; }
.toolbar-slide-enter-from, .toolbar-slide-leave-to { grid-template-columns: minmax(0, 0fr); opacity: 0; }
@media (prefers-reduced-motion: reduce) {
 .toolbar-slide-enter-active, .toolbar-slide-leave-active { transition: none; }
}
</style>
