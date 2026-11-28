<script setup lang="ts">
import { computed, ref, watch, useId } from 'vue';
import CmsRichText from '@/components/admin/cms/CmsRichText.vue';
import {interactiveItems,type InteractiveSettings} from '@/lib/cmsInteractive';
const props=defineProps<{type:string;settings:InteractiveSettings;blockId:string}>();
const items=computed(()=>interactiveItems(props.settings));
const uid=useId();
const opened=ref<number[]>([]);const selected=ref(0);
watch(()=>[props.blockId,props.type,props.settings.initial,props.settings.multiple,items.value.length],()=>{opened.value=props.settings.initial==='none'?[]:[0];selected.value=0;},{immediate:true});
function toggle(i:number){opened.value=opened.value.includes(i)?opened.value.filter(x=>x!==i):Number(props.settings.multiple)===1?[...opened.value,i]:[i];}
const labelStyle=computed(()=>({color:String(props.settings.label_color||'inherit'),backgroundColor:String(props.settings.label_background||'transparent'),fontSize:`${Number(props.settings.label_size)||16}px`}));
const bodyStyle=computed(()=>({color:String(props.settings.body_color||'inherit'),backgroundColor:String(props.settings.body_background||'transparent'),fontSize:`${Number(props.settings.body_size)||14}px`}));
function keyTab(event:KeyboardEvent,i:number){const n=items.value.length;if(!n)return;let next=i;if(event.key==='ArrowRight')next=(i+1)%n;else if(event.key==='ArrowLeft')next=(i+n-1)%n;else if(event.key==='Home')next=0;else if(event.key==='End')next=n-1;else return;event.preventDefault();selected.value=next;document.getElementById(`${uid}-tab-${next}`)?.focus();}
</script>
<template>
 <div class="w-full min-w-0" :style="{'--item-gap':`${Number(settings.gap??8)}px`}" @click.stop>
  <template v-if="type==='tabs'">
   <div role="tablist" aria-label="Content tabs" class="flex flex-wrap border-b" :style="{gap:'var(--item-gap)'}"><button v-for="(item,i) in items" :id="`${uid}-tab-${i}`" :key="i" type="button" role="tab" :aria-selected="selected===i" :aria-controls="`${uid}-panel-${i}`" :tabindex="selected===i?0:-1" class="rounded-t border px-3 py-2 text-left break-words" :class="selected===i?'font-semibold border-b-2 border-b-current':'opacity-80'" :style="labelStyle" @click="selected=i" @keydown="keyTab($event,i)">{{item.label}}</button></div>
   <div v-for="(item,i) in items" v-show="selected===i" :id="`${uid}-panel-${i}`" :key="i" role="tabpanel" :aria-labelledby="`${uid}-tab-${i}`" tabindex="0" class="border border-t-0 p-3 interactive-content" :style="bodyStyle"><CmsRichText :model-value="item.html" readonly/></div>
  </template>
  <div v-else class="flex flex-col" :style="{gap:'var(--item-gap)'}"><div v-for="(item,i) in items" :key="i" class="overflow-hidden rounded border"><button type="button" :aria-expanded="opened.includes(i)" :aria-controls="`${uid}-answer-${i}`" class="flex w-full items-center justify-between gap-2 p-3 text-left font-medium" :style="labelStyle" @click="toggle(i)"><span class="min-w-0 break-words">{{item.label}}</span><span aria-hidden="true" class="shrink-0">{{settings.icon==='plus'?(opened.includes(i)?'−':'+'):(opened.includes(i)?'⌃':'⌄')}}</span></button><div v-show="opened.includes(i)" :id="`${uid}-answer-${i}`" class="border-t p-3 interactive-content" :style="bodyStyle"><CmsRichText :model-value="item.html" readonly/></div></div></div>
 </div>
</template>
<style scoped>.interactive-content :deep(.cms-rich-text){font-size:inherit;}</style>
