import {notice233,firstInvitation233,permitLabels233,slotOpen233,type Slot233} from './document-options233';
import {proofAttention} from './work-proof-state230';
import permitCopy229 from './permit-copy229.json';
import ahvCopy231 from './ahv-copy231.json';
import certCopy232 from './cert-copy232.json';
import recordCopy227 from './record-copy227.json';
import {Component,Input,computed,signal,ViewChild,ElementRef,ViewEncapsulation} from '@angular/core';
import {FormsModule} from '@angular/forms';
import type {App} from './app';
import {Line212,spaceText} from './space212';
import {Icon} from './icon';
import {BookingCard} from './booking-card';
import {ServiceAgenda} from './service-agenda';
import {Availability} from './availability';
import {Aftercare} from './aftercare';
import {agendaDay} from './service-agenda-dates';

const byDate=(a:any,b:any)=>new Date(a.date).getTime()-new Date(b.date).getTime();
const normalized=(s:string)=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/ß/g,'ss').trim();

@Component({selector:'fg-schedule212',imports:[FormsModule,Line212,Icon,BookingCard,ServiceAgenda,Availability,Aftercare],
 templateUrl:'./schedule212.html',styleUrl:'./schedule212.css',encapsulation:ViewEncapsulation.None})
export class Schedule212{
 @Input({required:true}) app!:App;
 @ViewChild('searchBox') searchBox?:ElementRef<HTMLInputElement>;
 @ViewChild('views') views?:ElementRef<HTMLDivElement>;
 readonly filters=['all','pending','confirmed','active','completed','cancelled'];
 readonly jobFilters=['pending','offered','mine','reviews'];
 readonly order=signal('earliest');
 readonly query=signal('');
 readonly refreshing=signal(false);
 readonly brokenPhoto=signal('');
 private readonly pictures=new Map([
  ['cleaning','/images/favorago-slider-cleaning-v182.webp'],
  ['assembly','/images/favorago-slider-assembly-v182.webp'],
  ['garden','/images/favorago-slider-garden-v182.webp'],
  ['carwash','/images/favorago-slider-carwash-v182.webp'],
  ['companionship','/images/favorago-slider-companionship-v182.webp']
 ]);
 readonly proofAttention=proofAttention;
 permitReminder(status:string){
  const t=this.permitCopy;
  switch(status){
   case 'expiring':return t.alertSoon;
   case 'expired':return t.alertExpired;
   case 'rejected':case 'resubmit':return t.alertRejected;
   case 'declared':case 'reviewed':return t.alertLegacy;
   default:return t.reminder;
  }
 }
 get permitCopy(){return permitLabels233(permitCopy229[this.app.lang()],this.app.lang());}
 get ahvCopy(){return ahvCopy231[this.app.lang()];}
 get certCopy(){return certCopy232[this.app.lang()];}
 readonly requested=notice233;
 readonly firstCertificate=firstInvitation233;
 readonly needsCertificate=computed(()=>{
  const data=this.app.data();
  const services=data.profile?.services, proofs=data.serviceProofs;
  return proofs?.available===true&&Array.isArray(services)&&Array.isArray(proofs.items)&&
   proofs.items.some((item:{status:string;service:string;kind:Slot233})=>item.status==='resubmit'&&services.includes(item.service)&&slotOpen233(item.service,item.kind));
 });
 get recordCopy(){return recordCopy227[this.app.lang()];}
 get pro(){return this.app.route()==='jobs';}
 get name(){return String(this.app.data().profile?.name||this.app.data().user?.name||'').trim().split(/\s+/)[0];}
 get payments(){return !this.pro&&this.app.pendingPaymentsView;}
 get available(){return this.pro&&!this.app.agendaView&&['pending','offered'].includes(this.app.jobTab);}
 t=(key:string)=>this.app.t(key);
 tx=(key:string)=>spaceText(this.app.lang(),key);
 offers=computed(()=>this.app.data().jobs.filter((b:any)=>b.status==='offered'));
 openings=computed(()=>this.app.data().jobs.filter((b:any)=>b.status==='pending'));
 assigned=computed(()=>this.pro?this.app.providerBookings():this.app.customerBookings());
 latest=computed(()=>this.pro?null:this.app.customerBookings().filter((b:any)=>b.status==='completed'&&
   this.app.services.some(s=>s.id===b.service)&&this.app.catalogUpcoming(b.service)&&!this.app.data().disabledServices?.includes(b.service))
   .sort((a:any,b:any)=>byDate(b,a))[0]);
 // Only consider the signed-in user's assignments. A proposal is never a confirmed appointment.
 spotlight=computed(()=>{
  const a=this.app, today=a.todaySwiss();
  const rows=this.assigned().filter((b:any)=>b.status!=='recurring_active'&&(!b.details?.recurring_requested||b.details?.recurring_invoice)).sort(byDate);
  const now=rows.find((b:any)=>['active','onway'].includes(b.status));
  if(now)return {row:now,title:'running',cta:'detail'};
  if(!this.pro){
   const final=rows.find((b:any)=>b.status==='completion');
   if(final)return {row:final,title:'check',cta:'checkCompletion'};
   const quote=rows.find((b:any)=>b.status==='quote_sent');
   if(quote)return {row:quote,title:'check',cta:'checkPrice'};
  }
  const next=rows.find((b:any)=>b.status==='confirmed'&&agendaDay(b.date)>=today);
  if(next)return {row:next,title:this.pro?'nextJob':'next',cta:'detail'};
  if(this.pro){
   const offer=this.offers().slice().sort(byDate)[0];
   if(offer)return {row:offer,title:'offered',cta:'seeOffer'};
  }else{
   const payment=a.pendingPaymentBookings()[0];
   if(payment)return {row:payment,title:'pendingMoney',cta:'checkPayment'};
   const request=rows.find((b:any)=>['pending','offered','quote_pending','subscription_pending'].includes(b.status));
   if(request)return {row:request,title:'request',cta:'detail'};
  }
  const previous=rows.reverse().find((b:any)=>['confirmed','completion'].includes(b.status));
  if(previous)return {row:previous,title:'check',cta:'detail'};
  return null;
 });
 photo=computed(()=>{
  const service=this.spotlight()?.row.service||(this.pro?'garden':'cleaning');
  const src=this.pictures.get(service)||'';
  return src!==this.brokenPhoto()?src:'';
 });
 open(id:string){this.app.open({type:'detail',id});}
 review(id:string){this.app.open({type:'review',id});}
 async refresh(){
  if(this.refreshing())return;
  this.refreshing.set(true);
  try{await this.app.refresh();if(this.app.connected())this.app.notify(this.tx('refreshed'));}
  finally{this.refreshing.set(false);}
 }
 focusView(){
  requestAnimationFrame(()=>{const target=this.views?.nativeElement;if(!target?.isConnected)return;
   target.scrollIntoView({block:'start',behavior:'instant'});target.querySelector<HTMLButtonElement>('button[aria-pressed=true]')?.focus({preventScroll:true});});
 }
 show(view:string,move=false){
  const a=this.app;
  this.query.set('');
  a.pendingPaymentsView=!this.pro&&view==='payments';
  a.agendaView=view==='calendar';
  if(view==='open'){void a.showOpenJobs();return;}
  if(view==='list'&&this.pro&&['pending','offered'].includes(a.jobTab))a.jobTab='mine';
  if(view==='offers')a.jobTab='offered';
  if(move)this.focusView();
 }
 showAvailability(){
  const control=document.querySelector<HTMLDetailsElement>('fg-schedule212 details.availability');
  if(!control){this.app.go('account');return;}
  control.open=true;control.querySelector('summary')?.focus({preventScroll:true});
  requestAnimationFrame(()=>control.scrollIntoView({block:'start'}));
 }
 jobFilter(key:string){
  if(key==='pending'){this.show('open');return;}
  this.query.set('');this.app.jobTab=key;
 }
 reset(){this.query.set('');this.app.filter='all';this.searchBox?.nativeElement.focus();}
 index=computed(()=>{
  const a=this.app;
  const jobs=this.pro?[...this.assigned(),...this.openings(),...this.offers()]:this.assigned();
  const all=new Map<any,string>();
  const dateFormat=new Intl.DateTimeFormat(a.lang()+'-CH',{dateStyle:'long',timeZone:'Europe/Zurich'});
  for(const b of jobs){
   const day=new Date(b.date);
   const date=Number.isFinite(day.getTime())?dateFormat.format(day):'';
   all.set(b,normalized([this.t(b.service),b.counterpart?.name,b.details?.wash_location?.name,b.details?.wash_location?.address,b.details?.city,b.postcode,this.app.bookingStatusLabel(b),date].join(' ')));
  }
  return all;
 });
 visible(){
  const a=this.app;
  const source=this.pro?a.visibleJobs():a.visibleBookings();
  const terms=normalized(this.query()).split(/\s+/).filter(Boolean);
  const index=terms.length?this.index():null;
  const rows=source.filter((b:any)=>!index||terms.every(t=>index.get(b)?.includes(t)));
  const today=a.todaySwiss(),mode=this.order();
  if(mode==='ascending')return rows.sort(byDate);
  if(mode==='descending')return rows.sort((a:any,b:any)=>byDate(b,a));
  const coming:any[]=[],past:any[]=[];
  for(const b of rows){
   const live=['active','onway','completion'].includes(b.status);
   const future=!['cancelled','completed','recurring_active'].includes(b.status)&&agendaDay(b.date)>=today;
   (live||future?coming:past).push(b);
  }
  return [...coming.sort(byDate),...past.sort((a,b)=>byDate(b,a))];
 }
}
