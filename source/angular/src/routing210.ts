import {rules210} from './rules210';
import {bookingWindows,swissDateTime} from './booking-time';

const copy:Record<string,string[]>={
 travel210:['Traslado reservado','Reservierte Wegzeit','Travel allowance','Trajet réservé','Tempo di spostamento'],
 cashJobs210:['Servicios previos con el mismo cliente y colaborador','Erforderliche Einsätze mit demselben Kunden und Partner','Required previous jobs with the same customer and partner','Missions requises entre le même client et le même prestataire','Servizi richiesti tra lo stesso cliente e collaboratore'],
 cashAuth210:['Requiere un perfil aprobado, teléfono verificado y pagos al día.','Freigegebenes Profil, bestätigte Telefonnummer und keine offenen Beträge erforderlich.','Requires an approved profile, a verified phone and no overdue payments.','Profil validé, téléphone vérifié et paiements à jour requis.','Richiede profilo approvato, telefono verificato e pagamenti in regola.'],
 cashReady210:['Puedes pagar el total en efectivo al terminar el servicio.','Du kannst den Gesamtbetrag am Ende des Einsatzes bar bezahlen.','You can pay the full amount in cash when the service ends.','Vous pouvez payer le montant total en espèces à la fin de la prestation.','Puoi pagare l’intero importo in contanti alla fine del servizio.'],
 cashState210:['El cambio se aplica a nuevas elecciones de pago.','Die Änderung gilt für neue Zahlungsentscheidungen.','Changes apply to new payment choices.','Le changement concerne les nouveaux choix de paiement.','La modifica riguarda le nuove scelte di pagamento.'],
 confirmationGuide210:['Confirma el trabajo o informa de cualquier problema desde la reserva antes de la fecha de confirmación automática indicada.','Bestätige die Arbeit oder melde Probleme vor der angegebenen automatischen Bestätigung in der Buchung.','Confirm the work or report any issue in your booking before the automatic confirmation deadline shown there.','Confirmez le travail ou signalez un problème dans la réservation avant la date de confirmation automatique indiquée.','Conferma il lavoro o segnala problemi nella prenotazione prima del termine indicato per la conferma automatica.'],
 zoneClosed210:['Aún no ofrecemos este servicio en tu código postal.','Dieser Service ist für deine PLZ noch nicht verfügbar.','This service is not available in your postcode yet.','Ce service n’est pas encore disponible dans votre zone.','Servizio non ancora disponibile nel tuo codice postale.'],
 zoneFull210:['Esta zona está completa a esa hora. Prueba otro horario.','Zu dieser Zeit ist die Region ausgebucht. Wähle eine andere Zeit.','This area is fully booked at this time. Choose another time.','La zone est complète à cette heure. Choisissez un autre horaire.','Zona al completo per questo orario. Scegline un altro.'],
 zoneWait210:['Avísame cuando esté disponible','Benachrichtige mich bei Verfügbarkeit','Notify me when available','Me prévenir dès que le service est disponible','Avvisami quando è disponibile'],
 zoneSent210:['Solicitud enviada a Soporte. No se ha creado una reserva.','Anfrage an den Support gesendet. Keine Buchung erstellt.','Your request was sent to support. No booking was made.','Demande envoyée à l’assistance. Aucune réservation créée.','Richiesta inviata al supporto. Nessuna prenotazione effettuata.'],
 durationRange210:['Ajusta las tareas para reservar entre','Passe die Aufgaben an. Buchbare Dauer','Adjust your tasks to book between','Ajustez les tâches pour réserver entre','Modifica le attività per prenotare tra'],
 durationHelp210:['Duración permitida','Buchbare Dauer','Allowed duration','Durée autorisée','Durata consentita'],
 windowClosed210:['Horario no disponible. Elige otra fecha u hora.','Nicht verfügbar. Wähle ein anderes Datum oder eine andere Uhrzeit.','Unavailable. Choose another date or time.','Indisponible. Choisissez une autre date ou heure.','Non disponibile. Scegli un’altra data o ora.'],
 windowInfo210:['Horario para ese día','Öffnungszeiten an diesem Tag','Hours on this day','Horaires ce jour-là','Orario per questo giorno'],
 windowOther210:['No disponible','Nicht verfügbar','Unavailable','Indisponible','Non disponibile'],
 earliest210:['Anticipación mínima','Mindestvorlauf','Minimum notice','Délai minimum','Preavviso minimo'],
 latest210:['Puedes reservar hasta el','Buchbar bis','Book through','Réservation possible jusqu’au','Prenotabile fino al'],
 beforeMissing210:['Añade una foto del estado inicial antes de empezar.','Füge vor Beginn ein Foto des Ausgangszustands hinzu.','Add a photo of the initial condition before starting.','Ajoutez une photo de l’état initial avant de commencer.','Aggiungi una foto dello stato iniziale prima di iniziare.'],
 pinMismatch210:['Revisa el PIN de seis cifras con el cliente.','Prüfe die sechsstellige PIN mit dem Kunden.','Check the six-digit PIN with the customer.','Vérifiez le PIN à six chiffres avec le client.','Verifica il PIN a sei cifre con il cliente.']
};
export function dynamicRoutingCopy210(k:string,lang:string){
 if(['cashNote','cashPairChoice','cashToggleHelp','eligibleCash','helpA_cash'].includes(k)){
  const n=rules210('partners').cash_jobs??5;
  if(n!==5){
   if(k==='cashPairChoice')return routeCopy210('cashReady210',lang);
   const min=routeCopy210('cashJobs210',lang)+' · '+n;
   return k==='eligibleCash'?min:min+'. '+routeCopy210(k==='cashToggleHelp'?'cashState210':'cashAuth210',lang);
  }
 }
 if(k==='helpA_finish'||k==='faq3a')return routeCopy210('confirmationGuide210',lang);
 if(k==='workTimingTravel'&&(rules210('booking').gap_minutes??60)!==60)return routeCopy210('travel210',lang)+' · '+rules210('booking').gap_minutes+' min';
 return '';
}
export function routeCopy210(k:string,lang:string){return copy[k]?.[['es','de','en','fr','it'].indexOf(lang)]||'';}
export function outOfArea210(service:string,postcode:string){
 const coverage=rules210('coverage',service);
 if(!coverage.zones?.length||!/^\d{4}$/.test(postcode))return false;
 const zone=coverage.zones.find((z:any)=>z.postcodes.split(/[\s,;]+/).includes(postcode));
 return !zone?.active||coverage.blocked_cantons?.toUpperCase().split(/[\s,;]+/).includes(zone.canton.toUpperCase())||(coverage.radius_km>0&&zone.distance>coverage.radius_km);
}
export function routingPolicy210(service:string){
 const p=rules210('partners',service);
 return {before:service!=='carwash'&&!!p.before,after:!!p.after,start_pin:!!p.start_pin,finish_pin:!!p.finish_pin,confirm_hours:rules210('booking',service).confirm_hours??24};
}
export function pinStage210(b:any){
 if(!b?.provider)return '';
 const handover=b.service==='carwash'&&b.details?.service_requirements?.driving;
 if(!handover&&b.details?.routing?.start_pin&&['confirmed','onway'].includes(b.status))return 'pinStart210';
 if(b.details?.routing?.finish_pin&&b.status==='active'){
  const returned=b.details.service_checks?.return;
  if(handover&&(!returned?.keys_returned||returned.provider!==b.provider))return '';
  return 'pinFinish210';
 }
 return '';
}
export function lastDay210(today:string,days:number){
 if(!days)return '';
 const d=new Date(today+'T12:00Z');d.setUTCDate(d.getUTCDate()+days);return d.toISOString().slice(0,10);
}
const times=new Map<string,number>();
function stamp(day:string,clock:string){
 const key=day+'-'+clock;
 if(times.size>500)times.clear();
 if(!times.has(key))times.set(key,swissDateTime(day,clock).getTime());return times.get(key)!;
}
export function routingDate210(service:string,day:string,today:string,hours:number,now:number){
 const r=rules210('booking',service);
 const lead=r.allow_urgent?0:(r.lead_hours||0);
 const latest=lastDay210(today,r.horizon_days);
 const weekday=String(new Date(day+'T12:00Z').getUTCDay());
 const row=r.windows?.find((w:any)=>String(w.day)===weekday);
 const holiday=r.holidays?.find((h:any)=>h.day===day&&h.closed);
 const holidayTomorrow=r.holidays?.some((h:any)=>h.closed&&h.day===lastDay210(day,1));
 const closed=!day||!!holiday||(!!r.windows?.length&&!row)||!!latest&&day>latest;
 const min=now+lead*3600000;
 const earliest=Math.max(min,row?stamp(day,row.opens):0);
 const end=row?stamp(day,row.closes):holidayTomorrow?stamp(lastDay210(day,1),'00:00'):Infinity;
 const maxStart=Math.min(end-hours*3600000,stamp(day,'23:59'));
 function unavailable(slot:string,exact=''){
  if(closed||!(earliest<=maxStart))return true;
  if(slot==='exact'&&!exact)return false;
  const range=(bookingWindows as Record<string,string[]>)[slot];
  const start=stamp(day,range?.[0]||exact);
  const last=range?stamp(day,range[1]):start;
  return !Number.isFinite(last)||start<earliest||last>maxStart;
 }
 return {unavailable,row,latest,lead,earliest,closed,holiday,active:!!(lead||latest||r.windows?.length||r.holidays?.length)};
}

