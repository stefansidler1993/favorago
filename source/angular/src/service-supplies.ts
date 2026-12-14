import defaults from './service-supplies-defaults.json';
export const supplyCategories=['products','materials','equipment'];
const sources=['customer','provider','favorago','advice'] as const;
function localized(texts:any){
 return Object.fromEntries(['de','en','fr','it','es'].map(l=>[l,texts?.[l]||'']));
}
export function supplySettings(service:string,value?:any){
 return Object.fromEntries(supplyCategories.map(k=>{
  const rule=value?.[k];
  return [k,{
   enabled:rule?.enabled??((defaults as any)[service]||[]).includes(k),
   required:rule?.required??true,
   customer_enabled:rule?.customer_enabled??true,
   provider_enabled:rule?.provider_enabled??true,
   favorago_enabled:rule?.favorago_enabled??false,
   advice_enabled:rule?.advice_enabled??true,
   fee_cents:rule?.fee_cents??null,
   favorago_fee_cents:rule?.favorago_fee_cents??null,
   descriptions:localized(rule?.descriptions),
   instructions:localized(rule?.instructions)
  }];
 }));
}
export function supplyFields(service:string,value?:any):any[]{
 // Only public field data belongs in the form. Collection and return details stay private.
 return Object.entries(supplySettings(service,value)).flatMap(([k,v])=>v.enabled?[
  {key:'supply_'+k,type:'select',options:sources.filter(s=>v[`${s}_enabled`]).map(s=>'supply_'+s),
   required:v.required,fee_cents:v.fee_cents,favorago_fee_cents:v.favorago_fee_cents,descriptions:v.descriptions},
  {key:'supply_'+k+'_notes',type:'text',required:false}
 ]:[]);
}
// A missing price means a quote. Zero is an explicitly included item.
export function supplyOptionFee(field:any,answer:string):number|null{
 return (answer==='supply_favorago'?field.favorago_fee_cents:field.fee_cents)??null;
}
export function selectedSupplies(fields:any[],answers:any){
 const items:{key:string,cents:number}[]=[];
 let quote=false;
 for(const field of fields){
  if(field.type!=='select'||!field.key.startsWith('supply_'))continue;
  const answer=answers?.[field.key];
  if(!answer||(Array.isArray(field.options)&&!field.options.includes(answer)))continue;
  if(answer==='supply_advice')quote=true;
  if(answer!=='supply_provider'&&answer!=='supply_favorago')continue;
  const cents=supplyOptionFee(field,answer);
  if(cents===null)quote=true;
  else items.push({key:field.key,cents});
 }
 return {items,quote,cents:items.reduce((sum,item)=>sum+item.cents,0)};
}
export function supplyPrice(service:string,answers:any,settings?:any){
 return selectedSupplies(supplyFields(service,settings),answers);
}
export function snapshotSupplyCents(snapshot:any){
 return selectedSupplies(snapshot?.supplies||[],snapshot?.answers).cents;
}
export function supplyQuote(service:string,answers:any,settings?:any){return supplyPrice(service,answers,settings).quote;}
