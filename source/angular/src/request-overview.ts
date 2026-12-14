import {chf} from './money';
import {Component,ElementRef,inject,Input,OnDestroy,signal,ViewEncapsulation} from '@angular/core';
import {Icon} from './icon';
import navigation from './detail212-i18n.json';
import text from './request-overview-i18n.json';
import preparation from './service-requirements-i18n.json';
import {selectedSupplies,supplyCategories} from './service-supplies';
import {subscriptionSaving} from './subscription-discount-math';

type Locale=keyof typeof text;
type SupplyLine={key:string,category:string,who:string,own:boolean,company:boolean,pickup:string,note:string,description:string,fee:string};
type Receipt={amount:number|null,label:string};

const detailLinks=[
 {key:'summary',label:'summary',icon:'calendar'},
 {key:'tasks',label:'tasks',icon:'check'},
 {key:'feedback',label:'feedback',icon:'star'},
 {key:'visit',label:'visit',icon:'pin'},
 {key:'actions',label:'actions',icon:'tools'},
 {key:'pay',label:'pay',icon:'card'},
 {key:'chat',label:'chat',icon:'message'}
] as const;

@Component({
 selector:'fg-request-overview',standalone:true,imports:[Icon],
 templateUrl:'./request-overview.html',styleUrl:'./request-overview.css',
 encapsulation:ViewEncapsulation.None
})
export class RequestOverview implements OnDestroy {
 // Only sections actually rendered by this booking may appear in the shortcut bar.
 private readonly host=inject(ElementRef<HTMLElement>);
 private dialog?: HTMLDialogElement;
 private observer?: ResizeObserver;
 private frame=0;
 private destination?:{key:string,offset:number};
 readonly current=signal('summary');
 readonly shortcuts=signal<{key:string,label:keyof typeof navigation.en,icon:string}[]>([]);
 get detailCopy(){return navigation[this.lang];}

 ngAfterViewInit(){
  this.dialog=this.host.nativeElement.closest('dialog')??undefined;
  const panel=this.dialog?.querySelector('.dialog-content');
  if(!panel||!this.dialog)return;
  this.dialog.addEventListener('scroll',this.schedule,{passive:true});
  this.observer=new ResizeObserver(this.schedule);
  this.observer.observe(panel);
  this.observer.observe(this.dialog);
  this.schedule();
 }
 ngOnChanges(){if(this.dialog)this.schedule();}
 ngOnDestroy(){
  this.dialog?.removeEventListener('scroll',this.schedule);
  this.observer?.disconnect();
  cancelAnimationFrame(this.frame);
 }

 private schedule=()=>{
  if(this.frame)return;
  this.frame=requestAnimationFrame(()=>{
   this.frame=0;
   const d=this.dialog;
   if(!d?.open||this.openJob||!(this.customer||this.assigned))return;
   const anchors=Array.from(d.querySelectorAll<HTMLElement>('[data-rq-target]'));
   const ids=anchors.map(a=>a.dataset['rqTarget']);
   // Keep short labels in one row on phones. On completed visits, feedback replaces tasks.
   const options=detailLinks.filter(row=>ids.includes(row.key)&&
      !(row.key==='tasks'&&ids.includes('feedback'))&&!(row.key==='visit'&&(ids.includes('pay')||!this.assigned)));
   if(this.shortcuts().map(i=>i.key).join()!==options.map(i=>i.key).join())this.shortcuts.set(options);
   const line=d.getBoundingClientRect().top+Math.min(105,d.clientHeight*.35);
   let key='summary';
   for(const anchor of anchors){
    const id=anchor.dataset['rqTarget'];
    if(id&&options.some(option=>option.key===id)&&anchor.getBoundingClientRect().top<=line)key=id;
   }
   if(d.scrollTop>0&&d.scrollHeight-d.scrollTop-d.clientHeight<2&&ids.includes('chat'))key='chat';
   // The last two sections can share a scroll position on large screens.
   if(this.destination&&this.destination.offset===d.scrollTop&&ids.includes(this.destination.key)){
    key=this.destination.key;
   }else this.destination=undefined;
   this.current.set(key);
  });
 }

 jump(key:string){
  const d=this.dialog;
  const target=d?.querySelector<HTMLElement>('#rq212-'+key);
  if(!d||!target)return;
  target.focus({preventScroll:true});
  const offset=target.getBoundingClientRect().top-d.getBoundingClientRect().top;
  d.scrollTop=key==='summary'?0:d.scrollTop+offset-Math.min(60,d.clientHeight*.2);
  this.destination={key,offset:d.scrollTop};
  this.current.set(key);
  if(key==='chat'){
   const log=d.querySelector<HTMLElement>('.messages');
   if(log)log.scrollTop=log.scrollHeight;
  }
 }

 @Input({required:true}) booking:any;
 @Input({required:true}) label!:(key:string)=>string;
 @Input() lang:Locale='de';
 @Input() openJob=false;
 @Input() status='';
 @Input() assigned=false;
 @Input() directions='';
 @Input() customer=false;

 get copy(){return text[this.lang];}
 get provider(){return this.booking.providerView===true;}
 get detail(){return this.booking.details;}
 get terms(){return preparation[this.lang] as Record<string,string>;}
 get arrangedWash(){return this.booking.service==='carwash'&&this.detail.service_requirements?.answers?.transport==='arranged';}
 get place(){
  if(this.arrangedWash)return this.detail.wash_location?.address||this.label('washPending');
  const area=[this.booking.postcode,this.detail.city].filter(Boolean).join(' ');
  const street=this.openJob?'':this.detail.address;
  return [street,area].filter(Boolean).join(', ')||this.copy.areaPending;
 }
 get scheduled(){
  const date=new Date(this.booking.date);
  if(!this.booking.date||!Number.isFinite(date.getTime()))return {day:this.copy.pending,time:''};
  const fmt=(options:Intl.DateTimeFormatOptions)=>new Intl.DateTimeFormat(this.lang+'-CH',{timeZone:'Europe/Zurich',...options}).format(date);
  const range=this.detail.time_window;
  const day=fmt({weekday:'short',day:'numeric',month:'short',year:'numeric'});
  const time=range?.from&&range?.to?range.from+'–'+range.to:fmt({hour:'2-digit',minute:'2-digit',hourCycle:'h23'});
  return {day,time};
 }
 get duration(){
  const h=Number(this.detail.hours);
  if(this.detail.duration_pending||!Number.isFinite(h)||h<=0)return this.copy.pending;
  return new Intl.NumberFormat(this.lang+'-CH',{style:'unit',unit:'hour',unitDisplay:'long',maximumFractionDigits:2}).format(h);
 }
 get price():Receipt {
  const b=this.booking,d=this.detail;
  const visit=!!(d.recurring_invoice||d.recurring_requested||d.is_recurring_visit);
  const offer=this.customer&&b.status==='quote_sent'&&!visit&&d.quote?.amount!=null;
  let amount=this.provider?(d.provider_earnings??d.estimate):d.estimate;
  let label=this.provider?(visit?this.copy.providerVisit:this.label('yourEarnings')):(visit?this.copy.perVisit:this.copy.total);
  if(offer){
   const cents=Math.round(Number(d.quote.amount)*100);
   amount=(cents-subscriptionSaving(cents,d.oneoff_discount))/100;
   label=this.label('quote');
  }else if(!this.provider&&!visit&&(b.status==='cancelled'||b.status==='quote_pending'||d.duration_pending)){
   label=this.label('estimate');
  }
  return {label,amount:amount!=null&&amount!==''&&Number.isFinite(Number(amount))?Number(amount):null};
 }
 money(value:number){return chf(value,this.lang);}

 private pickupText(instructions?:Partial<Record<Locale,string>>){
  if(!this.assigned||this.openJob||this.customer||!this.provider||this.booking.status==='cancelled')return '';
  for(const lang of [this.lang,'en','de','fr','it','es'] as const){
   const value=instructions?.[lang];
   if(typeof value==='string'&&value.trim())return value.trim();
  }
  return this.copy.pickupFallback;
 }

 // Only use the answers captured for this booking. Live catalogue fees may have changed.
 get supplies(){
  const snapshot=this.openJob?null:this.detail.service_requirements;
  const answers=this.openJob?this.detail.supply_responsibility:snapshot?.answers;
  const fields=Array.isArray(snapshot?.supplies)?snapshot.supplies:[];
  const lines:SupplyLine[]=[];
  const charges=this.customer?selectedSupplies(fields,answers||{}):null;
  for(const category of supplyCategories){
   const key='supply_'+category;
   const selected=answers?.[key];
   const item=fields.find((f:any)=>f.key===key);
   const note=this.openJob?'':answers?.[key+'_notes']||'';
   if(!['supply_customer','supply_provider','supply_favorago','supply_advice'].includes(selected)&&!note)continue;
   const byProvider=selected==='supply_provider';
   const company=selected==='supply_favorago';
   const pickup=company?this.pickupText(item?.instructions):'';
   const own=byProvider?this.provider:selected==='supply_customer'&&this.customer;
   const who=company?'FavoraGo':byProvider?(own?this.copy.youBring:this.copy.worker):selected==='supply_customer'?(own?this.copy.youSupply:this.copy.client):this.copy.advice;
   const charge=charges?.items.find(i=>i.key===key);
   const fee=charge?(charge.cents?'+'+this.money(charge.cents/100):this.terms['supply_included']):'';
   lines.push({key,category,own,who,company,pickup,note,description:item?.descriptions?.[this.lang]||item?.descriptions?.en||'',fee});
  }
  const pickupNotice=this.provider&&!this.customer&&this.openJob&&lines.some(row=>row.company);
  // This is already included in the earnings returned by the API. Legacy bookings have no share.
  const cents=this.detail.provider_supply_cents;
  const providerShare=this.provider&&!this.customer&&Number.isSafeInteger(cents)&&cents>0?this.money(cents/100):'';
  return {lines,subtotal:charges?.cents||0,pickupNotice,providerShare};
 }
}
