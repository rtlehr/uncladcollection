<script setup lang="ts">
import {computed} from 'vue';
import {testimonials,type TestimonialSettings} from '@/lib/cmsTestimonials';
import {gallerySafeUrl} from '@/lib/cmsGallery';
import type {CmsDevice} from '@/lib/cmsStyle';
const props=defineProps<{settings:TestimonialSettings;device:CmsDevice;preview?:boolean}>();
const items=computed(()=>testimonials(props.settings));
const columns=computed(()=>Math.max(1,Math.min(props.device==='desktop'?4:props.device==='tablet'?3:2,Number(props.settings[props.device+'_columns'])||1)));
const gap=computed(()=>`${Math.max(0,Math.min(40,Number(props.settings.gap)||0))}px`);
const align=computed(()=>props.settings.align==='center'?'center':props.settings.align==='right'?'right':'left');
const color=(v:unknown)=>typeof v==='string'&&/^#[0-9a-f]{6}$/i.test(v)?v:undefined;
</script>
<template>
 <p v-if="!items.length&&preview" class="rounded border border-dashed p-4 text-sm text-muted-foreground">Add genuine customer testimonials in the block settings.</p>
 <div v-else-if="items.length" class="grid min-w-0 w-full" :style="{gridTemplateColumns:`repeat(${columns},minmax(0,1fr))`,gap}">
  <figure v-for="(item,i) in items" :key="i" class="flex min-w-0 flex-col gap-3 break-words" :class="settings.variant==='card'?'rounded-lg border p-4':''" :style="{textAlign:align,backgroundColor:settings.variant==='card'?color(settings.card_background):undefined}">
   <div v-if="Number(settings.show_rating)===1&&item.rating!==null" role="img" :aria-label="`${item.rating} out of 5 stars`" :style="{color:color(settings.rating_color)??'#b7791f'}"><span aria-hidden="true">{{'★'.repeat(item.rating)}}{{'☆'.repeat(5-item.rating)}}</span></div>
   <blockquote class="flex-1 whitespace-pre-wrap">{{item.quote}}</blockquote>
   <figcaption class="flex items-center gap-3" :class="align==='center'?'justify-center':align==='right'?'justify-end':''">
    <img v-if="Number(settings.show_avatar)===1&&gallerySafeUrl(item.src)" :src="item.src" alt="" loading="lazy" class="size-12 shrink-0 rounded-full object-cover"/>
    <div class="min-w-0"><p class="font-semibold">{{item.name}}</p><p v-if="item.role" class="text-sm opacity-80">{{item.role}}</p></div>
   </figcaption>
  </figure>
 </div>
</template>
