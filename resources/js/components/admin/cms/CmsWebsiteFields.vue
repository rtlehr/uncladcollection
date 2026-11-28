<script setup lang="ts">
import { computed } from 'vue';
import { websiteBlocks, type WebsiteSettings, type WebsiteField } from '@/lib/cmsWebsiteBlocks';
const props=defineProps<{type:string;settings:WebsiteSettings}>();
const emit=defineEmits<{change:[key:string,value:string|number]}>();
const definition=computed(()=>websiteBlocks[props.type]);
const value=(f:WebsiteField)=>props.settings[f.key]??definition.value.defaults[f.key]??'';
function change(f:WebsiteField,event:Event){const el=event.target as HTMLInputElement;emit('change',f.key,f.kind==='toggle'?Number(el.checked):f.kind==='number'?Number(el.value):el.value);}
</script>
<template>
 <div v-if="definition" class="space-y-3">
  <p v-if="definition.hint" class="text-xs text-muted-foreground">{{definition.hint}}</p>
  <template v-for="f in definition.fields" :key="f.key">
   <label v-if="f.key!=='links'||settings.source==='custom'" class="block text-sm">
    <span v-if="f.kind==='toggle'" class="flex items-center gap-2"><input type="checkbox" :checked="Number(value(f))===1" @change="change(f,$event)"/>{{f.label}}</span>
    <template v-else>{{f.label}}
     <select v-if="f.kind==='select'" :value="value(f)" class="mt-1 w-full rounded border bg-background p-2" @change="change(f,$event)"><option v-for="o in f.options" :key="o" :value="o">{{o.replaceAll('_',' ')}}</option></select>
     <textarea v-else-if="f.kind==='textarea'" :value="value(f)" rows="4" class="mt-1 w-full rounded border bg-background p-2" @input="change(f,$event)"/>
     <input v-else :type="f.kind==='number'?'number':'text'" :min="f.min" :max="f.max" :value="value(f)" class="mt-1 w-full rounded border bg-background p-2" @input="change(f,$event)"/>
    </template>
    <span v-if="f.hint" class="mt-1 block text-xs text-muted-foreground">{{f.hint}}</span>
   </label>
  </template>
 </div>
</template>
