import {rules210} from './rules210';

const dictionary = {
 es:['Paquetes de tareas','Todas las tareas del paquete se añaden a tu selección. Puedes ajustarlas una a una.','No se puede combinar con','Preguntas sobre tu servicio','Opcional','Vista previa de la reserva','Probar la selección','Cerrar vista previa','Desde el','Hasta el','Ya añadido','Elige tareas compatibles para añadir este paquete.'],
 de:['Aufgabenpakete','Alle Aufgaben des Pakets werden hinzugefügt. Du kannst sie einzeln anpassen.','Nicht kombinierbar mit','Fragen zu deinem Auftrag','Optional','Buchungsvorschau','Auswahl testen','Vorschau schliessen','Ab','Bis','Hinzugefügt','Wähle kombinierbare Aufgaben, um dieses Paket hinzuzufügen.'],
 en:['Task bundles','All tasks in the bundle will be added. You can adjust each one.','Cannot be combined with','Questions about your service','Optional','Booking preview','Try the selection','Close preview','From','Until','Already added','Choose compatible tasks to add this bundle.'],
 fr:['Lots de tâches','Toutes les tâches du lot seront ajoutées. Vous pourrez les ajuster séparément.','Incompatible avec','Questions sur votre prestation','Facultatif','Aperçu de la réservation','Tester la sélection','Fermer l’aperçu','Du','Au','Déjà ajouté','Choisissez des tâches compatibles pour ajouter ce lot.'],
 it:['Pacchetti di attività','Tutte le attività del pacchetto saranno aggiunte. Puoi modificarle singolarmente.','Non combinabile con','Domande sul servizio','Facoltativo','Anteprima prenotazione','Prova la selezione','Chiudi anteprima','Dal','Al','Già aggiunto','Scegli attività compatibili per aggiungere questo pacchetto.']
};
export function catalog210Copy(lang:string){return dictionary[lang as keyof typeof dictionary]||dictionary.en;}
export function catalog210Text(copy:any,lang:string):string{
 for(const k of [lang,'en','de','es','fr','it']){
  const value=String(copy?.[k]??'').trim();
  if(value)return value;
 }
 return '';
}
export function catalog210Conflict(config:any,id:string,picks:any[]):string{
 for(const rule of config.incompatible||[]){
  if(!rule.tasks?.includes(id))continue;
  const item=picks.find(p=>p.id!==id&&rule.tasks.includes(p.id));
  if(item)return item.id;
 }
 return '';
}
export function catalog210Questions(config:any,picks:any[],lang:string){
 return (config.questions||[]).map((row:any,index:number)=>({
  index,task:row.task,required:!!row.required,question:catalog210Text(row.title,lang)
 })).filter((q:any)=>!!q.question&&(!q.task||picks.some(p=>p.id===q.task)));
}
export function catalog210Responses(config:any,picks:any[],lang:string,answers:any){
 const result:Record<number,{question:string,value:string}>={};
 for(const q of catalog210Questions(config,picks,lang)){
  // Keep an answer only while its label still corresponds to the question seen by the customer.
  const entry=answers?.[q.index];
  const value=entry?.question===q.question?entry.value.trim():'';
  if(q.required&&!value)return null;
  result[q.index]={question:q.question,value};
 }
 return result;
}
export function catalog210Season(service:string,lang:string):string{
 const {starts,ends}=rules210('catalog',service);
 if(!starts&&!ends)return '';
 const words=catalog210Copy(lang);
 const fmt=(day:string)=>new Intl.DateTimeFormat(lang,{dateStyle:'medium',timeZone:'Europe/Zurich'}).format(new Date(day+'T12:00:00Z'));
 return [starts&&words[8]+' '+fmt(starts),ends&&words[9]+' '+fmt(ends)].filter(Boolean).join(' · ');
}
export function catalog210Day(service:string,day:string){
 const {starts,ends}=rules210('catalog',service);
 return (!starts||day>=starts)&&(!ends||day<=ends);
}
export function catalog210Upcoming(service:string,today:string){
 const {ends}=rules210('catalog',service);return !ends||today<=ends;
}
export function catalog210Start(service:string,day:string){
 const {starts}=rules210('catalog',service);return starts&&day<starts?starts:day;
}
export function catalog210Config(service:string){return rules210('catalog',service);}

