<script setup lang="ts">
import {computed, ref, watch, useId} from 'vue';
import AiAssistButton from '@/components/ai/AiAssistButton.vue';
const aiAvailable=ref(false);
async function jsonRequest(url:string,body?:unknown){
 const headers:Record<string,string>={Accept:'application/json'};
 if(body!==undefined){if(!(body instanceof FormData))headers['Content-Type']='application/json';const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));if(token)headers['X-XSRF-TOKEN']=decodeURIComponent(token.slice('XSRF-TOKEN='.length));const meta=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');if(meta)headers['X-CSRF-TOKEN']=meta;}
 const response=await fetch(url,{headers,credentials:'same-origin',cache:'no-store',...(body===undefined?{}:{method:'POST',body:body instanceof FormData?body:JSON.stringify(body)})});
 const data=await response.json().catch(()=>({}));if(!response.ok)throw {response:{status:response.status,data}};return {data};
}
import type {CmsDevice} from '@/lib/cmsStyle';
type Field={ai_actions?:string[];file_types?:string[];file_max_mb?:number;file_max_count?:number;condition?:{field:string;value:string}|null;min_length?:number;max_length?:number;min_value?:number;max_value?:number;id:string;type:string;label:string;required:boolean;placeholder?:string;default?:string;options:string[];html?:string;width?:number;tablet_width?:number;mobile_width?:number};
type Definition={title:string;instructions:string;success:string;submit_label:string;fields:Field[]};
const props=defineProps<{settings:Record<string,string|number|null>;device:CmsDevice;preview?:boolean;definition?:Definition}>();
const loaded=ref<Definition|null>(null),revision=ref(0),answers=ref<Record<string,string|string[]|boolean|number>>({}),errors=ref<Record<string,string[]>>({}),message=ref(''),success=ref(false),busy=ref(false),website=ref('');
const unavailable=ref(''),completionToken=ref<string|null>(null);
const attachments=ref<Record<string,File[]>>({});
const uid=useId();
const fieldErrors=(id:string)=>Object.entries(errors.value).filter(([k])=>k==='answers.'+id||k==='attachments.'+id||k.startsWith('attachments.'+id+'.')).flatMap(([,v])=>v);
const errorId=(id:string)=>`${uid}-${id}-errors`;
const describedBy=(id:string)=>fieldErrors(id).length?errorId(id):undefined;
const definition=computed(()=>props.definition??loaded.value);
let request=0;
watch(()=>props.settings.form_id,async id=>{const seq=++request;loaded.value=null;aiAvailable.value=false;unavailable.value='';completionToken.value=null;message.value='';success.value=false;if(!id||props.definition)return;try{const {data}=await jsonRequest('/cms-forms/'+encodeURIComponent(String(id)));if(seq===request){loaded.value=data.definition;aiAvailable.value=data.ai_available===true;revision.value=data.revision;unavailable.value=data.unavailable_reason??'';completionToken.value=data.completion_token??null;}}catch{if(seq===request)message.value='Form unavailable.';}},{immediate:true});
watch(definition,d=>{answers.value={};attachments.value={};errors.value={};success.value=false;for(const f of d?.fields??[]){if(['instructions','file'].includes(f.type))continue;answers.value[f.id]=f.type==='checkboxes'?(f.default?[f.default]:[]):f.type==='consent'?false:f.default??'';}},{immediate:true,deep:true});
const visibleFields=computed(()=>{const visible=new Set<string>();return (definition.value?.fields??[]).filter(f=>{const c=f.condition;const show=!c||(visible.has(c.field)&&answers.value[c.field]===c.value);if(show)visible.add(f.id);return show;});});
watch(visibleFields,fields=>{const ids=new Set(fields.map(f=>f.id));for(const id of Object.keys(attachments.value))if(!ids.has(id))delete attachments.value[id];});
function aiContext(f:Field){return {url:'/cms-forms/'+encodeURIComponent(String(props.settings.form_id))+'/ai-assistance',revision:revision.value,field_id:f.id,choices:Object.fromEntries(visibleFields.value.filter(x=>['select','radio'].includes(x.type)).map(x=>[x.id,String(answers.value[x.id]??'')])),actions:f.ai_actions??[],available:aiAvailable.value};}
function selectFiles(f:Field,event:Event){attachments.value[f.id]=Array.from((event.target as HTMLInputElement).files??[]);}
function accept(f:Field){return (f.file_types??['jpg','png','pdf']).flatMap(t=>t==='jpg'?['.jpg','.jpeg']:['.'+t]).join(',');}
function span(f:Field){const w=props.device==='mobile'?f.mobile_width??100:props.device==='tablet'?f.tablet_width??f.width??100:f.width??100;return Math.max(1,Math.round(w*12/100));}
const inputStyle=computed(()=>({backgroundColor:String(props.settings.input_color||'var(--background)'),borderRadius:`${props.settings.radius??6}px`}));
async function submit(){if(props.preview||props.definition||busy.value||unavailable.value||!definition.value)return;busy.value=true;errors.value={};message.value='';try{const payload={revision:revision.value,answers:Object.fromEntries(visibleFields.value.filter(f=>!['instructions','file'].includes(f.type)).map(f=>[f.id,answers.value[f.id]])),website:website.value,completion_token:completionToken.value};let body:unknown=payload;if(visibleFields.value.some(f=>f.type==='file')){const multipart=new FormData();multipart.append('revision',String(payload.revision));multipart.append('answers',JSON.stringify(payload.answers));multipart.append('website',payload.website);if(payload.completion_token)multipart.append('completion_token',payload.completion_token);for(const f of visibleFields.value.filter(f=>f.type==='file'))for(const file of attachments.value[f.id]??[])multipart.append(`attachments[${f.id}][]`,file);body=multipart;}const {data}=await jsonRequest('/cms-forms/'+encodeURIComponent(String(props.settings.form_id)),body);attachments.value={};message.value=data.success;success.value=true;}catch(e:any){errors.value=e.response?.data?.errors??{};message.value=e.response?.status===409?'Form changed. Reload the page and try again.':e.response?.status===423?(e.response.data?.message||'This form is unavailable.'):errors.value.completion_token?.[0]??'Please check your answers and try again.';}finally{busy.value=false;}}
</script>
<template>
<div v-if="definition" class="w-full min-w-0 space-y-3">
 <h2 class="text-xl font-semibold">{{definition.title}}</h2><div v-if="definition.instructions" class="prose max-w-none" v-html="definition.instructions"/>
 <div v-if="success" role="status" class="rounded border p-3 prose max-w-none" v-html="message"/>
 <p v-else-if="unavailable && !preview && !props.definition" role="status" class="rounded border p-3">{{unavailable}}</p>
 <form v-else @submit.prevent="submit" class="space-y-3" :aria-busy="busy">
 <fieldset :disabled="busy" class="grid grid-cols-12" :style="{gap:`${settings.gap??12}px`}">
 <div v-for="f in visibleFields" :key="f.id" class="min-w-0 space-y-1" :style="{gridColumn:`span ${span(f)}`,color:String(settings.label_color||'inherit')}">
 <div v-if="f.type==='instructions'" class="prose max-w-none" v-html="f.html"/>
 <template v-else>
 <fieldset v-if="['radio','checkboxes'].includes(f.type)" class="min-w-0 space-y-1" :aria-describedby="describedBy(f.id)" :aria-invalid="!!fieldErrors(f.id).length"><legend>{{f.label}}{{f.required?' *':''}}</legend><label v-for="option in f.options" :key="option" class="flex items-center gap-2"><input v-model="answers[f.id]" :type="f.type==='radio'?'radio':'checkbox'" :name="`${uid}-${f.id}`" :value="option" :required="f.type==='radio'&&f.required"/>{{option}}</label></fieldset>
 <label v-else-if="f.type==='consent'" class="flex items-center gap-2"><input v-model="answers[f.id]" type="checkbox" :required="f.required" :aria-describedby="describedBy(f.id)" :aria-invalid="!!fieldErrors(f.id).length"/>{{f.label}}{{f.required?' *':''}}</label>
 <label v-else class="block">{{f.label}}{{f.required?' *':''}}
 <template v-if="f.type==='file'"><input :aria-describedby="describedBy(f.id)" :aria-invalid="!!fieldErrors(f.id).length" type="file" :accept="accept(f)" :multiple="(f.file_max_count??1)>1" :required="f.required" :disabled="preview||!!props.definition" class="block w-full min-w-0 max-w-full rounded border p-2" @change="selectFiles(f,$event)"/><span class="block text-xs">{{accept(f)}} · {{f.file_max_mb??5}} MB per file · {{f.file_max_count??1}} file(s)</span></template><textarea v-else-if="f.type==='textarea'" :aria-describedby="describedBy(f.id)" :aria-invalid="!!fieldErrors(f.id).length" v-model="answers[f.id]" :required="f.required" :placeholder="f.placeholder" class="block w-full min-w-0 max-w-full rounded border p-2 text-foreground" :style="inputStyle"  :minlength="f.min_length??undefined" :maxlength="f.max_length??undefined" rows="4"/>
 <select v-else-if="f.type==='select'" :aria-describedby="describedBy(f.id)" :aria-invalid="!!fieldErrors(f.id).length" v-model="answers[f.id]" :required="f.required" class="block w-full min-w-0 max-w-full rounded border p-2 text-foreground" :style="inputStyle"><option value="">Select an option</option><option v-for="option in f.options" :key="option">{{option}}</option></select>
 <input v-else :aria-describedby="describedBy(f.id)" :aria-invalid="!!fieldErrors(f.id).length" v-model="answers[f.id]" :type="f.type" :required="f.required" :placeholder="f.placeholder" class="block w-full min-w-0 max-w-full rounded border p-2 text-foreground" :style="inputStyle" :minlength="f.min_length??undefined" :maxlength="f.max_length??undefined" :min="f.min_value??undefined" :max="f.max_value??undefined" :step="f.type==='number'?'any':undefined"/>
 </label><AiAssistButton v-if="!preview&&!props.definition&&aiAvailable&&['text','textarea'].includes(f.type)&&f.ai_actions?.length" :model-value="String(answers[f.id]??'')" @update:model-value="answers[f.id]=$event" :field="f.label" :public-context="aiContext(f)" :context-key="`${settings.form_id}:${revision}:${f.id}`" :max-length="f.max_length??(f.type==='text'?2000:10000)" :single-line="f.type==='text'" :disabled="busy"/><div v-if="fieldErrors(f.id).length" :id="errorId(f.id)" class="text-sm text-destructive"><p v-for="(error,i) in fieldErrors(f.id)" :key="i">{{error}}</p></div></template></div></fieldset>
 <div class="sr-only" aria-hidden="true"><label>Website<input v-model="website" tabindex="-1" autocomplete="off"/></label></div>
 <p v-for="error in errors.attachments??[]" :key="error" class="text-sm text-destructive">{{error}}</p><p v-if="message" role="alert" class="text-sm text-destructive">{{message}}</p>
 <button type="submit" :disabled="preview||!!props.definition||busy" class="rounded bg-primary px-4 py-2 text-primary-foreground disabled:opacity-60" :style="{backgroundColor:String(settings.button_color||''),color:String(settings.button_text||''),borderRadius:`${settings.radius??6}px`}">{{busy?'Submitting…':definition.submit_label}}</button>
 <p v-if="preview||props.definition" class="text-xs text-muted-foreground">Preview only — submissions disabled.</p>
 </form></div><p v-else-if="preview" class="rounded border border-dashed p-3 text-sm text-muted-foreground">{{message||'Choose a published form.'}}</p>
</template>
