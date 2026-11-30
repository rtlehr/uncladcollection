<script setup lang="ts">
import { computed } from 'vue';
const props=defineProps<{layout:{sections:unknown[]}}>();
type Node={id?:string;width?:number;type?:string;settings?:Record<string,unknown>;columns?:Node[];blocks?:Node[]};
const sections=computed(()=>props.layout.sections as Node[]);
function label(b:Node){return String(b.type??'block').replaceAll('_',' ');}
function excerpt(b:Node){const s=b.settings??{}; const value=s.title??s.heading??s.text??s.label; return typeof value==='string'?value.replace(/<[^>]*>/g,' ').slice(0,65):'';}
function columns(s:Node){return (s.columns??[]).map(c=>`${Math.max(1,Math.min(100,Number(c.width)||100))}fr`).join(' ');}
</script>
<template>
 <div class="space-y-1.5 rounded border bg-background p-2" aria-label="Template structure preview">
  <div v-for="(s,i) in sections.slice(0,4)" :key="i" class="grid gap-1 rounded border bg-muted/30 p-1" :style="{gridTemplateColumns:columns(s)}">
   <div v-for="(c,j) in s.columns" :key="j" class="min-w-0 space-y-1">
    <div v-for="(b,k) in (c.blocks??[]).slice(0,4)" :key="k" class="overflow-hidden rounded border bg-background px-1.5 py-1 text-[10px] leading-tight">
     <div class="truncate font-medium capitalize">{{label(b)}}</div><div v-if="excerpt(b)" class="truncate text-muted-foreground">{{excerpt(b)}}</div>
    </div>
    <p v-if="!c.blocks?.length" class="p-1 text-[10px] text-muted-foreground">Empty column</p>
    <p v-else-if="c.blocks.length>4" class="text-[10px] text-muted-foreground">+{{c.blocks.length-4}} blocks</p>
   </div>
  </div>
  <p v-if="sections.length>4" class="text-[10px] text-muted-foreground">+{{sections.length-4}} sections</p>
  <p v-if="!sections.length" class="text-xs text-muted-foreground">Empty layout</p>
 </div>
</template>
