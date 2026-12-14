import retention from './retention234.json';
import {rules210} from './rules210';

export type Family233='record'|'permit'|'ahv'|'cert';
export type Slot233='specialty'|'safety'|'other';
export const slots233:Slot233[]=['specialty','safety','other'];
export function docRules233(service?:string){return rules210('documents',service);}
export function slotOpen233(service:string,slot:Slot233){
 const cfg=docRules233(service);
 return cfg.cert_enabled!==false&&cfg['cert_'+slot]!==false;
}
export function serviceOpen233(service:string){
 return slots233.some(slot=>slotOpen233(service,slot));
}
export function visible233(family:Family233,state:any,services:string[]=[]){
 if(!state)return false;
 if(family==='cert')return !!state.items?.length||(services?.length?services.some(serviceOpen233):serviceOpen233(''));
 return docRules233()[family+'_enabled']!==false||!!state.revision;
}
export function notice233(family:Family233,status?:string){
 const cfg=docRules233();
 if(cfg[family+'_enabled']===false||!status)return false;
 if(status==='missing')return cfg[family+'_reminder']??(family==='permit'||family==='record');
 return status==='resubmit'||family==='permit'&&['expired','expiring','declared','reviewed','rejected'].includes(status);
}
export function firstInvitation233(data:any){
 const proofs=data?.serviceProofs;
 return !!proofs?.available&&!!data.profile?.services?.some((id:string)=>
   docRules233(id).cert_reminder===true&&serviceOpen233(id)&&
   !proofs.items.some((v:any)=>v.service===id&&slotOpen233(id,v.kind)));
}
export function months233(family:Family233,service?:string):number{return docRules233(service)[family+'_months']??12;}
export function limit233():number{return docRules233().file_limit_mb??5;}
export function keep233(family:Family233):boolean{return docRules233()[family+'_keep']===true;}
const retentionCopy234=(lang:string)=>retention[lang as keyof typeof retention]||retention.en;
export const retained234=(lang:string)=>retentionCopy234(lang).retained;
export const retentionTag234=(lang:string)=>retentionCopy234(lang).tag;
export function proofLabels233<T extends {max:string,fileError:string,privacy:string}>(copy:T,months:number,family?:Family233,lang="en"):T{
 const mb=String(limit233());
 const privacy=family&&keep233(family)
  ?retentionCopy234(lang)[family==='cert'?'certPrivacy':'privacy']
  :months===1?copy.privacy.replace('12 meses','1 mes').replace('12 Monate','1 Monat').replace('12 months','1 month').replace('12 mesi','1 mese').replace('12 mois','1 mois'):copy.privacy.replace('12',String(months));
 return {...copy,privacy,max:copy.max.replace('5',mb),fileError:copy.fileError.replace('los 5 MB','5 MB').replace(/5(?= M[Bo])/,mb)};
}
export function permitLabels233<T extends {alertSoon:string,privacy:string,expiring:string,alertExpired:string}>(copy:T,lang="en"):T{
 const days=docRules233().permit_days??30;
 const alertSoon=days<2?copy.expiring:copy.alertSoon.replace('30',String(days));
 const {privacy}=proofLabels233({privacy:copy.privacy,fileError:'',max:''},months233('permit'),'permit',lang);
 return {...copy,alertSoon,privacy};
}
const paused:Record<string,string>={
 es:'La recepción de nuevos archivos está desactivada. Puedes consultar o retirar lo que ya enviaste.',
 de:'Neue Uploads sind deaktiviert. Bereits eingereichte Nachweise kannst du einsehen oder entfernen.',
 en:'New uploads are disabled. You can still view or remove what you submitted.',
 fr:'Les nouveaux envois sont désactivés. Tu peux consulter ou retirer ce que tu as déjà envoyé.',
 it:'I nuovi invii sono disattivati. Puoi consultare o ritirare ciò che hai già inviato.'
};
export const paused233=(lang:string)=>paused[lang]||paused['en'];
