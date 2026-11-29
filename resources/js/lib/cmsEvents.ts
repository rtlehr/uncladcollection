export type EventSettings=Record<string,string|number|null>;
export type CmsEvent={title:string;description:string;start:string;end:string;offset:string;location:string;src:string;alt:string;button_label:string;button_url:string};
export const eventDefaults=():EventSettings=>({items:'[]',filter:'upcoming',sort:'date',desktop_columns:3,tablet_columns:2,mobile_columns:1,gap:16,card_background:null});
export const newEvent=():CmsEvent=>({title:'',description:'',start:'',end:'',offset:'+00:00',location:'',src:'',alt:'',button_label:'',button_url:''});
export function eventItems(s:EventSettings):CmsEvent[]{try{const a=JSON.parse(String(s.items??'[]'));return Array.isArray(a)?a.slice(0,30).filter(i=>i&&typeof i==='object').map(i=>Object.fromEntries(Object.entries(newEvent()).map(([k,v])=>[k,String(i[k]??v)])) as CmsEvent):[];}catch{return [];}}
export function eventTime(e:CmsEvent,end=false):number{return Date.parse(`${end&&e.end?e.end:e.start}:00${e.offset}`);}
export function visibleEvents(s:EventSettings,now:number,preview=false):CmsEvent[]{const a=eventItems(s).filter(e=>preview||Number.isFinite(eventTime(e))&&(s.filter!=='upcoming'||eventTime(e,true)>=now));return s.sort==='date'?a.sort((a,b)=>(eventTime(a)||Infinity)-(eventTime(b)||Infinity)):a;}
export function eventDate(value:string):string{if(!value)return '';const d=new Date(`${value}:00Z`);return Number.isFinite(d.getTime())?new Intl.DateTimeFormat(undefined,{dateStyle:'medium',timeStyle:'short',timeZone:'UTC'}).format(d):value;}
