<script setup lang="ts">
import type { CmsStyle } from '@/lib/cmsStyle';
import CmsImageField from './CmsImageField.vue';
const props = defineProps<{ modelValue?: CmsStyle; inheritedStyle?: CmsStyle; canUseAssetLibrary: boolean; scope: string }>();
const emit = defineEmits<{ 'update:modelValue': [value: CmsStyle] }>();
const colors = [{key:'backgroundColor',label:'Background color'},{key:'color',label:'Text color'},{key:'borderColor',label:'Border color'},{key:'gradientStart',label:'Gradient start color'},{key:'gradientEnd',label:'Gradient end color'},{key:'overlayColor',label:'Overlay color'}];
const numbers = [{key:'maxWidth',label:'Maximum width',min:100,max:2400},{key:'minHeight',label:'Minimum height',min:0,max:1200},{key:'fontSize',label:'Font size',min:10,max:96},{key:'borderWidth',label:'Border width',min:0,max:20},{key:'borderRadius',label:'Corner radius',min:0,max:100},{key:'opacity',label:'Opacity (%)',min:10,max:100},{key:'gradientAngle',label:'Gradient angle (degrees)',min:0,max:360},{key:'overlayOpacity',label:'Background overlay opacity (%)',min:0,max:100}];
const choices = [{key:'borderStyle',label:'Border style',options:['solid','dashed','dotted','double']},{key:'horizontalAlign',label:'Horizontal content alignment',options:['start','center','end','stretch']},{key:'verticalAlign',label:'Vertical content alignment',options:['start','center','end','stretch']},{key:'backgroundSize',label:'Image size',options:['cover','contain','auto']},{key:'backgroundPosition',label:'Image position',options:['center','top','bottom','left','right']},{key:'textAlign',label:'Text alignment',options:['left','center','right']},{key:'fontWeight',label:'Font weight',options:['400','500','600','700']},{key:'shadow',label:'Shadow',options:['none','small','medium','large']}];
function update(key:string,value:string|number) { const next={...props.modelValue}; if(value==='') delete next[key]; else next[key]=value; emit('update:modelValue',next); }
const defaults: CmsStyle = {sectionWidth:'contained',contentMaxWidth:1200,emptyMode:'show',backgroundMode:'auto',gradientStart:'#253749',gradientEnd:'#64748b',gradientAngle:135,overlayColor:'#000000',overlayOpacity:0,borderStyle:'solid'};
function displayed(key:string): string | number { return props.modelValue?.[key] ?? props.inheritedStyle?.[key] ?? defaults[key] ?? ''; }
function overridden(key:string): boolean { return props.modelValue?.[key] !== undefined; }
function status(key:string): string { return overridden(key) ? 'Customized' : props.inheritedStyle?.[key] !== undefined ? 'Inherited from desktop' : 'Using default'; }
function pickerColor(key:string): string {
    const value = displayed(key);
    return typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value) ? value : '#000000';
}
function input(key:string,event:Event,numeric=false) { const value=(event.target as HTMLInputElement).value; update(key,numeric && value!==''?Number(value):value); }
</script>
<template>
    <div class="space-y-3 rounded-lg border p-3">
        <div class="flex items-center justify-between gap-2"><h3 class="font-medium">{{ scope }} design</h3><button type="button" class="text-xs underline" @click="emit('update:modelValue',{})">Reset design</button></div>
        <p class="text-xs text-muted-foreground">Inherited values are shown until customized. Clear a field or select Reset to restore inheritance. Values are in pixels unless noted.</p>
        <details v-if="scope==='Section'" class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Section width &amp; visibility</summary>
            <label class="mt-2 block text-xs">Width mode<select :value="displayed('sectionWidth')" class="mt-1 w-full rounded border bg-background p-1" @change="input('sectionWidth',$event)"><option value="contained">Contained</option><option value="bleed">Full-width background / contained content</option><option value="full">Full width</option></select></label>
            <div class="flex justify-between text-xs text-muted-foreground"><span>{{ status('sectionWidth') }}</span><button v-if="overridden('sectionWidth')" type="button" class="underline" @click="update('sectionWidth','')">Reset</button></div>
            <label class="mt-2 block text-xs">Contained content width (px)<input type="number" min="100" max="2400" :value="displayed('contentMaxWidth')" class="mt-1 w-full rounded border bg-background p-1" @change="input('contentMaxWidth',$event,true)" /></label>
            <div class="flex justify-between text-xs text-muted-foreground"><span>{{ status('contentMaxWidth') }}</span><button v-if="overridden('contentMaxWidth')" type="button" class="underline" @click="update('contentMaxWidth','')">Reset</button></div>
            <label class="mt-2 block text-xs">Empty dynamic content<select :value="displayed('emptyMode')" class="mt-1 w-full rounded border bg-background p-1" @change="input('emptyMode',$event)"><option value="show">Keep section visible</option><option value="hide_dynamic">Hide if all dynamic lists are empty</option></select></label>
            <div class="flex justify-between text-xs text-muted-foreground"><span>{{ status('emptyMode') }}</span><button v-if="overridden('emptyMode')" type="button" class="underline" @click="update('emptyMode','')">Reset</button></div>
            <p class="mt-2 text-xs text-muted-foreground">Empty sections remain editable. The hide option applies to the private page preview.</p>
        </details>
        <details class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Colors &amp; backgrounds</summary>
            <label class="mt-2 block text-xs">Background type<select :value="displayed('backgroundMode')" class="mt-1 w-full rounded border bg-background p-1" @change="input('backgroundMode',$event)"><option value="auto">Automatic (image if selected)</option><option value="none">Color only / no image</option><option value="image">Image</option><option value="gradient">Linear gradient</option></select></label>
            <div class="flex justify-between text-xs text-muted-foreground"><span>{{ status('backgroundMode') }}</span><button v-if="overridden('backgroundMode')" type="button" class="underline" @click="update('backgroundMode','')">Reset</button></div>
            <div v-for="field in colors.filter(f=>f.key!=='color')" :key="field.key" class="mt-2 space-y-1">
                <p class="text-xs">{{ field.label }}</p>
                <div class="flex items-center gap-2">
                    <input type="color" :aria-label="`Choose ${field.label.toLowerCase()}`" :value="pickerColor(field.key)" class="h-9 w-11 shrink-0 cursor-pointer rounded border bg-background p-1" @input="input(field.key,$event)" @change="input(field.key,$event)" />
                    <input :aria-label="`${field.label} hex value`" :value="displayed(field.key)" placeholder="Inherit" pattern="#[0-9a-fA-F]{6}" maxlength="7" class="min-w-0 flex-1 rounded border bg-background p-1 text-xs" @change="input(field.key,$event)" />
                    <button v-if="overridden(field.key)" type="button" class="shrink-0 text-xs underline" :aria-label="`Reset ${field.label.toLowerCase()}`" @click="update(field.key,'')">Reset</button>
                    <button v-else type="button" class="shrink-0 text-xs underline" :aria-label="`Set ${field.label.toLowerCase()} to displayed color`" @click="update(field.key,pickerColor(field.key))">Set</button>
                </div>
                <p class="text-xs text-muted-foreground">{{ status(field.key) }}</p>
            </div>
            <label v-for="field in numbers.filter(f=>['gradientAngle','overlayOpacity'].includes(f.key))" :key="field.key" class="mt-2 block text-xs">{{ field.label }}<input type="number" :min="field.min" :max="field.max" :value="displayed(field.key)" class="mt-1 w-full rounded border bg-background p-1" @change="input(field.key,$event,true)" /><span class="mt-1 flex justify-between text-muted-foreground"><span>{{ status(field.key) }}</span><button v-if="overridden(field.key)" type="button" class="underline" @click="update(field.key,'')">Reset</button></span></label>
            <p class="mt-2 text-xs text-muted-foreground">Color only suppresses an inherited image or gradient without deleting it.</p>
        </details>
        <details class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Text &amp; typography</summary>
            <div v-for="field in colors.filter(f=>f.key==='color')" :key="field.key" class="mt-2 space-y-1">
                <p class="text-xs">{{ field.label }}</p>
                <div class="flex items-center gap-2">
                    <input type="color" :aria-label="`Choose ${field.label.toLowerCase()}`" :value="pickerColor(field.key)" class="h-9 w-11 shrink-0 cursor-pointer rounded border bg-background p-1" @input="input(field.key,$event)" @change="input(field.key,$event)" />
                    <input :aria-label="`${field.label} hex value`" :value="displayed(field.key)" placeholder="Inherit" pattern="#[0-9a-fA-F]{6}" maxlength="7" class="min-w-0 flex-1 rounded border bg-background p-1 text-xs" @change="input(field.key,$event)" />
                    <button v-if="overridden(field.key)" type="button" class="shrink-0 text-xs underline" :aria-label="`Reset ${field.label.toLowerCase()}`" @click="update(field.key,'')">Reset</button>
                    <button v-else type="button" class="shrink-0 text-xs underline" :aria-label="`Set ${field.label.toLowerCase()} to displayed color`" @click="update(field.key,pickerColor(field.key))">Set</button>
                </div>
                <p class="text-xs text-muted-foreground">{{ status(field.key) }}</p>
            </div>
            <label v-for="field in numbers.filter(f=>f.key==='fontSize')" :key="field.key" class="mt-2 block text-xs">{{ field.label }}<input type="number" :min="field.min" :max="field.max" :value="displayed(field.key)" class="mt-1 w-full rounded border bg-background p-1" @change="input(field.key,$event,true)" /><span class="mt-1 flex justify-between text-muted-foreground"><span>{{ status(field.key) }}</span><button v-if="overridden(field.key)" type="button" class="underline" @click="update(field.key,'')">Reset</button></span></label>
            <label v-for="field in choices.filter(f=>['textAlign','fontWeight'].includes(f.key))" :key="field.key" class="mt-2 block text-xs">{{ field.label }}<select :value="String(displayed(field.key))" class="mt-1 w-full rounded border bg-background p-1" @change="input(field.key,$event,field.key==='fontWeight')"><option value="">Inherit / default</option><option v-for="option in field.options" :key="option" :value="option">{{ option }}</option></select><span class="mt-1 flex justify-between text-muted-foreground"><span>{{ status(field.key) }}</span><button v-if="overridden(field.key)" type="button" class="underline" @click="update(field.key,'')">Reset</button></span></label>
        </details>
        <details class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Images</summary>
            <label class="mt-2 block text-xs">Background image URL<input :value="displayed('backgroundImage')" class="mt-1 w-full rounded border bg-background p-1" @change="input('backgroundImage',$event)" /></label>
            <div class="flex justify-between text-xs text-muted-foreground"><span>{{ status('backgroundImage') }}</span><button v-if="overridden('backgroundImage')" type="button" class="underline" @click="update('backgroundImage','')">Reset</button></div>
            <CmsImageField :model-value="String(displayed('backgroundImage'))" block-type="hero" :can-use-asset-library="canUseAssetLibrary" @update:model-value="update('backgroundImage',$event)" />
            <label v-for="field in choices.filter(f=>['backgroundSize','backgroundPosition'].includes(f.key))" :key="field.key" class="mt-2 block text-xs">{{ field.label }}<select :value="String(displayed(field.key))" class="mt-1 w-full rounded border bg-background p-1" @change="input(field.key,$event,field.key==='fontWeight')"><option value="">Inherit / default</option><option v-for="option in field.options" :key="option" :value="option">{{ option }}</option></select><span class="mt-1 flex justify-between text-muted-foreground"><span>{{ status(field.key) }}</span><button v-if="overridden(field.key)" type="button" class="underline" @click="update(field.key,'')">Reset</button></span></label>
        </details>
        <details class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Dimensions &amp; effects</summary>
            <label v-for="field in numbers.filter(f=>!['fontSize','gradientAngle','overlayOpacity'].includes(f.key))" :key="field.key" class="mt-2 block text-xs">{{ field.label }}<input type="number" :min="field.min" :max="field.max" :value="displayed(field.key)" class="mt-1 w-full rounded border bg-background p-1" @change="input(field.key,$event,true)" /><span class="mt-1 flex justify-between text-muted-foreground"><span>{{ status(field.key) }}</span><button v-if="overridden(field.key)" type="button" class="underline" @click="update(field.key,'')">Reset</button></span></label>
        </details>
        <details class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Spacing</summary>
            <div v-for="kind in ['padding','margin']" :key="kind" class="mt-2 grid grid-cols-2 gap-2"><p class="col-span-2 text-xs font-medium capitalize">{{ kind }}</p><label v-for="side in ['Top','Right','Bottom','Left']" :key="side" class="text-xs">{{ side }}<input type="number" min="0" max="160" :value="displayed(kind+side)" class="mt-1 w-full rounded border bg-background p-1" @change="input(kind+side,$event,true)" /><span class="mt-1 flex justify-between text-muted-foreground"><span>{{ status(kind+side) }}</span><button v-if="overridden(kind+side)" type="button" class="underline" @click="update(kind+side,'')">Reset</button></span></label></div>
            <label v-if="scope !== 'Block'" class="mt-2 block text-xs">Gap<input type="number" min="0" max="100" :value="displayed('gap')" class="mt-1 w-full rounded border bg-background p-1" @change="input('gap',$event,true)" /><span class="mt-1 flex justify-between text-muted-foreground"><span>{{ status('gap') }}</span><button v-if="overridden('gap')" type="button" class="underline" @click="update('gap','')">Reset</button></span></label>
        </details>
        <details class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Alignment &amp; appearance</summary>
            <label v-for="field in choices.filter(f=>!['textAlign','fontWeight','backgroundSize','backgroundPosition'].includes(f.key))" :key="field.key" class="mt-2 block text-xs">{{ field.label }}<select :value="String(displayed(field.key))" class="mt-1 w-full rounded border bg-background p-1" @change="input(field.key,$event,field.key==='fontWeight')"><option value="">Inherit / default</option><option v-for="option in field.options" :key="option" :value="option">{{ option }}</option></select><span class="mt-1 flex justify-between text-muted-foreground"><span>{{ status(field.key) }}</span><button v-if="overridden(field.key)" type="button" class="underline" @click="update(field.key,'')">Reset</button></span></label>
        </details>
    </div>
</template>
