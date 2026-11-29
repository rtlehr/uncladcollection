<script setup lang="ts">
import {countdownOffsets,countdownUnits,type CountdownSettings} from '@/lib/cmsCountdown';
const props=defineProps<{settings:CountdownSettings}>();
const emit=defineEmits<{change:[key:string,value:string|number|null]}>();
const val=(e:Event)=>(e.target as HTMLInputElement).value;
const toggle=(key:string,e:Event)=>emit('change',key,(e.target as HTMLInputElement).checked?1:0);
</script>
<template>
 <div class="space-y-3">
  <label class="block text-sm">Target date and time<input type="datetime-local" min="1970-01-01T00:00" max="9999-12-31T23:59" :value="settings.target??''" class="w-full rounded border bg-background p-2" @change="emit('change','target',val($event)||null)"/></label>
  <label class="block text-sm">Time zone (UTC offset)<select :value="settings.offset" class="w-full rounded border bg-background p-2" @change="emit('change','offset',val($event))"><option v-for="offset in countdownOffsets" :key="offset" :value="offset">UTC{{offset}}</option></select></label>
  <p class="text-xs text-muted-foreground">Choose the UTC offset in effect on the target date, including daylight saving time. All visitors count down to the same instant.</p>
  <label class="block text-sm">Heading<input :value="settings.heading??''" maxlength="300" class="w-full rounded border bg-background p-2" @input="emit('change','heading',val($event))"/></label>
  <details open class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Countdown appearance</summary><div class="mt-2 space-y-2">
   <label v-for="unit in countdownUnits" :key="unit.key" class="flex gap-2 text-sm"><input type="checkbox" :checked="Number(settings[unit.key])===1" :disabled="Number(settings[unit.key])===1&&countdownUnits.filter(u=>Number(settings[u.key])===1).length===1" @change="toggle(unit.key,$event)"/>Show {{unit.label.toLowerCase()}}</label>
   <label class="block text-sm">Style<select :value="settings.variant" class="w-full rounded border bg-background p-2" @change="emit('change','variant',val($event))"><option value="tiles">Tiles</option><option value="plain">Plain</option></select></label>
   <label class="block text-sm">Alignment<select :value="settings.align" class="w-full rounded border bg-background p-2" @change="emit('change','align',val($event))"><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select></label>
   <label class="block text-sm">Gap (px)<input type="number" min="0" max="40" :value="settings.gap" class="w-full rounded border bg-background p-2" @change="emit('change','gap',Math.max(0,Math.min(40,Math.round(Number(val($event))||0))))"/></label>
   <div v-for="[key,label,fallback] in [['number_color','Number color','#2563eb'],['tile_background','Tile background','#ffffff']]" :key="key" class="flex items-center gap-2 text-sm"><label class="flex flex-1 items-center gap-2">{{label}}<input type="color" :value="String(settings[key]??fallback)" @input="emit('change',key,val($event))"/></label><button type="button" class="underline" @click="emit('change',key,null)">Reset</button></div>
  </div></details>
  <details open class="rounded border p-2"><summary class="cursor-pointer text-sm font-medium">Expiration &amp; action</summary><div class="mt-2 space-y-2">
   <label class="block text-sm">When countdown ends<select :value="settings.expired_behavior" class="w-full rounded border bg-background p-2" @change="emit('change','expired_behavior',val($event))"><option value="message">Replace timer with message</option><option value="zero">Keep timer at zero</option><option value="hide">Hide countdown content</option></select></label>
   <label class="block text-sm">Expiration message<textarea :value="settings.expired_message??''" maxlength="500" rows="3" class="w-full rounded border bg-background p-2" @input="emit('change','expired_message',val($event))"/></label>
   <label class="block text-sm">Button label<input :value="settings.button_label??''" maxlength="120" class="w-full rounded border bg-background p-2" @input="emit('change','button_label',val($event))"/></label>
   <label class="block text-sm">Button destination (HTTPS or local path)<input :value="settings.button_url??''" maxlength="2048" class="w-full rounded border bg-background p-2" @input="emit('change','button_url',val($event))"/></label>
   <label class="block text-sm">Show button<select :value="settings.button_when" class="w-full rounded border bg-background p-2" @change="emit('change','button_when',val($event))"><option value="always">Always</option><option value="before">Before expiration</option><option value="after">After expiration</option></select></label>
   <p class="text-xs text-muted-foreground">Hiding the countdown also hides its button. This timer does not enforce purchase or registration deadlines.</p>
  </div></details>
 </div>
</template>
