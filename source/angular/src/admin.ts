import {RuntimeSettings} from './runtime-settings';
import {Tips} from './tips';
import {discountDuration} from './discount-duration';
import moderationLabels from './moderation-i18n.json';
import {GiftCards} from './gift-cards';
import discountAdminLabels from './discount-admin-i18n.json';
import {PhotoPermission} from './photo-permission';
import {Damage} from './damage';
import {Availability} from './availability';
import {quoteTotal} from './quote-pricing';
import taskLabels from './task-i18n.localized';
import {DiscountRuleEditor} from './discount-rule-editor';
import oneOffLabels from './oneoff-i18n.json';
import {ActionNotice} from './action-notice';
import feedbackLabels from './feedback-i18n.localized';
import {actionFeedback} from './action-feedback';
import {downloadPaymentDocument} from './payment-documents';
import {Component,Input,Output,EventEmitter,OnInit,signal} from '@angular/core';
import {bookingTimeLabel} from './booking-time';
import {FormsModule} from '@angular/forms';
import translations from './translations.localized';
import {Features} from './features';
import extraLabels from './features-i18n.localized';
import labels from './admin-i18n.json';
@Component({selector:'fg-admin',imports:[RuntimeSettings,Tips,GiftCards,DiscountRuleEditor,PhotoPermission,Damage,Availability,ActionNotice,FormsModule,Features],templateUrl:'./admin.html',styleUrl:'./admin.css'})
export class AdminComponent implements OnInit {
 availabilityLabel=(key:string)=>this.t(key);
 successMessage='';
 documentBusy=signal('');documentSuccess=signal(false);
 async downloadDocument(kind:'receipt'|'invoice',booking='',cycle=''){
  if(this.documentBusy())return;this.documentBusy.set(kind);this.documentSuccess.set(false);this.error.set('');
  try{await downloadPaymentDocument(kind,this.lang,this.csrf,booking,cycle);this.documentSuccess.set(true);}catch(e:any){this.error.set(e.message||'documentUnavailable');}finally{this.documentBusy.set('');}
 }

 @Output() servicesUpdated=new EventEmitter<void>();
 @Output() printBooking=new EventEmitter<any>();
 @Input() role=''; @Input() lang='es'; @Input() csrf='';
 tab='overview'; tabs=['overview','bookings','users','providers','payments','tickets','damage','settings','audit','services','roles','finance','packages','coupons','discounts','gifts','reviews'];
 statuses=['pending','offered','confirmed','onway','active','completion','completed','cancelled','quote_pending','quote_sent','subscription_pending'];
 result=signal<any>({}); busy=signal(false); error=signal(''); success=signal(false);detail=signal<any>(null);page=1;q='';filter='';
 edit:any=null; reason='';reply='';provider='';amount:number|null=null;quoteHours:number|null=null;reference='';newDate='';action='';target:any=null;ticketStatus='open';setting:any={rates:{},disabled_services:[]};settingVersion=0;
 quoteRate:number|null=null;
 quoteTemplate='quotePresetScope';
 quoteTemplates=['quotePresetScope','quotePresetTime','quotePresetSpecial','quotePresetCustom'];
 quoteTotal(){return quoteTotal(this.quoteRate,this.quoteHours);}
 quoteMessage(){return [this.quoteTemplate==='quotePresetCustom'?'':this.t(this.quoteTemplate+'Text'),this.reason.trim()].filter(Boolean).join('\n\n');}
 campaignRule:any={enabled:true,percent:10,mode:'cycles',cycles:2,starts_at:'',ends_at:''};campaignSelected:Record<string,boolean>={};private campaignSignature='';private campaignRequest='';
 discountView='offers';campaignSearch='';
 campaignRows(){const q=this.campaignSearch.trim().toLocaleLowerCase();return (this.result().rows||[]).filter((r:any)=>!q||[r.name,r.email].join(' ').toLocaleLowerCase().includes(q));}
 campaignAllVisible(){const rows=this.campaignRows();return rows.length>0&&rows.every((r:any)=>this.campaignSelected[r.id]);}
 campaignSomeVisible(){return !this.campaignAllVisible()&&this.campaignRows().some((r:any)=>this.campaignSelected[r.id]);}
 selectCampaignAll(checked:boolean){for(const r of this.campaignRows())this.campaignSelected[r.id]=checked;}
 offerExample(offer:any){const percent=Number(offer?.percent);return this.money(offer?.enabled&&Number.isFinite(percent)?100-Math.min(99,Math.max(0,percent)):100);}

 async saveCampaign(){const body={ids:Object.keys(this.campaignSelected).filter(k=>this.campaignSelected[k]),rule:this.campaignRule.enabled?this.campaignRule:{enabled:false,percent:10,mode:'once'}};const signature=JSON.stringify(body);if(signature!==this.campaignSignature){this.campaignSignature=signature;this.campaignRequest=crypto.randomUUID();}await this.mutate({op:'discountCampaign',...body,request_id:this.campaignRequest});if(this.success()){this.campaignSignature='';this.campaignSelected={};}}
 campaignMode(m:string,cycles?:number){if(m==='cycles')return discountDuration(cycles,this.t('discountCycles'));return this.t(({once:'discountOnce',forever:'discountForever',cycles:'discountCycles',window:'discountWindow'} as any)[m]||'discountOnce');}
 campaignCount(){return Object.values(this.campaignSelected).filter(Boolean).length;}
 couponForm={code:'',kind:'fixed',value:10,minimum:0,max_uses:100,expires:''};
 async createCoupon(){
  if(!this.couponForm.expires)return;
  await this.mutate({op:'couponCreate',...this.couponForm,expires:new Date(this.couponForm.expires).toISOString()});
 }
 ngOnInit(){if(this.role!=='owner'){const access:any={support:['tickets','damage'],operations:['overview','bookings','users','providers','services','packages'],finance:['overview','payments','finance']};this.tabs=access[this.role]||[];this.tab=this.tabs[0]||'tickets';}this.load();}
 reviewReasons:Record<string,string>={};
 reviewEditing='';reviewExpanded:Record<string,boolean>={};reviewActionId='';reviewActionState='';
 reviewFilter(value:string){this.filter=value;this.reviewEditing='';this.page=1;this.load();}
 reviewInitials(name:string){return (name||'?').trim().split(/\s+/).slice(0,2).map(x=>x[0]).join('').toUpperCase();}
 async moderate(r:any,state:string){if(this.busy())return;this.reviewActionId=r.id;this.reviewActionState=state;await this.mutate({op:'reviewModerate',id:r.id,version:Number(r.version),state,reason:this.reviewReasons[r.id]||''});if(this.success()){this.reviewEditing='';delete this.reviewReasons[r.id];}this.reviewActionId='';}
 t(k:string):string{if((moderationLabels as any)[this.lang]?.[k])return (moderationLabels as any)[this.lang][k];if((discountAdminLabels as any)[this.lang]?.[k])return (discountAdminLabels as any)[this.lang][k];if((oneOffLabels as any)[this.lang]?.[k])return (oneOffLabels as any)[this.lang][k];if((taskLabels as any)[this.lang]?.[k])return (taskLabels as any)[this.lang][k];if((feedbackLabels as any)[this.lang]?.[k])return (feedbackLabels as any)[this.lang][k];return (extraLabels as any)[this.lang]?.[k]||(labels as any)[this.lang]?.[k]||(translations as any)[this.lang]?.[k]||(labels as any).en[k]||k;}
 money(v:any){return new Intl.NumberFormat(this.lang+'-CH',{style:'currency',currency:'CHF'}).format(Number(v)||0);}
 bookingTime(b:any){return bookingTimeLabel(b,this.lang,k=>this.t(k));}
 date(v:any){return new Intl.DateTimeFormat(this.lang+'-CH',{dateStyle:'medium',timeStyle:'short',timeZone:'Europe/Zurich'}).format(new Date(typeof v==='string'&&/^\d+$/.test(v)?Number(v):v));}
 async request(params:string,body?:any){const r=await fetch('/api/admin'+params,body?{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify(body)}:{});const d=await r.json();if(!r.ok)throw Error(d.error||'serverError');return d;}
 async load(){if(['gifts','services','roles','finance','packages','damage'].includes(this.tab))return;this.busy.set(true);this.error.set('');try{const d=await this.request('?'+new URLSearchParams({section:this.tab,page:String(this.page),q:this.q,filter:this.filter}));this.result.set(d);if(this.tab==='settings'||this.tab==='discounts'){this.setting=structuredClone(this.tab==='discounts'?d.discountSettings:d.data);this.settingVersion=d.version;}}catch(e:any){this.success.set(false);if(e.message==='cancelChanged'&&this.detail()?.booking?.id){await this.openBooking(this.detail().booking.id);this.action='';}this.error.set(e.message||'serverError');}finally{this.busy.set(false);}}
 select(tab:string){this.refundOpen=false;this.refundSent=false;this.tab=tab;this.page=1;this.q='';this.filter=tab==='reviews'?'pending':'';this.detail.set(null);this.edit=null;this.success.set(false);this.load();}
 search(){this.page=1;this.load();}move(n:number){this.page+=n;this.load();}
 async openBooking(id:string){this.refundOpen=false;this.refundSent=false;this.busy.set(true);this.error.set('');this.edit=null;try{this.detail.set(await this.request('?section=booking&id='+encodeURIComponent(id)));this.focusPanel('.selection');}catch(e:any){this.error.set(e.message);}finally{this.busy.set(false);}}
 focusPanel(selector:string){setTimeout(()=>document.querySelector('fg-admin '+selector)?.scrollIntoView({behavior:'smooth',block:'start'}),0);}
 profileDays(days:number[]|undefined){return (days||[]).map(day=>new Intl.DateTimeFormat(this.lang,{weekday:'short',timeZone:'UTC'}).format(new Date(Date.UTC(2024,0,7+day,12)))).join(' · ')||'—';}
 inspect(r:any){this.edit=r;this.action='';this.reason='';this.reply='';this.ticketStatus=r.details?.status||'open';this.focusPanel('.selection');}
 cancelWaived=false;
 prepare(op:string,r:any){this.cancelWaived=false;this.action=op;this.target=r;this.reason='';this.provider='';this.amount=null;this.quoteHours=null;this.quoteRate=null;this.quoteTemplate='quotePresetScope';if(op==='quote'){this.quoteHours=r.details?.quote?.hours||r.details?.hours||1;this.quoteRate=r.details?.quote?.hourly_rate??this.detail()?.quote_rate??null;}this.reference='';this.newDate='';this.success.set(false);this.focusPanel('.confirmation');}
 async mutate(body:any){if(this.busy())return;this.busy.set(true);this.error.set('');this.success.set(false);try{await this.request('',body);this.action='';this.edit=null;this.successMessage=body.op==='ticket'?'noticeTicketUpdated':actionFeedback(body.op,body);this.success.set(true);const id=this.detail()?.booking?.id;await this.load();if(id)await this.openBooking(id);}catch(e:any){this.success.set(false);this.error.set(e.message||'serverError');}finally{this.busy.set(false);}}
 submit(){if(this.action==='quote'&&(this.quoteTotal()===null||!this.quoteMessage()||this.quoteMessage().length>1000))return;const r=this.target;this.mutate({op:this.action,id:r.id,version:Number(r.version),expectedFee:this.detail()?.booking?.cancellationPreview?.fee_cents,waive:this.cancelWaived,reason:this.action==='quote'?this.quoteMessage():this.reason,provider:this.provider,amount:this.action==='quote'?this.quoteTotal():this.amount,quote_rate:this.quoteRate,hours:this.quoteHours,reference:this.reference,date:this.newDate?new Date(this.newDate).toISOString():null,value:this.action==='block'?!Number(r.blocked):!Number(r.approved)});}
 saveTicket(){this.mutate({op:'ticket',id:this.edit.id,reply:this.reply,status:this.ticketStatus});}
 saveDiscountSettings(){this.mutate({op:'discountSettings',data:this.setting,version:this.settingVersion});}
 configurationUpdated(){this.servicesUpdated.emit();}
 saveSettings(){this.mutate({op:'settings',data:this.setting,version:this.settingVersion});}
 rateKeys(){return Object.keys(this.setting.rates||{});}
 toggleService(k:string){const a=this.setting.disabled_services||[];this.setting.disabled_services=a.includes(k)?a.filter((x:string)=>x!==k):[...a,k];}
 canChange(b:any){return ['pending','offered','confirmed'].includes(b.status);}
 canCancel(b:any){if(b.cancellationPreview?.policy)return ['pending','offered','confirmed','onway','quote_pending','quote_sent','subscription_pending'].includes(b.status);return ['pending','offered','confirmed','quote_pending','quote_sent','subscription_pending'].includes(b.status);}
 refundAmount=0;refundReason='';refundOpen=false;refundConfirmed=false;refundSent=false;
 canRefund(){const d=this.detail();return ['owner','finance'].includes(this.role)&&!!d?.payment?.intent_id&&['paid','partially_refunded'].includes(d.payment.status)&&!d.booking.details.recurring_invoice&&(!d.booking.details.cancellation||this.refundable()>0);}
 refundable(){const d=this.detail();const available=Math.max(0,Number(d?.payment?.amount||0)-Number(d?.refundSummary?.refunded||0)-Number(d?.refundSummary?.pending||0));return d?.booking?.details?.cancellation?Math.min(available,Math.max(0,Number(d.booking.cancellationPreview?.refund_due_cents||0)-Number(d.refundSummary?.pending||0))):available;}
 beginRefund(){this.refundAmount=this.refundable()/100;this.refundReason='';this.refundConfirmed=false;this.refundSent=false;this.refundOpen=true;}
 async submitRefund(){if(this.busy()||!this.canRefund()||!this.refundConfirmed||!this.refundReason.trim())return;const cents=Math.round(this.refundAmount*100);if(!Number.isSafeInteger(cents)||cents<1||cents>this.refundable()){this.error.set('invalid');return;}const id=this.detail().booking.id;const storageKey='fg-refund-'+id+'-'+cents;let requestKey:string;try{requestKey=sessionStorage.getItem(storageKey)||crypto.randomUUID();sessionStorage.setItem(storageKey,requestKey);}catch{this.error.set('serverError');return;}
 this.busy.set(true);this.error.set('');try{const r=await fetch('/api/features',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify({op:'refund',id,amount:cents,reason:this.refundReason,requestKey})});const result=await r.json();if(!r.ok)throw Error(result.error||'serverError');sessionStorage.removeItem(storageKey);this.refundOpen=false;await this.openBooking(id);this.refundSent=true;}catch(e:any){this.success.set(false);this.error.set(e.message||'serverError');}finally{this.busy.set(false);}}
 stripeUrl(id:string){return 'https://dashboard.stripe.com/'+(this.detail()?.stripeTest?'test/':'')+'payments/'+encodeURIComponent(id);}
 json(v:any){return JSON.stringify(v,null,2);}
 exportPage(){const rows=this.result().rows||[];if(!rows.length)return;const safe=(v:any)=>{let s=typeof v==='object'?JSON.stringify(v):String(v??'');if(/^[\s]*[=+@-]/.test(s))s="'"+s;return '"'+s.replace(/"/g,'""')+'"';};const keys=Object.keys(rows[0]);const csv='\uFEFF'+[keys.map(safe).join(','),...rows.map((r:any)=>keys.map(k=>safe(r[k])).join(','))].join('\r\n');const url=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8;'}));const a=document.createElement('a');a.href=url;a.download='favorago-'+this.tab+'-page-'+this.page+'.csv';a.click();URL.revokeObjectURL(url);}
}
