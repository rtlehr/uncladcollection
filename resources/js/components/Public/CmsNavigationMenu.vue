<script setup lang="ts">
import { computed } from 'vue';
import { ChevronDown, House, ShoppingBag, Image, BookOpen, Mail, Info, CalendarDays, Heart, UserRound, HelpCircle, ExternalLink, Download, Star, Menu } from '@lucide/vue';
import { resolveNavigationAppearance, navigationDefaults } from '@/lib/cmsNavigationAppearance';
import type { NavigationAppearance } from '@/types/cmsNavigation';
type Item = { id:string; label:string; href:string|null; device:string; new_tab:boolean; icon?:string|null; children?:Item[] };
const props=defineProps<{items:Item[]; mobile?:boolean; appearance?:NavigationAppearance}>();
const emit=defineEmits<{navigate:[]}>();
const icons = {home:House,store:ShoppingBag,image:Image,book:BookOpen,mail:Mail,info:Info,calendar:CalendarDays,heart:Heart,user:UserRound,help:HelpCircle,external:ExternalLink,download:Download,star:Star,menu:Menu};
const iconFor=(key?:string|null)=>key && Object.prototype.hasOwnProperty.call(icons,key) ? icons[key as keyof typeof icons] : undefined;
const visible=(i:Item)=>i.device==='all'||i.device===(props.mobile?'mobile':'desktop');
const nodes=computed(()=>props.items.filter(visible).map(i=>({...i,children:(i.children??[]).filter(visible)})).filter(i=>i.href||i.children.length));
const appearance=computed(()=>resolveNavigationAppearance(props.appearance, Boolean(props.mobile)));
const safeColor=(value:string|null|undefined,fallback:string)=>value&&/^#[0-9a-f]{6}$/i.test(value)?value:fallback;
const css=computed(()=>{const a=appearance.value;const defaults=navigationDefaults(Boolean(props.mobile));return {
    '--nav-color':safeColor(a.text_color,'currentColor'), '--nav-bg':safeColor(a.background_color,'transparent'),
    '--nav-hover':safeColor(a.hover_color,props.mobile?'currentColor':'var(--brand-accent, currentColor)'), '--nav-hover-bg':safeColor(a.hover_background,props.mobile?'var(--muted)':'transparent'),
    '--nav-dropdown-color':safeColor(a.dropdown_color,'var(--foreground)'), '--nav-dropdown-bg':safeColor(a.dropdown_background,'var(--background)'),
    '--nav-size':`${a.font_size??defaults.font_size}px`, '--nav-weight':a.font_weight??defaults.font_weight,
    '--nav-family':({sans:'ui-sans-serif, system-ui, sans-serif',serif:'ui-serif, Georgia, serif',mono:'ui-monospace, monospace'} as Record<string,string>)[a.font_family??'']??'inherit',
    '--nav-gap':`${a.gap??defaults.gap}px`, '--nav-px':`${a.padding_x??defaults.padding_x}px`, '--nav-py':`${a.padding_y??defaults.padding_y}px`, '--nav-radius':`${a.radius??defaults.radius}px`,
    width:props.mobile||a.alignment?'100%':undefined,
    justifyContent:({start:'flex-start',center:'center',end:'flex-end'} as Record<string,string>)[a.alignment??'']??'flex-start',
    alignItems:props.mobile?(({start:'stretch',center:'center',end:'flex-end'} as Record<string,string>)[a.alignment??'']??'stretch'):'center',
};});
</script>
<template>
    <div class="cms-menu" :class="{ 'cms-menu-mobile':mobile }" :style="css">
        <template v-for="item in nodes" :key="item.id">
            <a v-if="item.href" :href="item.href" :target="item.new_tab?'_blank':undefined" :rel="item.new_tab?'noopener noreferrer':undefined" class="cms-menu-link" @click="emit('navigate')"><component :is="iconFor(item.icon)" v-if="iconFor(item.icon)" class="size-4 shrink-0" aria-hidden="true" />{{ item.label }}</a>
            <details v-else class="relative">
                <summary class="cms-menu-link cursor-pointer list-none"><component :is="iconFor(item.icon)" v-if="iconFor(item.icon)" class="size-4 shrink-0" aria-hidden="true" />{{ item.label }} <ChevronDown class="size-4 shrink-0" aria-hidden="true" /></summary>
                <div class="cms-menu-dropdown" :class="mobile?'grid gap-1 pl-4':'absolute left-0 top-full z-50 grid min-w-48 gap-1 border p-2 shadow-lg'">
                    <a v-for="child in item.children" :key="child.id" :href="child.href ?? undefined" :target="child.new_tab?'_blank':undefined" :rel="child.new_tab?'noopener noreferrer':undefined" class="cms-menu-link" @click="emit('navigate')"><component :is="iconFor(child.icon)" v-if="iconFor(child.icon)" class="size-4 shrink-0" aria-hidden="true" />{{ child.label }}</a>
                </div>
            </details>
        </template>
    </div>
</template>
<style scoped>
.cms-menu { display:flex; flex-wrap:wrap; gap:var(--nav-gap); color:var(--nav-color); background:var(--nav-bg); font-size:var(--nav-size); font-weight:var(--nav-weight); font-family:var(--nav-family); border-radius:var(--nav-radius); }
.cms-menu-mobile { flex-direction:column; width:100%; }
.cms-menu-mobile .cms-menu-link { min-height: 44px; }
.cms-menu-mobile > details { max-width:100%; }
.cms-menu-link { display:flex; align-items:center; gap:0.375rem; padding:var(--nav-py) var(--nav-px); border-radius:var(--nav-radius); }
.cms-menu-link:hover, .cms-menu-link:focus-visible { color:var(--nav-hover); background:var(--nav-hover-bg); }
.cms-menu-dropdown { color:var(--nav-dropdown-color); background:var(--nav-dropdown-bg); border-radius:var(--nav-radius); }
summary::-webkit-details-marker { display:none; }
</style>
