export type CountdownSettings = Record<string,string|number|null>;
export const countdownDefaults = ():CountdownSettings => ({target:null,offset:'+00:00',heading:'',expired_message:'The countdown has ended.',expired_behavior:'message',show_days:1,show_hours:1,show_minutes:1,show_seconds:1,variant:'tiles',align:'center',gap:12,number_color:null,tile_background:null,button_label:'',button_url:'',button_when:'always'});
export const countdownUnits = [{key:'show_days',label:'Days',seconds:86400},{key:'show_hours',label:'Hours',seconds:3600},{key:'show_minutes',label:'Minutes',seconds:60},{key:'show_seconds',label:'Seconds',seconds:1}] as const;
export const countdownOffsets=Array.from({length:105},(_,i)=>i*15-720).map(n=>`${n<0?'-':'+'}${String(Math.floor(Math.abs(n)/60)).padStart(2,'0')}:${String(Math.abs(n)%60).padStart(2,'0')}`);
export function countdownDeadline(s:CountdownSettings):number|null {
    if(typeof s.target!=='string'||!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(s.target)||!countdownOffsets.includes(String(s.offset)))return null;
    const ms=Date.parse(`${s.target}:00${s.offset}`);
    return Number.isFinite(ms)?ms:null;
}
export function countdownParts(s:CountdownSettings,remaining:number) {
    let seconds=Math.max(0,Math.ceil(remaining/1000));
    return countdownUnits.filter(u=>Number(s[u.key])===1).map(u=>{const value=Math.floor(seconds/u.seconds);seconds%=u.seconds;return {label:u.label,value};});
}
