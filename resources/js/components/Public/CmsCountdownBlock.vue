<script setup lang="ts">
import {computed,onMounted,onUnmounted,ref} from 'vue';
import {countdownDeadline,countdownParts,type CountdownSettings} from '@/lib/cmsCountdown';
import {gallerySafeUrl} from '@/lib/cmsGallery';
import type {CmsDevice} from '@/lib/cmsStyle';
const props=defineProps<{settings:CountdownSettings;device:CmsDevice;preview?:boolean}>();
const now=ref(Date.now());
let timer:ReturnType<typeof setInterval>|undefined;
onMounted(()=>{now.value=Date.now();timer=setInterval(()=>{now.value=Date.now();},1000);});
onUnmounted(()=>{if(timer!==undefined)clearInterval(timer);});
const deadline=computed(()=>countdownDeadline(props.settings));
const remaining=computed(()=>deadline.value===null?0:Math.max(0,deadline.value-now.value));
const expired=computed(()=>deadline.value!==null&&remaining.value===0);
const parts=computed(()=>countdownParts(props.settings,remaining.value));
const align=computed(()=>props.settings.align==='left'?'left':props.settings.align==='right'?'right':'center');
const color=(v:unknown)=>typeof v==='string'&&/^#[0-9a-f]{6}$/i.test(v)?v:undefined;
const showButton=computed(()=>!!props.settings.button_label&&gallerySafeUrl(String(props.settings.button_url??''))&&(props.settings.button_when==='always'||(expired.value?props.settings.button_when==='after':props.settings.button_when==='before')));
</script>
<template>
 <p v-if="deadline===null&&preview" class="rounded border border-dashed p-4 text-sm text-muted-foreground">Set a countdown date, time and UTC offset in the block settings.</p>
 <p v-else-if="expired&&settings.expired_behavior==='hide'&&preview" class="rounded border border-dashed p-4 text-sm text-muted-foreground">This countdown has expired and is hidden on the public page.</p>
 <div v-else-if="deadline!==null&&!(expired&&settings.expired_behavior==='hide')" class="min-w-0 space-y-3" :style="{textAlign:align}">
  <p v-if="settings.heading" class="text-xl font-semibold whitespace-pre-wrap">{{settings.heading}}</p>
  <div v-if="!expired||settings.expired_behavior==='zero'" role="timer" aria-live="off" class="flex flex-wrap" :style="{justifyContent:align==='left'?'flex-start':align==='right'?'flex-end':'center',gap:`${Math.max(0,Math.min(40,Number(settings.gap)||0))}px`}">
   <div v-for="part in parts" :key="part.label" class="min-w-0 text-center" :class="settings.variant==='tiles'?'rounded-lg border px-3 py-2':'px-1'" :style="{backgroundColor:settings.variant==='tiles'?color(settings.tile_background):undefined}"><div class="font-bold tabular-nums break-all" :class="device==='mobile'?'text-2xl':'text-4xl'" :style="{color:color(settings.number_color)}">{{String(part.value).padStart(2,'0')}}</div><div class="text-xs opacity-80">{{part.label}}</div></div>
  </div>
  <p v-if="expired&&settings.expired_message" class="whitespace-pre-wrap" role="status">{{settings.expired_message}}</p>
  <template v-if="showButton"><span v-if="preview" class="inline-block rounded border px-4 py-2">{{settings.button_label}}</span><a v-else :href="String(settings.button_url)" class="inline-block rounded border bg-primary px-4 py-2 text-primary-foreground hover:underline">{{settings.button_label}}</a></template>
 </div>
</template>
