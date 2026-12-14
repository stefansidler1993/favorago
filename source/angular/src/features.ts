import {ChfInputDirective} from './chf-input';
import {chfCents,chfNumber,parseChf} from './money';
import {Icon} from './icon';
import walletCopy212 from './wallet212-i18n.json';
import {dynamicRoutingCopy210} from './routing210';
import {policyCopy210,versionPolicy210} from './policy210';
import accountLabels from './account-ui-i18n.json';
import {supplySettings,supplyCategories,supplyPrice,snapshotSupplyCents} from './service-supplies';
import supplyLabels from './service-requirements-i18n.json';
import supplyAdminLabels from './supply-admin-i18n.json';
import {SupplierQuote} from './supplier-quote';
import {ServiceRequirements} from './service-requirements';
import {MotorSettings,motorLabels} from './motor-settings';
import {motorPolicy,motorMode} from './motor-settings-policy';
import {WashSettings,washLabels,washPolicy,washError} from './wash-settings';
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
import {Component,Input,Output,EventEmitter,OnInit,OnDestroy,signal,ChangeDetectorRef,inject} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {serviceSearchScore} from './service-search';
import {swissToday,addDays,monday,periodRows,earnedTotal,weekDays} from './earnings-periods';
import {preparePhoto} from './image-upload';
import labels from './features-i18n.localized';
import base from './translations.localized';
@Component({selector:'fg-features',imports:[ChfInputDirective,Icon,ServiceRequirements,WashSettings,MotorSettings,SupplierQuote,Tips,SubscriptionDiscount,BankModal,ActionNotice,FormsModule,StripeEmbedded],templateUrl:'./features.html',styleUrls:['./features.css','./wallet212.css'],host:{'(window:hashchange)':'readEarningsTab212()'}})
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
 retentionText210(key:string,offer:any){
  const count=offer?.cycles??3;
  const text=this.t(count===1&&(key==='retentionNext'||key==='retentionOfferTerms'||key==='retentionAccepted')?key+'One':key);
  return text.replace(/\b(15|3)\b/g,(x:string)=>String(x==='15'?(offer?.percent??15):count));
 }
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
  this.retentionError.set('');const result=await this.act(keep?'packageRetentionAccept':'packageCancelRenewal',{id:e.id,reason:this.retentionReason,note:this.retentionNote,...(keep?{terms:offer.terms||'retention-15x3-v1',expectedAmount:offer.amount}:{})});
  if(result){++this.retentionRequest;this.retentionLoading.set('');this.retentionOpen.set('');}else this.retentionError.set(this.error()||'serverError');
 }
 pauseId210='';pauseMonths210=1;pauseOffer210:any=null;pauseError210='';
 clearPause210(id=''){this.pauseId210=id;this.pauseMonths210=1;this.pauseOffer210=null;this.pauseError210='';}
 async previewPause210(e:any){
  if(this.busy())return;
  this.busy.set(true);this.pauseError210='';this.pauseOffer210=null;
  try{
   const result=await this.request({op:'packagePausePreview210',id:e.id,months:this.pauseMonths210});
   if(this.pauseId210===e.id&&result.pause?.months===this.pauseMonths210)this.pauseOffer210=result.pause;
  }catch{this.pauseError210='pauseUnavailable210';}
  finally{this.busy.set(false);}
 }
 async confirmPause210(e:any){
  const view=this.pauseOffer210;
  if(this.busy()||this.pauseId210!==e.id||!view||view.months!==this.pauseMonths210)return;
  if(await this.act('packagePauseConfirm210',{id:e.id,months:view.months,from:view.from,resume:view.resume,amount:view.amount,accepted:true}))this.clearPause210();
  else {this.pauseError210=this.error()||'pauseUnavailable210';this.pauseOffer210=null;}
 }
 monthlyStatusKey(e:any){if(e.details.pause210?.paused)return 'pauseStatus210';if(e.details.cancel_at_period_end)return 'subscriptionEnding';return ({active:'subscriptionActive',checkout:'subscriptionConfirming',incomplete:'subscriptionConfirming',past_due:'subscriptionAttention',unpaid:'subscriptionAttention',canceled:'subscriptionEnded',expired:'subscriptionExpired',incomplete_expired:'subscriptionExpired'} as Record<string,string>)[e.status]||e.status;}
 monthlyHelpKey(e:any){if(e.details.pause210?.paused)return 'pauseTerms210';if(e.details.cancel_at_period_end)return 'subscriptionEndingHelp';if(e.status==='active')return 'subscriptionActiveHelp';if(['past_due','unpaid'].includes(e.status))return 'packagePaymentFailed';if(['canceled','expired','incomplete_expired'].includes(e.status))return 'subscriptionEndedHelp';return 'subscriptionConfirmingHelp';}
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
 @Input() set initialTab(value:string){this.accountTab=value;}
 switchWallet212(tab:string){
  if(tab==='payments'&&this.viewRole!=='customer')return;
  this.accountTab=tab;
  const target=tab==='security'?'wallet':'wallet?tab='+tab;
  if(location.hash!=='#'+target)location.hash=target;
 }
 @Input() viewRole='customer';
 @Input() accountView:'settings'|'earnings'='settings';
 packageAnswers:Record<string,any>={};packageRequirementsValid:Record<string,boolean>={};
 packageConsents:Record<string,boolean>={};withdrawalReasons:Record<string,string>={};packageDates:Record<string,string>={};packageProvider='';packageDraft:any=null;packageLang='de';
 weeklySearch='';weeklyStatus='all';weeklyDay='';
 readonly earningsTabs=['summary','services','history','withdrawals','tips','bank'];
 readonly navIcons212:Record<string,string>={summary:'wallet',services:'briefcase',history:'calendar',withdrawals:'card',tips:'companionship',bank:'admin',security:'shield',profile:'user',payments:'calendar'};
 readonly shortLabels212:Record<string,string>={summary:'earningsNav',services:'servicesNav',history:'monthlyNav',withdrawals:'payoutNav',tips:'tipsNav',bank:'bankNav'};
 readonly verificationSteps212=['phone','email','photo','identity','approval','bank'];
 get wallet212(){return walletCopy212[this.lang as keyof typeof walletCopy212]??walletCopy212.en;}
 shortTab212(tab:string){return this.wallet212[this.shortLabels212[tab] as keyof typeof this.wallet212];}
 stepComplete212(key:string){
  const status=this.data().verification;
  return key==='bank'?!!(status?.bank||status?.manualBankConfigured||this.data().manualBank):!!status?.[key];
 }
 completedSteps212(){return this.verificationSteps212.filter(k=>this.stepComplete212(k)).length;}
 contacts212(){const s=this.data().security;return Number(!!s?.phone)+Number(!!s?.email_verified);}
 openEarnings212(tab:string){
  if(!this.earningsTabs.includes(tab))return;
  this.selectEarnings212(tab);
  this.focusSection('#earnings-tab-'+tab);
 }
 showServices212(day=''){
  this.clearWeeklyFilters();
  if(day)this.selectEarningsDay(day);
  this.openEarnings212('services');
 }
 choosePlan212(select:HTMLSelectElement){
  if(select.value)this.focusSection('#wallet-plan-'+select.value);
  select.value='';
 }
 range212(){
  const weekday=(d:string)=>new Date(d+'T12:00:00Z');
  const fmt=new Intl.DateTimeFormat(this.lang+'-CH',{day:'numeric',month:'short',year:'numeric',timeZone:'Europe/Zurich'});
  const from=weekday(this.earningsWeek),to=weekday(this.weekEnd());
  return fmt.formatRange?.(from,to)??(fmt.format(from)+' – '+fmt.format(to));
 }
 showDate212=false;showFilters212=false;
 earningsTab='summary';
 selectEarnings212(tab:string){
  if(!this.earningsTabs.includes(tab))return;
  this.earningsTab=tab;
  const target=tab==='summary'?'#earnings':'#earnings?tab='+tab;
  if(location.hash!==target)history.replaceState(history.state,'',target);
 }
 readEarningsTab212(){
  if(this.mode!=='account'||this.accountView!=='earnings'||location.hash.split('?')[0]!=='#earnings')return;
  const p=new URLSearchParams(location.hash.split('?')[1]||'');
  const tab=p.get('tab')||'';
  this.earningsTab=this.earningsTabs.includes(tab)?tab:'summary';
  if(p.get('refresh')==='1'||p.get('return')==='1'){this.earningsTab='bank';this.bankSetupMethod='stripe';}
 }
 earningsTabKey(event:KeyboardEvent,tab:string){
  const i=this.earningsTabs.indexOf(tab);let next=i;
  if(event.key==='ArrowRight')next=(i+1)%this.earningsTabs.length;
  else if(event.key==='ArrowLeft')next=(i+this.earningsTabs.length-1)%this.earningsTabs.length;
  else if(event.key==='Home')next=0;
  else if(event.key==='End')next=this.earningsTabs.length-1;
  else return;
  event.preventDefault();this.selectEarnings212(this.earningsTabs[next]);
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
 chartNumber(v:number){return chfNumber(v/100,this.lang).replace(/[.,]00$/,'');}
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
 packageSupplySnapshot:any=null;
 newPackage(request?:any){
  this.packageLang=this.lang;
  this.packageSupplySnapshot=request?.details?.service_requirements??null;
  this.packageDraft={active:false,details:{
   names:{},service:request?.service||'cleaning',visits:request?({weekly:4,fortnightly:2,monthly:1} as any)[request.details.cleaning_frequency]:4,
   hours:2,price_id:'',source_booking:request?.id||'',...(request?{supply_quote:{}}:{})
  }};
  if(request)for(const l of this.langs)this.packageDraft.details.names[l]=request.name+' · '+request.id.slice(0,8);
  this.focusSection('.package-editor');
 }
 async savePackage(){for(const l of this.langs)if(!this.packageDraft.details.names[l]?.trim()){this.packageLang=l;this.focusSection('.package-editor input[name="packageName"]');this.error.set('translationsRequired');return;}if(await this.act('packageSave',this.packageDraft))this.packageDraft=null;}
 packageCoupons:Record<string,string>={};
 packageServiceAnswers(p:any){return this.packageAnswers[p.id]??(this.packageAnswers[p.id]=structuredClone(p.details.source_details?.service_requirements?.answers||{}));}
 packageSupplies(p:any){return p.details.source_booking?{quote:false,cents:0}:supplyPrice(p.details.service,this.packageServiceAnswers(p),this.supplySettingsFor(p.details.service));}
 // Custom monthly prices include their supplies already. Show the breakdown without adding it again.
 packageSupplyPerVisit(p:any){return p.details.source_booking?snapshotSupplyCents(p.details.source_details?.service_requirements):this.packageSupplies(p).cents;}
 get packagePickupLabel(){return (supplyLabels as any)[this.lang]?.pickup??supplyLabels.en.pickup;}
 // A fixed offer or existing subscription already includes the agreed transfer.
 // Never infer a historic amount from the current catalogue.
 savedPickupCents(plan:any):number|null{
  const r=plan?.source_details?.service_requirements;
  return plan?.service==='carwash'&&r?.answers?.transport==='pickup'&&Number.isInteger(r.pickup_fee_cents)?r.pickup_fee_cents:null;
 }
 directPickupCents(p:any):number|null{
  if(p.details.source_booking||p.details.service!=='carwash'||this.packageServiceAnswers(p).transport!=='pickup')return null;
  return washPolicy(this.washSettingsFor('carwash')).pickup_fee_cents;
 }
 packageGross(p:any){
  const extras=this.packageSupplies(p).cents+(this.directPickupCents(p)??0);
  return Number(p.details.monthly_amount)+extras*Number(p.details.visits);
 }
 packageFirst(p:any){const gross=this.packageGross(p);return gross-subscriptionSaving(gross,p.details.subscription_discount);}
 requestSupplyCents(r:any){return snapshotSupplyCents(r.details.service_requirements);}
 packageConsentVersions210:Record<string,string>={};
 private pickupAgreements:Record<string,string>={};
 private pickupAgreement(p:any){
  const cents=this.directPickupCents(p);
  return cents===null?'':[cents,p.details.visits,this.packageGross(p),this.packageFirst(p)].join('/');
 }
 packageConsentValid(p:any){
  return !!this.packageConsents[p.id]&&(this.pickupAgreements[p.id]??'')===this.pickupAgreement(p);
 }
 directTerms210(p:any){return p.details.source_booking||versionPolicy210(p.details.service)==='24h-100-v1'?'':policyCopy210(this.t('cancelPolicyAccept'),this.lang,p.details.service,true);}
 private readonly consentView212=inject(ChangeDetectorRef);
 agreePackage210(p:any,agreed:boolean){
  this.packageConsents[p.id]=agreed;
  this.pickupAgreements[p.id]=agreed?this.pickupAgreement(p):'';
  this.packageConsentVersions210[p.id]=agreed?versionPolicy210(p.details.service):'';
  // Reconcile the native check immediately. A supply change in the same frame
  // can otherwise return the model to its prior value before Angular sees it.
  this.consentView212.detectChanges();
 }
 subscribePackage(p:any){
  if(this.washPlanNeedsBooking(p))return;
  if(this.packageSupplies(p).quote){this.error.set('serviceSupplyQuoteRequired');return;}
  if(!p.details.source_booking&&(!this.packageRequirementsValid[p.id]||!this.washPackageAnswersReady(p))){this.error.set('serviceRequirementsRequired');return;}
  const date=new Date(this.packageDates[p.id]);
  if(isNaN(date.getTime())){this.error.set('packageDateInvalid');return;}
  if(!this.packageConsentValid(p))return;
  const pickup=this.directPickupCents(p);
  this.act('packageSubscribe',{
   policy_version:this.packageConsentVersions210[p.id],policy_lang:this.lang,
   service_answers:this.packageServiceAnswers(p),plan:p.id,firstDate:date.toISOString(),
   provider:this.packageProvider,coupon:this.packageCoupons[p.id]||'',
   expectedFirstAmount:this.packageFirst(p),expectedAmount:this.packageGross(p),
   expectedSupplyCents:this.packageSupplies(p).cents,
   ...(pickup===null?{}:{expected_pickup_cents:pickup}),consent:true
  });
 }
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
 ngOnInit(){const p=new URLSearchParams(location.hash.split('?')[1]||'');this.token=p.get('token')||'';this.purpose=p.get('purpose')||'';if(this.mode==='account'&&this.accountView==='settings'&&(p.get('refresh')==='1'||p.get('return')==='1')){location.hash='earnings?'+p.toString();return;}this.readEarningsTab212();
 if(this.mode==='account'||this.mode==='admin')void this.load().then(()=>{if(this.loaded()&&this.mode==='account'&&this.accountView==='settings'&&this.accountTab==='payments')void this.syncSubscriptions();});if(this.mode==='account'&&p.get('refresh')==='1')this.error.set('connectRefreshLink');}
 identityKey(status:string){return 'identityStatus_'+(['requires_input','processing','verified','canceled'].includes(status)?status:'none');}
 loaded=signal(false);
 loadIssue=signal('');
 problem(key:string){
  if(!key)return '';
  const message=this.t(key);
  return typeof message==='string'&&message!==key?message:this.t('serverError');
 }
 t(k:string):string{const routeText=dynamicRoutingCopy210(k,this.lang);if(routeText)return routeText;if((accountLabels as any)[this.lang]?.[k])return (accountLabels as any)[this.lang][k];if((k.startsWith('supply_')||k==='serviceSupplyQuoteRequired')&&(supplyLabels as any)[this.lang]?.[k])return (supplyLabels as any)[this.lang][k];if((frequencyLabels as any)[this.lang]?.[k])return (frequencyLabels as any)[this.lang][k];if((retentionLabels as any)[this.lang]?.[k])return (retentionLabels as any)[this.lang][k];if((emailCopy as any)[this.lang]?.[k])return (emailCopy as any)[this.lang][k];if((taskLabels as any)[this.lang]?.[k])return (taskLabels as any)[this.lang][k];if((manualLabels as any)[this.lang]?.[k])return (manualLabels as any)[this.lang][k];if((feedbackLabels as any)[this.lang]?.[k])return (feedbackLabels as any)[this.lang][k];if((embeddedLabels as any)[this.lang]?.[k])return (embeddedLabels as any)[this.lang][k];return (labels as any)[this.lang]?.[k]||(base as any)[this.lang]?.[k]||(labels as any).en[k]||k;}
 money(v:any){return chfCents(Number(v)||0,this.lang);}
 async request(body?:any,section='account'){const r=await fetch('/api/features'+(body?'':'?section='+section),body?{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify(body)}:{});const d=await r.json();if(!r.ok)throw Error(d.error||'serverError');return d;}
 async load(){
  this.busy.set(true);this.loadIssue.set('');
  try{
   this.data.set(await this.request(undefined,this.mode==='admin'?this.section:'account'));
   this.loaded.set(true);
  }catch(e:any){
   this.loaded.set(false);this.loadIssue.set(e.message||'serverError');
  }finally{this.busy.set(false);}
 }
 async act(op:string,extra:any={}){if(this.busy())return;this.busy.set(true);this.error.set('');this.success.set(false);this.securityMessage='';try{const d=await this.request({op,...extra});if(d.manualDetail)return d;if(d.pending&&['packageSubscribe','packageResume'].includes(op)){await this.paymentUpdated();return d;}if(d.clientSecret||d.pending){this.embeddedPayment.set(d);return d;}if(d.url){const u=new URL(d.url);if(u.protocol!=='https:'||!(u.hostname==='stripe.com'||u.hostname.endsWith('.stripe.com')))throw Error('paymentUnavailable');location.assign(u.href);return d;}this.success.set(true);this.securityMessage=({emailSend:'verificationQueued',resetRequest:'resetQueued',resetConfirm:'passwordResetDone',verifyEmail:'emailVerifiedDone'} as Record<string,string>)[op]||(({withdrawalGroupReactivate:'withdrawalReactivated',manualBankSave:'manualBankSaved',manualBankPaid:'manualRecorded',manualBankCancel:'manualCancelled'} as Record<string,string>)[op]||(op==='bankWithdrawalApprove'&&extra.method==='manual'?'manualPrepared':actionFeedback(op,extra)));if(op==='identityStart'||op==='identityRefresh')this.securityMessage=this.identityKey(d.identity);this.updated.emit();if(this.mode==='account'||this.mode==='admin')await this.load();return d;}catch(e:any){this.success.set(false);this.error.set(e.message||'serverError');return null;}finally{this.busy.set(false);}}
 async sendPhone(){if(this.cooldown()>0||this.busy())return;this.phone=this.phone.replace(/[\s().-]/g,'').replace(/^00/,'+');if(await this.act('phoneSend',{phone:this.phone})){this.sent=true;this.phoneOK=false;this.code='';this.verified.emit('');this.cooldown.set(60);clearInterval(this.cooldownTimer);this.cooldownTimer=setInterval(()=>{this.cooldown.update(v=>Math.max(0,v-1));if(!this.cooldown())clearInterval(this.cooldownTimer);},1000);}}
 async checkPhone(){if(!/^\d{4,10}$/.test(this.code.trim())){this.error.set('codeInvalid');return;}this.code=this.code.trim();if(await this.act('phoneCheck',{phone:this.phone,code:this.code})){this.phoneOK=true;this.verified.emit(this.phone);}}
 taskIndicativePrice(task:any){return Number.isFinite(task.minutes)&&task.minutes>0?this.money(this.edit.details.rate*task.minutes/60*100):this.t('quote');}
 supplyCategories=supplyCategories;
 get supplyFeeLabels(){return supplyAdminLabels[this.lang as keyof typeof supplyAdminLabels]??supplyAdminLabels.en;}
 readonly supplyOwners=['provider','favorago'] as const;
 supplyFeeDraft:Record<string,{text:string,lang:string}>={};
 supplyFeeText(category:string,owner:'provider'|'favorago'){
  const cents=this.edit.details.supply_settings[category][owner==='provider'?'fee_cents':'favorago_fee_cents'];
  const draft=this.supplyFeeDraft[category+'-'+owner];
  if(draft){
   // Switching languages must not turn an invalid draft into a valid supplement.
   if(draft.lang===this.lang||this.parseSupplyFee(draft.text,draft.lang)===undefined)return draft.text;
  }
  return cents==null?'':chfNumber(cents/100,this.lang);
 }
 // Never round an incomplete or invalid draft into a payable fee.
 parseSupplyFee(text:string,lang=this.lang):number|null|undefined{
  const value=parseChf(text,lang);
  return value==null?value:value<=10000?Math.round(value*100):undefined;
 }
 startFee(category:string,owner:'provider'|'favorago'){
  if(this.supplyFeeInvalid(category,owner))return;
  const cents=this.parseSupplyFee(this.supplyFeeText(category,owner));
  if(cents!=null)this.supplyFeeDraft[category+'-'+owner]={text:chfNumber(cents/100,this.lang,false),lang:this.lang};
 }
 finishFee(category:string,owner:'provider'|'favorago'){
  // Blank means a quote and zero is an included fee. Preserve invalid drafts for correction.
  const key=category+'-'+owner, draft=this.supplyFeeDraft[key];
  if(draft&&this.parseSupplyFee(draft.text,draft.lang)!==undefined)delete this.supplyFeeDraft[key];
 }
 setSupplyFee(category:string,owner:'provider'|'favorago',text:string){
  this.supplyFeeDraft[category+'-'+owner]={text,lang:this.lang};
  const cents=this.parseSupplyFee(text);
  if(cents!==undefined)this.edit.details.supply_settings[category][owner==='provider'?'fee_cents':'favorago_fee_cents']=cents;
 }
 supplyFeeInvalid(category:string,owner:'provider'|'favorago'){
  const row=this.edit.details.supply_settings[category],draft=this.supplyFeeDraft[category+'-'+owner];
  return row.enabled&&row[owner+'_enabled']&&!!draft&&this.parseSupplyFee(draft.text,draft.lang)===undefined;
 }
 noSupplyOption(category:string){
  const row=this.edit.details.supply_settings[category];
  return row.enabled&&!row.customer_enabled&&!row.provider_enabled&&!row.favorago_enabled&&!row.advice_enabled;
 }
 invalidSupplyFees(){
  return this.supplyCategories.some(category=>this.supplyOwners.some(owner=>this.supplyFeeInvalid(category,owner)));
 }
 get anySupplyEnabled(){
  return this.supplyCategories.some(k=>this.edit.details.supply_settings[k].enabled);
 }
 disableAllSupplies(){
  if(this.busy())return;
  for(const k of this.supplyCategories)this.edit.details.supply_settings[k].enabled=false;
 }
 private serviceForSave(){
  // Do not change the form if a save fails. Never publish an empty active question.
  const service=structuredClone(this.edit);
  if(service.id==='carwash')service.details.wash_settings=this.washDraft;
  else delete service.details.wash_settings;
  if(service.id==='carwash')delete service.details.motor_policy;
  else {
   // A combined edit can remove tasks. Preserve the form while filtering the outgoing IDs.
   const tasks=new Set(service.details.task_plan.tasks.map((t:any)=>t.id));
   service.details.motor_policy.task_ids=service.details.motor_policy.task_ids.filter((id:string)=>tasks.has(id));
  }
  for(const k of this.supplyCategories){
   if(this.noSupplyOption(k))service.details.supply_settings[k].enabled=false;
  }
  return service;
 }
 get motorCopy(){return motorLabels(this.lang);}
 planMotorMode(plan:any){
  const details=this.data().catalogue?.find((s:any)=>s.id===plan.service)?.details;
  return motorMode(plan.service,details,plan.source_details?.task_selection??[]);
 }
 get washCopy(){return washLabels(this.lang);}
 readonly defaultWash=washPolicy();
 get washDraft(){return this.edit?.details?.wash_settings??this.defaultWash;}
 get invalidWash(){return this.edit?.id==='carwash'&&!!washError(this.washDraft);}
 washSettingsFor(service:string){return this.data().catalogue?.find((s:any)=>s.id===service)?.details?.wash_settings;}
 washPlanNeedsBooking(plan:any){
  const d=plan.details;
  return !!d.source_booking && this.washNeedsBooking(d.service,d.source_details?.service_requirements);
 }
 // A generic plan has no frozen answers. Check the live draft again at
 // checkout, including required transfer authorisation and catalogue settings.
 washPackageAnswersReady(plan:any){
  const service=plan.details.service;
  if(service!=='carwash')return true;
  const answers=this.packageServiceAnswers(plan);
  return !this.washNeedsBooking(service,{
   answers,before_photos:true,driving:answers.transport==='pickup',wash_kind_required:true
  });
 }
 washNeedsBooking(service:string,requirements:any){
  if(service!=='carwash')return false;
  const a=requirements?.answers;
  if(requirements?.before_photos!==true||a?.photoConsent!==true)return true;
  if(['center','driving','wash_settings','wash_location','wash_kind_required','wash_address','address',
      'pickup','customer','transfer','providerCenter','customerCenter','motor_use','motor_gearbox'].some(key=>Object.hasOwn(a,key)))return true;
  const current=washPolicy(this.washSettingsFor(service));
  const saved=washPolicy(requirements.wash_settings);
  // A monthly offer keeps the original transport and consent. Never turn an
  // existing customer drop-off into a vehicle pickup without a new booking.
  const pickup=a.transport==='pickup';
  if(pickup){
   if(!current.pickup||!saved.pickup||requirements.driving!==true||a.driveConsent!==true
      ||typeof a.plate!=='string'||!/[\p{L}\p{N}]/u.test(a.plate)
      ||Array.from(a.plate).length>32||/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u.test(a.plate)
      ||!['manual','automatic'].includes(a.gearbox))return true;
  }else{
   if((requirements.driving??false)!==false||['plate','gearbox','driveConsent'].some(k=>Object.hasOwn(a,k)))return true;
   if(a.transport==='onsite')return Object.hasOwn(a,'wash_kind')||!current.onsite||!saved.onsite;
   if(a.transport!=='arranged'||!current.customer||!saved.customer)return true;
  }
  if(Object.hasOwn(a,'site')||!(current.favorago&&saved.favorago || current.provider&&saved.provider))return true;
  if(Object.hasOwn(a,'wash_kind')){
   const choice:unknown=a.wash_kind;
   if(choice!=='center'&&choice!=='authorized')return true;
   return !current[choice]||!saved[choice];
  }
  // Only pre-V220 customer drop-offs can leave the location type undecided.
  return pickup||Object.hasOwn(requirements,'wash_kind_required')
    || !(current.center&&saved.center || current.authorized&&saved.authorized);
 }
 supplySettingsFor(service:string){return this.data().catalogue?.find((s:any)=>s.id===service)?.details?.supply_settings;}
 frequencyValues=['weekly','fortnightly','monthly','once'];
 editableFrequencies(value?:any){return {options:[...(value?.options||this.frequencyValues)],descriptions:Object.fromEntries(this.frequencyValues.map(f=>[f,Object.fromEntries(this.langs.map(l=>[l,value?.descriptions?.[f]?.[l]||'']))]))};}
 frequencyLabel(value:string){return (cleaningFrequency as any)[this.lang]?.[['once','weekly','fortnightly','monthly'].indexOf(value)+1]||value;}
 frequencyDescriptionPlaceholder(value:string){return (taskLabels as any)[this.serviceLang]?.['frequencyHelp_'+value]||'';}
 frequencyEnabled(value:string){return this.edit.details.frequency_settings.options.includes(value);}
 lastFrequency(value:string){return this.frequencyEnabled(value)&&this.edit.details.frequency_settings.options.length===1;}
 toggleFrequency(value:string){if(this.busy()||this.lastFrequency(value))return;const selected=this.edit.details.frequency_settings.options;this.edit.details.frequency_settings.options=this.frequencyValues.filter(v=>v===value?!selected.includes(v):selected.includes(v));this.success.set(false);}
 focusSection(selector:string){
  setTimeout(()=>{
   const element=document.querySelector<HTMLElement>('fg-features '+selector);
   if(!element)return;
   if(element.tabIndex<0)element.tabIndex=-1;
   element.focus({preventScroll:true});
   element.scrollIntoView({block:'start',behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});
  },0);
 }
 serviceBeforeEdit:any=null;
 async prepareServiceLanguages(){if(this.busy())return false;this.busy.set(true);try{await Promise.all(this.langs.map(l=>ensureLanguage(l as Language)));return true;}catch{this.error.set('serverError');return false;}finally{this.busy.set(false);}}
 async newService(){if(!await this.prepareServiceLanguages())return;this.serviceBeforeEdit=null;this.supplyFeeDraft={};this.serviceLang=this.lang;this.error.set('');this.success.set(false);this.edit={id:'',version:-1,active:true,details:{rate:null,names:{},descriptions:{},tax_code:'',motor_policy:motorPolicy(''),supply_settings:supplySettings('custom'),frequency_settings:this.editableFrequencies(),task_plan:taskPlan('custom',null)}};this.focusSection('.service-editor-heading');}
 async editService(r:any){
  if(!await this.prepareServiceLanguages())return;
  this.serviceLang=this.lang;this.error.set('');this.success.set(false);this.supplyFeeDraft={};
  this.edit=structuredClone(r);
  const d=this.edit.details;
  // Older catalogues encode empty translation maps as []. Named properties on
  // arrays disappear when the browser serializes a serviceSave request.
  d.names=Object.fromEntries(this.langs.map(l=>[l,d.names?.[l]||(base as any)[l]?.[r.id]||r.id]));
  d.descriptions=Object.fromEntries(this.langs.map(l=>[l,d.descriptions?.[l]??(base as any)[l]?.[r.id+'Desc']??'']));
  d.supply_settings=supplySettings(r.id,d.supply_settings);
  if(r.id==='carwash')d.wash_settings=washPolicy(d.wash_settings);
  else d.motor_policy=motorPolicy(r.id,d.motor_policy);
  d.frequency_settings=this.editableFrequencies(d.frequency_settings);
  d.task_plan=taskPlan(r.id,d);
  this.serviceBeforeEdit=structuredClone(this.edit);
  this.focusSection('.service-editor-heading');
 }
 serviceComplete(l:string){return !!this.edit?.details.names[l]?.trim();}
 completedLanguages(){return this.langs.filter(l=>this.serviceComplete(l)).length;}
 serviceRows(){return (this.data().rows||[]).map((s:any)=>({service:s,score:serviceSearchScore(this.serviceSearch,s.id,[...Object.values(s.details.names||{}),...Object.values(s.details.descriptions||{})])})).filter((s:any)=>s.score>0).sort((a:any,b:any)=>b.score-a.score).map((s:any)=>s.service);}

 addTask(){this.edit.details.task_plan.tasks.push({id:'task_'+crypto.randomUUID().slice(0,8),names:Object.fromEntries(this.langs.map(l=>[l,''])),unit:'each',minutes:null,complex_minutes:null});}
 deletionOnly(){return !!removedTaskIds(this.serviceBeforeEdit,this.edit);}
 partialServiceEdit(){
  const prev=this.serviceBeforeEdit;
  if(!prev||prev.version<0||!this.edit)return null;
  const details={...this.edit.details};
  const patch:{suppliesOnly?:true,washOnly?:true,motorOnly?:true}={};
  if(JSON.stringify(prev.details.supply_settings)!==JSON.stringify(details.supply_settings)){
   details.supply_settings=prev.details.supply_settings;
   patch.suppliesOnly=true;
  }
  if(this.edit.id==='carwash'&&JSON.stringify(prev.details.wash_settings)!==JSON.stringify(details.wash_settings)){
   details.wash_settings=prev.details.wash_settings;
   patch.washOnly=true;
  }
  if(this.edit.id!=='carwash'&&JSON.stringify(prev.details.motor_policy)!==JSON.stringify(details.motor_policy)){
   details.motor_policy=prev.details.motor_policy;
   patch.motorOnly=true;
  }
  if(!patch.suppliesOnly&&!patch.washOnly&&!patch.motorOnly)return null;
  return JSON.stringify({...this.edit,details})===JSON.stringify(prev)?patch:null;
 }
 async saveService(){
  if(this.busy()||this.invalidSupplyFees()||this.invalidWash)return;
  const removed=removedTaskIds(this.serviceBeforeEdit,this.edit);
  if(removed){
   if(await this.act('serviceTasksDelete',{id:this.edit.id,version:this.edit.version,taskIds:removed}))this.edit=null;
   return;
  }
  const patch=this.partialServiceEdit();
  if(patch){
   // The server reads unrelated legacy fields from the locked catalogue row.
   if(await this.act('serviceSave',{...this.serviceForSave(),...patch}))this.edit=null;
   return;
  }
  const missingTask=this.langs.find(l=>this.edit.details.task_plan.tasks.some((t:any)=>!t.names[l]?.trim()));if(missingTask){this.serviceLang=missingTask;this.focusSection('.task-admin-row input[name^="task-name-"]:invalid');this.error.set('translationsRequired');return;}const missing=this.langs.find(l=>!this.serviceComplete(l));if(missing){this.serviceLang=missing;this.focusSection('.service-language-panel input');this.error.set('translationsRequired');return;}
 if(!this.edit.id&&this.edit.version===-1){const n=this.edit.details.names.en.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'').slice(0,25);this.edit.id='s-'+(n||'service')+'-'+crypto.randomUUID().slice(0,6);}
 if(await this.act('serviceSave',this.serviceForSave()))this.edit=null;}

 async avatar(e:Event){const input=e.target as HTMLInputElement;if(!input.files?.length||this.busy())return;this.busy.set(true);this.error.set('');this.success.set(false);this.uploadedPhotoKB.set(0);try{this.uploadStatus.set('processingPhoto');const photo=await preparePhoto(input.files[0],'avatar');this.uploadStatus.set('uploadingPhoto');const body=new FormData();body.append('avatar',photo);const r=await fetch('/api/features',{method:'POST',headers:{'X-CSRF-Token':this.csrf},body});const d=await r.json();if(!r.ok)throw Error(d.error||'fileError');this.uploadedPhotoKB.set(Math.ceil(photo.size/1024));this.updated.emit();this.securityMessage='noticePhoto';this.success.set(true);}catch(e:any){this.error.set(e.message||'fileError');}finally{this.uploadStatus.set('');this.busy.set(false);input.value='';}}
 async push(){this.error.set('');try{if(!('serviceWorker' in navigator)||!('PushManager' in window)||!this.data().pushKey)throw Error('pushNotConfigured');const permission=await Notification.requestPermission();if(permission!=='granted')throw Error('pushDenied');const registration=await navigator.serviceWorker.register('/sw.js');await navigator.serviceWorker.ready;const key=this.data().pushKey;const s=key.replace(/-/g,'+').replace(/_/g,'/');const bytes=Uint8Array.from(atob(s.padEnd(Math.ceil(s.length/4)*4,'=')),c=>c.charCodeAt(0));const subscription=await registration.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:bytes});await this.act('pushSubscribe',{subscription:subscription.toJSON()});}catch(e:any){this.error.set(e.message||'serverError');}}
 async closeAccount(){if(!this.deleteOpen||!this.deleteAccepted||!this.deletePassword||this.busy())return;if(await this.act('closeAccount',{password:this.deletePassword,confirmation:'DELETE'})){this.cancelDelete();location.assign('/#home');}}
 async refund(){if(await this.act('refund',{id:this.booking?.id||this.roleId,amount:Math.round(this.amount*100),reason:this.reason,requestKey:this.requestKey}))this.requestKey=crypto.randomUUID();}
 safeLink(url:string){try{const u=new URL(url);return u.protocol==='https:'&&(u.hostname==='stripe.com'||u.hostname.endsWith('.stripe.com'))?url:null;}catch{return null;}}
 json(v:any){return JSON.stringify(v,null,2);}
}
