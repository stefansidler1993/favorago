import {chf,chfCents,chfNumber,chfPrefix} from './money';
import {Component,Input,Output,EventEmitter,OnInit,signal} from '@angular/core';
import {subscriptionSaving} from './subscription-discount-math';
import {rules210} from './rules210';
import labels from './referrals-i18n.json';
@Component({selector:'fg-referrals',templateUrl:'./referrals.html',styleUrl:'./referrals.css'})
export class Referrals implements OnInit {
 @Input() compact=false;@Input() lang='de';@Input() csrf='';@Input() booking:any=null;
 @Output() updated=new EventEmitter<void>();@Output() openBooking=new EventEmitter<string>();
 data=signal<any>(null);busy=signal(false);error=signal('');message=signal('');
 amountText(cents:number){return chfCents(cents,this.lang);}
 numberText(value:number){return chfNumber(value,this.lang);}
 get currencyFirst(){return chfPrefix(this.lang);}
 amount210(){return this.data()?.amount??100*(rules210('marketing').reward_chf??20);}
 balance210(){return this.data()?.balance??(this.data()?.counts?.earned||0)*this.amount210();}
 next210(){return this.data()?.nextAmount||this.amount210();}
 t(k:string):string{
  const amount=this.applied()?this.booking.details.promotion.discount_cents:this.booking?this.next210():this.amount210();
  const msg=(labels as any)[this.lang]?.[k]||(labels as any).en[k]||(labels as any).en.referralError;
  return msg.replace(/CHF (20|21)\b/g,(_:string,n:string)=>chf(amount/100+(n==='21'?1:0),this.lang));
 }
 ngOnInit(){if(!this.compact)void this.load();}
 async load(){this.busy.set(true);this.error.set('');try{const r=await fetch('/api/referrals');const d=await r.json();if(!r.ok)throw Error(d.error||'referralError');this.data.set(d);}catch(e:any){this.error.set(e.message);}finally{this.busy.set(false);}}
 applied(){return this.booking?.details?.promotion?.kind==='referral';}
 editable(){const b=this.booking;return b&&!b.paymentLocked&&!b.monthlyEnrollment&&!b.details?.recurring_invoice&&!b.details?.price_review_required&&b.details?.payment_policy!=='cash'&&['pending','offered','confirmed','subscription_pending'].includes(b.status)&&['unpaid','unconfigured','pending',''].includes(b.paymentState||'');}
 eligible(){return this.editable()&&(!this.booking.details.promotion||this.booking.details.promotion.kind==='oneoff');}
 gross(){const d=this.booking?.details||{};return d.promotion?.original_cents??Math.round(Number(d.estimate)*100)*(d.recurring_requested?({weekly:4,fortnightly:2,monthly:1} as any)[d.cleaning_frequency]||0:1);}
 currentDiscount(){const d=this.booking?.details||{};return d.promotion?.discount_cents||(d.recurring_requested?subscriptionSaving(this.gross(),d.subscription_discount):0);}
 canApply(){return this.eligible()&&this.data()?.counts?.earned>0&&this.gross()>=this.next210()+100&&this.currentDiscount()<this.next210();}
 async change(op:string){if(this.busy())return;this.busy.set(true);this.error.set('');this.message.set('');try{const r=await fetch('/api/referrals',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify({op,booking:this.booking.id,expectedAmount:this.gross()-this.currentDiscount(),expectedReward:this.next210()})});const d=await r.json();if(!r.ok)throw Error(d.error||'referralError');this.updated.emit();this.message.set('referralSaved');await this.load();}catch(e:any){this.error.set(e.message);}finally{this.busy.set(false);}}
 readonly canShare=typeof navigator!=='undefined'&&typeof navigator.share==='function';
 async copy(field:HTMLInputElement){
  this.message.set('');
  try{await navigator.clipboard.writeText(this.data().url);this.message.set('referralCopied');}
  catch{field.focus();field.select();this.message.set('referralCopyManual');}
 }
 async share(field:HTMLInputElement){
  this.message.set('');
  try{await navigator.share({title:'FavoraGo',text:this.t('referralShareText'),url:this.data().url});}
  catch(e:any){if(e.name!=='AbortError')await this.copy(field);}
 }
}
