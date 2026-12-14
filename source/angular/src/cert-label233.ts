import type {Slot233} from './document-options233';
import copy from './cert-copy232.json';
import kinds from './cert-kinds232.json';

export function certificateLabel233(config:Record<string,any>,service:string,slot:Slot233,lang:string){
 const custom=config['cert_'+slot+'_name']?.[lang]?.trim();
 if(custom)return custom;
 if(slot==='other')return (copy[lang as keyof typeof copy]||copy.en).other;
 const entries:Record<string,string[]>=kinds[lang as keyof typeof kinds]||kinds.en;
 return (Object.hasOwn(entries,service)?entries[service]:entries['custom'])[slot==='specialty'?0:1];
}
