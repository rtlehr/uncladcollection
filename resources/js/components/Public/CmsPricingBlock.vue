<script setup lang="ts">
import {computed} from 'vue';
import {pricingPlans,type PricingSettings} from '@/lib/cmsPricing';
import {gallerySafeUrl} from '@/lib/cmsGallery';
import type {CmsDevice} from '@/lib/cmsStyle';
const props=defineProps<{settings:PricingSettings;device:CmsDevice;preview?:boolean}>();
const plans=computed(()=>pricingPlans(props.settings));
const columns=computed(()=>Math.max(1,Math.min(props.device==='desktop'?4:props.device==='tablet'?3:2,Number(props.settings[props.device+'_columns'])||1)));
const gap=computed(()=>`${Math.max(0,Math.min(40,Number(props.settings.gap)||0))}px`);
const align=computed(()=>props.settings.align==='left'?'left':props.settings.align==='right'?'right':'center');
const color=(v:unknown)=>typeof v==='string'&&/^#[0-9a-f]{6}$/i.test(v)?v:undefined;
</script>
<template>
 <p v-if="!plans.length&&preview" class="rounded border border-dashed p-4 text-sm text-muted-foreground">Add pricing plans in the block settings.</p>
 <div v-else-if="plans.length" class="grid min-w-0 w-full" :style="{gridTemplateColumns:`repeat(${columns},minmax(0,1fr))`,gap}">
  <article v-for="(plan,i) in plans" :key="i" class="flex min-w-0 flex-col gap-3 rounded-lg border p-4 break-words" :class="plan.highlighted?'border-2 border-primary':''" :style="{textAlign:align,backgroundColor:color(settings.card_background),borderColor:plan.highlighted?color(settings.accent_color):undefined}">
   <p v-if="plan.highlighted&&plan.badge" class="text-sm font-semibold" :style="{color:color(settings.accent_color)}">{{plan.badge}}</p>
   <p class="text-lg font-semibold">{{plan.name}}</p>
   <p><span class="text-3xl font-bold">{{plan.price}}</span> <span v-if="plan.period" class="text-sm opacity-80">{{plan.period}}</span></p>
   <p v-if="plan.description" class="whitespace-pre-wrap text-sm">{{plan.description}}</p>
   <ul v-if="plan.features.length" class="flex flex-1 flex-col gap-2 text-left text-sm">
    <li v-for="(feature,j) in plan.features" :key="j" class="flex gap-2"><span aria-hidden="true" class="shrink-0">{{feature.included?'✓':'—'}}</span><span class="sr-only">{{feature.included?'Included: ':'Not included: '}}</span><span :class="feature.included?'':'opacity-60'">{{feature.label}}</span></li>
   </ul>
   <div v-else class="flex-1"/>
   <template v-if="plan.button_label&&gallerySafeUrl(plan.button_url)">
    <span v-if="preview" class="rounded border px-4 py-2 text-center font-medium">{{plan.button_label}}</span>
    <a v-else :href="plan.button_url" class="rounded border px-4 py-2 text-center font-medium hover:underline" :class="plan.highlighted?'bg-primary text-primary-foreground':'border-current'">{{plan.button_label}}</a>
   </template>
  </article>
 </div>
</template>
