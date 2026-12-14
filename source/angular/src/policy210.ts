import {rules210} from './rules210';

const labels:Record<string,string[]>={
 limit:['Límite de cambios de fecha','Date change limit','Maximale Anzahl Terminänderungen','Nombre maximal de changements de date','Numero massimo di modifiche della data'],
 remaining:['Cambios de fecha disponibles','Date changes left','Verbleibende Terminänderungen','Changements de date restants','Modifiche della data disponibili'],
 valid:['Puedes aceptar hasta el','Accept by','Gültig bis','Acceptation possible jusqu’au','Accetta entro il'],
 expired:['El presupuesto venció. Contacta con soporte para pedir otro.','This quote has expired. Contact support to request a new one.','Dieses Angebot ist abgelaufen. Fordere beim Support ein neues an.','Ce devis a expiré. Demandez-en un autre à l’assistance.','Il preventivo è scaduto. Contatta l’assistenza per richiederne un altro.'],
 scope:['Estas son las condiciones generales. Antes de confirmar, consulta las condiciones del servicio que hayas elegido.','These are general terms. Review the terms for your chosen service before confirming.','Dies sind die allgemeinen Bedingungen. Prüfe vor der Bestätigung die Bedingungen für deinen Service.','Ces conditions sont générales. Avant de confirmer, vérifiez celles du service choisi.','Queste sono le condizioni generali. Prima di confermare, verifica quelle del servizio scelto.']
};
export function policyLabel210(lang:string,key:string):string{
 return labels[key]?.[['es','en','de','fr','it'].indexOf(lang)]??labels[key]?.[1]??'';
}
export function versionPolicy210(service:string):string{
 const {free_hours:h=24,late_percent:p=100,max_changes:n=0}=rules210('policy',service);
 return h===24&&p===100&&!n?'24h-100-v1':'cancel-'+h+'-'+p+'-'+n+'-v2';
}
export function policyCopy210(text:string,lang:string,service?:string,includeLimit=false):string{
 const {free_hours:h=24,late_percent:p=100,max_changes:n=0}=rules210('policy',service);
 const formatted=text.replace(/\b(24|100)\b/g,v=>String(v==='24'?h:p));
 const copy=h===1?formatted.replace(/\b1 (horas|hours|Stunden|heures|ore)\b/g,(_,k:string)=>'1 '+({horas:'hora',hours:'hour',Stunden:'Stunde',heures:'heure',ore:'ora'} as Record<string,string>)[k]):formatted;
 return n>0&&includeLimit?copy+' '+policyLabel210(lang,'limit')+' · '+n+'.':copy;
}
