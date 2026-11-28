<script setup lang="ts">
import type { CmsStyle } from '@/lib/cmsStyle';
import CmsImageField from './CmsImageField.vue';
const props = defineProps<{ modelValue?: CmsStyle; canUseAssetLibrary: boolean; scope: string }>();
const emit = defineEmits<{ 'update:modelValue': [value: CmsStyle] }>();
const colors = [{key:'backgroundColor',label:'Background color'},{key:'color',label:'Text color'},{key:'borderColor',label:'Border color'}];
const numbers = [{key:'maxWidth',label:'Maximum width',min:100,max:2400},{key:'minHeight',label:'Minimum height',min:0,max:1200},{key:'fontSize',label:'Font size',min:10,max:96},{key:'borderWidth',label:'Border width',min:0,max:20},{key:'borderRadius',label:'Corner radius',min:0,max:100},{key:'opacity',label:'Opacity (%)',min:10,max:100}];
const choices = [{key:'backgroundSize',label:'Image size',options:['cover','contain','auto']},{key:'backgroundPosition',label:'Image position',options:['center','top','bottom','left','right']},{key:'textAlign',label:'Text alignment',options:['left','center','right']},{key:'fontWeight',label:'Font weight',options:['400','500','600','700']},{key:'shadow',label:'Shadow',options:['none','small','medium','large']}];
function update(key:string,value:string|number) { const next={...props.modelValue}; if(value==='') delete next[key]; else next[key]=value; emit('update:modelValue',next); }
function pickerColor(key:string): string {
    const value = props.modelValue?.[key];
    return typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value) ? value : '#000000';
}
function input(key:string,event:Event,numeric=false) { const value=(event.target as HTMLInputElement).value; update(key,numeric && value!==''?Number(value):value); }
</script>
<template>
    <div class="space-y-3 rounded-lg border p-3">
        <div class="flex items-center justify-between gap-2"><h3 class="font-medium">{{ scope }} design</h3><button type="button" class="text-xs underline" @click="emit('update:modelValue',{})">Reset design</button></div>
        <p class="text-xs text-muted-foreground">Blank fields inherit defaults. Values are in pixels unless noted.</p>
        <details open><summary class="cursor-pointer text-sm font-medium">Background &amp; colors</summary>
            <div v-for="field in colors" :key="field.key" class="mt-2 space-y-1">
                <p class="text-xs">{{ field.label }}</p>
                <div class="flex items-center gap-2">
                    <input type="color" :aria-label="`Choose ${field.label.toLowerCase()}`" :value="pickerColor(field.key)" class="h-9 w-11 shrink-0 cursor-pointer rounded border bg-background p-1" @input="input(field.key,$event)" @change="input(field.key,$event)" />
                    <input :aria-label="`${field.label} hex value`" :value="modelValue?.[field.key] ?? ''" placeholder="Inherit" pattern="#[0-9a-fA-F]{6}" maxlength="7" class="min-w-0 flex-1 rounded border bg-background p-1 text-xs" @change="input(field.key,$event)" />
                    <button v-if="modelValue?.[field.key]" type="button" class="shrink-0 text-xs underline" :aria-label="`Reset ${field.label.toLowerCase()}`" @click="update(field.key,'')">Reset</button>
                    <button v-else type="button" class="shrink-0 text-xs underline" :aria-label="`Set ${field.label.toLowerCase()} to black`" @click="update(field.key,pickerColor(field.key))">Set</button>
                </div>
                <p v-if="!modelValue?.[field.key]" class="text-xs text-muted-foreground">Using inherited default.</p>
            </div>
            <label class="mt-2 block text-xs">Background image URL<input :value="modelValue?.backgroundImage ?? ''" class="mt-1 w-full rounded border bg-background p-1" @change="input('backgroundImage',$event)" /></label>
            <CmsImageField :model-value="String(modelValue?.backgroundImage ?? '')" block-type="hero" :can-use-asset-library="canUseAssetLibrary" @update:model-value="update('backgroundImage',$event)" />
        </details>
        <details><summary class="cursor-pointer text-sm font-medium">Dimensions &amp; effects</summary>
            <label v-for="field in numbers" :key="field.key" class="mt-2 block text-xs">{{ field.label }}<input type="number" :min="field.min" :max="field.max" :value="modelValue?.[field.key] ?? ''" class="mt-1 w-full rounded border bg-background p-1" @change="input(field.key,$event,true)" /></label>
        </details>
        <details><summary class="cursor-pointer text-sm font-medium">Spacing</summary>
            <div v-for="kind in ['padding','margin']" :key="kind" class="mt-2 grid grid-cols-2 gap-2"><p class="col-span-2 text-xs font-medium capitalize">{{ kind }}</p><label v-for="side in ['Top','Right','Bottom','Left']" :key="side" class="text-xs">{{ side }}<input type="number" min="0" max="160" :value="modelValue?.[kind+side] ?? ''" class="mt-1 w-full rounded border bg-background p-1" @change="input(kind+side,$event,true)" /></label></div>
            <label v-if="scope !== 'Block'" class="mt-2 block text-xs">Gap<input type="number" min="0" max="100" :value="modelValue?.gap ?? ''" class="mt-1 w-full rounded border bg-background p-1" @change="input('gap',$event,true)" /></label>
        </details>
        <details><summary class="cursor-pointer text-sm font-medium">Alignment &amp; appearance</summary>
            <label v-for="field in choices" :key="field.key" class="mt-2 block text-xs">{{ field.label }}<select :value="modelValue?.[field.key] ?? ''" class="mt-1 w-full rounded border bg-background p-1" @change="input(field.key,$event,field.key==='fontWeight')"><option value="">Default</option><option v-for="option in field.options" :key="option" :value="option">{{ option }}</option></select></label>
        </details>
    </div>
</template>
