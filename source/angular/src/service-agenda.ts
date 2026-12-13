import {Component,Input,Output,EventEmitter} from '@angular/core';
import {bookingTimeLabel} from './booking-time';
import {agendaDay,agendaRows,agendaCells} from './service-agenda-dates';
@Component({selector:'fg-service-agenda',templateUrl:'./service-agenda.html',styleUrl:'./service-agenda.css'})
export class ServiceAgenda {
 @Input() bookings:any[]=[];@Input() lang='de';@Input() provider=false;@Input() label:(key:string)=>string=k=>k;@Output() selectBooking=new EventEmitter<string>();
 @Input() canReview:(booking:any)=>boolean=()=>false;@Output() review=new EventEmitter<string>();
 selected=agendaDay(new Date());month=this.selected.slice(0,7);
 rows(){return agendaRows(this.bookings);}
 days(){return agendaCells(this.month);}
 onDay(day:string){return this.rows().filter(b=>agendaDay(b.date)===day);}
 count(){return this.rows().filter(b=>agendaDay(b.date).startsWith(this.month)&&b.status!=='cancelled').length;}
 weekdays(){return Array.from({length:7},(_,i)=>new Intl.DateTimeFormat(this.lang+'-CH',{weekday:'short',timeZone:'UTC'}).format(new Date(Date.UTC(2024,0,1+i))));}
 title(){return new Intl.DateTimeFormat(this.lang+'-CH',{month:'long',year:'numeric',timeZone:'UTC'}).format(new Date(this.month+'-01T12:00:00Z'));}
 dayLabel(day:string){return new Intl.DateTimeFormat(this.lang+'-CH',{dateStyle:'full',timeZone:'UTC'}).format(new Date(day+'T12:00:00Z'));}
 move(delta:number){const d=new Date(this.month+'-01T12:00:00Z');d.setUTCMonth(d.getUTCMonth()+delta);this.month=d.toISOString().slice(0,7);this.selected=this.month+'-01';}
 today(){this.selected=agendaDay(new Date());this.month=this.selected.slice(0,7);}
 choose(day:string){this.selected=day;this.month=day.slice(0,7);}
 next(){return this.rows().find(b=>new Date(b.date).getTime()>=Date.now()&&!['completed','cancelled'].includes(b.status));}
 jump(b:any){this.choose(agendaDay(b.date));}
 time(b:any){return bookingTimeLabel(b,this.lang,this.label);}
 todayKey(){return agendaDay(new Date());}
}
