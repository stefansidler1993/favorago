import {local210,rules210} from './rules210';
const publicTexts:Record<string,string[]>={
 maintenance210:['Estamos realizando tareas de mantenimiento. Tus reservas siguen disponibles.','Wartungsarbeiten. Deine Buchungen sind weiterhin verfügbar.','Maintenance in progress. You can still access your bookings.','Maintenance en cours. Vos réservations restent accessibles.','Manutenzione in corso. Le tue prenotazioni sono ancora disponibili.'],
 testMode210:['Entorno de pruebas','Testumgebung','Test environment','Environnement de test','Ambiente di prova'],
 registrationClosed210:['El registro está temporalmente cerrado.','Registrierung vorübergehend geschlossen.','Registration is temporarily closed.','Les inscriptions sont temporairement fermées.','Le registrazioni sono temporaneamente chiuse.'],
 bookingClosed210:['Por ahora no aceptamos nuevas reservas.','Zurzeit sind keine neuen Buchungen möglich.','New bookings are temporarily unavailable.','Les nouvelles réservations sont temporairement désactivées.','Al momento non accettiamo nuove prenotazioni.']
};
const content:Record<string,string>={heroTag:'hero_tag',newHeroLead:'hero_title',newHeroAccent:'hero_accent',heroSub:'hero_text',footerLine:'footer_text',maintenance210:'maintenance_text'};
export function generalCopy(k:string,lang:string){
 const g=rules210('general');
 const loc=content[k]?local210(g[content[k]],lang):'';
 return loc||publicTexts[k]?.[['es','de','en','fr','it'].indexOf(lang)]||'';
}
export function faq210(items:{id:string;category:string}[],lang:string,t:(k:string)=>string){
 const entries=rules210('general').faqs||[];
 const faq=items.flatMap(x=>{
  const override=entries.find((r:any)=>r.topic===x.id);
  if(override?.active===false)return [];
  return [{id:x.id,category:override?.category||x.category,question:override?.question?.[lang]||t('helpQ_'+x.id),answer:override?.answer?.[lang]||t('helpA_'+x.id)}];
 });
 entries.forEach((r:any,i:number)=>{if(r.topic==='new'&&r.active)faq.push({id:'additional-'+i,category:r.category,question:local210(r.question,lang),answer:local210(r.answer,lang)});});
 return faq;
}
