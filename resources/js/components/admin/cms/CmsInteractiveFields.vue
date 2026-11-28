<script setup lang="ts">
import { computed, ref } from 'vue';
import CmsRichTextModal from './CmsRichTextModal.vue';
import {interactiveItems,type InteractiveSettings,type InteractiveItem} from '@/lib/cmsInteractive';
const props=defineProps<{type:string;settings:InteractiveSettings;canUseAssetLibrary?:boolean}>();
const emit=defineEmits<{change:[key:string,value:string|number]}>();
const items=computed(()=>interactiveItems(props.settings));
const active=ref(0);
const label=computed(()=>props.type==='faq'?'Question':props.type==='tabs'?'Tab':'Panel');
function save(value:InteractiveItem[]){emit('change','items',JSON.stringify(value));}
function edit(index:number,patch:Partial<InteractiveItem>){save(items.value.map((item,i)=>i===index?{...item,...patch}:item));}
function add(){if(items.value.length>=20)return;active.value=items.value.length;save([...items.value,{label:`New ${label.value.toLowerCase()}`,html:'<p>Enter your content here.</p>'}]);}
function move(index:number,delta:number){const next=[...items.value];const target=index+delta;if(target<0||target>=next.length)return;[next[index],next[target]]=[next[target],next[index]];active.value=target;save(next);}
function remove(index:number){if(items.value.length<=1)return;save(items.value.filter((_,i)=>i!==index));active.value=Math.max(0,index-1);}
const colors=[['label_color','Question / label text'],['label_background','Question / label background'],['body_color','Answer / content text'],['body_background','Answer / content background']];
function value(event:Event){return (event.target as HTMLInputElement).value;}
</script>
<template>
 <div class="space-y-3">
  <div v-for="(item,i) in items" :key="i" class="rounded border p-2 space-y-2">
   <div class="flex flex-wrap items-center gap-1"><button type="button" class="min-w-0 flex-1 truncate text-left text-sm font-medium" :aria-expanded="active===i" @click="active=active===i?-1:i">{{i+1}}. {{item.label}}</button><button type="button" class="rounded border px-2 disabled:opacity-40" :disabled="i===0" aria-label="Move item up" @click="move(i,-1)">↑</button><button type="button" class="rounded border px-2 disabled:opacity-40" :disabled="i===items.length-1" aria-label="Move item down" @click="move(i,1)">↓</button></div>
   <template v-if="active===i"><label class="block text-sm">{{label}}<input :value="item.label" maxlength="300" class="mt-1 w-full rounded border bg-background p-2" @input="edit(i,{label:value($event)})"/></label><div class="text-sm">{{type==='faq'?'Answer':'Content'}}<CmsRichTextModal :key="i" :model-value="item.html" :title="type==='faq'?'Edit answer':'Edit content'" :max-length="5000" :can-use-asset-library="canUseAssetLibrary" @update:model-value="edit(i,{html:$event})"/></div><p v-if="item.html.length>5000" class="text-xs text-red-600">Content exceeds 5,000 HTML characters.</p><button type="button" :disabled="items.length<=1" class="rounded border px-2 py-1 text-xs text-red-600 disabled:opacity-40" @click="remove(i)">Remove {{label.toLowerCase()}}</button></template>
  </div>
  <button type="button" :disabled="items.length>=20" class="w-full rounded border p-2 text-sm disabled:opacity-40" @click="add">+ Add {{label.toLowerCase()}} ({{items.length}}/20)</button>
  <template v-if="type!=='tabs'"><label class="block text-sm">Initially open<select :value="settings.initial" class="mt-1 w-full rounded border bg-background p-2" @change="emit('change','initial',value($event))"><option value="first">First item</option><option value="none">None</option></select></label><label class="flex items-center gap-2 text-sm"><input type="checkbox" :checked="Number(settings.multiple)===1" @change="emit('change','multiple',Number(($event.target as HTMLInputElement).checked))"/>Allow multiple open items</label><label class="block text-sm">Expand icon<select :value="settings.icon" class="mt-1 w-full rounded border bg-background p-2" @change="emit('change','icon',value($event))"><option value="chevron">Chevron</option><option value="plus">Plus / minus</option></select></label></template>
  <details class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Item appearance</summary><div class="mt-2 space-y-2"><label v-for="[key,title] in colors" :key="key" class="block text-sm">{{title}}<span class="flex items-center gap-2"><input type="color" :value="settings[key]||'#000000'" @input="emit('change',key,value($event))"/><span class="text-xs">{{settings[key]||'Inherited'}}</span><button type="button" class="ml-auto rounded border px-2 py-1 text-xs" @click="emit('change',key,'')">Reset</button></span></label><label v-for="[key,title,min,max] in [['label_size','Label font size',10,40],['body_size','Content font size',10,40],['gap','Item gap',0,40]] as const" :key="key" class="block text-sm">{{title}} (px)<input type="number" :min="min" :max="max" :value="settings[key]" class="mt-1 w-full rounded border bg-background p-2" @change="emit('change',key,Math.max(min,Math.min(max,Number(value($event))||min)))"/></label></div></details>
 </div>
</template>
