import {AccessForm233} from './access-form233';
import {Public219} from './public219';
import {ChfInputDirective} from './chf-input';
import {chf,chfCents} from './money';
import {hydrate210,rules210 as settings210} from './rules210';
import {generalCopy,faq210} from './general210';
import {policyCopy210,policyLabel210,versionPolicy210} from './policy210';
import {catalog210Text,catalog210Config,catalog210Copy,catalog210Season,catalog210Day,catalog210Start,catalog210Upcoming,catalog210Questions,catalog210Responses} from './catalog210';
import {ServicePicker} from './service-picker';
import {rules210 as commRules210} from './rules210';
import commCopy210 from './communications210.json';
import bookingPricing from './booking-pricing.json';
import {RequestOverview} from './request-overview';
import {supplyPrice} from './service-supplies';
import {motorMode} from './motor-settings-policy';
import {vehicleInCustody, returnedBeforeStart} from './vehicle-handover';
import {WashLocation} from './wash-location';
import {DEFAULT_PICKUP_CENTS} from './wash-settings';
import {ServiceRequirements} from './service-requirements';
import {ServiceChecks} from './service-checks';
import {Profile212} from './profile212';
import {bestCampaign210} from './marketing210';
import {rules210 as reviewRules210,local210 as bannerText210} from './rules210';
import {Aftercare} from './aftercare';
import {Tips} from './tips';
import {Referrals} from './referrals';
import {ensureLanguage,languageReady,preferredLanguage} from './locale-loader';
import {GiftCards} from './gift-cards';
import {priceForVisit210,visitNames210} from './pricing210';
import {PriceSummary210} from './price-summary210';
import {rules210 as priceRules210} from './rules210';
import {SubscriptionDiscount} from './subscription-discount';
import {subscriptionSaving} from './subscription-discount-math';
import {Home213} from './home213';
import {HomeRibbon214} from './home-ribbon214';
import {NgTemplateOutlet} from '@angular/common';
import {TaskEvidence} from './task-evidence';
import {PhotoPermission} from './photo-permission';
import {Damage} from './damage';
import {TrustPanel} from './trust-panel';
import {packageScope} from './package-scope';
import {readableBookingDescription} from './booking-description';
import {tasksEquivalent,selectionOverlap,taskConflictReason,picksBeforePackage} from './task-overlap';
import homeService from './home-service-config.json';
import propertySizePresets from './property-size-presets.json';
import cleaningFrequency from './cleaning-frequency.json';
import recurringServices from './recurring-services.json';
import propertyCleaning from './property-cleaning.json';
import visualKinds from './task-visuals.json';
import visualAssets from './visual-assets.json';
import sizeLabels from './task-size-labels.json';
import cleaningCopy from './cleaning-copy.localized';
import {originalTask} from './task-scenes';
import {taskPlan,estimateTasks,needsBookedHours} from './task-estimate';
import taskLabels from './task-i18n.localized';
import {LegalPage} from './legal-page';
import {BookingCalendar} from './booking-calendar';
import feedbackLabels from './feedback-i18n.localized';
import {actionFeedback} from './action-feedback';
import embeddedLabels from './embedded-i18n.localized';
import {StripeEmbedded} from './stripe-embedded';
import helpLabels from './help-i18n.localized';
import helpTopics from './help-topics.json';
import {helpMatches,helpTicketRows,ticketActivity} from './help-center';
import {downloadPaymentDocument} from './payment-documents';
import {Component,signal,computed,OnDestroy,ElementRef,ViewChild,ChangeDetectorRef,inject} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {serviceSearchScore} from './service-search';
import {dynamicRoutingCopy210,routeCopy210,outOfArea210,routingPolicy210,pinStage210,routingDate210} from './routing210';
import {rules210 as routeRules210} from './rules210';
import {bookingWindows,draftSchedule,bookingTimeLabel} from './booking-time';
import {preparePhoto} from './image-upload';
import {bookingPaymentState,customerPaymentView,canStartBookingPayment} from './payment-view';
import {Icon,Logo} from './icon';
import {Features} from './features';
import {Address} from './address';
import featureLabels from './features-i18n.localized';
import {Schedule212} from './schedule212';
import {SpaceNav212} from './space-nav212';
import {AdminComponent} from './admin';
import translations from './translations.localized';
type Lang='de'|'en'|'it'|'fr'|'es';
@Component({selector:'fg-app',imports:[Public219,AccessForm233,ChfInputDirective,Schedule212,SpaceNav212,PriceSummary210,ServicePicker,RequestOverview,ServiceRequirements,WashLocation,ServiceChecks,Profile212,Aftercare,Tips,Referrals,GiftCards,SubscriptionDiscount,Home213,HomeRibbon214,NgTemplateOutlet,TaskEvidence,PhotoPermission,Damage,TrustPanel,LegalPage,BookingCalendar,StripeEmbedded,FormsModule,Icon,Logo,AdminComponent,Features,Address],templateUrl:'./app.html',host:{
 '(document:keydown.escape)':'dismissMenu(true)',
 '(document:click)':'closeOutsideMenu($event)',
 '(document:focusin)':'closeOutsideMenu($event)'
}})
export class App implements OnDestroy{
 private readonly bookingChangeDetector=inject(ChangeDetectorRef);
 private bookingPriceRevision=signal(0);
 private bookingPaintQueued=false;
 bookingPriceChanged(){
  this.bookingPriceRevision.update(v=>v+1);
  this.bookingChangeDetector.markForCheck();
  if(this.bookingPaintQueued)return;
  this.bookingPaintQueued=true;
  queueMicrotask(()=>{this.bookingPaintQueued=false;if(['booking','service'].includes(this.modal()?.type))this.bookingChangeDetector.detectChanges();});
 }

 announcementPaused=signal(false);
 revealPassword=signal(false);
 retrying=signal(false);
 walletTab=signal('security');
 private refreshOrder=0;
 private profileNeeded=true;
 private readonly swissCalendar=new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Zurich',year:'numeric',month:'2-digit',day:'2-digit'});
 private readonly swissClock=new Intl.DateTimeFormat('en-GB',{timeZone:'Europe/Zurich',hour:'2-digit',minute:'2-digit',hourCycle:'h23'});
 toggleMenu(){
  if(this.menu()){this.dismissMenu(true);return;}
  this.menu.set(true);
  requestAnimationFrame(()=>{if(this.menu())document.querySelector<HTMLElement>('#site-navigation a')?.focus({preventScroll:true});});
 }
 dismissMenu(restore=false){
  if(!this.menu())return;
  this.menu.set(false);
  if(restore)document.querySelector<HTMLElement>('.mobile-menu')?.focus({preventScroll:true});
 }
 closeOutsideMenu(event:Event){
  if(this.menu()&&event.target instanceof Element&&!event.target.closest('#site-navigation,.mobile-menu'))this.dismissMenu();
 }
 skipNavigation(event:Event){
  event.preventDefault();this.dismissMenu();
  const main=document.getElementById('content');
  main?.focus({preventScroll:true});main?.scrollIntoView({block:'start',behavior:'instant'});
 }
 private updateTitle(){
  const key=({home:'localHelp',admin:'administration',wallet:'accountSettings'} as Record<string,string>)[this.route()]||this.route();
  document.title=this.t(key)+' · FavoraGo';
 }
 reloadPage(){location.reload();}
 async retryLoad(){
  if(this.retrying())return;
  this.retrying.set(true);
  try{await this.refresh();}finally{this.retrying.set(false);}
 }
 notificationChoice210(enabled:boolean){if(!enabled)this.profile.sms_reminders=false;}
 communication210(){return commRules210('communications');}
 communicationText210(key:string):string{return (commCopy210 as Record<string,Record<string,string>>)[key]?.[this.lang()]||'';}
 noticeLabel(n:any){
  const kind=String(n.kind||'');
  const reminder=this.communicationText210(kind);
  if(reminder)return reminder;
  const label=this.t(({message:'uxNewMessage',withdrawalApproved:'uxTransferApproved',withdrawalRejected:'uxTransferDeclined'} as Record<string,string>)[kind]||kind);
  return !label||label===kind?this.t('notifications'):label;
 }
 noticeRoute(n:any){
  const kind=String(n.kind||'');
  if(kind==='welcome210'||kind==='document210')return 'account';
  if(kind==='referralRewardReady')return 'referrals';
  if(kind.startsWith('package'))return 'wallet?tab=payments';
  if(kind.startsWith('withdrawal'))return 'earnings';
  if(kind==='supportReply')return 'help';
  return '';
 }
 notificationTarget(n:any){
  const route=this.noticeRoute(n);
  if(route==='wallet?tab=payments'){this.openSubscriptions();return;}
  if(route){this.go(route);if(route==='help')requestAnimationFrame(()=>this.helpScrollTickets());return;}
  if(!n.booking)return;
  const b=[...this.data().bookings,...(this.data().paymentDrafts||[]),...this.data().jobs].find(v=>v.id===n.booking);
  if(!b){this.go(this.role()==='provider'?'jobs':'bookings');return;}
  if(b.customer===this.data().user.id)this.role.set('customer');
  else this.role.set('provider');
  this.open({type:'detail',id:b.id});
 }
 openSubscriptions(){this.close();this.role.set('customer');this.go('wallet?tab=payments');}

 checkoutBooking=signal('');bookingSubmitting=signal(false);
 fetchCheckoutSession=async()=>{try{sessionStorage.setItem('favorago-checkout-return',this.checkoutBooking());}catch{}const r=await fetch('/api/platform',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.data().csrf||''},body:JSON.stringify({op:'checkout',id:this.checkoutBooking(),method:'dynamic',lang:this.lang()})});const d=await r.json();if(!r.ok)throw Error(d.error||'embeddedUnavailable');await this.refresh();return d;};
 referralCode='';
 restoreReferral(){try{const saved=JSON.parse(localStorage.getItem('favorago-referral')||'null');if(saved&&Date.now()-saved.at<30*86400000&&/^FG-[A-F0-9]{12}$/.test(saved.code))this.referralCode=saved.code;}catch{}}
 captureReferral(){const code=new URLSearchParams(location.hash.split('?')[1]||'').get('ref')?.trim().toUpperCase();if(code&&/^FG-[A-F0-9]{12}$/.test(code)){this.referralCode=code;try{localStorage.setItem('favorago-referral',JSON.stringify({code,at:Date.now()}));}catch{}}}
 async referralUpdated(){this.monthlyConsent=false;await this.refresh();}
 openReferralBooking(id:string){const b=[...(this.data().bookings||[]),...(this.data().paymentDrafts||[])].find((r:any)=>r.id===id);if(b)this.openPendingPayment(b);else this.go('bookings');}
 couponCode='';
 canRemoveCoupon(b:any){return !!b.details?.promotion&&!b.details.promotion.kind&&!b.paymentLocked&&!b.monthlyEnrollment&&['pending','offered','confirmed','subscription_pending'].includes(b.status);}
 async removeCoupon(b:any){await this.api({op:'couponRemove',id:b.id});this.monthlyConsent=false;}
 canApplyCoupon(b:any){return b?.customer===this.data().user?.id&&!b.details?.promotion&&!(b.details?.recurring_requested&&b.details?.subscription_discount?.enabled)&&!b.paymentLocked&&!b.monthlyEnrollment&&['pending','offered','confirmed','subscription_pending'].includes(b.status)&&!b.details?.price_review_required&&!b.details?.recurring_invoice&&b.details?.payment_policy!=='cash'&&Number(b.details?.estimate)>0;}
 async applyCoupon(b:any){if(!this.couponCode.trim()||!this.canApplyCoupon(b))return;await this.api({op:'couponApply',id:b.id,code:this.couponCode.trim()});this.monthlyConsent=false;}
 monthlyConsent=false;monthlyCheckout=false;
 availableFrequencies(service:string){if(!this.supportsRecurring(service))return ['once'];const configured=this.data().catalogue?.find((s:any)=>s.id===service)?.details?.frequency_settings?.options??this.data().recurringFrequencies?.[service];return ['weekly','fortnightly','monthly','once'].filter(value=>!Array.isArray(configured)||configured.includes(value));}
 defaultFrequency(service:string){const options=this.availableFrequencies(service);const preferred=service==='cleaning'?'weekly':'once';return options.includes(preferred)?preferred:options.includes('once')?'once':options[0]||'';}
 syncBookingFrequency(){if(this.modal()?.type!=='booking'||this.bookingSubmitting()||this.availableFrequencies(this.draft.service).includes(this.draft.cleaning_frequency))return;this.draft.cleaning_frequency=this.defaultFrequency(this.draft.service);this.draft.cancellation_accepted=false;this.step.set(1);this.error.set('frequencyUnavailable');this.bookingPriceChanged();}
 supportsRecurring(service:string){return recurringServices.services.includes(service)||!!this.data().catalogue?.some((s:any)=>s.id===service);}
 frequencyDescription(value:string){return this.data().catalogue?.find((s:any)=>s.id===this.draft.service)?.details?.frequency_settings?.descriptions?.[value]?.[this.lang()]?.trim()||this.t('frequencyHelp_'+value);}
 recurringDraft(){return this.supportsRecurring(this.draft.service)&&this.monthlyVisits(this.draft.cleaning_frequency)>0;}
 oneOffDraft(){return !this.recurringDraft()&&!this.draftRequiresQuote();}
 draftSupplies(){return supplyPrice(this.draft.service,this.draft.service_answers,this.supplySettingsFor(this.draft.service));}
 private reviewPriceTime210=0;
 private reviewPriceSummary210='';
 private priceClock210={key:'',start:NaN};
 draftVisitPrice210(){
  const d=this.draft,policy=priceRules210('pricing',d.service);
  const pickupCents=this.draftPickupCents();
  if(!pickupCents&&!policy.minimum&&!policy.km_fee&&!policy.zone_fees?.length&&!policy.sunday_pct&&!policy.holiday_pct&&!policy.night_pct&&!policy.urgent_fee&&(!policy.rounding||policy.rounding==='hour'))return null;
  const estimate=this.taskEstimate();
  if(!estimate.valid||!estimate.minutes||this.draftRequiresQuote())return null;
  const day=this.step()>0?d.booking_day:'';
  const clock=d.time_slot==='exact'?d.exact_time:(bookingWindows as Record<string,string[]>)[d.time_slot]?.[0];
  const key=day+'T'+clock;
  if(this.priceClock210.key!==key)this.priceClock210={key,start:day?draftSchedule(d).date.getTime()/1000:NaN};
  const now=this.step()===2?this.reviewPriceTime210:Math.floor(Date.now()/1000);
  const rate=Math.round(Number(this.rate(d.service))*100);
  return priceForVisit210(policy,priceRules210('booking',d.service),priceRules210('coverage',d.service),
   rate,estimate.minutes,d.postcode,day,clock,this.priceClock210.start,now,this.recurringDraft(),pickupCents);
 }
 draftBaseLabel210(){return this.draftVisitPrice210()?.lines.length?(visitNames210[this.lang()]??visitNames210.en).total:'';}
 draftBaseCents(){return this.draftVisitPrice210()?.total??Math.round(Number(this.rate(this.draft.service))*100)*this.taskEstimate().hours;}
 draftGrossCents(){return this.draftBaseCents()+this.draftSupplies().cents;}
 loyaltyDate210='';
 redeem210=false;
 bannerText210(value:any){return bannerText210(value,this.lang());}
 async saveBirthday210(clear=false){
  const md=this.loyaltyDate210.split('/').reverse().join('-');
  if(await this.api({op:'birthday210',value:clear?'':md})){this.loyaltyDate210='';this.notify('savedBirthday210');}
 }
 draftCampaign210(spend=this.redeem210){
  if(!this.data().loyalty?.offers?.length||!this.oneOffDraft())return null;
  return bestCampaign210(this.data().loyalty.offers,String(this.draft.postcode||''),this.draftGrossCents(),this.data().oneOffDiscount,spend);
 }
 campaignPreview210(){
  const winner=this.draftCampaign210();
  return winner?{code:winner.code,saving:winner.saving,points:winner.points}:null;
 }
 draftOffer210(){return this.draftCampaign210()??this.data().oneOffDiscount;}
 draftDiscountCents(){return this.oneOffDraft()?subscriptionSaving(this.draftGrossCents(),this.draftOffer210()):0;}
 draftDisplayPrice(){return (this.draftGrossCents()-this.draftDiscountCents())/100;}
 supplyAnswerChanged(){this.draft.cancellation_accepted=false;this.bookingPriceChanged();}
 oneOffQuoteAmount(b:any){const gross=Math.round(Number(b.details.quote.amount)*100);return (gross-subscriptionSaving(gross,b.details.oneoff_discount))/100;}
 subscriptionSaving=subscriptionSaving;
 monthlyFirstAmount(b:any){const gross=this.monthlyAmount(b);return gross-(b.details.promotion?.discount_cents||subscriptionSaving(gross,b.details.subscription_discount));}
 monthlyVisits(frequency:string){return ({weekly:4,fortnightly:2,monthly:1} as Record<string,number>)[frequency]||0;}
 monthlyDraftAmount(){if(!this.recurringDraft())return 0;return this.monthlyVisits(this.draft.cleaning_frequency)*this.draftGrossCents()/100;}
 canAutoMonthly(b:any){return b?.customer===this.data().user?.id&&['quote_pending','subscription_pending'].includes(b.status)&&!b.monthlyEnrollment&&b.details.recurring_requested&&!b.details.price_review_required&&!b.details.duration_pending&&Number(b.details.estimate)>0;}
 monthlyAmount(b:any){return this.monthlyVisits(b.details.cleaning_frequency)*Math.round(Number(b.details.estimate)*100);}
 fetchMonthlySession=async()=>{const b=this.selected();if(!this.monthlyConsent||!b)throw Error('invalid');const r=await fetch('/api/features',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.data().csrf||''},body:JSON.stringify({op:'automaticMonthlySubscribe',booking:b.id,consent:true,expectedAmount:this.monthlyAmount(b),expectedFirstAmount:this.monthlyFirstAmount(b)})});const d=await r.json();if(!r.ok)throw Error(d.error||'serverError');await this.refresh();if(d.pending)void this.monthlyUpdated();return d;};
 async monthlyUpdated(){
  try{await fetch('/api/features',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.data().csrf||''},body:JSON.stringify({op:'packageSync'})});}catch{}
  await this.refresh();this.openSubscriptions();
 }
 paymentConfirming=signal('');private confirmationTimer?:ReturnType<typeof setTimeout>;private confirmationGeneration=0;
 async checkoutUpdated(bookingId?:string,redirect=false){
  const id=bookingId||this.checkoutBooking()||this.selected()?.id;if(!id)return;
  const generation=++this.confirmationGeneration;clearTimeout(this.confirmationTimer);this.paymentConfirming.set(id);this.checkoutBooking.set('');
  let attempts=0;
  const check=async()=>{
   if(generation!==this.confirmationGeneration)return;
   try{await fetch('/api/platform',{method:'POST',signal:AbortSignal.timeout(12000),headers:{'Content-Type':'application/json','X-CSRF-Token':this.data().csrf||''},body:JSON.stringify({op:'confirmCheckout',id})});}catch{}
   if(generation!==this.confirmationGeneration)return;
   await this.refresh();if(generation!==this.confirmationGeneration)return;
   const booking=this.checkoutRecord(id);
   const state=booking?this.paymentState(booking):'';
   if(redirect&&(!this.connected()||!booking||booking.customer!==this.data().user?.id)){
    this.paymentConfirming.set('');
    this.startup(this.connected()?'unknown':'failed');return;
   }
   // The check endpoint can succeed while the payment is still pending.
   const final=booking&&this.data().bookings.includes(booking)&&!booking.details?.submission_draft&&['paid','partially_refunded','refunded','disputed','cash_paid'].includes(state);
   if(final||['expired','failed','cancelled'].includes(state)){
    this.paymentConfirming.set('');
    try{if(sessionStorage.getItem('favorago-checkout-return')===id)sessionStorage.removeItem('favorago-checkout-return');}catch{}
    const showReturn=redirect&&this.isPaymentReturn();
    if(showReturn)this.startup('ready');
    if(showReturn||(final&&this.modal()?.id===id)){
     this.pendingPaymentsView=false;
     if(showReturn)history.replaceState(history.state,'',location.pathname+location.search+'#bookings');
     else this.go('bookings');
     this.open({type:booking.details?.submission_draft?'booking-payment':'detail',id});
    }
    return;
   }
   if(++attempts<20)this.confirmationTimer=setTimeout(()=>void check(),4000);
   else{this.paymentConfirming.set('');if(redirect)this.startup('unknown');}
  };
  await check();
 }
 private tipReturn(){const id=new URLSearchParams(location.hash.split('?')[1]||'').get('tip_return');if(id&&/^[a-f0-9]{32}$/.test(id)&&this.customerBookings().some((b:any)=>b.id===id)){this.open({type:'detail',id});history.replaceState(null,'',location.pathname+location.search+'#bookings');}}
 private checkoutRecord(id:string){
  const d=this.data();
  return [...d.bookings,...(d.paymentDrafts||[])].find(b=>b.id===id);
 }
 private startup(state:'ready'|'checking'|'unknown'|'failed'){
  document.getElementById('fg-startup')?.dispatchEvent(new Event('fg:'+state));
 }
 private isPaymentReturn(){
  const [route,query]=location.hash.split('?');
  return route==='#bookings'&&new URLSearchParams(query).get('payment_return')==='1';
 }
 private checkoutReturn=()=>{
  if(!this.isPaymentReturn()){this.startup('ready');this.tipReturn();return;}
  if(!this.connected()){this.startup('failed');return;}
  const user=this.data().user;
  if(!user){this.startup('ready');return;}
  let id;
  try{id=sessionStorage.getItem('favorago-checkout-return');}catch{}
  if(!id||this.checkoutRecord(id)?.customer!==user.id){this.startup('unknown');return;}
  this.startup('checking');
  void this.checkoutUpdated(id,true);
 };
 private returnNavigation=()=>{
  if(this.loading())return;
  if(this.isPaymentReturn())void this.refresh().then(this.checkoutReturn);
  else this.startup('ready');
 };
 paymentBeforeDispatch(b:any){return !!b?.details?.dispatch_after_payment&&!b.details.dispatch_paid_at&&!b.details.recurring_requested&&['pending','offered'].includes(b.status);}
 isOpenJob(b:any){
  return !!(b?.providerView&&!this.modal()?.adminBooking&&this.route()!=='admin'&&!this.isCustomer()&&!this.isProvider()&&
   ['pending','offered'].includes(b.status)&&this.data().jobs.some((j:any)=>j.id===b.id));
 }
 async respondToJob(op:'accept'|'decline',b:any){
  if(this.busy()||!this.isOpenJob(b)||this.selected()?.id!==b.id||(op==='decline'&&b.status!=='offered'))return;
  if(op==='accept'&&b.motor_eligible===false){this.error.set('driverLicenseRequired');return;}
  const ok=await this.action(op,b.id);
  if(!ok&&['taken','notFound'].includes(this.error()))await this.refresh();
  if(this.modal()?.id!==b.id)return;
  if(ok&&(op==='decline'||!this.isProvider()))this.close();
  else this.scrollBookingTop();
 }
 durationText(hours:number){
  return new Intl.NumberFormat(this.lang()+'-CH',{style:'unit',unit:'hour',unitDisplay:'long',maximumFractionDigits:2}).format(hours);
 }
 bookingStatusLabel(b:any){
  if(b.providerView&&!b.provider&&['pending','offered'].includes(b.status))return this.t(b.status==='offered'?'jobDirectOffer':'jobAvailableNow');
  return this.paymentBeforeDispatch(b)?this.t(this.paymentState(b)==='paid'?'dispatchProcessing':'dispatchAwaitingPayment'):this.t(b.status);}
 draftMotorMode(){
  const service=this.draft.service;
  const details=this.data().catalogue?.find((s:any)=>s.id===service)?.details;
  return motorMode(service,details,this.draft.task_picks);
 }
 washSettings(){return this.data().catalogue?.find((s:any)=>s.id==='carwash')?.details?.wash_settings;}
 arrangedWashDraft(){return this.draft.service==='carwash'&&this.draft.service_answers?.transport==='arranged';}
 pickupWashDraft(){return this.draft.service==='carwash'&&this.draft.service_answers?.transport==='pickup';}
 draftPickupCents():number{return this.pickupWashDraft()?(this.washSettings()?.pickup_fee_cents??DEFAULT_PICKUP_CENTS):0;}
 offsiteWashDraft(){return this.arrangedWashDraft()||this.pickupWashDraft();}
 bookingAccess(){return this.offsiteWashDraft()?{method:'customer',notes:''}:this.draft.access;}
 arrangedWash(b:any){return b?.service==='carwash'&&b?.details?.service_requirements?.answers?.transport==='arranged';}
 pickupWash(b:any){return b?.service==='carwash'&&b?.details?.service_requirements?.answers?.transport==='pickup';}
 savedPickupCents(b:any):number{
  if(!this.pickupWash(b)||b.providerView||b.status==='cancelled')return 0;
  return b.details.service_requirements.pickup_fee_cents??0;
 }
 offsiteWash(b:any){return this.arrangedWash(b)||this.pickupWash(b);}
 washPending(b:any){return this.offsiteWash(b)&&!b.details.wash_location?.address;}
 readonly custody=vehicleInCustody;
 readonly returnedEarly=returnedBeforeStart;
 supplySettingsFor(service:string){return this.data().catalogue?.find((s:any)=>s.id===service)?.details?.supply_settings;}
 draftRequiresQuote(){return this.draftSupplies().quote||(!this.recurringDraft()&&this.needsTextileEquipment())||this.taskEstimate().quote||Number(this.rate(this.draft.service))<=0;}

 reviewConfig210(service?:string){return reviewRules210('reviews',service);}
 commentRequired210(){const rules=this.reviewConfig210(this.selected()?.service);return !!rules.require_comment&&this.formRating>0&&this.formRating<=(rules.low_rating??3);}
 reviewPublic=false;
 reviewISO(ms:number){return new Date(ms).toISOString();}
 reviewMonth(ms:number){return new Intl.DateTimeFormat(this.lang()+'-CH',{month:'long',year:'numeric',timeZone:'Europe/Zurich'}).format(ms);}
 reviewAverage(v:number){return new Intl.NumberFormat(this.lang()+'-CH',{minimumFractionDigits:1,maximumFractionDigits:1}).format(v);}
 searchExampleText=signal('');searchFocused=false;
 private searchExampleTimer?:ReturnType<typeof setTimeout>;
 private exampleIndex=0;private exampleLength=0;private exampleDeleting=false;private exampleLanguage='';
 private animateSearchExample(){
  const schedule=(delay:number)=>{this.searchExampleTimer=setTimeout(()=>this.animateSearchExample(),delay);};
  if(this.exampleLanguage!==this.lang()){this.exampleLanguage=this.lang();this.exampleIndex=0;this.exampleLength=0;this.exampleDeleting=false;this.searchExampleText.set('');}
  if(window.matchMedia('(prefers-reduced-motion: reduce)').matches){this.searchExampleText.set(this.t('searchExample0'));this.exampleIndex=0;this.exampleLength=0;this.exampleDeleting=false;schedule(1000);return;}
  if(document.hidden||!['home','services'].includes(this.route())||this.search||this.searchFocused||this.announcementPaused()){schedule(250);return;}
  const letters=Array.from(this.t('searchExample'+this.exampleIndex));
  this.exampleLength+=this.exampleDeleting?-1:1;
  this.exampleLength=Math.max(0,Math.min(letters.length,this.exampleLength));
  this.searchExampleText.set(letters.slice(0,this.exampleLength).join(''));
  if(!this.exampleDeleting&&this.exampleLength===letters.length){this.exampleDeleting=true;schedule(1800);return;}
  if(this.exampleDeleting&&this.exampleLength===0){this.exampleDeleting=false;this.exampleIndex=(this.exampleIndex+1)%5;schedule(350);return;}
  schedule(this.exampleDeleting?40:85);
 }

 helpSearch='';helpCategory='all';ticketSearch='';ticketFilter='all';expandedTicket='';
 helpCategories=['all','booking','payments','account','providers'];
 helpCategoryKey(category:string){return ({all:'helpAll',booking:'helpBooking',payments:'helpPayments',account:'helpAccount',providers:'helpProviders'} as Record<string,string>)[category]||'helpAll';}
 helpQuestions(){return faq210(helpTopics,this.lang(),k=>this.t(k)).filter(q=>(this.helpCategory==='all'||q.category===this.helpCategory)&&helpMatches(this.helpSearch,q.question,q.answer));}
 helpTickets(){return helpTicketRows(this.data().tickets||[],this.ticketFilter,this.ticketSearch);}
 helpTicketCount(status:string){return (this.data().tickets||[]).filter((v:any)=>status==='all'||(v.details?.status||'open')===status).length;}
 helpLastActivity(v:any){return ticketActivity(v);}
 helpBookingExists(id:string){return !!id&&this.data().bookings.some((b:any)=>b.id===id);}
 helpScrollTickets(){document.getElementById('help-requests')?.scrollIntoView({behavior:'auto',block:'start'});}

 documentBusy=signal('');documentSuccess=signal(false);documentError=signal('');
 async downloadDocument(kind:'receipt'|'invoice',booking='',cycle=''){
  if(this.documentBusy())return;this.documentBusy.set(kind);this.documentSuccess.set(false);this.documentError.set('');this.error.set('');
  try{await downloadPaymentDocument(kind,this.lang(),this.data().csrf,booking,cycle);this.documentSuccess.set(true);}catch(e:any){this.documentError.set(e.message||'documentUnavailable');}finally{this.documentBusy.set('');}
 }

 uploadStatus=signal('');uploadedPhotoKB=signal(0);
 @ViewChild('dialog') dialog?:ElementRef<HTMLDialogElement>;
 @ViewChild('bookingTermsDialog') bookingTermsDialog?:ElementRef<HTMLDialogElement>;
 bookingTermsOpen=signal(false);
 showBookingTerms(event?:Event){event?.preventDefault();if(this.busy()||this.bookingSubmitting())return;this.bookingTermsOpen.set(true);this.bookingTermsDialog?.nativeElement.showModal();requestAnimationFrame(()=>{const body=this.bookingTermsDialog?.nativeElement.querySelector('.booking-terms-body');body?.scrollTo({top:0});});}
 closeBookingTerms(){this.bookingTermsDialog?.nativeElement.close();this.bookingTermsOpen.set(false);}
 bookingCancelCopy(){return policyCopy210(this.t('cancelPolicyAccept'),this.lang(),this.draft.service,true);}
 policyLabel210(k:string){return policyLabel210(this.lang(),k);}
 changes210(b:any){const d=b.details;const limit=d?.cancellation_policy?.max_changes??0;return limit>0?Math.max(0,limit-Number(d.customer_date_changes||0)):null;}
 quoteExpired210(b:any){return !!b.details?.quote?.expires_at&&b.details.quote.expires_at<=Date.now();}
 acceptBookingTerms(){this.draft.policy_version=versionPolicy210(this.draft.service);this.draft.cancellation_accepted=true;this.closeBookingTerms();this.bookingPriceChanged();}
 removeBookingTermsAcceptance(){this.draft.cancellation_accepted=false;this.closeBookingTerms();this.bookingPriceChanged();}

 lang=signal<Lang>('de');route=signal('home');data=signal<any>({user:null,profile:null,bookings:[],jobs:[],notifications:[],tickets:[]});loading=signal(true);busy=signal(false);error=signal('');toast=signal('');modal=signal<any>(null);role=signal('customer');menu=signal(false);step=signal(0);register=signal(false);signupStep=signal(0);signupRole='customer';signupOwnCar:boolean|null=null;connected=signal(false);
 private initialLanguage210=(()=>{try{return localStorage.getItem('favorago-language')||'';}catch{return '';}})();
 private received210=false;
 general210(){return settings210('general');}
 newUsers210(){return !this.general210().maintenance&&this.general210().registration!==false;}
 accepting210(){return !this.general210().maintenance&&this.general210().bookings!==false;}
 register210(){if(this.newUsers210())this.register.set(true);else this.error.set('registrationClosed210');}
 get languages(){return this.allLanguages.filter(l=>this.general210()['lang_'+l.id]!==false);}
 private allLanguages=[{id:'de',name:'Deutsch'},{id:'en',name:'English'},{id:'it',name:'Italiano'},{id:'fr',name:'Français'},{id:'es',name:'Español'}];
 services=[{id:'cleaning',rate:45},{id:'assembly',rate:55},{id:'shopping',rate:35},{id:'garden',rate:49},{id:'pets',rate:29},{id:'digital',rate:59},{id:'admin',rate:45},{id:'companionship',rate:35},{id:'moving',rate:49.9},{id:'carwash',rate:44.9},{id:'custom',rate:0}];
 cashCompletionId='';
 finishPinId='';
 workPin='';
 clearWorkPin(){this.workPin='';this.finishPinId='';this.cashCompletionId='';}
 async completeService(b:any){
  if(pinStage210(b)==='pinFinish210'&&this.finishPinId!==b.id){
   this.finishPinId=b.id;
   requestAnimationFrame(()=>document.getElementById('work-pin')?.focus());
   return;
  }
  if(b.details?.payment_policy==='cash'&&this.cashCompletionId!==b.id){this.cashCompletionId=b.id;return;}
  await this.action('complete',b.id);
 }
 checksUpdated(b:any,result?:{version:number;pickup:any}){
  // Render the committed handover even while the next read is pending.
  const p=result?.pickup;
  if(result&&p?.verified_at&&p.provider===b.provider&&result.version>Number(b.version)){
   this.patchVisit(b,{version:result.version,details:{...b.details,service_checks:{...b.details.service_checks,pickup:p}}});
  }
  void this.refresh();
 }
 private patchVisit(b:any,patch:any){
  this.data.update((d:any)=>({...d,bookings:d.bookings.map((v:any)=>v===b?{...v,...patch}:v)}));
 }
 search='';postcode='';searchCity='';filter='all';jobTab='pending';requestKey='';authFields={name:'',email:'',password:'',phone:''};businessContact={company:'',person:'',email:'',phone:''};formText='';formDate='';formAmount=1;formRating=0;message='';
 timeSlots=['morning','midday','afternoon','exact'];
 bookingTaskPlan:any={preparation:0,tasks:[]};
 requirementsValid=signal(false);
 draft:any={service_answers:{},cancellation_accepted:false,allow_completion_photos:false,access:{method:'',notes:''},home_context:{pets:'',pet_type:'',pet_types:[],notes:''},task_picks:[],task_version:0,booking_day:this.todaySwiss(),time_slot:'morning',exact_time:'09:00',service:'cleaning',text:'',hours:2,address:'',postcode:'',city:'',phone:'',date:'',photos:[]};profile:any={name:'',phone:'',address:'',area:'',provider:false,available:true,services:[],days:[1,2,3,4,5],bio:'',notifications:true};
 selected=computed(()=>this.modal()?.adminBooking||this.data().bookings.find((b:any)=>b.id===this.modal()?.id)||(this.data().paymentDrafts||[]).find((b:any)=>b.id===this.modal()?.id)||this.data().jobs.find((b:any)=>b.id===this.modal()?.id));
 unread=computed(()=>this.data().notifications.filter((n:any)=>!Number(n.seen)).length);
 customerBookings=computed(()=>this.data().bookings.filter((b:any)=>b.customer===this.data().user?.id));providerBookings=computed(()=>this.data().bookings.filter((b:any)=>b.provider===this.data().user?.id));
 timer:ReturnType<typeof setInterval>;toastTimer?:ReturnType<typeof setTimeout>;
 private storeSpace212(){
  if(!this.data().user||!this.space212())return;
  try{sessionStorage.setItem('favorago-space212',this.role());}catch{}
 }
 private restoreSpace212(provider:boolean){
  // A display preference only. Permissions and booking ownership still come from the API.
  const shared=['account','wallet','notifications','referrals','damage'];
  if(!provider||!shared.includes(this.route())||this.walletTab()==='payments')return;
  try{if(sessionStorage.getItem('favorago-space212')==='provider')this.role.set('provider');}catch{}
 }
 hash=()=>{
  this.captureReferral();
  const [name,query]=location.hash.slice(1).split('?'),r=name||'home';
  this.route.set(['gifts','home','services','how','partner','bookings','jobs','account','earnings','notifications','damage','help','about','business','privacy','terms','admin','wallet','security','referrals'].includes(r)?r:'home');
  const tab=r==='wallet'?new URLSearchParams(query||'').get('tab'):null;
  if(r==='bookings'||tab==='payments')this.role.set('customer');
  else if(['jobs','earnings'].includes(r))this.role.set('provider');
  if(r==='damage')this.close();
  this.walletTab.set(tab==='payments'||tab==='profile'?tab:'security');
  this.storeSpace212();
  this.updateTitle();this.menu.set(false);this.error.set('');window.scrollTo(0,0);
 };
 constructor(){
  this.restoreReferral();this.changeLang(preferredLanguage());this.hash();this.animateSearchExample();
  window.addEventListener('hashchange',this.hash);
  window.addEventListener('hashchange',this.returnNavigation);
  // Use a single first response for session, language and booking ownership.
  void this.refresh(true).then(this.checkoutReturn);
  this.timer=setInterval(()=>{if(document.visibilityState==='visible')this.refresh();},30000);
 }
 ngOnDestroy(){++this.confirmationGeneration;clearTimeout(this.confirmationTimer);window.removeEventListener('hashchange',this.returnNavigation);clearTimeout(this.searchExampleTimer);this.restorePrintTitle();clearInterval(this.timer);clearTimeout(this.toastTimer);window.removeEventListener('hashchange',this.hash);}
 t(k:string){const generalText=generalCopy(k,this.lang());if(generalText)return generalText;const routeText=routeCopy210(k,this.lang())||dynamicRoutingCopy210(k,this.lang());if(routeText)return routeText;if(k==='reprice210')return (visitNames210[this.lang()]??visitNames210.en).reprice210;if(['referralApplied','referralRewardReady'].includes(k))return (feedbackLabels as any)[this.lang()]?.[k]||k;if((taskLabels as any)[this.lang()]?.[k])return (taskLabels as any)[this.lang()][k];if((feedbackLabels as any)[this.lang()]?.[k])return (feedbackLabels as any)[this.lang()][k];if((embeddedLabels as any)[this.lang()]?.[k])return (embeddedLabels as any)[this.lang()][k];if((helpLabels as any)[this.lang()]?.[k])return (helpLabels as any)[this.lang()][k];const isDesc=k.endsWith('Desc');const id=isDesc?k.slice(0,-4):k;const service=this.data().catalogue?.find((s:any)=>s.id===id);const custom=service?.details?.[isDesc?'descriptions':'names']?.[this.lang()];if(custom)return custom;if(k!=='review'&&k!=='rate'&&(featureLabels as any)[this.lang()]?.[k])return (featureLabels as any)[this.lang()][k];if(k==='authText')k='emailAuthText';if(k==='paymentNote'&&this.data().paymentsEnabled)k='paymentReady';return (translations[this.lang()] as Record<string,string>)[k]||k;}
 private languageRequest=0;
 async changeLang(v:string){if(!this.languages.some(l=>l.id===v))return;const request=++this.languageRequest;try{if(!languageReady(v as Lang))await ensureLanguage(v as Lang);}catch{if(request===this.languageRequest)this.error.set('serverError');return;}if(request!==this.languageRequest)return;this.lang.set(v as Lang);document.documentElement.lang=v;this.updateTitle();try{localStorage.setItem('favorago-language',v);}catch{}}
 money(v:number){return chf(v||0,this.lang());}
 bookingTime(b:any){return bookingTimeLabel(b,this.lang(),k=>this.t(k));}
 draftTime(){return this.bookingTime(draftSchedule(this.draft));}

 coverage210(){return routeRules210('coverage',this.draft.service);}
 areaClosed210(){return outOfArea210(this.draft.service,this.draft.postcode);}
 routeWaitKey='';routePinStage=pinStage210;
 waitKey210(){return this.draft.service+'-'+this.draft.postcode;}
 async wait210(){
   const key=this.waitKey210();
   if(await this.api({op:'coverageWait',service:this.draft.service,postcode:this.draft.postcode,text:this.t('zoneWait210')+' · '+this.t(this.draft.service)}))this.routeWaitKey=key;
 }
 routingPolicy(){return routingPolicy210(this.draft.service);}
 preferredAllowed210(){return routeRules210('partners',this.draft.service).allow_preferred!==false;}
 durationRule210(hours:number){
  const r=routeRules210('booking',this.draft.service);const min=r.min_hours??1,max=r.max_hours??8;
  return {text:min+'–'+max+' h',custom:min!==1||max!==8,ok:hours>=min&&hours<=max};
 }
 routeDate210(day=this.draft.booking_day,now=new Date()){
   return routingDate210(this.draft.service,day,this.swissCalendar.format(now),this.draft.hours||1,now.getTime());
 }
 autoConfirmation210(){return this.t('autoConfirmTerms').replace('24',String(this.routingPolicy().confirm_hours));}
 slotRange(slot:string){return (bookingWindows as Record<string,string[]>)[slot]?.join('–')||this.t('chooseExactTime');}
 bookingDayChoices(){const today=this.todaySwiss();return Array.from({length:7},(_,index)=>{const date=new Date(today+'T12:00:00Z');date.setUTCDate(date.getUTCDate()+index);return {value:date.toISOString().slice(0,10),day:new Intl.DateTimeFormat(this.lang(),{weekday:'short',timeZone:'UTC'}).format(date),number:date.getUTCDate(),label:new Intl.DateTimeFormat(this.lang(),{dateStyle:'full',timeZone:'UTC'}).format(date)};});}
 todaySwiss(){return this.swissCalendar.format(new Date());}
 slotElapsed(slot:string,day=this.draft.booking_day,now=new Date()){
  if(!this.catalogDay(day))return true;
  const info=this.routeDate210(day,now);if(info.active)return info.unavailable(slot);
  const start=(bookingWindows as Record<string,string[]>)[slot]?.[0]||'23:59';
  const today=this.swissCalendar.format(now);
  return day<today||(day===today&&start<=this.swissClock.format(now));
 }
 selectDay(day:string,initial=false){
  if(initial)day=catalog210Start(this.draft.service,day);
  const now=new Date();
  if(initial){
   if(this.routeDate210(day,now).active){
    const r=routeRules210('booking',this.draft.service);
    for(let step=0;step<370&&this.slotElapsed('exact',day,now)&&this.catalogDay(day);step++){
     if(r.horizon_days&&this.routeDate210(day,now).latest<=day)break;
     const next=new Date(day+'T12:00Z');next.setUTCDate(next.getUTCDate()+1);day=next.toISOString().slice(0,10);
    }
   }else if(this.slotElapsed('afternoon',day,now)){
    const next=new Date(day+'T12:00Z');next.setUTCDate(next.getUTCDate()+1);day=next.toISOString().slice(0,10);
   }
   this.draft.time_slot='morning';
  }
  this.draft.booking_day=day;
  if(this.slotElapsed(this.draft.time_slot,day,now))this.draft.time_slot=this.timeSlots.find(s=>!this.slotElapsed(s,day,now))||'';
  if(initial||!this.draft.exact_time||draftSchedule({...this.draft,time_slot:'exact'}).date.getTime()<=now.getTime()){
   const next=new Date((Math.floor(now.getTime()/900000)+1)*900000);
   this.draft.exact_time=day===this.swissCalendar.format(now)?(day===this.swissCalendar.format(next)?this.swissClock.format(next):'23:59'):'09:00';
  }
  const range=this.routeDate210(day,now);
  if(range.active&&!range.unavailable('exact')&&range.unavailable('exact',this.draft.exact_time)){
   this.draft.exact_time=this.swissClock.format(new Date(Math.ceil(Math.max(range.earliest,new Date(day+'T00:00:00+02:00').getTime())/60000)*60000));
   if(range.unavailable('exact',this.draft.exact_time))this.draft.exact_time=range.row?.opens||'09:00';
  }
  if(this.error()==='invalidSchedule'||this.error()==='windowClosed210')this.error.set('');
  if(!initial)this.bookingPriceChanged();
 }
 private showInvalidSchedule(){
  this.draft.cancellation_accepted=false;this.error.set('invalidSchedule');this.step.set(1);
  requestAnimationFrame(()=>{const input=this.dialog?.nativeElement.querySelector<HTMLElement>('[name=exactTime],.time-slot-option input:checked');
   (input||this.dialog?.nativeElement.querySelector('.booking-date-picker'))?.scrollIntoView({block:'center',behavior:'instant'});
   input?.focus({preventScroll:true});
  });
 }
 date(v:string|number){const d=new Date(v);return isNaN(d.getTime())?'—':new Intl.DateTimeFormat(this.lang()+'-CH',{dateStyle:'medium',timeStyle:'short',timeZone:'Europe/Zurich'}).format(d);}
 rate(id:string){return this.data().catalogue?.find((s:any)=>s.id===id)?.details?.rate??this.data().rates?.[id]??this.services.find(s=>s.id===id)?.rate??0;}
 categoryPitch(id:string){
  const description=this.data().catalogue?.find((entry:any)=>entry.id===id)?.details?.descriptions?.[this.lang()];
  if(typeof description==='string'&&description.trim())return description.trim();
  return (translations[this.lang()] as Record<string,string>)[id+'Pitch']||this.t(id+'Desc');}
 // Keep the native disclosures searchable even when closed. Only resolve images
 // for an opened list, and share them with the matching service dialog.
 readonly openedTaskLists=new WeakSet<HTMLDetailsElement>();
 private readonly thumbnailRenderer=signal<typeof import('./picker-scenes').taskThumbnail|null>(null);
 private picturesLoading=false;
 async loadTaskPictures(list?:HTMLDetailsElement){
  if(list){
   if(!list.open)return;
   this.openedTaskLists.add(list);
  }
  if(this.picturesLoading||this.thumbnailRenderer())return;
  this.picturesLoading=true;
  try{this.thumbnailRenderer.set((await import('./picker-scenes')).taskThumbnail);}
  catch{/* Keep the text list usable and retry on the next disclosure. */}
  finally{this.picturesLoading=false;}
 }
 private readonly examplesByService=new Map(this.services.map(({id})=>[id,computed(()=>{
  const details=this.data().catalogue?.find((c:any)=>c.id===id)?.details;
  const lang=this.lang(),cards=catalog210Config(id).cards;
  const tasks:any[]=taskPlan(id,details).tasks;
  return tasks.filter(task=>details?.task_plan||task.id!=='other').map(task=>{
   const name:string=task.names[lang]||task.names.en;
   const photo=cards?.find((card:any)=>card.task===task.id)?.image;
   return {id:task.id,name,thumbnail:computed(()=>this.thumbnailRenderer()?.(id,task,lang,photo))};
  });
 })] as const));
 taskExamples(id:string){return this.examplesByService.get(id)?.()??[];}
 homeServiceCount=4;
 homeServices(){const popular=this.popularServices();return [...popular,...this.services.filter(s=>!popular.some(p=>p.id===s.id)&&this.catalogUpcoming(s.id)&&!(this.data().disabledServices||[]).includes(s.id))];}
 popularServices(){return ['cleaning','assembly','garden','carwash'].flatMap(id=>{const service=this.services.find(s=>s.id===id);return service&&this.catalogUpcoming(id)&&!(this.data().disabledServices||[]).includes(id)?[service]:[];});}
 filteredServices(){return this.services.filter(s=>this.catalogUpcoming(s.id)&&!(this.data().disabledServices||[]).includes(s.id)).map(s=>{const entry=this.data().catalogue?.find((c:any)=>c.id===s.id);return {service:s,score:serviceSearchScore(this.search,s.id,[this.t(s.id),this.t(s.id+'Desc'),...(entry?.details?.task_plan?.tasks||[]).flatMap((t:any)=>Object.values(t.names||{})),...this.languages.flatMap(l=>[(translations as any)[l.id]?.[s.id]||'',(translations as any)[l.id]?.[s.id+'Desc']||'']),...Object.values(entry?.details?.names||{}),...Object.values(entry?.details?.descriptions||{})],this.t(s.id))};}).filter(s=>s.score>0).sort((a,b)=>b.score-a.score).map(s=>s.service);}

 providerAgenda=computed(()=>{const rows=[...this.providerBookings(),...this.data().jobs.filter((b:any)=>b.status==='offered')];return [...new Map(rows.map((b:any)=>[b.id,b])).values()];});
 openJobsLoading=signal(false);
 async showOpenJobs(){if(this.openJobsLoading())return;this.agendaView=false;this.jobTab='pending';this.openJobsLoading.set(true);try{await this.refresh();}finally{this.openJobsLoading.set(false);this.bookingChangeDetector.detectChanges();requestAnimationFrame(()=>{if(this.route()!=='jobs'||this.jobTab!=='pending'||this.agendaView)return;const target=document.getElementById('available-jobs-results');document.querySelector('fg-schedule212 .agenda-view-toggle')?.scrollIntoView({block:'start',behavior:'instant'});target?.focus({preventScroll:true});});}}
 pendingPaymentsView=false;
 pendingPaymentBookings=computed(()=>{const seen=new Set<string>();return [...(this.data().paymentDrafts||[]),...this.customerBookings()].filter((b:any)=>{if(seen.has(b.id))return false;seen.add(b.id);return b.customer===this.data().user?.id&&!b.details?.cancellation?.requested_at&&!['cancelled','canceled','recurring_active','quote_pending','quote_sent'].includes(String(b.status||'').trim().toLowerCase())&&b.details?.payment_policy!=='cash'&&!b.details?.recurring_invoice&&!b.packagePayment&&Number(b.details?.estimate)>0&&['unpaid','unconfigured','pending','creating','failed','expired'].includes(this.paymentState(b));});});
 openPendingPayment(b:any){this.open({type:this.canAutoMonthly(b)?'monthly':this.paymentBeforeDispatch(b)?'booking-payment':'detail',id:b.id});}
 agendaView=true;agendaLabel=(key:string)=>this.t(key);
 visibleBookings(){return this.customerBookings().filter((b:any)=>this.filter==='all'||b.status===this.filter||(this.filter==='active'&&['completion','onway'].includes(b.status))||(this.filter==='pending'&&['offered','quote_pending','quote_sent','subscription_pending'].includes(b.status)));}
 visibleJobs(){return this.jobTab==='mine'?this.providerBookings():(this.data().jobs||[]).filter((b:any)=>b.status===this.jobTab);}
 aftercareTime=(b:any)=>this.bookingTime(b);
 canReviewBooking=(b:any)=>this.route()==='bookings'&&b.customer===this.data().user?.id&&b.status==='completed'&&!b.details?.review;
 receivedReviews(){return this.providerBookings().filter((b:any)=>b.status==='completed'&&Number(b.details?.review?.rating)>=1&&Number(b.details?.review?.rating)<=5).sort((a:any,b:any)=>Number(b.details.review.created||0)-Number(a.details.review.created||0));}
 receivedReviewAverage(){const reviews=this.receivedReviews();return reviews.length?reviews.reduce((total:number,b:any)=>total+Number(b.details.review.rating),0)/reviews.length:0;}
 completed(){return this.providerBookings().filter((b:any)=>b.status==='completed');}total(){return this.completed().reduce((sum:number,b:any)=>sum+(b.details.estimate||0),0);}
 go(r:string){location.hash=r;this.hash();}
 syncBookingCatalogue(d:any){
  if(this.modal()?.type!=='booking'||this.bookingSubmitting())return;
  const catalogue=d.catalogue?.find((c:any)=>c.id===this.draft.service);
  if(!catalogue||Number(catalogue.version)===Number(this.draft.task_version))return;
  const hadSelection=this.draft.task_picks.length>0;
  this.bookingTaskPlan=structuredClone(taskPlan(this.draft.service,catalogue.details));
  const ids=new Set(this.bookingTaskPlan.tasks.map((t:any)=>t.id));
  this.draft.task_picks=this.draft.task_picks.filter((p:any)=>ids.has(p.id));
  this.draft.task_version=Number(catalogue.version);
  if(hadSelection){this.draft.cancellation_accepted=false;this.error.set('bookingPricesUpdated');this.step.set(0);}
  this.bookingPriceChanged();
 }
 async refresh(profile=false){
  const order=++this.refreshOrder;
  if(profile)this.profileNeeded=true;
  try{
   const r=await fetch('/api/platform',{signal:AbortSignal.timeout(18000)});if(!r.ok)throw Error('serverError');const d=await r.json();if(order!==this.refreshOrder)return;
   if(!Array.isArray(d?.bookings)||!Array.isArray(d.jobs)||!Array.isArray(d.notifications))throw Error('serverError');
   const prior=this.data().user?.id;
   if(prior&&prior!==d.user?.id){this.clearPersonalData();this.profileNeeded=true;if(!this.busy())this.close();}
   if(prior!==d.user?.id)this.profileNeeded=true;
   const previousPromo210=this.step()===2&&this.draft?.cancellation_accepted?JSON.stringify(this.campaignPreview210()):'';
   const oldVersion=this.data().rulesVersion;
   hydrate210(d.rules210);
   if(this.workPin||this.finishPinId||this.cashCompletionId){
    const old=this.selected(),next=d.bookings.find((v:any)=>v.id===old?.id);
    if(!next||next.provider!==old.provider||next.date!==old.date||pinStage210(old)!==pinStage210(next))this.clearWorkPin();
   }
   this.data.set(d);
   if(!prior&&d.user){this.restoreSpace212(!!d.profile?.provider);this.storeSpace212();}
   if(oldVersion!==undefined&&d.rulesVersion!==oldVersion&&this.modal()?.type==='booking'){this.draft.cancellation_accepted=false;this.monthlyConsent=false;}
   const general=this.general210(),enabled=this.languages.map(l=>l.id);
   const initial=!this.received210&&!this.initialLanguage210&&enabled.includes(general.language);
   const wanted=initial?general.language:!this.received210?preferredLanguage():this.lang();
   this.received210=true;
   if(initial||!enabled.includes(wanted))void this.changeLang(enabled.includes(general.language)?general.language:enabled[0]||'de');
   if(!this.newUsers210()&&this.register()){this.register.set(false);this.signupStep.set(0);this.authFields.password='';}
   if(previousPromo210&&previousPromo210!==JSON.stringify(this.campaignPreview210()))this.draft.cancellation_accepted=false;
   this.syncBookingCatalogue(d);this.syncBookingFrequency();const cb=[...d.bookings,...(d.paymentDrafts||[])].find((b:any)=>b.id===this.checkoutBooking());if(cb&&!['unpaid','unconfigured','pending','creating'].includes(this.paymentState(cb)))this.checkoutBooking.set('');if(d.catalogue?.length)this.services=d.catalogue.map((s:any)=>({id:s.id,rate:s.details.rate}));if(this.modal()?.type==='booking-payment'){const submitted=d.bookings.find((b:any)=>b.id===this.modal()?.id);if(submitted?.details?.dispatch_paid_at){this.go('bookings');this.open({type:'detail',id:submitted.id});}}this.connected.set(true);if(this.profileNeeded){this.profile=d.profile?structuredClone(d.profile):{...this.profile,name:d.user?.name||''};this.profileNeeded=false;}
  }catch{if(order===this.refreshOrder)this.connected.set(false);}
  finally{if(order===this.refreshOrder)this.loading.set(false);}
 }
 async api(payload:any){if(this.busy())return null;this.toast.set('');this.busy.set(true);this.error.set('');try{const r=await fetch('/api/platform',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.data().csrf||''},body:JSON.stringify(payload)});if(!r.headers.get('content-type')?.includes('json'))throw Error('serverError');const d=await r.json();if(!r.ok)throw Error(d.error||'serverError');await this.refresh();return d;}catch(e:any){const k=e.message;if(k==='cancelChanged'||k==='driverLicenseRequired')await this.refresh();
 if(payload.op==='create'&&k==='conflict'){await this.refresh();this.draft.cancellation_accepted=false;this.monthlyConsent=false;}
 if(payload.op==='create'&&['zoneClosed210','windowClosed210','zoneFull210'].includes(k)){
  await this.refresh();this.draft.cancellation_accepted=false;this.step.set(1);this.scrollBookingTop();
 }
 if(k==='frequencyUnavailable'){await this.refresh();this.draft.cleaning_frequency=this.defaultFrequency(this.draft.service);this.draft.cancellation_accepted=false;this.step.set(1);this.bookingPriceChanged();}this.error.set((k==='ownCarRequired'||(typeof k==='string'&&k.endsWith('210')&&(routeCopy210(k,this.lang())||generalCopy(k,this.lang())||k==='reprice210'))||(taskLabels.en as Record<string,string>)[k]||(translations.en as Record<string,string>)[k]||(featureLabels.en as Record<string,string>)[k])?k:'serverError');return null;}finally{this.busy.set(false);}}
 open(m:any){
  this.clearWorkPin();this.dismissMenu();
  if(m.type==='service'&&this.data().disabledServices?.includes(m.service)){this.go('services');return;}
  this.couponCode='';if(['booking','detail','monthly','booking-payment'].includes(m.type))void this.loadTaskScopes();this.taskProgressMessage.set('');this.monthlyConsent=false;this.monthlyCheckout=false;this.toast.set('');this.checkoutBooking.set('');this.documentError.set('');this.documentSuccess.set(false);this.restorePrintTitle();if(m.type==='auth'){this.signupOwnCar=null;this.signupRole=m.join?'provider':'customer';this.register.set(!!m.join);this.signupStep.set(0);this.authFields.phone='';this.revealPassword.set(false);}this.error.set('');this.modal.set(m);this.formText='';this.formDate='';this.formRating=0;this.reviewPublic=false;this.formAmount=1;this.message='';this.dialog?.nativeElement.showModal();this.scrollBookingTop();if(['service','booking'].includes(m.type))void this.refresh();}close(){if(this.busy())return;this.clearWorkPin();this.revealPassword.set(false);this.authFields.password='';this.checkoutBooking.set('');this.restorePrintTitle();this.dialog?.nativeElement.close();this.modal.set(null);this.signupOwnCar=null;this.error.set('');}backdrop(e:MouseEvent){if(e.target===this.dialog?.nativeElement)this.close();}
 switchAuth(){this.signupOwnCar=null;this.revealPassword.set(false);this.authFields.password='';this.register.set(!this.register());this.signupStep.set(0);this.authFields.phone='';this.error.set('');this.scrollBookingTop();}

 async login(){
   const providerSignup=this.register()&&this.signupRole==='provider';
   if(providerSignup&&typeof this.signupOwnCar!=='boolean'){
     this.signupStep.set(0);
     this.error.set('ownCarRequired');
     this.scrollBookingTop();
     return;
   }
   if(this.register()&&this.signupStep()===0){this.signupStep.set(1);this.error.set('');this.scrollBookingTop();return;}const r=await this.api({op:this.register()?'register':'login',...this.authFields,...(providerSignup?{hasOwnCar:this.signupOwnCar}:{}),referral_code:this.register()?this.referralCode:'',role:this.signupRole,language:this.lang()});if(r){if(this.register()){this.referralCode='';try{localStorage.removeItem('favorago-referral');}catch{}}this.authFields.password='';
   const resume=this.modal();await this.refresh(true);this.close();
   if(!this.data().user)return;
   if(resume?.returnService&&!(this.register()&&this.signupRole==='provider')){
    this.role.set('customer');this.book(resume.returnService);return;
   }
   if(resume?.supportKind){this.support(resume.supportKind);return;}
   if(this.route()==='gifts'||this.route()==='help'||(this.dashboard()&&!this.register()))return;
   const provider=!!this.data().profile?.provider;this.role.set(provider?'provider':'customer');if(this.register()){this.go('account');}else{this.filter='all';this.jobTab='mine';this.go(provider?'jobs':'bookings');}}}
 private clearPersonalData(){
  try{sessionStorage.removeItem('favorago-space212');}catch{}
  this.profile={name:'',area:'',phone:'',address:'',services:[],days:[1,2,3,4,5],provider:false,available:true,bio:'',notifications:true};
  this.signupOwnCar=null;this.authFields={name:'',email:'',password:'',phone:''};this.businessContact={company:'',person:'',email:'',phone:''};
  this.clearWorkPin();this.routeWaitKey='';this.postcode=this.searchCity=this.search=this.formText=this.message=this.couponCode=this.ticketSearch=this.expandedTicket='';
  this.loyaltyDate210='';this.redeem210=false;this.draft={...this.draft,address:'',city:'',postcode:'',phone:'',text:'',photos:[],task_picks:[],preferred_provider:'',service_answers:{},catalog_answers:{},access:{method:'',notes:''},home_context:{pets:'',pet_type:'',pet_types:[],notes:''},cancellation_accepted:false,allow_completion_photos:false};
  this.pendingPaymentsView=false;this.agendaView=true;this.filter='all';this.jobTab='pending';this.role.set('customer');this.checkoutBooking.set('');
  this.confirmationGeneration++;clearTimeout(this.confirmationTimer);this.paymentConfirming.set('');this.startup('ready');
  try{sessionStorage.removeItem('favorago-checkout-return');}catch{}
 }
 async logout(){if(await this.api({op:'logout'})){
  if(this.data().user){this.clearPersonalData();this.data.set({user:null,profile:null,bookings:[],jobs:[],notifications:[],tickets:[]});this.connected.set(false);}
  this.close();this.go('home');
 }}
 changeTaskQuantity(pick:any,delta:number,task?:any){if(task?.unit==='m2')pick.size_hint='exact';pick.quantity=Math.max(1,Math.min(1000,(Number(pick.quantity)||1)+delta));}
 taskProgressMessage=signal(''); taskProgressSaving=signal(-1);
 detailDescription(b:any){return readableBookingDescription(b.details);}
 taskDone(b:any,index:number){const p=b.details.task_progress?.[index];return p?.done===true&&p.task_id===(b.details.task_selection?.[index]?.id||'');}
 taskDoneCount(b:any){return (b.details.task_selection||[]).filter((_:any,i:number)=>this.taskDone(b,i)).length;}
 async toggleTaskProgress(b:any,index:number){if(this.busy()||this.taskProgressSaving()!==-1)return;this.taskProgressSaving.set(index);this.taskProgressMessage.set('');try{const result=await this.api({op:'taskProgress',id:b.id,version:Number(b.version),task:index,done:!this.taskDone(b,index)});this.taskProgressMessage.set(result?'taskProgressSaved':'taskProgressFailed');}finally{this.taskProgressSaving.set(-1);}}

 taskScopes=signal<any>({});
 private taskScopesLoading=false;
 async loadTaskScopes(){if(this.taskScopesLoading||Object.keys(this.taskScopes()).length)return;this.taskScopesLoading=true;try{const module=await import('./task-scope.json');this.taskScopes.set(module.default);}catch{this.taskScopesLoading=false;}}
 bookingTaskScope(task:any,service:string,key:'description'|'excluded'){
  const saved=catalog210Text(task.catalog_scope?.[key],this.lang());if(saved)return saved;
  const pack=packageScope(task,service,this.lang());if(pack?.[key])return pack[key];
  const entry=this.taskScopes()[service]?.[task.id];
  const matches=entry&&['de','en','es','fr','it'].every(l=>entry.names[l]===task.names?.[l]);
  const copy=matches?entry.copy[this.lang()]:null;
  return copy?.[key]||(key==='description'?this.bookingTaskLabel(task):this.t('taskScopeExtra'));
 }
 bookingPackageLines(task:any,service:string):string[]{if(task.catalog_scope?.description)return [];const copy=packageScope(task,service,this.lang());return copy?.description?copy.description.split(/[;\n]+/).map((v:string)=>v.trim()).filter(Boolean):[];}
 cycleDate(value:number){return new Intl.DateTimeFormat(this.lang(),{dateStyle:'medium',timeStyle:'short',timeZone:'Europe/Zurich'}).format(new Date(value*1000));}
 bookingTaskLabel(task:any){return task.names?.[this.lang()]||task.names?.en||this.t('requestedTasks');}
 bookingTaskFacts(task:any,service:string){
 const parts:{label:string,value:string}[]=[];
 if(task.booked_hours)parts.push({label:this.t('pricedHours'),value:String(task.booked_hours)+' h'});
 else if(task.quantity!=null)parts.push({label:this.t('taskQuantity'),value:String(task.quantity)+(task.unit&&task.unit!=='each'?' '+this.t('taskUnit_'+task.unit):'')});
 else if(task.quantity_unknown)parts.push({label:this.t('taskQuantity'),value:this.t('sizeUnsure')});
 if(task.size_hint){const kind=(visualKinds as any)[service]?.[task.id];const label=(sizeLabels as any)[kind]?.[this.lang()]?.[task.size_hint]||this.t(({small:'sizeSmall',medium:'sizeMedium',large:'sizeLarge',xl:'sizeXL',unknown:'sizeUnsure',exact:'sizeExact'} as any)[task.size_hint]||'sizeTitle');parts.push({label:this.t('detailSize'),value:task.size_hint==='exact'&&task.exact_area?task.exact_area+' m²':label});}
 if(task.property_counts)for(const key of ['rooms','bathrooms','kitchens'])if(task.property_counts[key]!=null)parts.push({label:this.t(this.propertyCountLabel(task.id,key)),value:String(task.property_counts[key])});
 if(task.property_levels)parts.push({label:this.t('propertyLevelsShort'),value:String(task.property_levels)});
 if(!task.size_hint&&task.complexity==='complex')parts.push({label:this.t('taskComplexity'),value:this.t('taskComplex')});
 return parts;
 }
 bookingTaskDetail(task:any){const parts:string[]=[];if(task.booked_hours)parts.push(this.t('pricedHours')+': '+task.booked_hours);else if(task.quantity!=null)parts.push(task.quantity+' '+(task.quantity_label||this.t('taskUnit_'+task.unit)));if(task.property_counts){for(const key of ['rooms','bathrooms','kitchens'])parts.push(this.t(this.propertyCountLabel(task.id,key))+': '+task.property_counts[key]);}if(task.property_levels)parts.push(this.t('propertyLevelsShort')+': '+task.property_levels);return parts.join(' · ');}
 frequencyText(index:number){return (cleaningFrequency as any)[this.lang()][index];}
 frequencyIndex(value:string){return ['once','weekly','fortnightly','monthly'].indexOf(value)+1;}
 propertyCountLabel(id:string,key:string){return key==='rooms'?(id==='clean_office'?'propertyWorkspaces':'propertyBedrooms'):key==='bathrooms'?'propertyBathrooms':'propertyKitchens';}
 changePropertyCount(pick:any,key:string,delta:number){pick.property_counts[key]=Math.max(0,Math.min(50,(Number(pick.property_counts[key])||0)+delta));}
 propertyCountText(p:any){return ['rooms','bathrooms','kitchens'].map(k=>this.t(this.propertyCountLabel(p.id,k))+': '+(p.property_counts?.[k]??'—')).join(' · ');}
 changePropertyLevels(pick:any,delta:number){pick.property_levels=Math.max(1,Math.min(10,(Number(pick.property_levels)||0)+delta));}
 cleaningCopy(task:any,key:'description'|'quantity'|'excluded'){return ['cleaning','carwash'].includes(this.draft.service)&&(this.isProperty(task.id)||this.originalVisual(task))?(cleaningCopy as any)[this.lang()]?.[task.id]?.[key]||'':'';}
 taskPick(id:string){return this.draft.task_picks.find((p:any)=>p.id===id);}
 isProperty(id:string){return this.draft.service==='cleaning'&&propertyCleaning.whole.includes(id);}
 taskBlockedReason(task:any){if(this.taskPick(task.id))return '';if(this.draft.service==='cleaning'&&propertyCleaning.included.includes(task.id)&&this.draft.task_picks.some((p:any)=>this.isProperty(p.id)))return 'taskAlreadyIncluded';return taskConflictReason(task,this.draft.task_picks.map((p:any)=>this.bookingTaskPlan.tasks.find((t:any)=>t.id===p.id)));}
 taskConflictLabel(task:any){const reason=this.taskBlockedReason(task);if(reason!=='taskIncludedInPackage')return this.t(reason);const selected=this.draft.task_picks.map((p:any)=>this.bookingTaskPlan.tasks.find((t:any)=>t.id===p.id)).find((t:any)=>selectionOverlap(task,t));return this.t(reason).replace('{package}',selected?this.taskTitle(selected):'');}
 toggleTask(id:string){const task=this.bookingTaskPlan.tasks.find((t:any)=>t.id===id);if(task&&this.taskBlockedReason(task)){this.error.set(this.taskBlockedReason(task)==='taskIncludedInPackage'?'taskPackageOverlap':this.taskBlockedReason(task));return;}if(this.taskPick(id)){this.draft.task_picks=this.draft.task_picks.filter((p:any)=>p.id!==id);return;}this.error.set('');let picks=picksBeforePackage(this.bookingTaskPlan,this.draft.task_picks,task);if(this.draft.service==='cleaning'){if(this.isProperty(id))picks=picks.filter((p:any)=>!propertyCleaning.whole.includes(p.id)&&!propertyCleaning.included.includes(p.id));else if(propertyCleaning.included.includes(id))picks=picks.filter((p:any)=>!propertyCleaning.whole.includes(p.id));}this.draft.task_picks=[...picks,{id,quantity:1,complexity:'standard',...(this.isProperty(id)?{property_levels:1,property_counts:{rooms:null,bathrooms:null,kitchens:null}}:{})}];}

 bookingDirections(b:any){
  const arranged=this.arrangedWash(b);
  const address=String((arranged?b.details.wash_location?.address:b?.details?.address)||'').trim();
  if(!address)return '';
  const locality=arranged?'':[b?.postcode,b?.details?.city].filter(Boolean).join(' ').trim();
  return 'https://www.google.com/maps/dir/?api=1&destination='+encodeURIComponent([address,locality,'Switzerland'].filter(Boolean).join(', '));
 }
 contactTel(value:any){const v=String(value||'').replace(/[\s().-]/g,'').replace(/^00/,'+');return /^\+[1-9][0-9]{6,14}$/.test(v)?v:'';}
 homeVisit(){return homeService.services.includes(this.draft.service);}
 needsTextileEquipment(){return this.draft.service==='cleaning'&&this.draft.task_picks.some((p:any)=>homeService.textile_tasks.includes(p.id));}
 petTypes=['dog','cat','bird','small','fish','reptile','other'];
 petTypeLabel(c:any){
  if(c?.pets!=='yes')return '';
  const types=Array.isArray(c.pet_types)?c.pet_types:c.pet_type==='dog_cat'?['dog','cat']:c.pet_type?[c.pet_type]:[];
  return [...new Set(types)].filter((v:any)=>[...this.petTypes,'multiple','dog_cat'].includes(v)).map(v=>this.t('pet_'+v)).join(', ');
 }
 togglePet(pet:string){if(!this.petTypes.includes(pet))return;const c=this.draft.home_context;c.pet_types=c.pet_types.includes(pet)?c.pet_types.filter((v:string)=>v!==pet):[...c.pet_types,pet];this.bookingPriceChanged();}
 setAccessMethod(value:string){this.draft.access.method=value;if(['accessRequired','accessNotesRequired'].includes(this.error()))this.error.set('');this.bookingPriceChanged();}
 clearAccessNotesError(value:string){if(value.trim()&&this.error()==='accessNotesRequired')this.error.set('');}
 setHomePets(value:string){this.draft.home_context.pets=value;if(['homePetsRequired','homePetTypeRequired'].includes(this.error()))this.error.set('');if(value==='no'){this.draft.home_context.pet_type='';this.draft.home_context.pet_types=[];this.draft.home_context.notes='';}this.bookingPriceChanged();}
 homeContextLines(){const c=this.draft.home_context;return [...(this.homeVisit()&&c.pets?[this.t('homePetsShort')+': '+this.t(c.pets==='yes'?'homeYes':'homeNo')+(this.petTypeLabel(c)?' · '+this.petTypeLabel(c):'')+(c.pets==='yes'&&c.notes?' · '+c.notes:'')]:[]),...(this.needsTextileEquipment()?[this.t('homeEquipmentHelp')]:[])];}
 taskNeedsNote(id:string){return id==='other'||(this.draft.service==='custom'&&bookingPricing.open_custom.includes(id));}
 needsHours(task:any){return needsBookedHours(this.draft.service,task,this.taskPick(task.id));}
 taskEstimate(){this.bookingPriceRevision();return estimateTasks(this.bookingTaskPlan,this.draft.task_picks,this.draft.service);}

 originalVisual(task:any){return originalTask(this.draft.service,task);}
 visualSize(task:any){return this.originalVisual(task)&&!!(visualKinds as any)[this.draft.service]?.[task.id];}
 sizeKind(task:any){return (visualKinds as any)[this.draft.service]?.[task.id]||'room';}
 sizeSelectionTitle(task:any,size:string){return (sizeLabels as any)[this.sizeKind(task)]?.[this.lang()]?.[size]||this.t(({small:'sizeSmall',medium:'sizeMedium',large:'sizeLarge',xl:'sizeXL',unknown:'sizeUnsure',exact:'sizeExact'} as any)[size]);}
 chooseSize(task:any,pick:any,size:string){const preset=(propertySizePresets as any)[this.sizeKind(task)]?.[size];if(this.isProperty(task.id)&&preset)pick.property_counts={...preset};pick.size_hint=size;pick.quantity_unknown=false;if(size==='xl'||size==='unknown'){pick.quantity_unknown=task.unit==='m2';}if(size==='small'||size==='medium'||size==='large'){pick.complexity=size==='large'&&task.unit!=='m2'?'complex':'standard';if(task.unit==='m2')pick.quantity=((visualAssets as any)[this.sizeKind(task)]?.area||[10,20,30])[['small','medium','large'].indexOf(size)];}if(size==='exact')pick.exact_area=null;if(this.needsHours(task)){pick.quantity=1;pick.booked_hours=null;}}
 applyExactRoom(task:any,pick:any){const area=Number(pick.exact_area);if(area>0&&area<=1000){pick.size_hint='exact';pick.complexity=area>20?'complex':'standard';}}
 areaSize(pick:any){const n=Math.ceil(Number(pick.length)*Number(pick.width));return Number(pick.length)>0&&Number(pick.width)>0&&Number.isFinite(n)&&n>=1&&n<=1000?n:0;}
 useArea(pick:any){const n=this.areaSize(pick);if(n){pick.quantity=n;pick.quantity_unknown=false;pick.size_hint='exact';}}

 taskTitle(task:any){return task.names[this.lang()]||task.names.en;}
 taskSelectionLines(){return this.draft.task_picks.map((p:any)=>{const t=this.bookingTaskPlan.tasks.find((t:any)=>t.id===p.id);return (t&&this.needsHours(t)?p.booked_hours+' '+this.t('hour')+' · '+this.taskTitle(t):'') || (p.quantity_unknown?this.t('areaPending'):p.quantity)+' '+(t?this.cleaningCopy(t,'quantity')||this.t('taskUnit_'+t.unit):this.t('taskUnit_each'))+' · '+(t?this.taskTitle(t):p.id)+(p.size_hint?' · '+this.sizeSelectionTitle(t,p.size_hint):'')+(p.apartment_ref?' · '+this.t(({studio:'apartmentStudio',one:'apartmentOne',two:'apartmentTwo',three:'apartmentThree',other:'apartmentOther'} as any)[p.apartment_ref]):'')+(this.isProperty(p.id)?' · '+this.t('propertyLevelsShort')+': '+(p.property_levels||this.t('sizeUnsure'))+' · '+this.propertyCountText(p):' · '+this.t(p.complexity==='complex'?'taskComplex':'taskStandard'));});}
 book(service:string){
  if(!this.accepting210()){this.close();this.error.set('bookingClosed210');return;}
  if(!this.catalogUpcoming(service)||this.data().disabledServices?.includes(service)){this.close();this.go('services');this.error.set('uxUnavailable');return;}
  if(!this.data().user){this.open({type:'auth',returnService:service});return;}
  const catalog=this.data().catalogue?.find((c:any)=>c.id===service);this.redeem210=false;this.bookingTaskPlan=structuredClone(taskPlan(service,catalog?.details));this.requirementsValid.set(false);this.draft.service_answers={};this.draft.catalog_answers={};this.draft.task_picks=[];this.draft.access={method:'',notes:''};this.draft.home_context={pets:'',pet_type:'',pet_types:[],notes:''};this.draft.task_version=catalog?.version??0;this.draft.text='';this.draft.photos=[];const postal=this.postcode||this.draft.postcode||this.profile.area||'';const draftMatches=!!postal&&postal===this.draft.postcode;const profileMatches=!!postal&&postal===this.profile.area;const selectedCity=this.postcode===postal?this.searchCity:'';const city=selectedCity||(draftMatches?this.draft.city:'')||(profileMatches?this.profile.city:'')||'';const draftAddressMatches=draftMatches&&(!selectedCity||!this.draft.city||selectedCity===this.draft.city);const profileAddressMatches=profileMatches&&(!selectedCity||!this.profile.city||selectedCity===this.profile.city);this.draft={...this.draft,cancellation_accepted:false,allow_completion_photos:false,booking_day:this.todaySwiss(),date:'',service,cleaning_frequency:this.defaultFrequency(service),preferred_provider:'',postcode:postal,address:(draftAddressMatches?this.draft.address:'')||(profileAddressMatches?this.profile.address:'')||'',city,phone:this.draft.phone||this.profile.phone||''};this.draft.hours=1;this.routeWaitKey='';this.requestKey=crypto.randomUUID();this.step.set(0);this.selectDay(this.todaySwiss(),true);this.open({type:'booking'});}
 setSearchPlace(value:{postcode:string,city:string}){this.postcode=value.postcode;this.searchCity=value.city;}
 selectedPreferredName(){return this.preferredProviders().find((p:any)=>p.id===this.draft.preferred_provider)?.name||'';}
 preferredProviders(){const seen=new Set<string>();return this.customerBookings().filter((b:any)=>b.status==='completed'&&b.provider&&b.counterpart&&!seen.has(b.provider)&&!!seen.add(b.provider)).map((b:any)=>({id:b.provider,name:b.counterpart.name,avatar:b.counterpart.avatar||null,verified:b.provider_verified===true}));}
 bookingStep(target:number){if(this.busy()||this.bookingSubmitting())return;this.error.set('');this.draft.cancellation_accepted=false;this.step.set(target);this.scrollBookingTop();}
 scrollBookingTop(){requestAnimationFrame(()=>{const dialog=this.dialog?.nativeElement;dialog?.scrollTo({top:0,behavior:'instant'});const content=dialog?.querySelector('.dialog-content') as HTMLElement|null;content?.scrollTo({top:0});const heading=dialog?.querySelector('h2') as HTMLElement|null;heading?.setAttribute('tabindex','-1');heading?.focus({preventScroll:true});});}
 catalogText=catalog210Text;
 catalogCopy(){return catalog210Copy(this.lang());}
 catalogSeason(){return catalog210Season(this.draft.service,this.lang());}
 catalogUpcoming(service:string){return catalog210Upcoming(service,this.todaySwiss());}
 catalogDay(day:string){return catalog210Day(this.draft.service,day);}
 catalogQuestions(){return catalog210Questions(catalog210Config(this.draft.service),this.draft.task_picks,this.lang());}
 catalogAnswer(q:any){const entry=this.draft.catalog_answers?.[q.index];return entry?.question===q.question?entry.value:'';}
 answerCatalog(q:any,value:string){
  this.draft.catalog_answers??={};
  this.draft.catalog_answers[q.index]={question:q.question,value};
  this.draft.cancellation_accepted=false;
  if(this.error()==='serviceRequirementsRequired')this.error.set('');
 }
 async submitBooking(){
  const catalogAnswers=catalog210Responses(catalog210Config(this.draft.service),this.draft.task_picks,this.lang(),this.draft.catalog_answers);
  if(this.step()>=1&&!catalogAnswers){this.error.set('serviceRequirementsRequired');this.step.set(1);this.scrollBookingTop();return;}
  if(this.step()>=1&&!this.catalogDay(this.draft.booking_day)){this.showInvalidSchedule();return;}
 if(this.step()>=1&&!this.requirementsValid()){this.error.set('serviceRequirementsRequired');this.step.set(1);this.scrollBookingTop();return;}if(!this.availableFrequencies(this.draft.service).includes(this.draft.cleaning_frequency)){this.error.set('frequencyUnavailable');this.step.set(1);return;}const estimate=this.taskEstimate();if(!estimate.valid){this.error.set(estimate.hours>8?'pricedTooLong':'pricedHoursRequired');this.step.set(0);this.scrollBookingTop();return;}if(this.draft.task_picks.some((p:any)=>this.taskNeedsNote(p.id))&&!this.draft.text.trim()){this.error.set('taskOtherHelp');this.step.set(0);this.scrollBookingTop();return;}if(this.step()>=1&&this.homeVisit()&&!['yes','no'].includes(this.draft.home_context.pets)){this.error.set('homePetsRequired');this.step.set(1);this.scrollBookingTop();return;}if(this.step()>=1&&this.homeVisit()&&this.draft.home_context.pets==='yes'&&!this.draft.home_context.pet_types?.length){this.error.set('homePetTypeRequired');this.step.set(1);this.scrollBookingTop();return;}if(this.step()>=1){const a=this.bookingAccess();if(!['customer','someone','keybox','outside','other'].includes(a.method)){this.error.set('accessRequired');this.step.set(1);return;}if(['someone','keybox','other'].includes(a.method)&&!a.notes.trim()){this.error.set('accessNotesRequired');this.step.set(1);return;}if(!this.contactTel(this.draft.phone)){this.error.set('contactPhoneInvalid');this.step.set(1);requestAnimationFrame(()=>{const phone=this.dialog?.nativeElement.querySelector<HTMLInputElement>('[name=phone]');phone?.scrollIntoView({block:'center',behavior:'instant'});phone?.focus({preventScroll:true});});return;}}this.draft.hours=estimate.hours;
 if(!estimate.quote&&!this.durationRule210(estimate.hours).ok){this.error.set('durationHelp210');this.step.set(0);this.scrollBookingTop();return;}
 if(this.step()===0&&this.routeDate210().active&&this.routeDate210().unavailable(this.draft.time_slot,this.draft.exact_time))this.selectDay(this.draft.booking_day,true);
 if(this.step()>=1&&this.areaClosed210()){this.error.set('zoneClosed210');this.step.set(1);this.scrollBookingTop();return;}
 if(this.step()>=1&&this.routeDate210().active&&this.routeDate210().unavailable(this.draft.time_slot,this.draft.exact_time)){this.showInvalidSchedule();this.error.set('windowClosed210');return;}
 if(this.step()<2){if(this.step()===1){const schedule=draftSchedule(this.draft);if(!Number.isFinite(schedule.date.getTime())||schedule.date.getTime()<=Date.now()){this.showInvalidSchedule();return;}this.draft.date=schedule.date.toISOString();this.reviewPriceTime210=Math.floor(Date.now()/1000);this.reviewPriceSummary210=JSON.stringify(this.draftVisitPrice210());}this.error.set('');this.step.update(v=>v+1);this.scrollBookingTop();return;}if(new Date(this.draft.date).getTime()<=Date.now()){this.showInvalidSchedule();return;}if(this.draft.cancellation_accepted!==true){this.error.set('cancelPolicyRequired');return;}const priceReview=this.draftVisitPrice210();
 if(this.reviewPriceSummary210!==JSON.stringify(priceReview)){
  this.reviewPriceSummary210=JSON.stringify(priceReview);this.draft.cancellation_accepted=false;this.error.set('conflict');this.scrollBookingTop();return;
 }
 this.bookingSubmitting.set(true);try{const r=await this.api({op:'create',service:this.draft.service,requestKey:this.requestKey,rulesVersion:this.data().rulesVersion,details:{...this.draft,access:this.bookingAccess(),routing_preview:this.routingPolicy(),catalog_answers:catalogAnswers,price_review210:priceReview,expected_pickup_cents:this.draftPickupCents(),expected_supply_cents:this.draftSupplies().cents,subscription_discount_preview:this.data().subscriptionDiscount,oneoff_discount_preview:this.data().oneOffDiscount,campaign_preview:this.campaignPreview210(),spend_points:this.redeem210,language:this.lang(),hours:Number(this.draft.hours),date:new Date(this.draft.date).toISOString()}});if(r){this.draft.text='';this.draft.photos=[];const created=[...this.data().bookings,...(this.data().paymentDrafts||[])].find((b:any)=>b.id===r.id);if(!created?.details?.submission_draft)this.go('bookings');this.open({type:this.canAutoMonthly(created)?'monthly':this.paymentBeforeDispatch(created)?'booking-payment':'detail',id:r.id});}}finally{this.bookingSubmitting.set(false);if(this.error()==='conflict'){this.draft.cancellation_accepted=false;await this.refresh();this.reviewPriceTime210=Math.floor(Date.now()/1000);this.reviewPriceSummary210=JSON.stringify(this.draftVisitPrice210());this.scrollBookingTop();}}}
 notify(key:string){this.toast.set(key);clearTimeout(this.toastTimer);this.toastTimer=setTimeout(()=>this.toast.set(''),6500);}
 async action(op:string,id:string,extra:any={}){
 if(['start','complete'].includes(op)&&this.selected()?.id===id&&pinStage210(this.selected())){
  if(!/^\d{6}$/.test(this.workPin)){this.error.set('pinMismatch210');return null;}
  extra={...extra,work_pin:this.workPin};
 }
 const r=await this.api({op,id,...extra});if(r){
  if(op==='start'||op==='complete'){
   this.clearWorkPin();
   // A committed action can be followed by a failed read. Only apply a
   // newer transition for the same booking.
   const current=this.selected(),change=r.transition;
   if(change&&current?.id===id&&change.id===id&&change.version>Number(current.version)){
    this.patchVisit(current,{status:change.status,version:change.version,action_pin:null});
   }
  }
  this.notify(r.schedule_warning?'workTimingConflict':actionFeedback(op,extra));if(op==='confirm'){this.open({type:'review',id});}if(op==='acceptQuote'&&this.paymentBeforeDispatch(this.selected()))this.open({type:'booking-payment',id});}return r;}
 legacyEvidence(b:any){return (b.details?.completion_photos||[]).filter((p:any)=>p.task_index===undefined||p.task_index===null);}
 photosAuthorized(b:any){return b?.details?.completion_photo_consent?.accepted===true;}
 async setPhotoConsent(b:any,event:Event){const input=event.target as HTMLInputElement;await this.api({op:'photoConsent',id:b.id,accepted:input.checked});input.checked=this.photosAuthorized(this.selected());}
 async uploadEvidence(e:Event,b:any,before=false){
 if(!this.photosAuthorized(b)){this.error.set('evidenceNotAuthorized');return;}
 const input=e.target as HTMLInputElement;if(this.busy()||!input.files)return;
 this.busy.set(true);this.error.set('');
 try{for(const file of Array.from(input.files).slice(0,Math.max(0,4-(b.details.completion_photos||[]).length))){
  const photo=await preparePhoto(file,'service');const body=new FormData();body.append('file',photo);body.append('evidenceBooking',b.id);if(before)body.append('before','1');
  const response=await fetch('/api/platform',{method:'POST',headers:{'X-CSRF-Token':this.data().csrf||''},body});const result=await response.json();if(!response.ok)throw Error(result.error||'fileError');
 }}catch(e:any){this.error.set(['evidenceLimit','evidenceNotAuthorized','forbidden'].includes(e.message)?e.message:'fileError');}
 finally{await this.refresh();this.busy.set(false);input.value='';}
 }
 async upload(e:Event){const input=e.target as HTMLInputElement;if(!input.files||this.busy())return;this.busy.set(true);this.error.set('');this.uploadedPhotoKB.set(0);try{for(const file of Array.from(input.files).slice(0,Math.max(0,4-this.draft.photos.length))){this.uploadStatus.set('processingPhoto');const photo=await preparePhoto(file,'service');this.uploadStatus.set('uploadingPhoto');const body=new FormData();body.append('file',photo);const r=await fetch('/api/platform',{method:'POST',headers:{'X-CSRF-Token':this.data().csrf||''},body});const d=await r.json();if(!r.ok)throw Error(d.error||'fileError');this.draft.photos.push(d.id);this.uploadedPhotoKB.update(total=>total+Math.ceil(photo.size/1024));}}catch(error:any){this.error.set(['imageTooLarge','imageFormatError','imageProcessingError'].includes(error.message)?error.message:'fileError');}finally{this.uploadStatus.set('');this.busy.set(false);input.value='';}}
 removePhoto(id:string){this.draft.photos=this.draft.photos.filter((v:string)=>v!==id);}
 toggleService(id:string){this.profile.services=this.profile.services.includes(id)?this.profile.services.filter((v:string)=>v!==id):[...this.profile.services,id];}
 toggleDay(day:number){this.profile.days=this.profile.days.includes(day)?this.profile.days.filter((v:number)=>v!==day):[...this.profile.days,day];}
 weekday(n:number){return new Intl.DateTimeFormat(this.lang(),{weekday:'short'}).format(new Date(2026,0,4+n));}
 setAddress(value:{address:string,postcode:string,city:string},target:string){if(target==='profile')this.profile={...this.profile,address:value.address,area:value.postcode,city:value.city};else this.draft={...this.draft,...value};}
 async saveProfile(){
   const profile={...this.profile,language:this.lang()};
   if(!profile.provider)delete profile.hasOwnCar;
   if(await this.api({op:'profile',profile})){
     if(!profile.provider)delete this.profile.hasOwnCar;
     this.notify('noticeProfile');
   }
 }
 join(){if(!this.data().user){this.open({type:'auth',join:true});return;}this.profile.provider=true;this.role.set('provider');this.go('account');}
 support(kind='ticket'){if(!this.data().user){this.open({type:'auth',supportKind:kind});return;}this.open({type:'support',kind});if(kind==='business')this.businessContact={company:'',person:this.data().user?.name||this.profile.name||'',email:this.data().user?.email||'',phone:this.profile.phone||''};}
 async submitForm(){const m=this.modal();if(m.type==='review'&&(!Number.isInteger(this.formRating)||this.formRating<1||this.formRating>5)){this.error.set('chooseReviewStars');return;}const payload:any={op:m.type,id:m.id,text:this.formText};if(m.type==='support'){payload.op=m.kind||'ticket';payload.booking=m.id;if(payload.op==='business')payload.contact={...this.businessContact};}if(m.type==='review'){payload.rating=Number(this.formRating);payload.public=this.reviewPublic;payload.publicName=this.reviewPublic;}if(m.type==='extra')payload.amount=Number(this.formAmount);if(m.type==='reschedule')payload.date=new Date(this.formDate).toISOString();if(await this.api(payload)){if(m.id)this.open({type:'detail',id:m.id});else this.close();this.notify(payload.op==='business'?'businessSent':actionFeedback(payload.op,payload));}}
 async sendMessage(){if(await this.action('message',this.modal().id,{text:this.message}))this.message='';}
 paymentState(b:any){return bookingPaymentState(b);}
 paymentBrand(s:any){if(s.method==='gift')return this.t('gifts')+(s.card_amount?' + '+this.t('securePaymentCard')+' / TWINT':'');return ({visa:'Visa',mastercard:'Mastercard',amex:'American Express',diners:'Diners Club',discover:'Discover',jcb:'JCB',unionpay:'UnionPay',eftpos_au:'EFTPOS'} as Record<string,string>)[s.brand]||this.t(s.method==='twint'?'payMethodTwint':s.method==='card'||s.method==='card_present'?'securePaymentCard':'payMethodOther');}
 paymentAmount(amount:number,currency:string){const code=/^[a-z]{3}$/i.test(currency||'')?currency.toUpperCase():'CHF';return code==='CHF'?chfCents(amount,this.lang()):new Intl.NumberFormat(this.lang()+'-CH',{style:'currency',currency:code}).format(amount/100);}
 paymentReceipt(s:any){try{const url=new URL(s?.receipt_url);return url.protocol==='https:'&&(url.hostname==='stripe.com'||url.hostname.endsWith('.stripe.com'))?url.href:'';}catch{return '';}}
 customerPaymentView(){return customerPaymentView(this.selected(),this.data().user?.id,this.route(),this.role(),!!this.modal()?.adminBooking);}
 canStartPayment(b:any){return canStartBookingPayment(b);}
 async chooseCash(){const b=this.selected();if(this.busy()||!this.customerPaymentView()||!b?.canSelectCash)return;this.busy.set(true);this.error.set('');try{const r=await fetch('/api/features',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.data().csrf||''},body:JSON.stringify({op:'cashSelect',id:b.id})});const d=await r.json();if(!r.ok)throw Error(d.error||'serverError');await this.refresh();}catch(e:any){this.error.set(e.message||'serverError');}finally{this.busy.set(false);}}
 async payCancellation(b:any){if(this.busy()||!this.isCustomer()||b.status!=='cancelled'||!b.cancellationPreview?.can_pay||b.cancellationPreview?.payment_review||b.cancellationPreview?.package)return;this.checkoutBooking.set(b.id);}
 async pay(method:string='dynamic'){const b=this.selected();if(b?.status==='cancelled')return;if(!this.customerPaymentView()||!b||b.details?.payment_policy==='cash'||!['unpaid','unconfigured','pending','creating'].includes(this.paymentState(b)))return;this.checkoutBooking.set(b.id);}
 async confirmCancel(){const b=this.selected();if(!b)return;const q=b.cancellationPreview;const extra=q?{version:Number(b.version),expectedFee:q.fee_cents,confirmed:true}:{};if(await this.action('cancel',b.id,extra))this.open({type:'detail',id:b.id});}
 private printPreviousTitle:string|null=null;
 restorePrintTitle(){if(this.printPreviousTitle!==null){document.title=this.printPreviousTitle;this.printPreviousTitle=null;}}
 receiptFilename(b:any){const ref=String(b.id||'booking').replace(/[^a-zA-Z0-9_-]/g,'').slice(0,64)||'booking';const date=new Date(b.date);let stamp='';if(!isNaN(date.getTime())){const parts=new Intl.DateTimeFormat('en',{timeZone:'Europe/Zurich',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(date);const part=(k:string)=>parts.find(p=>p.type===k)?.value||'';stamp='_'+part('year')+'-'+part('month')+'-'+part('day');}return 'FavoraGo_Buchungsbeleg_'+ref+stamp;}
 print(){const b=this.selected();if(this.modal()?.type!=='receipt'||!b)return;if(this.printPreviousTitle===null)this.printPreviousTitle=document.title;document.title=this.receiptFilename(b);window.print();}
isCustomer(){return this.selected()?.customer===this.data().user?.id;}isProvider(){return this.selected()?.provider===this.data().user?.id;}
 canCancel(){const b=this.selected();if(this.custody(b))return false;if(b?.cancellationPreview?.policy)return !b.monthlyEnrollment&&['pending','offered','confirmed','onway','quote_pending','quote_sent','subscription_pending'].includes(b.status);return !this.selected()?.paymentLocked&&!this.selected()?.details?.recurring_invoice&&['pending','offered','confirmed','quote_pending','quote_sent','subscription_pending'].includes(this.selected()?.status);}
 switchRole(role:string){if(this.busy()||!['customer','provider'].includes(role))return;this.close();this.agendaView=true;this.pendingPaymentsView=false;this.role.set(role);this.filter='all';this.jobTab='mine';this.go(role==='customer'?'bookings':this.data().profile?.provider?'jobs':'account');}
 readonly publicInfo219=computed(()=>['services','how','partner','business','about'].includes(this.route()));
 readonly publicHeader219=computed(()=>this.publicInfo219()||['home','help','gifts','privacy','terms'].includes(this.route()));
 space212(){return this.dashboard()&&!!this.data().user&&this.route()!=='admin';}
 adminView211(){return this.route()==='admin'&&!!this.data().admin;}
 dashboard(){return ['bookings','jobs','account','earnings','notifications','admin','wallet','damage','referrals'].includes(this.route());}
}
