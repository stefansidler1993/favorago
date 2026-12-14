/** Public projection, refreshed by GET /api/platform. Never a source of authority for the server. */
let snapshot:Record<string,any>={};
let merged=new Map<string,any>();
export function hydrate210(value:unknown){
 snapshot=value&&typeof value==='object'?value as Record<string,any>:{};
 merged=new Map();
}
export function rules210(group:string, service?:string|null):any{
 const key=group+'@'+(service||'');
 if(!merged.has(key)){
  const data=snapshot[group];
  merged.set(key,{...(data?.global||{}),...(service?data?.services?.[service]||{}:{})});
 }
 return merged.get(key);
}
export function local210(text:any,lang:string):string{
 if(!text||typeof text!=='object')return '';
 return String(text[lang]||text[rules210('general').language]||text.de||text.en||text.es||text.fr||text.it||'');
}
