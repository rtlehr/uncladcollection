<script setup lang="ts">
import {computed} from 'vue';
import {embedSource,useEmbedProviders,type EmbedSettings} from '@/lib/cmsEmbeds';
const props=defineProps<{settings:EmbedSettings}>();const emit=defineEmits<{change:[key:string,value:string|number|null]}>();
const providers=useEmbedProviders();const provider=computed(()=>providers.value[String(props.settings.provider)]);
const val=(e:Event)=>(e.target as HTMLInputElement).value;
const valid=computed(()=>embedSource(props.settings,providers.value));
function changeProvider(e:Event){emit('change','provider',val(e));emit('change','url','');}
</script>
<template><div class="space-y-3">
 <label class="block text-sm">Provider<select :value="settings.provider" class="w-full rounded border bg-background p-2" @change="changeProvider"><option v-for="(p,key) in providers" :key="key" :value="key" :disabled="!p.enabled">{{p.label}}{{p.enabled?'':' (disabled)'}}</option></select></label>
 <p v-if="!provider?.enabled" class="text-sm text-destructive">This provider is disabled for this installation.</p>
 <label class="block text-sm">Content URL<input :value="settings.url" :placeholder="provider?.example" maxlength="2048" class="w-full rounded border bg-background p-2" @input="emit('change','url',val($event))"/></label>
 <p v-if="settings.url&&!valid&&provider?.enabled" class="text-xs text-destructive">Use a supported HTTPS content or sharing URL. Unsupported parameters and iframe code are not allowed.</p>
 <p v-if="provider" class="break-all text-xs text-muted-foreground">Example: {{provider.example}}</p>
 <label class="block text-sm">Accessible title<input :value="settings.title" maxlength="200" class="w-full rounded border bg-background p-2" @input="emit('change','title',val($event))"/></label>
 <label class="block text-sm">Aspect ratio<select :value="settings.ratio" class="w-full rounded border bg-background p-2" @change="emit('change','ratio',val($event))"><option v-for="r in ['16:9','4:3','1:1','9:16','custom']" :key="r" :value="r">{{r}}</option></select></label>
 <label v-if="settings.ratio==='custom'" class="block text-sm">Height (pixels)<input type="number" min="150" max="1000" :value="settings.height" class="w-full rounded border bg-background p-2" @change="emit('change','height',Math.max(150,Math.min(1000,Math.round(Number(val($event))||450))))"/></label>
 <label class="flex gap-2 text-sm"><input type="checkbox" :checked="Number(settings.click_to_load)!==0" @change="emit('change','click_to_load',($event.target as HTMLInputElement).checked?1:0)"/> Require click before loading external content</label>
 <label v-if="['youtube','vimeo'].includes(String(settings.provider))" class="flex gap-2 text-sm"><input type="checkbox" :checked="Number(settings.autoplay)===1" :disabled="Number(settings.click_to_load)===0" @change="emit('change','autoplay',($event.target as HTMLInputElement).checked?1:0)"/> Request autoplay after visitor clicks Load (browser may block)</label>
 <p class="text-xs text-muted-foreground">External content is never loaded in editor or private page previews. Only approved provider URLs are accepted. Recognized sharing parameters are ignored when embedding.</p>
</div></template>
