// Keep this integer-cent calculation in sync with api/pricing210.php.
export type VisitFee210={key:string;cents:number;bp?:number;hours?:number;km100?:number;unit?:number};
export type VisitPrice210={minutes:number;interval:number;rate:number;labor:number;lines:VisitFee210[];total:number};
const hundred=(v:unknown)=>Math.round((Number(v)||0)*100);
export function priceForVisit210(p:any,booking:any,coverage:any,rate:number,minutes:number,postal:string,day:string,clock:string,start:number,now:number,recurring:boolean,pickupCents=0):VisitPrice210|null{
 const interval=p.rounding==='quarter'?15:p.rounding==='half'?30:60;
 const floor=booking.min_hours>1?booking.min_hours*60:interval;
 const billed=Math.max(floor,Math.ceil(minutes/interval)*interval);
 const labor=Math.round(rate*billed/60),minimum=Math.max(0,hundred(p.minimum)-labor);
 const base=labor+minimum,lines:VisitFee210[]=[];
 if(minimum)lines.push({key:'minimum',cents:minimum});
 const timed=!recurring&&!!(p.sunday_pct||p.holiday_pct||p.night_pct||p.urgent_fee);
 if(timed&&day&&clock){
  const from=p.night_from??'20:00',until=p.night_until??'06:00';
  const band={sunday:new Date(day+'T12:00:00Z').getUTCDay()===0,
   holiday:booking.holidays?.some((row:any)=>row.day===day),
   night:from<until?clock>=from&&clock<until:clock>=from||clock<until};
  for(const key of ['sunday','holiday','night'] as const){
   const bp=hundred(p[key+'_pct']);
   if(bp&&band[key])lines.push({key,cents:Math.round(base*bp/10000),bp});
  }
  const hours=p.urgent_hours??4;
  if(p.urgent_fee&&start-now<hours*3600)lines.push({key:'urgent',cents:hundred(p.urgent_fee),hours});
 }
 if(postal){
  const hasPostal=(zone:any)=>String(zone.postcodes||'').split(/[\s,;]+/).includes(String(postal));
  const unit=hundred(p.km_fee);
  if(unit){
   const km=coverage.zones?.find((z:any)=>z.active!==false&&hasPostal(z))?.distance;
   const km100=Math.max(0,hundred(km)-hundred(p.included_km));
   const cents=Math.round(unit*km100/100);
   if(cents)lines.push({key:'distance',cents,km100,unit});
  }
  const fee=hundred(p.zone_fees?.find(hasPostal)?.fee);
  if(fee)lines.push({key:'zone',cents:fee});
 }
 // The wash fee is for both journeys, once per visit, not per hour.
 if(pickupCents>0)lines.push({key:'pickup',cents:pickupCents});
 if(interval===60&&!lines.length&&!timed)return null;
 return {minutes:billed,interval,rate,labor,lines,total:labor+lines.reduce((total,r)=>total+r.cents,0)};
}
export const visitNames210:Record<string,Record<string,string>>={
 es:{pickup:'Recogida y devolución',title:'Precio por visita',labor:'Tiempo facturado',minimum:'Ajuste al mínimo',sunday:'Domingo',holiday:'Festivo',night:'Horario nocturno',urgent:'Urgente',distance:'Desplazamiento',zone:'Zona',total:'Servicio con suplementos',note:'Antes de productos, materiales, equipos y descuentos.',round:'Se factura en tramos de {n} min. La agenda reserva horas completas.',reprice210:'La nueva fecha cambia los suplementos. Elige otra hora o solicita un nuevo presupuesto a soporte.'},
 de:{pickup:'Abholung und Rückgabe',title:'Preis pro Einsatz',labor:'Verrechnete Zeit',minimum:'Zuschlag für Mindestpreis',sunday:'Sonntag',holiday:'Feiertag',night:'Nacht',urgent:'Kurzfristige Buchung',distance:'Anfahrt',zone:'Gebiet',total:'Service mit Zuschlägen',note:'Vor Produkten, Material, Geräten und Rabatten.',round:'Abrechnung in {n}-Minuten-Schritten. Der Kalender reserviert volle Stunden.',reprice210:'Dieser Termin ändert die Zuschläge. Wähle eine andere Zeit oder frage den Support nach einer neuen Offerte.'},
 en:{pickup:'Pickup and return',title:'Price per visit',labor:'Billable time',minimum:'Minimum charge adjustment',sunday:'Sunday',holiday:'Holiday',night:'Night hours',urgent:'Short notice',distance:'Travel',zone:'Area',total:'Service with surcharges',note:'Before products, materials, equipment and discounts.',round:'Billed in {n}-minute increments. The calendar reserves full hours.',reprice210:'This date changes the surcharges. Pick another time or ask support for a new quote.'},
 fr:{pickup:'Prise en charge et retour',title:'Prix par intervention',labor:'Durée facturée',minimum:'Ajustement au minimum',sunday:'Dimanche',holiday:'Jour férié',night:'Horaire de nuit',urgent:'Urgence',distance:'Déplacement',zone:'Zone',total:'Prestation avec suppléments',note:'Avant produits, matériel, équipements et réductions.',round:'Facturation par tranches de {n} min. Le calendrier réserve des heures entières.',reprice210:'Cette date modifie les suppléments. Choisis une autre heure ou demande un nouveau devis au support.'},
 it:{pickup:'Ritiro e riconsegna',title:'Prezzo per intervento',labor:'Tempo fatturato',minimum:'Adeguamento al minimo',sunday:'Domenica',holiday:'Giorno festivo',night:'Orario notturno',urgent:'Urgenza',distance:'Trasferta',zone:'Zona',total:'Servizio con supplementi',note:'Prima di prodotti, materiali, attrezzature e sconti.',round:'Fatturazione a scatti di {n} minuti. Il calendario riserva ore intere.',reprice210:'La nuova data cambia i supplementi. Scegli un altro orario o chiedi un nuovo preventivo all’assistenza.'}
};

