export type WebsiteSettings = Record<string, string | number | null>;
export type WebsiteField = { key: string; label: string; kind: 'text'|'textarea'|'number'|'select'|'toggle'; options?: string[]; min?:number; max?:number; hint?:string };
const align: WebsiteField = {key:'align',label:'Alignment',kind:'select',options:['left','center','right']};
const orientation: WebsiteField = {key:'orientation',label:'Layout',kind:'select',options:['horizontal','vertical']};
const gap: WebsiteField = {key:'gap',label:'Gap (px)',kind:'number',min:0,max:40};
export const websiteBlocks: Record<string,{defaults:WebsiteSettings;fields:WebsiteField[];hint?:string}> = {
 brand_logo:{defaults:{variant:'auto',width:180,align:'left',link_home:1},fields:[{key:'variant',label:'Logo version',kind:'select',options:['auto','light','dark','full','icon']},{key:'width',label:'Maximum logo width (px)',kind:'number',min:40,max:600},align,{key:'link_home',label:'Link to homepage',kind:'toggle'}],hint:'Uses the logo configured in Branding, or the website name if no logo is set.'},
 social_media:{defaults:{size:24,gap:12,orientation:'horizontal',show_labels:0,align:'left'},fields:[{key:'size',label:'Icon size (px)',kind:'number',min:16,max:64},gap,orientation,align,{key:'show_labels',label:'Show platform names',kind:'toggle'}],hint:'Only configured social accounts are displayed. Manage them in Site Settings.'},
 copyright:{defaults:{text:'© {year} {site}. All rights reserved.',align:'left'},fields:[{key:'text',label:'Copyright wording',kind:'textarea',hint:'Use {year} and {site} to insert the current year and website name.'},align]},
 contact_information:{defaults:{email:'',show_email:1,phone:'',address:''},fields:[{key:'show_email',label:'Show email',kind:'toggle'},{key:'email',label:'Email override',kind:'text',hint:'Leave blank to use the public contact email from Site Settings.'},{key:'phone',label:'Phone number',kind:'text'},{key:'address',label:'Address or contact details',kind:'textarea'}]},
 business_hours:{defaults:{hours:''},fields:[{key:'hours',label:'Hours',kind:'textarea',hint:'Enter one day or range per line, including closed days as needed.'}]},
 navigation_links:{defaults:{source:'footer_company',links:'',orientation:'vertical',align:'left',gap:8},fields:[{key:'source',label:'Link source',kind:'select',options:['header','footer_company','footer_resources','marketplace','custom'],hint:'Automatic groups follow the published public page navigation locations.'},{key:'links',label:'Custom links',kind:'textarea',hint:'Choose Custom, then enter one label | /local-path or label | https://example.com per line.'},orientation,align,gap]},
 legal_links:{defaults:{orientation:'horizontal',align:'left',gap:12},fields:[orientation,align,gap],hint:'Automatically displays published pages assigned to Footer — Legal.'},
};
export function websiteBlockType(type:string){return Object.prototype.hasOwnProperty.call(websiteBlocks,type);}
