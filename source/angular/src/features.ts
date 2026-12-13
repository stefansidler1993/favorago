import {Tips} from './tips';
import {ensureLanguage,Language} from './locale-loader';
import frequencyLabels from './frequency-settings-i18n.json';
import cleaningFrequency from './cleaning-frequency.json';
import retentionLabels from './retention-i18n.json';
import {SubscriptionDiscount} from './subscription-discount';
import {subscriptionSaving} from './subscription-discount-math';
import emailCopy from './email-verification-i18n.json';
import {monthlyProgress} from './monthly-progress';
import {removedTaskIds} from './service-task-delete';
import {taskPlan} from './task-estimate';
import taskLabels from './task-i18n.localized';
import {BankModal} from './bank-modal';
import {ActionNotice} from './action-notice';
import manualLabels from './manual-bank-i18n.json';
import feedbackLabels from './feedback-i18n.localized';
import {actionFeedback} from './action-feedback';
import embeddedLabels from './embedded-i18n.localized';
import {StripeEmbedded} from './stripe-embedded';
import {downloadPaymentDocument} from './payment-documents';
import {Component,Input,Output,EventEmitter,OnInit,OnDestroy,signal} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {serviceSearchScore} from './service-search';
import {swissToday,addDays,monday,periodRows,earnedTotal,weekDays} from './earnings-periods';
import {preparePhoto} from './image-upload';
import labels from './features-i18n.localized';
import base from './translations.localized';
@Component({selector:'fg-features',imports:[Tips,SubscriptionDiscount,BankModal,ActionNotice,FormsModule,StripeEmbedded],templateUrl:'./features.html',styleUrl:'./features.css'})
export class Features implements OnInit,OnDestroy {
providerWithdrawalGroups(){const groups=new Map<string,any>();for(const r of this.data().earnings?.requests||[]){const key=JSON.stringify([r.status,r.reason||'']);let g=groups.get(key);if(!g){g={id:key,status:r.status,reason:r.reason||'',items:[],amount:0,updated:0};groups.set(key,g);}g.items.push(r);g.amount+=Number(r.amount)||0;g.updated=Math.max(g.updated,Number(r.updated||r.created)||0);}return [...groups.values()].sort((a,b)=>b.updated-a.updated);}
 monthlyCycles(e:any){return (this.data().recurring?.cycles||[]).filter((c:any)=>c.enrollment===e.id).sort((a:any,b:any)=>Number(b.period_start)-Number(a.period_start));}
 monthlyProgress(c:any,e:any){return monthlyProgress(c,Number(e.details.plan.visits)||0);}
 monthlyDate(value:any,withTime=false){const d=new Date(typeof value==='number'?value*1000:value);return Number.isNaN(d.getTime())?'—':new Intl.DateTimeFormat(this.lang+'-CH',{dateStyle:'medium',...(withTime?{timeStyle:'short' as const}:{}),timeZone:'Europe/Zurich'}).format(d);}
 monthlyNext(e:any){return this.monthlyCycles(e).flatMap((c:any)=>c.visits||[]).filter((v:any)=>!['completed','cancelled'].includes(v.status)&&new Date(v.date).getTime()>=Date.now()).sort((a:any,b:any)=>new Date(a.date).getTime()-new Date(b.date).getTime())[0];}
 availableMonthlyPlans(){const enrolled=new Set((this.data().recurring?.enrollments||[]).filter((e:any)=>!['canceled','expired','incomplete_expired'].includes(e.status)).map((e:any)=>e.package));return (this.data().recurring?.plans||[]).filter((p:any)=>!enrolled.has(p.id));}
 providerRejectedGroups(){return this.providerWithdrawalGroups().filter((g:any)=>g.status==='rejected');}
 withdrawalService(booking:string){return (this.data().earnings?.history||[]).find((r:any)=>r.booking===booking)?.service||'';}
 providerRejectedRequests(){return (this.data().earnings?.requests||[]).filter((r:any)=>r.status==='rejected');}
 withdrawalProfileReady(){const v=this.data().verification;return !!this.profile?.provider&&['phone','email','photo','identity','approval'].every(k=>!!v?.[k]);}
 withdrawalBankReady(){return !!this.data().manualBank||!!this.data().verification?.bank;}
  manualBankEditing=false;manualMode=true;bankHolder='';bankIban='';bankPassword='';manualDetail:any=null;manualReference='';manualConfirmed=false;manualNotSent=false;
 async saveManualBank(){if(await this.act('manualBankSave',{holder:this.bankHolder,iban:this.bankIban,password:this.bankPassword})){this.bankIban='';this.bankPassword='';this.manualBankEditing=false;}}
 async showManualBank(id:string){const d=await this.act('manualBankDetail',{id});if(d?.manualDetail){this.manualDetail=d.manualDetail;this.manualReference='';this.manualConfirmed=false;this.manualNotSent=false;}}
 async finishManualBank(cancel=false){const d=this.manualDetail;if(!d)return;if(await this.act(cancel?'manualBankCancel':'manualBankPaid',{id:d.id,amount:d.amount,reference:this.manualReference,confirmed:cancel?this.manualNotSent:this.manualConfirmed}))this.manualDetail=null;}
 embeddedPayment=signal<any>(null);
 fetchFeatureCheckout=async()=>this.embeddedPayment();
 async paymentUpdated(){this.embeddedPayment.set(null);await this.syncSubscriptions();await this.load();this.updated.emit();}
 private subscriptionTimer?:ReturnType<typeof setTimeout>;private subscriptionAttempts=0;private subscriptionsDestroyed=false;
 async syncSubscriptions(){
  try{const d=await this.request({op:'packageSync'});if(this.subscriptionsDestroyed)return;this.data.update(v=>({...v,recurring:d.recurring}));
   clearTimeout(this.subscriptionTimer);
   const pending=d.syncPending||(d.recurring?.enrollments||[]).some((e:any)=>['checkout','incomplete'].includes(e.status)||(e.status==='active'&&!d.recurring.cycles?.some((c:any)=>c.enrollment===e.id)));
   if(pending&&this.subscriptionAttempts++<6)this.subscriptionTimer=setTimeout(()=>void this.syncSubscriptions(),5000);
  }catch{ /* Webhooks and the worker continue reconciliation after this screen closes. */ }
 }
 retentionOpen=signal('');retentionError=signal('');retentionReason='not_provided';retentionNote='';
 retentionLoading=signal('');retentionOffers=signal<Record<string,any>>({});private retentionRequest=0;
 retentionOffer(e:any){return this.retentionOffers()[e.id];}
 openRetention(e:any){this.retentionReason='not_provided';this.retentionNote='';this.retentionOpen.set(e.id);return this.refreshRetention(e);}
 async refreshRetention(e:any){
  const request=++this.retentionRequest;this.retentionError.set('');this.retentionLoading.set(e.id);
  this.retentionOffers.update(offers=>{const next={...offers};delete next[e.id];return next;});
  try{const result=await this.request({op:'packageRetentionPreview',id:e.id});if(request===this.retentionRequest&&this.retentionOpen()===e.id){if(!result.offer)throw Error('serverError');this.retentionOffers.update(offers=>({...offers,[e.id]:result.offer}));}}
  catch{if(request===this.retentionRequest&&this.retentionOpen()===e.id)this.retentionError.set('retentionCheckFailed');}
  finally{if(request===this.retentionRequest)this.retentionLoading.set('');}
 }
 async retentionDecision(e:any,keep:boolean){
  if(this.busy())return;const offer=this.retentionOffer(e);
  if(keep&&(this.retentionLoading()===e.id||!offer?.eligible))return;
  this.retentionError.set('');const result=await this.act(keep?'packageRetentionAccept':'packageCancelRenewal',{id:e.id,reason:this.retentionReason,note:this.retentionNote,...(keep?{terms:'retention-15x3-v1',expectedAmount:offer.amount}:{})});
  if(result){++this.retentionRequest;this.retentionLoading.set('');this.retentionOpen.set('');}else this.retentionError.set(this.error()||'serverError');
 }
 monthlyStatusKey(e:any){if(e.details.cancel_at_period_end)return 'subscriptionEnding';return ({active:'subscriptionActive',checkout:'subscriptionConfirming',incomplete:'subscriptionConfirming',past_due:'subscriptionAttention',unpaid:'subscriptionAttention',canceled:'subscriptionEnded',expired:'subscriptionExpired',incomplete_expired:'subscriptionExpired'} as Record<string,string>)[e.status]||e.status;}
 monthlyHelpKey(e:any){if(e.details.cancel_at_period_end)return 'subscriptionEndingHelp';if(e.status==='active')return 'subscriptionActiveHelp';if(['past_due','unpaid'].includes(e.status))return 'packagePaymentFailed';if(['canceled','expired','incomplete_expired'].includes(e.status))return 'subscriptionEndedHelp';return 'subscriptionConfirmingHelp';}
 monthlyTaskName(task:any){return task.names?.[this.lang]||task.names?.en||task.label||task.name||this.t('requestedTasks');}

 bankSetupMethod:'manual'|'stripe'='manual';
 bankMode=signal<'onboarding'|'management'|null>(null);
 fetchBankSession=()=>this.request({op:'connectSession'});
 async bankUpdated(){if(this.busy())return;this.busy.set(true);this.error.set('');this.success.set(false);try{await this.request({op:'connectRefresh'});await this.load();this.updated.emit();this.securityMessage='noticeDone';this.success.set(true);}catch(e:any){this.error.set(e.message||'serverError');}finally{this.busy.set(false);}}
 deleteOpen=false;deleteAccepted=false;deletePassword='';
 cancelDelete(){this.deleteOpen=false;this.deleteAccepted=false;this.deletePassword='';}
 securityMessage='';currentPassword='';newPassword='';confirmPassword='';
 async secureAction(op:string){this.securityMessage='';if(op==='passwordChange'&&this.newPassword!==this.confirmPassword){this.error.set('passwordMismatch');return;}if(await this.act(op,{currentPassword:this.currentPassword,newPassword:this.newPassword,confirmPassword:this.confirmPassword})){this.currentPassword='';this.newPassword='';this.confirmPassword='';this.securityMessage=op==='passwordChange'?'passwordChanged':'sessionsRevoked';}}
 documentBusy=signal('');documentSuccess=signal(false);
 async downloadDocument(kind:'receipt'|'invoice',booking='',cycle=''){
  if(this.documentBusy())return;this.documentBusy.set(kind);this.documentSuccess.set(false);this.error.set('');
  try{await downloadPaymentDocument(kind,this.lang,this.csrf,booking,cycle);this.documentSuccess.set(true);}catch(e:any){this.error.set(e.message||'documentUnavailable');}finally{this.documentBusy.set('');}
 }

 uploadStatus=signal('');uploadedPhotoKB=signal(0);
 @Input() initialTab='security';
 @Input() viewRole='customer';
 @Input() accountView:'settings'|'earnings'='settings';
 packageConsents:Record<string,boolean>={};withdrawalReasons:Record<string,string>={};packageDates:Record<string,string>={};packageProvider='';packageDraft:any=null;packageLang='de';
 weeklySearch='';weeklyStatus='all';weeklyDay='';
 readonly earningsTabs=['summary','services','history','withdrawals','tips'];
 earningsTab='summary';
 earningsTabKey(event:KeyboardEvent,tab:string){
  const i=this.earningsTabs.indexOf(tab);let next=i;
  if(event.key==='ArrowRight')next=(i+1)%this.earningsTabs.length;
  else if(event.key==='ArrowLeft')next=(i+this.earningsTabs.length-1)%this.earningsTabs.length;
  else if(event.key==='Home')next=0;
  else if(event.key==='End')next=this.earningsTabs.length-1;
  else return;
  event.preventDefault();this.earningsTab=this.earningsTabs[next];
  const list=(event.currentTarget as HTMLElement).parentElement;
  (list?.querySelectorAll<HTMLButtonElement>('[role="tab"]')[next])?.focus();
 }
 earningsWeek=monday(swissToday());earningsMonth=swissToday().slice(0,7);
 earningsHistory(){return this.data().earnings?.history||[];}
 weekRows(){return periodRows(this.earningsHistory(),this.earningsWeek,addDays(this.earningsWeek,7));}
 weekTotal(){return earnedTotal(this.weekRows());}
 weeklyBars(){return weekDays(this.earningsHistory(),this.earningsWeek);}
 chartDay='';
 chartMax(){const maximum=Math.max(0,...this.weeklyBars().map(d=>d.amount));if(!maximum)return 10000;const unit=10**Math.floor(Math.log10(maximum));return Math.ceil(maximum/unit/2)*unit*2;}
 chartTicks(){return [1,.75,.5,.25,0].map(f=>this.chartMax()*f);}
 chartNumber(v:number){return new Intl.NumberFormat(this.lang+'-CH',{maximumFractionDigits:v%100?2:0}).format(v/100);}
 barHeight(amount:number){return amount/this.chartMax()*100;}
 selectedChartDay(){const days=this.weeklyBars();return days.find(d=>d.day===this.chartDay)||days.find(d=>d.day===swissToday())||days.reduce((a,b)=>b.amount>a.amount?b:a,days[0]);}
 dayServiceCount(day:string){return this.earningsHistory().filter((r:any)=>r.day===day).length;}
 weekServiceCount(){return this.weekRows().length;}
 weeklyList(){const q=this.weeklySearch.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();return this.weekRows().filter((r:any)=>(!this.weeklyDay||r.day===this.weeklyDay)&&(this.weeklyStatus==='all'||r.bucket===this.weeklyStatus)&&(!q||(this.t(r.service)+' '+r.booking).normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().includes(q)));}
 weeklyStatuses(){return [...new Set<string>(this.weekRows().map((r:any)=>r.bucket))];}
 weekPending(){return this.weekRows().filter((r:any)=>['awaitingCustomer','held'].includes(r.bucket)).reduce((n:number,r:any)=>n+(Number(r.amount)||0),0);}
 weekAverage(){const rows=this.weekRows().filter((r:any)=>Number(r.earned)>0);return rows.length?Math.round(this.weekTotal()/rows.length):0;}
 previousWeekTotal(){return earnedTotal(periodRows(this.earningsHistory(),addDays(this.earningsWeek,-7),this.earningsWeek));}
 weekDifference(){return this.weekTotal()-this.previousWeekTotal();}
 chooseEarningsWeek(value:string){if(!/^\d{4}-\d{2}-\d{2}$/.test(value))return;const d=new Date(value+'T12:00:00Z');if(isNaN(d.getTime())||d.toISOString().slice(0,10)!==value||value>swissToday())return;this.earningsWeek=monday(value);this.clearWeeklyFilters();}
 today(){return swissToday();}
 clearWeeklyFilters(){this.weeklySearch='';this.weeklyStatus='all';this.weeklyDay='';this.chartDay='';}
 selectEarningsDay(day:string){this.chartDay=day;this.weeklyDay=day;}


 shiftWeek(n:number){const next=addDays(this.earningsWeek,n*7);if(next<=monday(swissToday())){this.earningsWeek=next;this.clearWeeklyFilters();}}
 currentWeek(){return this.earningsWeek===monday(swissToday());}
 weekEnd(){return addDays(this.earningsWeek,6);}
 months(){return [...new Set<string>([swissToday().slice(0,7),...this.earningsHistory().map((r:any)=>String(r.day).slice(0,7))])].sort().reverse();}
 monthRows(){return this.earningsHistory().filter((r:any)=>r.day.startsWith(this.earningsMonth+'-')).sort((a:any,b:any)=>b.day.localeCompare(a.day)||a.booking.localeCompare(b.booking));}
 monthTotal(){return earnedTotal(this.monthRows());}
 historyDate(day:string,kind='date'){return new Intl.DateTimeFormat(this.lang+'-CH',kind==='month'?{month:'long',year:'numeric',timeZone:'Europe/Zurich'}:kind==='weekday'?{weekday:'short',timeZone:'Europe/Zurich'}:{day:'numeric',month:'short',timeZone:'Europe/Zurich'}).format(new Date(day+'T12:00:00Z'));}
 payoutDate(v:number){if(!v)return '—';return new Intl.DateTimeFormat(this.lang+'-CH',{dateStyle:'medium',timeZone:'Europe/Zurich'}).format(new Date(v*1000));}
 newPackage(request?:any){this.packageLang=this.lang;this.packageDraft={active:false,details:{names:{},service:request?.service||'cleaning',visits:request?({weekly:4,fortnightly:2,monthly:1} as any)[request.details.cleaning_frequency]:4,hours:2,price_id:'',source_booking:request?.id||''}};if(request)for(const l of this.langs)this.packageDraft.details.names[l]=request.name+' · '+request.id.slice(0,8);}
 async savePackage(){for(const l of this.langs)if(!this.packageDraft.details.names[l]?.trim()){this.packageLang=l;this.error.set('translationsRequired');return;}if(await this.act('packageSave',this.packageDraft))this.packageDraft=null;}
 packageCoupons:Record<string,string>={};
 subscribePackage(p:any){const date=new Date(this.packageDates[p.id]);if(isNaN(date.getTime())){this.error.set('packageDateInvalid');return;}this.act('packageSubscribe',{plan:p.id,firstDate:date.toISOString(),provider:this.packageProvider,coupon:this.packageCoupons[p.id]||'',expectedFirstAmount:p.details.first_amount,consent:!!this.packageConsents[p.id]});}
 reschedulePackage(c:any){const date=new Date(this.packageDates[c.invoice]);if(isNaN(date.getTime())){this.error.set('packageDateInvalid');return;}this.act('packageSchedule',{invoice:c.invoice,firstDate:date.toISOString()});}
 decideWithdrawal(r:any,decision:string){this.act('withdrawalDecision',{id:r.booking,version:+r.version,decision,reason:this.withdrawalReasons[r.booking]||''});}
 legacyWithdrawals(){return (this.data().withdrawalRequests||[]).filter((i:any)=>Number(i.legacyTransfer));}
 withdrawalConfirmation:any=null;
 rejectProvider='';rejectGroupReason='';rejectGroupConfirmed=false;reactivateGroupId='';reactivateReason='';reactivateConfirmed=false;
 financeTab='requests';
 financeBatches(){return (this.data().bankWithdrawals||[]).filter((g:any)=>this.financeTab==='history'?['paid','canceled'].includes(g.status):!['paid','canceled'].includes(g.status));}
 financePendingCount(){return (this.data().bankWithdrawals||[]).filter((g:any)=>!['paid','canceled'].includes(g.status)).length;}
 financeRequestTotal(){return this.withdrawalGroups().reduce((sum:number,g:any)=>sum+g.net,0);}
 withdrawalGroups(){const groups=new Map<string,any>();for(const item of this.data().withdrawalRequests||[]){if(Number(item.legacyTransfer)||!['requested','blocked'].includes(item.status))continue;let g=groups.get(item.provider);if(!g){g={provider:item.provider,name:item.name,items:[],amount:0};groups.set(item.provider,g);}g.items.push(item);g.amount+=Number(item.amount);}return [...groups.values()].map(g=>{const debt=Number((this.data().cashDebts||[]).find((d:any)=>d.provider===g.provider)?.amount)||0;return {...g,cashOffset:Math.min(g.amount,debt),net:Math.max(0,g.amount-debt)};});}
 rejectedWithdrawalRequests(){const groups=new Map<string,any>();for(const r of this.data().withdrawalRequests||[]){if(r.status!=='rejected')continue;const key=JSON.stringify([r.provider,r.reason||'']);let g=groups.get(key);if(!g){g={id:key,provider:r.provider,name:r.name,reason:r.reason||'',items:[],amount:0,updated:0};groups.set(key,g);}g.items.push(r);g.amount+=Number(r.amount)||0;g.updated=Math.max(g.updated,Number(r.updated)||0);}return [...groups.values()].sort((a,b)=>b.updated-a.updated);}
 async reactivateWithdrawalGroup(group:any){if(!this.reactivateConfirmed||!this.reactivateReason.trim())return;if(await this.act('withdrawalGroupReactivate',{provider:group.provider,items:group.items.map((i:any)=>({booking:i.booking,version:Number(i.version)})),reason:this.reactivateReason,confirmed:true})){this.reactivateGroupId='';this.reactivateReason='';this.reactivateConfirmed=false;this.financeTab='requests';}}
 async rejectWithdrawalGroup(group:any){if(!this.rejectGroupConfirmed||!this.rejectGroupReason.trim())return;if(await this.act('withdrawalGroupReject',{provider:group.provider,items:group.items.map((i:any)=>({booking:i.booking,version:Number(i.version)})),reason:this.rejectGroupReason,confirmed:true})){this.rejectProvider='';this.rejectGroupReason='';this.rejectGroupConfirmed=false;}}
 reviewWithdrawal(group:any){
  this.rejectProvider='';this.manualMode=true;this.withdrawalConfirmation=group;
  setTimeout(()=>{const panel=document.getElementById('withdrawal-review');if(panel){panel.focus({preventScroll:true});panel.scrollIntoView({block:'nearest',behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'});}},0);
 }
 async approveBankGroup(){const g=this.withdrawalConfirmation;if(!g)return;if(await this.act('bankWithdrawalApprove',{method:this.manualMode?'manual':'stripe',provider:g.provider,items:g.items.map((i:any)=>({booking:i.booking,version:Number(i.version)}))})){this.withdrawalConfirmation=null;this.financeTab='ready';}}
 @Input() mode='account';@Input() section='';@Input() lang='es';@Input() csrf='';@Input() booking:any=null;@Input() userId='';@Input() profile:any=null;
 @Output() openBooking=new EventEmitter<string>();@Output() verified=new EventEmitter<string>();@Output() updated=new EventEmitter<void>();
 cooldown=signal(0);private cooldownTimer?:ReturnType<typeof setInterval>;
 emailConfirmed=signal(false);emailRequested=signal(false);emailCooldown=signal(0);private emailTimer?:ReturnType<typeof setInterval>;
 async confirmEmail(){if(!this.token||this.emailConfirmed()||this.busy())return;if(await this.act('verifyEmail',{token:this.token})){this.emailConfirmed.set(true);this.token='';history.replaceState(null,'',location.pathname+location.search+'#security?purpose=verify');}}
 async resendEmail(){if(this.emailCooldown()>0||this.busy())return;if(await this.act('emailSend')){this.emailRequested.set(true);this.emailCooldown.set(60);clearInterval(this.emailTimer);this.emailTimer=setInterval(()=>{this.emailCooldown.update(v=>Math.max(0,v-1));if(!this.emailCooldown())clearInterval(this.emailTimer);},1000);}}
 ngOnDestroy(){clearInterval(this.emailTimer);this.subscriptionsDestroyed=true;clearTimeout(this.subscriptionTimer);clearInterval(this.cooldownTimer);}
 editPhone(){this.sent=false;this.phoneOK=false;this.code='';this.verified.emit('');this.error.set('');}
 accountTab='security';serviceLang='es';serviceSearch='';languageNames:Record<string,string>={de:'Deutsch',en:'English',fr:'Français',it:'Italiano',es:'Español'};
 data=signal<any>({});busy=signal(false);error=signal('');success=signal(false);phone='';code='';sent=false;phoneOK=false;email='';password='';confirmation='';token='';purpose='';roleId='';role='support';edit:any=null;langs=['de','en','fr','it','es'];amount=0;reason='';reader='';requestKey=crypto.randomUUID();
 ngOnInit(){this.accountTab=this.initialTab;const p=new URLSearchParams(location.hash.split('?')[1]||'');this.token=p.get('token')||'';this.purpose=p.get('purpose')||'';if(this.mode==='account'&&this.accountView==='settings'&&(p.get('refresh')==='1'||p.get('return')==='1')){location.hash='earnings?'+p.toString();return;}if(this.mode==='account'||this.mode==='admin')void this.load().then(()=>{if(this.mode==='account'&&this.accountView==='settings'&&this.accountTab==='payments')void this.syncSubscriptions();});if(this.mode==='account'&&p.get('refresh')==='1')this.error.set('connectRefreshLink');}
 identityKey(status:string){return 'identityStatus_'+(['requires_input','processing','verified','canceled'].includes(status)?status:'none');}
 t(k:string):string{if((frequencyLabels as any)[this.lang]?.[k])return (frequencyLabels as any)[this.lang][k];if((retentionLabels as any)[this.lang]?.[k])return (retentionLabels as any)[this.lang][k];if((emailCopy as any)[this.lang]?.[k])return (emailCopy as any)[this.lang][k];if((taskLabels as any)[this.lang]?.[k])return (taskLabels as any)[this.lang][k];if((manualLabels as any)[this.lang]?.[k])return (manualLabels as any)[this.lang][k];if((feedbackLabels as any)[this.lang]?.[k])return (feedbackLabels as any)[this.lang][k];if((embeddedLabels as any)[this.lang]?.[k])return (embeddedLabels as any)[this.lang][k];return (labels as any)[this.lang]?.[k]||(base as any)[this.lang]?.[k]||(labels as any).en[k]||k;}
 money(v:any){return new Intl.NumberFormat(this.lang+'-CH',{style:'currency',currency:'CHF'}).format((Number(v)||0)/100);}
 async request(body?:any,section='account'){const r=await fetch('/api/features'+(body?'':'?section='+section),body?{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify(body)}:{});const d=await r.json();if(!r.ok)throw Error(d.error||'serverError');return d;}
 async load(){this.busy.set(true);try{this.data.set(await this.request(undefined,this.mode==='admin'?this.section:'account'));}catch(e:any){this.error.set(e.message);}finally{this.busy.set(false);}}
 async act(op:string,extra:any={}){if(this.busy())return;this.busy.set(true);this.error.set('');this.success.set(false);this.securityMessage='';try{const d=await this.request({op,...extra});if(d.manualDetail)return d;if(d.pending&&['packageSubscribe','packageResume'].includes(op)){await this.paymentUpdated();return d;}if(d.clientSecret||d.pending){this.embeddedPayment.set(d);return d;}if(d.url){const u=new URL(d.url);if(u.protocol!=='https:'||!(u.hostname==='stripe.com'||u.hostname.endsWith('.stripe.com')))throw Error('paymentUnavailable');location.assign(u.href);return d;}this.success.set(true);this.securityMessage=({emailSend:'verificationQueued',resetRequest:'resetQueued',resetConfirm:'passwordResetDone',verifyEmail:'emailVerifiedDone'} as Record<string,string>)[op]||(({withdrawalGroupReactivate:'withdrawalReactivated',manualBankSave:'manualBankSaved',manualBankPaid:'manualRecorded',manualBankCancel:'manualCancelled'} as Record<string,string>)[op]||(op==='bankWithdrawalApprove'&&extra.method==='manual'?'manualPrepared':actionFeedback(op,extra)));if(op==='identityStart'||op==='identityRefresh')this.securityMessage=this.identityKey(d.identity);this.updated.emit();if(this.mode==='account'||this.mode==='admin')await this.load();return d;}catch(e:any){this.success.set(false);this.error.set(e.message||'serverError');return null;}finally{this.busy.set(false);}}
 async sendPhone(){if(this.cooldown()>0||this.busy())return;this.phone=this.phone.replace(/[\s().-]/g,'').replace(/^00/,'+');if(await this.act('phoneSend',{phone:this.phone})){this.sent=true;this.phoneOK=false;this.code='';this.verified.emit('');this.cooldown.set(60);clearInterval(this.cooldownTimer);this.cooldownTimer=setInterval(()=>{this.cooldown.update(v=>Math.max(0,v-1));if(!this.cooldown())clearInterval(this.cooldownTimer);},1000);}}
 async checkPhone(){if(!/^\d{4,10}$/.test(this.code.trim())){this.error.set('codeInvalid');return;}this.code=this.code.trim();if(await this.act('phoneCheck',{phone:this.phone,code:this.code})){this.phoneOK=true;this.verified.emit(this.phone);}}
 taskIndicativePrice(task:any){return Number.isFinite(task.minutes)&&task.minutes>0?this.money(this.edit.details.rate*task.minutes/60*100):this.t('quote');}
 frequencyValues=['weekly','fortnightly','monthly','once'];
 editableFrequencies(value?:any){return {options:[...(value?.options||this.frequencyValues)],descriptions:Object.fromEntries(this.frequencyValues.map(f=>[f,Object.fromEntries(this.langs.map(l=>[l,value?.descriptions?.[f]?.[l]||'']))]))};}
 frequencyLabel(value:string){return (cleaningFrequency as any)[this.lang]?.[['once','weekly','fortnightly','monthly'].indexOf(value)+1]||value;}
 frequencyDescriptionPlaceholder(value:string){return (taskLabels as any)[this.serviceLang]?.['frequencyHelp_'+value]||'';}
 frequencyEnabled(value:string){return this.edit.details.frequency_settings.options.includes(value);}
 lastFrequency(value:string){return this.frequencyEnabled(value)&&this.edit.details.frequency_settings.options.length===1;}
 toggleFrequency(value:string){if(this.busy()||this.lastFrequency(value))return;const selected=this.edit.details.frequency_settings.options;this.edit.details.frequency_settings.options=this.frequencyValues.filter(v=>v===value?!selected.includes(v):selected.includes(v));this.success.set(false);}
 serviceBeforeEdit:any=null;
 async prepareServiceLanguages(){if(this.busy())return false;this.busy.set(true);try{await Promise.all(this.langs.map(l=>ensureLanguage(l as Language)));return true;}catch{this.error.set('serverError');return false;}finally{this.busy.set(false);}}
 async newService(){if(!await this.prepareServiceLanguages())return;this.serviceBeforeEdit=null;this.serviceLang=this.lang;this.error.set('');this.success.set(false);this.edit={id:'',version:-1,active:true,details:{rate:null,names:{},descriptions:{},tax_code:'',frequency_settings:this.editableFrequencies(),task_plan:taskPlan('custom',null)}};}
 async editService(r:any){if(!await this.prepareServiceLanguages())return;this.serviceLang=this.lang;this.error.set('');this.success.set(false);this.edit=structuredClone(r);this.edit.details.frequency_settings=this.editableFrequencies(r.details.frequency_settings);this.edit.details.task_plan=taskPlan(r.id,this.edit.details);for(const l of this.langs){this.edit.details.names[l] ||= (base as any)[l]?.[r.id]||r.id;this.edit.details.descriptions[l] ||= (base as any)[l]?.[r.id+'Desc']||'';}this.serviceBeforeEdit=structuredClone(this.edit);}
 serviceComplete(l:string){return !!this.edit?.details.names[l]?.trim();}
 completedLanguages(){return this.langs.filter(l=>this.serviceComplete(l)).length;}
 serviceRows(){return (this.data().rows||[]).map((s:any)=>({service:s,score:serviceSearchScore(this.serviceSearch,s.id,[...Object.values(s.details.names||{}),...Object.values(s.details.descriptions||{})])})).filter((s:any)=>s.score>0).sort((a:any,b:any)=>b.score-a.score).map((s:any)=>s.service);}

 addTask(){this.edit.details.task_plan.tasks.push({id:'task_'+crypto.randomUUID().slice(0,8),names:Object.fromEntries(this.langs.map(l=>[l,''])),unit:'each',minutes:null,complex_minutes:null});}
 deletionOnly(){return !!removedTaskIds(this.serviceBeforeEdit,this.edit);}
 async saveService(){const removed=removedTaskIds(this.serviceBeforeEdit,this.edit);if(removed){if(await this.act('serviceTasksDelete',{id:this.edit.id,version:this.edit.version,taskIds:removed}))this.edit=null;return;}const missingTask=this.langs.find(l=>this.edit.details.task_plan.tasks.some((t:any)=>!t.names[l]?.trim()));if(missingTask){this.serviceLang=missingTask;this.error.set('translationsRequired');return;}const missing=this.langs.find(l=>!this.serviceComplete(l));if(missing){this.serviceLang=missing;this.error.set('translationsRequired');return;}
 if(!this.edit.id&&this.edit.version===-1){const n=this.edit.details.names.en.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'').slice(0,25);this.edit.id='s-'+(n||'service')+'-'+crypto.randomUUID().slice(0,6);}
 if(await this.act('serviceSave',this.edit))this.edit=null;}

 async avatar(e:Event){const input=e.target as HTMLInputElement;if(!input.files?.length||this.busy())return;this.busy.set(true);this.error.set('');this.success.set(false);this.uploadedPhotoKB.set(0);try{this.uploadStatus.set('processingPhoto');const photo=await preparePhoto(input.files[0],'avatar');this.uploadStatus.set('uploadingPhoto');const body=new FormData();body.append('avatar',photo);const r=await fetch('/api/features',{method:'POST',headers:{'X-CSRF-Token':this.csrf},body});const d=await r.json();if(!r.ok)throw Error(d.error||'fileError');this.uploadedPhotoKB.set(Math.ceil(photo.size/1024));this.updated.emit();this.securityMessage='noticePhoto';this.success.set(true);}catch(e:any){this.error.set(e.message||'fileError');}finally{this.uploadStatus.set('');this.busy.set(false);input.value='';}}
 async push(){this.error.set('');try{if(!('serviceWorker' in navigator)||!('PushManager' in window)||!this.data().pushKey)throw Error('pushNotConfigured');const permission=await Notification.requestPermission();if(permission!=='granted')throw Error('pushDenied');const registration=await navigator.serviceWorker.register('/sw.js');await navigator.serviceWorker.ready;const key=this.data().pushKey;const s=key.replace(/-/g,'+').replace(/_/g,'/');const bytes=Uint8Array.from(atob(s.padEnd(Math.ceil(s.length/4)*4,'=')),c=>c.charCodeAt(0));const subscription=await registration.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:bytes});await this.act('pushSubscribe',{subscription:subscription.toJSON()});}catch(e:any){this.error.set(e.message||'serverError');}}
 async closeAccount(){if(!this.deleteOpen||!this.deleteAccepted||!this.deletePassword||this.busy())return;if(await this.act('closeAccount',{password:this.deletePassword,confirmation:'DELETE'})){this.cancelDelete();location.assign('/#home');}}
 async refund(){if(await this.act('refund',{id:this.booking?.id||this.roleId,amount:Math.round(this.amount*100),reason:this.reason,requestKey:this.requestKey}))this.requestKey=crypto.randomUUID();}
 safeLink(url:string){try{const u=new URL(url);return u.protocol==='https:'&&(u.hostname==='stripe.com'||u.hostname.endsWith('.stripe.com'))?url:null;}catch{return null;}}
 json(v:any){return JSON.stringify(v,null,2);}
}
