import {AdminProof230} from './admin-proof230';
import proofAdmin230 from './admin-proof-copy230.json';
import {RecordCheck227} from './record-check227';
import recordCopy227 from './record-copy227.json';
import ahvCopy231 from './ahv-copy231.json';
import {ServiceCertifications232} from './service-certifications232';
import certCopy232 from './cert-copy232.json';
import carAdmin233 from './car-admin233.json';
import permitCopy229 from './permit-copy229.json';
import {chf} from './money';
import {ChfInputDirective} from './chf-input';
import {AdminFrame211, Destination211} from './admin-frame211';
import {dynamicRoutingCopy210} from './routing210';
import {rules210 as adminRules210} from './rules210';
import {ControlCenter} from './control-center';
import {controlText} from './control-i18n';
import {ViewChild} from '@angular/core';
import accountLabels from './account-ui-i18n.json';
import {SupplierQuote,supplyQuotedTotal,SupplyQuoteValues} from './supplier-quote';
import supplyTerms from './service-requirements-i18n.json';
import {vehicleInCustody} from './vehicle-handover';
import {WashLocation} from './wash-location';
import {ServiceRequirements} from './service-requirements';
import {ServiceChecks} from './service-checks';
import {DriverLicense} from './driver-license';
import {PriceSummary210} from './price-summary210';
import {visitNames210} from './pricing210';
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
@Component({selector:'fg-admin',imports:[AdminFrame211,ControlCenter,ChfInputDirective,PriceSummary210,ServiceRequirements,WashLocation,SupplierQuote,ServiceChecks,DriverLicense,RecordCheck227,AdminProof230,ServiceCertifications232,RuntimeSettings,Tips,GiftCards,DiscountRuleEditor,PhotoPermission,Damage,Availability,ActionNotice,FormsModule,Features],templateUrl:'./admin.html',styleUrls:['./admin.css','./admin-interior211.css']})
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
 @ViewChild(ControlCenter) center?:ControlCenter;
 @ViewChild('runtimePanel') runtime?:RuntimeSettings;
 get recordCopy(){return recordCopy227[this.lang as keyof typeof recordCopy227]||recordCopy227.de;}
 get ahvCopy(){return ahvCopy231[this.lang as keyof typeof ahvCopy231]||ahvCopy231.de;}
 get carCopy(){return carAdmin233[this.lang as keyof typeof carAdmin233]||carAdmin233.de;}
 carState(value:unknown):'yes'|'no'|'unknown'{return value===true?'yes':value===false?'no':'unknown';}
 get certCopy(){return certCopy232[this.lang as keyof typeof certCopy232]||certCopy232.de;}
 certSummary(items:readonly {status:string}[]){
  let pending=0,resubmit=0;
  for(const item of items){
   if(item.status==='pending')pending++;
   if(item.status==='resubmit')resubmit++;
  }
  if(pending)return {state:'pending',label:this.certCopy.pending,count:pending};
  if(resubmit)return {state:'resubmit',label:this.certCopy.resubmit,count:resubmit};
  return {state:'reviewed',label:this.certCopy.reviewed,count:items.length};
 }
 get permitFilters(){return proofAdmin230[this.lang as keyof typeof proofAdmin230]||proofAdmin230.de;}
 get permitCopy(){return permitCopy229[this.lang as keyof typeof permitCopy229]||permitCopy229.de;}
 permitDate(value:string){
  const date=new Date(value+'T12:00:00Z');
  return Number.isNaN(date.getTime())?'—':new Intl.DateTimeFormat(this.lang,{timeZone:'Europe/Zurich',dateStyle:'medium'}).format(date);
 }
 recordStatus(status:string,labels:Record<string,string>=this.recordCopy){
  return labels[status]||labels['unavailable'];
 }
 recordChanged(state:any,field:'recordCheck'|'workPermit'|'ahvProof'|'serviceProofs'='recordCheck'){
  if(this.edit)this.edit[field]=state;
  void this.load();
 }
 @Input() washSettings?:any;
 @Input() allowedAreas?:string[];
 @Input() role=''; @Input() lang='es'; @Input() csrf='';
 tab='overview'; private readonly ownerTabs=['overview','bookings','users','providers','payments','tickets','damage','settings','audit','services','roles','finance','packages','coupons','discounts','gifts','reviews','rules'];
 tabs=this.ownerTabs;
 statuses=['pending','offered','confirmed','onway','active','completion','completed','cancelled','quote_pending','quote_sent','subscription_pending'];
 result=signal<any>({}); busy=signal(false); error=signal(''); success=signal(false);detail=signal<any>(null);page=1;q='';filter='';
 edit:any=null; reason='';reply='';provider='';amount:number|null=null;quoteHours:number|null=null;reference='';newDate='';action='';target:any=null;ticketStatus='open';setting:any={rates:{},disabled_services:[]};settingVersion=0;
 quoteRate:number|null=null;
 quoteTemplate='quotePresetScope';
 quoteTemplates=['quotePresetScope','quotePresetTime','quotePresetSpecial','quotePresetCustom'];
 quoteSupplies:SupplyQuoteValues={};
 supplyText(k:string){return (supplyTerms as any)[this.lang]?.[k]||k;}
 quoteSupplyCents(){return supplyQuotedTotal(this.target?.details?.service_requirements,this.quoteSupplies);}
 quotePickupCents(){const r=this.target?.details?.service_requirements;return r?.answers?.transport==='pickup'?r.pickup_fee_cents??0:0;}
 get quotePickupName(){return (visitNames210[this.lang]??visitNames210.en).pickup;}
 quoteTotal(){const fees=this.quoteSupplyCents();return fees===null?null:quoteTotal(this.quoteRate,this.quoteHours,fees+this.quotePickupCents());}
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
 @Input() accountName='';
 @Input() languages:ReadonlyArray<{id:string;name:string}>=[];
 @Output() localeChange=new EventEmitter<string>();
 @Output() signOut=new EventEmitter<void>();
 label211=(key:string)=>this.lang==='de'&&key==='coupons'?'Rabattcodes':this.lang==='de'&&key==='gifts'?'Geschenkkarten':this.t(key);
 canLeave211=()=>!this.center||this.center.canLeave();
 period211=30;
 initialArea211='';
 initialField211='';
 private rights211='';
 private revision211=0;
 private ready211=false;
 ngOnInit(){this.ready211=true;this.syncRights211();}
 ngOnChanges(){if(this.ready211)this.syncRights211();}
 private syncRights211(){
   const roles:Record<string,string[]>={support:['tickets','damage'],operations:['overview','bookings','users','providers','services','packages'],finance:['overview','payments','finance']};
   const allowed=this.role==='owner'?this.ownerTabs:(roles[this.role]||[]).filter(k=>!this.allowedAreas||this.allowedAreas.includes(k==='damage'?'tickets':k==='packages'?'services':k));
   const key=JSON.stringify([this.role,allowed]);
   if(key===this.rights211)return;
   this.rights211=key;this.tabs=allowed;this.revision211++;
   this.clearSelection();this.result.set({});this.busy.set(false);this.loaded.set(false);this.error.set('');this.loadIssue.set('');
   const q=new URLSearchParams(location.hash.split('?')[1]||'');
   const requested=q.get('tab')||'overview';
   this.tab=allowed.includes(requested)?requested:allowed[0]||'accessDeniedTitle';
   this.page=1;this.q='';this.filter=this.tab==='reviews'?'pending':'';
   this.initialArea211=this.tab==='rules'?q.get('area')||'':'';
   this.initialField211=['rules','settings'].includes(this.tab)?q.get('field')||'':'';
   if(this.tab==='overview'&&[7,30,90].includes(Number(q.get('period'))))this.period211=Number(q.get('period'));
   if(allowed.length)void this.load();
 }
 private remember211(){
   if(location.hash.split('?')[0]!=='#admin')return;
   const q=new URLSearchParams();
   if(this.tab!=='overview')q.set('tab',this.tab);
   if(this.tab==='overview'&&this.period211!==30)q.set('period',String(this.period211));
   if(this.tab==='rules'&&this.initialArea211)q.set('area',this.initialArea211);
   if(['rules','settings'].includes(this.tab)&&this.initialField211)q.set('field',this.initialField211);
   history.replaceState(history.state,'','#admin'+(q.toString()?'?'+q.toString():''));
 }
 updatePeriod211(days:number){
   if(this.tab!=='overview'||this.busy()||![7,30,90].includes(days)||days===this.period211)return;
   this.period211=days;this.remember211();void this.load();
 }
 rememberSettingsField(field:string){
   if(this.tab!=='settings')return;
   this.initialField211=field;
   this.remember211();
 }
 openSection211(d:Destination211){
   if(this.busy()||!this.tabs.includes(d.tab))return;
   if(this.tab==='settings'&&d.tab==='settings'){
     if(d.field){
       if(d.field===this.initialField211)this.runtime?.focusField(d.field);
       this.rememberSettingsField(d.field);
     }
     return;
   }
   if(this.tab==='rules'&&d.tab==='rules'){
     if(d.area&&this.center?.areas.includes(d.area)){
        this.center.change(d.area,d.field);
        if(this.center.area===d.area){this.initialArea211=d.area;this.initialField211=d.field||'';this.remember211();}
     }
     return;
   }
   if(this.tab===d.tab&&d.filter===undefined&&d.q===undefined||!this.canLeave211())return;
   this.initialArea211=d.area||'';this.initialField211=d.field||'';
   this.clearSelection();this.result.set({});this.loaded.set(false);this.loadIssue.set('');
   this.success.set(false);this.error.set('');this.tab=d.tab;this.page=1;this.q=d.q||'';this.filter=d.filter??(d.tab==='reviews'?'pending':'');
   this.remember211();
   window.scrollTo({top:0,behavior:'instant'});
   requestAnimationFrame(()=>document.querySelector<HTMLElement>('fg-admin h1')?.focus({preventScroll:true}));
   void this.load();
 }
 reviewReasons:Record<string,string>={};
 reviewEditing='';reviewExpanded:Record<string,boolean>={};reviewActionId='';reviewActionState='';
 reviewFilter(value:string){this.filter=value;this.reviewEditing='';this.page=1;this.load();}
 reviewInitials(name:string){return (name||'?').trim().split(/\s+/).slice(0,2).map(x=>x[0]).join('').toUpperCase();}
 async moderate(r:any,state:string){if(this.busy())return;this.reviewActionId=r.id;this.reviewActionState=state;await this.mutate({op:'reviewModerate',id:r.id,version:Number(r.version),state,reason:this.reviewReasons[r.id]||''});if(this.success()){this.reviewEditing='';delete this.reviewReasons[r.id];}this.reviewActionId='';}
 loaded=signal(false);
 loadIssue=signal('');
 problem(key:string){
  if(!key)return '';
  const message=this.t(key);
  return typeof message==='string'&&message!==key?message:this.t('serverError');
 }
 offerDeadline210(){return this.t('assignNote').replace('15',String(adminRules210('partners',this.detail()?.booking?.service).offer_minutes??15));}
 t(k:string):string{const routeText=dynamicRoutingCopy210(k,this.lang);if(routeText)return routeText;if(k==='rules'||k==='rulesPublished'||k==='rulesRestored')return controlText(k==='rules'?'rules':k==='rulesPublished'?'saved':'restore',this.lang);if(k==='reprice210')return (visitNames210[this.lang]??visitNames210.en).reprice210;if((accountLabels as any)[this.lang]?.[k])return (accountLabels as any)[this.lang][k];if((moderationLabels as any)[this.lang]?.[k])return (moderationLabels as any)[this.lang][k];if((discountAdminLabels as any)[this.lang]?.[k])return (discountAdminLabels as any)[this.lang][k];if((oneOffLabels as any)[this.lang]?.[k])return (oneOffLabels as any)[this.lang][k];if((taskLabels as any)[this.lang]?.[k])return (taskLabels as any)[this.lang][k];if((feedbackLabels as any)[this.lang]?.[k])return (feedbackLabels as any)[this.lang][k];return (extraLabels as any)[this.lang]?.[k]||(labels as any)[this.lang]?.[k]||(translations as any)[this.lang]?.[k]||(labels as any).en[k]||k;}
 money(v:any){return chf(Number(v)||0,this.lang);}
 bookingTime(b:any){return bookingTimeLabel(b,this.lang,k=>this.t(k));}
 date(v:any){const value=new Date(typeof v==='string'&&/^\d+$/.test(v)?Number(v):v);return v==null||!Number.isFinite(value.getTime())?'—':new Intl.DateTimeFormat(this.lang+'-CH',{dateStyle:'medium',timeStyle:'short',timeZone:'Europe/Zurich'}).format(value);}
 async request(params:string,body?:any){const r=await fetch('/api/admin'+params,body?{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify(body)}:{});const d=await r.json();if(!r.ok)throw Error(d.error||'serverError');return d;}
 nested(){return ['rules','accessDeniedTitle','gifts','services','roles','finance','packages','damage'].includes(this.tab);}
 async load(){
  if(this.nested())return;
  const revision=++this.revision211;
  this.busy.set(true);this.error.set('');this.loadIssue.set('');
  try{
   const d=await this.request('?'+new URLSearchParams({section:this.tab,page:String(this.page),q:this.q,filter:this.filter,...(this.tab==='overview'?{period:String(this.period211)}:{})}));
   if(revision!==this.revision211)return;
   if(this.tab==='settings'||this.tab==='discounts'){
    this.setting=structuredClone(this.tab==='discounts'?d.discountSettings:d.data);
    this.settingVersion=d.version;
   }
   this.result.set(d);this.loaded.set(true);
  }catch(e:any){
   if(revision!==this.revision211)return;
   this.loaded.set(false);this.loadIssue.set(e.message||'serverError');
  }finally{if(revision===this.revision211)this.busy.set(false);}
 }
 clearSelection(){
  this.action='';this.target=null;this.detail.set(null);this.edit=null;
  this.refundOpen=false;this.refundSent=false;this.reviewEditing='';
 }
 select(tab:string){this.openSection211({tab});}
 search(){if(this.busy())return;this.clearSelection();this.page=1;this.q=this.q.trim();void this.load();}
 resetFilters(){this.filter='';this.q='';this.search();}
 async move(n:number){if(this.busy())return;this.clearSelection();this.page+=n;await this.load();this.focusPanel('.admin-toolbar');}
 async openBooking(id:string){this.clearSelection();this.busy.set(true);this.error.set('');this.edit=null;try{this.detail.set(await this.request('?section=booking&id='+encodeURIComponent(id)));this.focusPanel('.selection');}catch(e:any){this.error.set(e.message);}finally{this.busy.set(false);}}
 focusPanel(selector:string){
  setTimeout(()=>{
   const panel=document.querySelector<HTMLElement>('fg-admin '+selector);
   if(!panel)return;
   panel.tabIndex=-1;
   panel.focus({preventScroll:true});
   panel.scrollIntoView({behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth',block:'start'});
  },0);
 }
 profileDays(days:number[]|undefined){return (days||[]).map(day=>new Intl.DateTimeFormat(this.lang,{weekday:'short',timeZone:'UTC'}).format(new Date(Date.UTC(2024,0,7+day,12)))).join(' · ')||'—';}
 inspect(r:any){this.clearSelection();this.edit=r;this.action='';this.reason='';this.reply='';this.ticketStatus=r.details?.status||'open';this.focusPanel('.selection');}
 cancelWaived=false;
 prepare(op:string,r:any){this.cancelWaived=false;this.action=op;this.target=r;this.reason='';this.provider='';this.amount=null;this.quoteHours=null;this.quoteRate=null;this.quoteSupplies={};this.quoteTemplate='quotePresetScope';if(op==='quote'){this.quoteHours=r.details?.quote?.hours||r.details?.hours||1;this.quoteRate=r.details?.quote?.hourly_rate??this.detail()?.quote_rate??null;}this.reference='';this.newDate='';this.success.set(false);this.focusPanel('.confirmation');}
 async mutate(body:any){if(this.busy())return;this.busy.set(true);this.error.set('');this.success.set(false);try{await this.request('',body);this.action='';this.edit=null;this.successMessage=body.op==='ticket'?'noticeTicketUpdated':actionFeedback(body.op,body);this.success.set(true);const id=this.detail()?.booking?.id;await this.load();if(id)await this.openBooking(id);}catch(e:any){this.success.set(false);this.error.set(e.message||'serverError');}finally{this.busy.set(false);}}
 submit(){if(this.action==='quote'&&(this.quoteTotal()===null||!this.quoteMessage()||this.quoteMessage().length>1000))return;const r=this.target;this.mutate({op:this.action,id:r.id,version:Number(r.version),expectedFee:this.detail()?.booking?.cancellationPreview?.fee_cents,waive:this.cancelWaived,reason:this.action==='quote'?this.quoteMessage():this.reason,provider:this.provider,amount:this.action==='quote'?this.quoteTotal():this.amount,quote_rate:this.quoteRate,supply_quote:this.action==='quote'?this.quoteSupplies:undefined,hours:this.quoteHours,reference:this.reference,date:this.newDate?new Date(this.newDate).toISOString():null,value:this.action==='block'?!Number(r.blocked):!Number(r.approved)});}
 saveTicket(){this.mutate({op:'ticket',id:this.edit.id,reply:this.reply,status:this.ticketStatus});}
 saveDiscountSettings(){this.mutate({op:'discountSettings',data:this.setting,version:this.settingVersion});}
 configurationUpdated(){this.servicesUpdated.emit();}
 saveSettings(){this.mutate({op:'settings',data:this.setting,version:this.settingVersion});}
 rateKeys(){return Object.keys(this.setting.rates||{});}
 toggleService(k:string){const a=this.setting.disabled_services||[];this.setting.disabled_services=a.includes(k)?a.filter((x:string)=>x!==k):[...a,k];}
 readonly custody=vehicleInCustody;
 canChange(b:any){return !this.custody(b)&&['pending','offered','confirmed'].includes(b.status);}
 canCancel(b:any){if(this.custody(b))return false;if(b.cancellationPreview?.policy)return ['pending','offered','confirmed','onway','quote_pending','quote_sent','subscription_pending'].includes(b.status);return ['pending','offered','confirmed','quote_pending','quote_sent','subscription_pending'].includes(b.status);}
 refundAmount=0;refundReason='';refundOpen=false;refundConfirmed=false;refundSent=false;
 canRefund(){const d=this.detail();return ['owner','finance'].includes(this.role)&&!!d?.payment?.intent_id&&['paid','partially_refunded'].includes(d.payment.status)&&!d.booking.details.recurring_invoice&&(!d.booking.details.cancellation||this.refundable()>0);}
 refundable(){const d=this.detail();const available=Math.max(0,Number(d?.payment?.amount||0)-Number(d?.refundSummary?.refunded||0)-Number(d?.refundSummary?.pending||0));return d?.booking?.details?.cancellation?Math.min(available,Math.max(0,Number(d.booking.cancellationPreview?.refund_due_cents||0)-Number(d.refundSummary?.pending||0))):available;}
 beginRefund(){this.refundAmount=this.refundable()/100;this.refundReason='';this.refundConfirmed=false;this.refundSent=false;this.refundOpen=true;}
 async submitRefund(){if(this.busy()||!this.canRefund()||!this.refundConfirmed||!this.refundReason.trim())return;const cents=Math.round(this.refundAmount*100);if(!Number.isSafeInteger(cents)||cents<1||cents>this.refundable()){this.error.set('invalid');return;}const id=this.detail().booking.id;const storageKey='fg-refund-'+id+'-'+cents;let requestKey:string;try{requestKey=sessionStorage.getItem(storageKey)||crypto.randomUUID();sessionStorage.setItem(storageKey,requestKey);}catch{this.error.set('serverError');return;}
 this.busy.set(true);this.error.set('');try{const r=await fetch('/api/features',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify({op:'refund',id,amount:cents,reason:this.refundReason,requestKey})});const result=await r.json();if(!r.ok)throw Error(result.error||'serverError');sessionStorage.removeItem(storageKey);this.refundOpen=false;await this.openBooking(id);this.refundSent=true;}catch(e:any){this.success.set(false);this.error.set(e.message||'serverError');}finally{this.busy.set(false);}}
 stripeUrl(id:string){return 'https://dashboard.stripe.com/'+(this.detail()?.stripeTest?'test/':'')+'payments/'+encodeURIComponent(id);}
 json(v:any){return JSON.stringify(v,null,2);}
 canExport(){return this.role==='owner'||!this.allowedAreas||this.allowedAreas.includes('export');}
 exportPage(){if(!this.canExport())return;const rows=this.result().rows||[];if(!rows.length)return;const safe=(v:any)=>{let s=typeof v==='object'?JSON.stringify(v,(key,value)=>key==='hasOwnCar'?undefined:value):String(v??'');if(/^[\s]*[=+@-]/.test(s))s="'"+s;return '"'+s.replace(/"/g,'""')+'"';};const keys=Object.keys(rows[0]).filter(k=>k!=='recordCheck'&&k!=='workPermit'&&k!=='ahvProof'&&k!=='serviceProofs'&&k!=='hasOwnCar');const csv='\uFEFF'+[keys.map(safe).join(','),...rows.map((r:any)=>keys.map(k=>safe(r[k])).join(','))].join('\r\n');const url=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8;'}));const a=document.createElement('a');a.href=url;a.download='favorago-'+this.tab+'-page-'+this.page+'.csv';a.click();URL.revokeObjectURL(url);}
}
