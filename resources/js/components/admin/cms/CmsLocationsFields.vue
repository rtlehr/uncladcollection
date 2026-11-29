<script setup lang="ts">
import {computed,ref} from 'vue';
import {locationItems,newLocation,type CmsLocation,type LocationSettings} from '@/lib/cmsLocations';
const props=defineProps<{settings:LocationSettings}>();const emit=defineEmits<{change:[key:string,value:string|number|null]}>();
const items=computed(()=>locationItems(props.settings));const active=ref(-1);
const save=(a:CmsLocation[])=>emit('change','items',JSON.stringify(a));
const patch=(i:number,k:keyof CmsLocation,v:string)=>save(items.value.map((x,j)=>j===i?{...x,[k]:v}:x));
function add(){if(items.value.length<20){active.value=items.value.length;save([...items.value,newLocation()]);}}
function remove(i:number){active.value=-1;save(items.value.filter((_,j)=>j!==i));}
function move(i:number,d:number){const a=[...items.value],j=i+d;if(j<0||j>=a.length)return;[a[i],a[j]]=[a[j],a[i]];active.value=j;save(a);}
const val=(e:Event)=>(e.target as HTMLInputElement).value;
const fields:{key:keyof CmsLocation;label:string;max:number}[]=[{key:'name',label:'Name (required)',max:200},{key:'address',label:'Address',max:500},{key:'latitude',label:'Latitude (-85 to 85)',max:30},{key:'longitude',label:'Longitude (-180 to 180)',max:30},{key:'phone',label:'Phone',max:100},{key:'hours',label:'Operating hours',max:500},{key:'description',label:'Description',max:1000}];
</script>
<template><div class="space-y-3">
 <p class="text-xs text-muted-foreground">Coordinates are required for embedded maps. Address-only locations open an external search or directions link.</p>
 <label class="block text-sm">Provider<select :value="settings.provider" class="w-full rounded border bg-background p-2" @change="emit('change','provider',val($event))"><option value="osm">OpenStreetMap (embed and links)</option><option value="google">Google Maps (directions links)</option></select></label>
 <label class="block text-sm">Layout<select :value="settings.layout" class="w-full rounded border bg-background p-2" @change="emit('change','layout',val($event))"><option value="map">Map only</option><option value="details">Map and details</option><option value="cards">Location cards</option></select></label>
 <label class="block text-sm">Map height (px)<input type="number" min="200" max="700" :value="settings.height" class="w-full rounded border bg-background p-2" @change="emit('change','height',Math.max(200,Math.min(700,Math.round(Number(val($event))||350))))"/></label>
 <label class="block text-sm">Zoom<input type="number" min="3" max="18" :value="settings.zoom" class="w-full rounded border bg-background p-2" @change="emit('change','zoom',Math.max(3,Math.min(18,Math.round(Number(val($event))||14))))"/></label>
 <label class="flex gap-2 text-sm"><input type="checkbox" :checked="Number(settings.click_to_load)!==0" @change="emit('change','click_to_load',($event.target as HTMLInputElement).checked?1:0)"/> Require click before loading external map</label>
 <div v-for="(item,i) in items" :key="i" class="space-y-2 rounded border p-2"><div class="flex gap-1"><button type="button" class="flex-1 text-left text-sm" :aria-expanded="active===i" @click="active=active===i?-1:i">{{i+1}}. {{item.name||'New location'}}</button><button type="button" :disabled="i===0" aria-label="Move up" @click="move(i,-1)">↑</button><button type="button" :disabled="i===items.length-1" aria-label="Move down" @click="move(i,1)">↓</button></div><template v-if="active===i"><label v-for="f in fields" :key="f.key" class="block text-sm">{{f.label}}<textarea v-if="f.key==='description'||f.key==='hours'||f.key==='address'" :value="item[f.key]" :maxlength="f.max" class="w-full rounded border bg-background p-2" @input="patch(i,f.key,val($event))"/><input v-else :value="item[f.key]" :maxlength="f.max" class="w-full rounded border bg-background p-2" @input="patch(i,f.key,val($event))"/></label><button type="button" class="text-sm text-destructive" @click="remove(i)">Remove location</button></template></div>
 <button type="button" class="w-full rounded border p-2 text-sm" :disabled="items.length>=20" @click="add">+ Add location ({{items.length}}/20)</button>
</div></template>
