export type PricingSettings = Record<string,string|number|null>;
export type PricingFeature = {label:string;included:boolean};
export type PricingPlan = {name:string;price:string;period:string;description:string;features:PricingFeature[];highlighted:boolean;badge:string;button_label:string;button_url:string};
export const pricingDefaults = ():PricingSettings => ({items:'[]',desktop_columns:3,tablet_columns:2,mobile_columns:1,gap:16,align:'center',card_background:null,accent_color:null});
export const newPlan = ():PricingPlan => ({name:'',price:'',period:'',description:'',features:[],highlighted:false,badge:'',button_label:'',button_url:''});
const bool = (v:unknown) => v===true||v===1||v==='1';
export function pricingPlans(settings:PricingSettings):PricingPlan[] {
    try {
        const a=JSON.parse(String(settings.items??'[]'));
        return Array.isArray(a)?a.slice(0,8).filter(p=>p&&typeof p==='object').map(p=>({name:String(p.name??''),price:String(p.price??''),period:String(p.period??''),description:String(p.description??''),features:Array.isArray(p.features)?p.features.slice(0,30).filter((f:unknown)=>f&&typeof f==='object').map((f:PricingFeature)=>({label:String(f.label??''),included:bool(f.included)})):[],highlighted:bool(p.highlighted),badge:String(p.badge??''),button_label:String(p.button_label??''),button_url:String(p.button_url??'')})):[];
    } catch {return [];}
}
