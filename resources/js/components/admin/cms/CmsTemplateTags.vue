<script setup lang="ts">
import { computed, ref } from 'vue';
const props=defineProps<{modelValue:string[]; existing:string[]; disabled?:boolean}>();
const emit=defineEmits<{'update:modelValue':[value:string[]]}>();
const query=ref(''), open=ref(false);
const key=(s:string)=>s.trim().toLowerCase();
function distance(a:string,b:string){let row=Array.from({length:b.length+1},(_,i)=>i);for(let i=1;i<=a.length;i++){const next=[i];for(let j=1;j<=b.length;j++)next[j]=Math.min(next[j-1]+1,row[j]+1,row[j-1]+Number(a[i-1]!==b[j-1]));row=next;}return row[b.length];}
const existing=computed(()=>[...new Map(props.existing.map(t=>[key(t),t])).values()].sort((a,b)=>a.localeCompare(b)));
const selected=computed(()=>new Set(props.modelValue.map(key)));
const exact=computed(()=>existing.value.find(t=>key(t)===key(query.value)));
const suggestions=computed(()=>{const q=key(query.value);return existing.value.filter(t=>!selected.value.has(key(t))).map(t=>({t,rank:!q?0:key(t).startsWith(q)?0:key(t).includes(q)?1:q.length>=4&&distance(q,key(t))<= (q.length>=7?2:1)?2:99})).filter(t=>t.rank<99).sort((a,b)=>a.rank-b.rank||a.t.localeCompare(b.t)).slice(0,10);});
const canAdd=computed(()=>!!key(query.value)&&query.value.trim().length<=40&&!selected.value.has(key(query.value))&&!exact.value&&!query.value.includes(',')&&props.modelValue.length<20);
function add(t:string){if(props.disabled||props.modelValue.length>=20||selected.value.has(key(t)))return;emit('update:modelValue',[...props.modelValue,t.trim()]);query.value='';open.value=false;}
function enter(){if(selected.value.has(key(query.value)))return;if(exact.value)add(exact.value);else if(suggestions.value.length) add(suggestions.value[0].t);else if(canAdd.value)add(query.value);}
</script>
<template>
 <div class="space-y-2 text-xs" @focusout="(e)=>{if(!(e.currentTarget as HTMLElement).contains(e.relatedTarget as Node|null))open=false}">
  <div class="flex flex-wrap gap-1"><span v-for="(t,i) in modelValue" :key="i" class="inline-flex items-center gap-1 rounded bg-muted px-2 py-1">{{t}}<button type="button" :disabled="disabled" :aria-label="`Remove ${t}`" @click="emit('update:modelValue',modelValue.filter((_,j)=>j!==i))">×</button></span></div>
  <label class="block">Tags<input v-model="query" maxlength="40" :disabled="disabled||modelValue.length>=20" placeholder="Type to find or add a tag" class="mt-1 w-full rounded border bg-background p-2" :aria-expanded="open" @focus="open=true" @input="open=true" @keydown.enter.prevent="enter" @keydown.esc.stop.prevent="open=false" @keydown.down.prevent="($event.currentTarget as HTMLElement).parentElement?.nextElementSibling?.querySelector('button')?.focus()"/></label>
  <div v-if="open&&!disabled&&modelValue.length<20" class="max-h-48 overflow-auto rounded border bg-background p-1 shadow-sm" aria-label="Tag suggestions">
   <button v-for="t in suggestions" :key="t.t" type="button" class="block w-full rounded px-2 py-2 text-left hover:bg-muted focus:bg-muted" @click="add(t.t)">{{t.t}} <span v-if="t.rank===2" class="text-muted-foreground">(similar tag)</span></button>
   <button v-if="canAdd" type="button" class="block w-full rounded border-t px-2 py-2 text-left hover:bg-muted" @click="add(query)">Create new tag: “{{query.trim()}}”</button>
   <p v-if="!suggestions.length&&!canAdd" class="p-2 text-muted-foreground">{{selected.has(key(query))?'Tag already added.':'No matching tags.'}}</p>
  </div>
  <p class="text-muted-foreground">Select an existing tag or explicitly create a new one. {{modelValue.length}} / 20 tags.</p>
 </div>
</template>
