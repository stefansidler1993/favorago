import {Component,Input,Output,EventEmitter,ElementRef,ViewChild} from '@angular/core';
import {bookingTimeLabel} from './booking-time';
import {agendaDay,agendaRows,agendaCells} from './service-agenda-dates';
import {Icon} from './icon';
import navigation from './agenda212-i18n.json';
import copy from './agenda-navigation-i18n.json';

@Component({selector:'fg-service-agenda',imports:[Icon],templateUrl:'./service-agenda.html',styleUrls:['./agenda212.css','./service-agenda.css']})
export class ServiceAgenda {
 @Input() provider=false;
 @Input() label:(key:string)=>string=k=>k;
 @Input() canReview:(booking:any)=>boolean=()=>false;
 @Output() selectBooking=new EventEmitter<string>();
 @Output() review=new EventEmitter<string>();
 @ViewChild('calendar') private calendar?:ElementRef<HTMLElement>;
 @ViewChild('selectedHeading') private selectedHeading?:ElementRef<HTMLElement>;

 private rows:any[]=[];
 private appointments=new Map<string,any[]>();
 private monthTotals=new Map<string,number>();
 private indexedDates:string[]=[];
 private initialized=false;
 private cancelledOnly=new Set<string>();
 private dayLabels=new Map<string,string>();
 private appointmentClock!:Intl.DateTimeFormat;
 private selectedDates!:Intl.DateTimeFormat;
 previousDate='';
 nextDate='';
 proposals=false;
 private locale='de';
 private dates!:Intl.DateTimeFormat;
 private months!:Intl.DateTimeFormat;
 private weekdaysShort:string[]=[];
 private nowDay=agendaDay(new Date());
 selected=this.nowDay;
 month=this.selected.slice(0,7);
 days=agendaCells(this.month);
 hasSubscription=false;
 constructor(){this.lang='de';}

 @Input() set lang(value:string){
  this.locale=value||'de';
  this.dayLabels.clear();
  this.appointmentClock=new Intl.DateTimeFormat(this.locale+'-CH',{timeStyle:'short',timeZone:'Europe/Zurich'});
  this.selectedDates=new Intl.DateTimeFormat(this.locale+'-CH',{weekday:'long',day:'numeric',month:'long',timeZone:'UTC'});
  this.dates=new Intl.DateTimeFormat(this.locale+'-CH',{dateStyle:'full',timeZone:'UTC'});
  this.months=new Intl.DateTimeFormat(this.locale+'-CH',{month:'long',year:'numeric',timeZone:'UTC'});
  const weekday=new Intl.DateTimeFormat(this.locale+'-CH',{weekday:'short',timeZone:'UTC'});
  this.weekdaysShort=Array.from({length:7},(_,i)=>weekday.format(new Date(Date.UTC(2024,0,1+i))));
 }
 get lang(){return this.locale;}
 @Input() set bookings(value:any[]){
  // Index once per collection, rather than filtering and formatting every booking for every cell.
  this.nowDay=agendaDay(new Date());
  this.hasSubscription=(value||[]).some(b=>b.status!=='cancelled'&&(b.status==='recurring_active'||b.details?.recurring_requested||b.details?.recurring_invoice||b.details?.is_recurring_visit));
  this.rows=agendaRows(value||[]);
  this.appointments.clear();
  this.monthTotals.clear();
  for(const row of this.rows){
   const day=agendaDay(row.date),month=day.slice(0,7);
   if(!this.appointments.has(day))this.appointments.set(day,[]);
   this.appointments.get(day)!.push(row);
   if(row.status!=='cancelled')this.monthTotals.set(month,(this.monthTotals.get(month)||0)+1);
  }
  this.indexedDates=Array.from(this.appointments.keys());
  this.cancelledOnly=new Set(this.indexedDates.filter(day=>this.onDay(day).every(b=>b.status==='cancelled')));
  this.proposals=this.rows.some(b=>b.status==='offered');
  this.indexNeighbors();
  if(!this.initialized&&this.rows.length){
   this.initialized=true;
   if(!this.onDay(this.nowDay).length){
    const first=this.next()||this.rows.slice().reverse().find(b=>b.status!=='cancelled')||this.rows[this.rows.length-1];
    this.choose(agendaDay(first.date));
   }
  }
 }
 text(k:keyof typeof copy.en){return (copy[this.lang as keyof typeof copy]||copy.en)[k];}
 onDay(day:string):any[]{return this.appointments.get(day)||[];}
 count(){return this.monthTotals.get(this.month)||0;}
 weekdays(){return this.weekdaysShort;}
 title(){return this.months.format(new Date(this.month+'-01T12:00:00Z'));}
 dayLabel(day:string){
  if(!this.dayLabels.has(day))this.dayLabels.set(day,this.dates.format(new Date(day+'T12:00:00Z')));
  return this.dayLabels.get(day)!;
 }
 selectedDate(){return this.selectedDates.format(new Date(this.selected+'T12:00:00Z'));}
 isCancelled(day:string){return this.cancelledOnly.has(day);}
 navigationLabel(which:'previous'|'next'){return (navigation[this.lang as keyof typeof navigation]||navigation.en)[which];}
 private indexNeighbors(){
  // Move by occupied date so several visits on one day remain together.
  const i=this.indexedDates.findIndex(day=>day>=this.selected);
  const j=i<0?this.indexedDates.length:i;
  this.previousDate=this.indexedDates[j-1]||'';
  this.nextDate=this.indexedDates[this.indexedDates[j]===this.selected?j+1:j]||'';
 }
 visitDay(day:string){
  if(!day)return;
  this.choose(day);
  requestAnimationFrame(()=>this.selectedHeading?.nativeElement.focus({preventScroll:true}));
 }
 dayDescription(day:string){
  const n=this.onDay(day).length;
  return this.dayLabel(day)+(n?' · '+n+' '+this.text(n===1?'one':'many'):'');
 }
 move(delta:number){
  const d=new Date(this.month+'-01T12:00:00Z');
  d.setUTCMonth(d.getUTCMonth()+delta);
  const month=d.toISOString().slice(0,7);
  const day=this.indexedDates.find(key=>key.startsWith(month)&&this.onDay(key).some(b=>b.status!=='cancelled'))
   ||this.indexedDates.find(key=>key.startsWith(month));
  this.choose(day||month+'-01');
 }
 today(){this.nowDay=agendaDay(new Date());this.choose(this.nowDay);}
 choose(day:string){
  this.initialized=true;
  this.selected=day;
  this.indexNeighbors();
  if(this.month!==day.slice(0,7)){
   this.month=day.slice(0,7);
   this.dayLabels.clear();
   this.days=agendaCells(this.month);
  }
 }
 next(){return this.rows.find(b=>new Date(b.date).getTime()>=Date.now()&&!['completed','cancelled'].includes(b.status));}
 jump(b:any){
  this.choose(agendaDay(b.date));
  requestAnimationFrame(()=>this.selectedHeading?.nativeElement.focus());
 }
 keydown(event:KeyboardEvent,day:string){
  if(event.altKey||event.metaKey||event.ctrlKey)return;
  const d=new Date(day+'T12:00:00Z');
  const offset=(d.getUTCDay()+6)%7;
  const delta:Record<string,number>={ArrowLeft:-1,ArrowRight:1,ArrowUp:-7,ArrowDown:7,Home:-offset,End:6-offset};
  if(event.key==='PageUp'||event.key==='PageDown')this.move(event.key==='PageUp'?-1:1);
  else if(Object.prototype.hasOwnProperty.call(delta,event.key)){
   d.setUTCDate(d.getUTCDate()+delta[event.key]);
   this.choose(d.toISOString().slice(0,10));
  }else return;
  event.preventDefault();
  requestAnimationFrame(()=>this.calendar?.nativeElement.querySelector<HTMLButtonElement>('.agenda-day.selected')?.focus());
 }
 timeOfDay(b:any){
  const window=b.details?.time_window;
  // The panel already displays the date. Preserve the original time-window policy and terminology.
  if(window)return (b.providerView?this.label('bookingTimeWindow')+' · ':'')+this.label('slot_'+window.slot)+' · '+window.from+'–'+window.to;
  return (b.providerView?this.label('bookingExactTime')+' · ':'')+this.appointmentClock.format(new Date(b.date));
 }
 time(b:any){return bookingTimeLabel(b,this.lang,this.label);}
 todayKey(){return this.nowDay;}
 isSelected(b:any){return this.onDay(this.selected).includes(b);}
}
