export type TestimonialSettings = Record<string,string|number|null>;
export type Testimonial = {quote:string;name:string;role:string;src:string;rating:number|null};
export const testimonialDefaults = ():TestimonialSettings => ({items:'[]',desktop_columns:3,tablet_columns:2,mobile_columns:1,gap:16,align:'left',variant:'card',show_rating:1,show_avatar:1,card_background:null,rating_color:null});
export function testimonials(settings:TestimonialSettings):Testimonial[] {
    try {
        const items=JSON.parse(String(settings.items??'[]'));
        return Array.isArray(items)?items.slice(0,20).filter(i=>i&&typeof i==='object').map(i=>({quote:String(i.quote??''),name:String(i.name??''),role:String(i.role??''),src:String(i.src??''),rating:Number.isInteger(i.rating)&&i.rating>=1&&i.rating<=5?i.rating:null})):[];
    } catch {return [];}
}
