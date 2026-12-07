import feedbackLabels from './feedback-i18n.json';
import {actionFeedback} from './action-feedback';
import embeddedLabels from './embedded-i18n.json';
import {StripeEmbedded} from './stripe-embedded';
import helpLabels from './help-i18n.json';
import helpTopics from './help-topics.json';
import {helpMatches,helpTicketRows,ticketActivity} from './help-center';
import {downloadPaymentDocument} from './payment-documents';
import {Component,signal,computed,OnDestroy,ElementRef,ViewChild} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {serviceTasks,serviceSearchScore} from './service-search';
import {bookingWindows,draftSchedule,bookingTimeLabel} from './booking-time';
import {preparePhoto} from './image-upload';
import {bookingPaymentState,customerPaymentView,canStartBookingPayment} from './payment-view';
import {Icon,Logo} from './icon';
import {Features} from './features';
import {Address} from './address';
import featureLabels from './features-i18n.json';
import {AdminComponent} from './admin';
import translations from './translations.json';
type Lang='de'|'en'|'it'|'fr'|'es';
@Component({selector:'fg-app',imports:[StripeEmbedded,FormsModule,Icon,Logo,AdminComponent,Features,Address],templateUrl:'./app.html'})
export class App implements OnDestroy{
 announcementPaused=signal(false);
 checkoutBooking=signal('');bookingSubmitting=signal(false);
 fetchCheckoutSession=async()=>{const r=await fetch('/api/platform',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.data().csrf||''},body:JSON.stringify({op:'checkout',id:this.checkoutBooking(),method:'dynamic',lang:this.lang()})});const d=await r.json();if(!r.ok)throw Error(d.error||'embeddedUnavailable');await this.refresh();return d;};
 async checkoutUpdated(){await this.refresh();}
 reviewPublic=false;reviewsExpanded=false;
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
  if(document.hidden||this.route()!=='home'||this.search||this.searchFocused||this.announcementPaused()){schedule(250);return;}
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
 helpQuestions(){return helpTopics.filter(q=>(this.helpCategory==='all'||q.category===this.helpCategory)&&helpMatches(this.helpSearch,this.t('helpQ_'+q.id),this.t('helpA_'+q.id)));}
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
 lang=signal<Lang>('de');route=signal('home');data=signal<any>({user:null,profile:null,bookings:[],jobs:[],notifications:[],tickets:[]});loading=signal(true);busy=signal(false);error=signal('');toast=signal('');modal=signal<any>(null);role=signal('customer');menu=signal(false);step=signal(0);register=signal(false);signupStep=signal(0);signupRole='customer';connected=signal(false);
 languages=[{id:'de',name:'Deutsch'},{id:'en',name:'English'},{id:'it',name:'Italiano'},{id:'fr',name:'Français'},{id:'es',name:'Español'}];
 services=[{id:'cleaning',rate:45},{id:'assembly',rate:55},{id:'shopping',rate:35},{id:'garden',rate:49},{id:'pets',rate:29},{id:'digital',rate:59},{id:'admin',rate:45},{id:'companionship',rate:35},{id:'custom',rate:0}];
 cashCompletionId='';
 async completeService(b:any){if(b.details?.payment_policy==='cash'&&this.cashCompletionId!==b.id){this.cashCompletionId=b.id;return;}if(await this.action('complete',b.id))this.cashCompletionId='';}
 search='';postcode='';searchCity='';filter='all';jobTab='pending';requestKey='';authFields={name:'',email:'',password:'',phone:''};formText='';formDate='';formAmount=1;formRating=0;message='';
 timeSlots=['morning','midday','afternoon','exact'];
 draft:any={booking_day:this.todaySwiss(),time_slot:'morning',exact_time:'09:00',service:'cleaning',text:'',hours:2,address:'',postcode:'',city:'',phone:'',date:'',photos:[]};profile:any={name:'',phone:'',address:'',area:'',provider:false,available:true,services:[],days:[1,2,3,4,5],bio:'',notifications:true};
 selected=computed(()=>this.modal()?.adminBooking||this.data().bookings.find((b:any)=>b.id===this.modal()?.id)||this.data().jobs.find((b:any)=>b.id===this.modal()?.id));
 unread=computed(()=>this.data().notifications.filter((n:any)=>!Number(n.seen)).length);
 customerBookings=computed(()=>this.data().bookings.filter((b:any)=>b.customer===this.data().user?.id));providerBookings=computed(()=>this.data().bookings.filter((b:any)=>b.provider===this.data().user?.id));
 timer:ReturnType<typeof setInterval>;toastTimer?:ReturnType<typeof setTimeout>;
 hash=()=>{const r=location.hash.slice(1).split('?')[0]||'home';this.route.set(['home','services','how','partner','bookings','jobs','account','earnings','notifications','help','about','business','privacy','terms','admin','wallet','security'].includes(r)?r:'home');this.menu.set(false);this.error.set('');window.scrollTo(0,0);};
 constructor(){let l:Lang='de';try{const saved=localStorage.getItem('favorago-language');const detected=(navigator.languages||[navigator.language]).map(v=>v.split('-')[0].toLowerCase()).find(v=>this.languages.some(x=>x.id===v));l=(this.languages.some(x=>x.id===saved)?saved:detected||'de') as Lang;}catch{}this.changeLang(l);this.hash();this.animateSearchExample();window.addEventListener('hashchange',this.hash);this.refresh(true);this.timer=setInterval(()=>{if(document.visibilityState==='visible')this.refresh();},30000);}
 ngOnDestroy(){clearTimeout(this.searchExampleTimer);this.restorePrintTitle();clearInterval(this.timer);clearTimeout(this.toastTimer);window.removeEventListener('hashchange',this.hash);}
 t(k:string){if((feedbackLabels as any)[this.lang()]?.[k])return (feedbackLabels as any)[this.lang()][k];if((embeddedLabels as any)[this.lang()]?.[k])return (embeddedLabels as any)[this.lang()][k];if((helpLabels as any)[this.lang()]?.[k])return (helpLabels as any)[this.lang()][k];const isDesc=k.endsWith('Desc');const id=isDesc?k.slice(0,-4):k;const service=this.data().catalogue?.find((s:any)=>s.id===id);const custom=service?.details?.[isDesc?'descriptions':'names']?.[this.lang()];if(custom)return custom;if((featureLabels as any)[this.lang()]?.[k])return (featureLabels as any)[this.lang()][k];if(k==='authText')k='emailAuthText';if(k==='paymentNote'&&this.data().paymentsEnabled)k='paymentReady';return (translations[this.lang()] as Record<string,string>)[k]||k;}
 changeLang(v:string){if(!this.languages.some(l=>l.id===v))return;this.lang.set(v as Lang);document.documentElement.lang=v;document.title='FavoraGo · '+this.t('localHelp');try{localStorage.setItem('favorago-language',v);}catch{}}
 money(v:number){return new Intl.NumberFormat(this.lang()+'-CH',{style:'currency',currency:'CHF',maximumFractionDigits:2}).format(v||0);}
 bookingTime(b:any){return bookingTimeLabel(b,this.lang(),k=>this.t(k));}
 draftTime(){return this.bookingTime(draftSchedule(this.draft));}
 slotRange(slot:string){return (bookingWindows as Record<string,string[]>)[slot]?.join('–')||this.t('chooseExactTime');}
 bookingDayChoices(){const today=this.todaySwiss();return Array.from({length:7},(_,index)=>{const date=new Date(today+'T12:00:00Z');date.setUTCDate(date.getUTCDate()+index);return {value:date.toISOString().slice(0,10),day:new Intl.DateTimeFormat(this.lang(),{weekday:'short',timeZone:'UTC'}).format(date),number:date.getUTCDate(),label:new Intl.DateTimeFormat(this.lang(),{dateStyle:'full',timeZone:'UTC'}).format(date)};});}
 todaySwiss(){return new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Zurich',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());}
 date(v:string|number){const d=new Date(v);return isNaN(d.getTime())?'—':new Intl.DateTimeFormat(this.lang()+'-CH',{dateStyle:'medium',timeStyle:'short',timeZone:'Europe/Zurich'}).format(d);}
 rate(id:string){return this.data().rates?.[id]??this.services.find(s=>s.id===id)?.rate??0;}
 categoryPitch(id:string){return (translations[this.lang()] as Record<string,string>)[id+'Pitch']||this.t(id+'Desc');}
 taskExamples(id:string){return serviceTasks(id,this.lang());}
 filteredServices(){return this.services.filter(s=>!(this.data().disabledServices||[]).includes(s.id)).map(s=>{const entry=this.data().catalogue?.find((c:any)=>c.id===s.id);return {service:s,score:serviceSearchScore(this.search,s.id,[this.t(s.id),this.t(s.id+'Desc'),...this.languages.flatMap(l=>[(translations as any)[l.id]?.[s.id]||'',(translations as any)[l.id]?.[s.id+'Desc']||'']),...Object.values(entry?.details?.names||{}),...Object.values(entry?.details?.descriptions||{})])};}).filter(s=>s.score>0).sort((a,b)=>b.score-a.score).map(s=>s.service);}

 visibleBookings(){return this.customerBookings().filter((b:any)=>this.filter==='all'||b.status===this.filter||(this.filter==='pending'&&['offered','quote_pending','quote_sent'].includes(b.status)));}
 visibleJobs(){return this.jobTab==='mine'?this.providerBookings():this.data().jobs.filter((b:any)=>b.status===this.jobTab);}
 receivedReviews(){return this.providerBookings().filter((b:any)=>b.status==='completed'&&Number(b.details?.review?.rating)>=1&&Number(b.details?.review?.rating)<=5).sort((a:any,b:any)=>Number(b.details.review.created||0)-Number(a.details.review.created||0));}
 receivedReviewAverage(){const reviews=this.receivedReviews();return reviews.length?reviews.reduce((total:number,b:any)=>total+Number(b.details.review.rating),0)/reviews.length:0;}
 completed(){return this.providerBookings().filter((b:any)=>b.status==='completed');}total(){return this.completed().reduce((sum:number,b:any)=>sum+(b.details.estimate||0),0);}
 go(r:string){location.hash=r;this.hash();}
 async refresh(profile=false){try{const r=await fetch('/api/platform');if(!r.ok)throw Error('serverError');const d=await r.json();if(!Array.isArray(d.bookings))throw Error('serverError');this.data.set(d);const cb=d.bookings.find((b:any)=>b.id===this.checkoutBooking());if(cb&&!['unpaid','unconfigured','pending','creating'].includes(this.paymentState(cb)))this.checkoutBooking.set('');if(d.catalogue?.length)this.services=d.catalogue.map((s:any)=>({id:s.id,rate:s.details.rate}));this.connected.set(true);if(profile)this.profile=d.profile?{...d.profile}:{...this.profile,name:d.user?.name||''};}catch{this.connected.set(false);}finally{this.loading.set(false);}}
 async api(payload:any){if(this.busy())return null;this.toast.set('');this.busy.set(true);this.error.set('');try{const r=await fetch('/api/platform',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.data().csrf||''},body:JSON.stringify(payload)});if(!r.headers.get('content-type')?.includes('json'))throw Error('serverError');const d=await r.json();if(!r.ok)throw Error(d.error||'serverError');await this.refresh();return d;}catch(e:any){const k=e.message;this.error.set(((translations.en as Record<string,string>)[k]||(featureLabels.en as Record<string,string>)[k])?k:'serverError');return null;}finally{this.busy.set(false);}}
 open(m:any){this.toast.set('');this.checkoutBooking.set('');this.documentError.set('');this.documentSuccess.set(false);this.restorePrintTitle();if(m.type==='auth'){this.register.set(false);this.signupStep.set(0);this.authFields.phone='';}this.error.set('');this.modal.set(m);this.formText='';this.formDate='';this.formRating=0;this.reviewPublic=false;this.formAmount=1;this.message='';this.dialog?.nativeElement.showModal();}close(){if(this.busy())return;this.checkoutBooking.set('');this.restorePrintTitle();this.dialog?.nativeElement.close();this.modal.set(null);this.error.set('');}backdrop(e:MouseEvent){if(e.target===this.dialog?.nativeElement)this.close();}
 switchAuth(){this.register.set(!this.register());this.signupStep.set(0);this.authFields.phone='';this.error.set('');}
 auth(){if(this.data().user)return true;this.open({type:'auth'});return false;}
 async login(){if(this.register()&&this.signupStep()===0){this.signupStep.set(1);this.error.set('');return;}const r=await this.api({op:this.register()?'register':'login',...this.authFields,role:this.signupRole,language:this.lang()});if(r){this.authFields.password='';await this.refresh(true);this.close();const provider=!!this.data().profile?.provider;this.role.set(provider?'provider':'customer');if(this.register()){this.go('account');}else{this.filter='all';this.jobTab='mine';this.go(provider?'jobs':'bookings');}}}
 async logout(){if(await this.api({op:'logout'})){this.profile={name:'',area:'',phone:'',address:'',services:[],days:[1,2,3,4,5],provider:false,available:true};this.go('home');}}
 book(service:string){const postal=this.postcode||this.draft.postcode||this.profile.area||'';const draftMatches=!!postal&&postal===this.draft.postcode;const profileMatches=!!postal&&postal===this.profile.area;const selectedCity=this.postcode===postal?this.searchCity:'';const city=selectedCity||(draftMatches?this.draft.city:'')||(profileMatches?this.profile.city:'')||'';const draftAddressMatches=draftMatches&&(!selectedCity||!this.draft.city||selectedCity===this.draft.city);const profileAddressMatches=profileMatches&&(!selectedCity||!this.profile.city||selectedCity===this.profile.city);this.draft={...this.draft,booking_day:this.todaySwiss(),date:'',service,preferred_provider:this.customerBookings().find((b:any)=>b.service===service)?.details?.preferred_provider||'',postcode:postal,address:(draftAddressMatches?this.draft.address:'')||(profileAddressMatches?this.profile.address:'')||'',city,phone:this.draft.phone||this.profile.phone||''};this.requestKey=crypto.randomUUID();this.step.set(0);if(this.auth())this.open({type:'booking'});}
 setSearchPlace(value:{postcode:string,city:string}){this.postcode=value.postcode;this.searchCity=value.city;}
 preferredProviders(){const seen=new Set<string>();return this.customerBookings().filter((b:any)=>b.status==='completed'&&b.provider&&b.counterpart&&!seen.has(b.provider)&&!!seen.add(b.provider)).map((b:any)=>({id:b.provider,name:b.counterpart.name,avatar:b.counterpart.avatar||null}));}
 async submitBooking(){if(this.step()<2){if(this.step()===1){const schedule=draftSchedule(this.draft);if(!Number.isFinite(schedule.date.getTime())||schedule.date.getTime()<=Date.now()){this.error.set('invalidSchedule');return;}this.draft.date=schedule.date.toISOString();}this.error.set('');this.step.update(v=>v+1);return;}this.bookingSubmitting.set(true);try{const r=await this.api({op:'create',service:this.draft.service,requestKey:this.requestKey,details:{...this.draft,hours:Number(this.draft.hours),date:new Date(this.draft.date).toISOString()}});if(r){this.draft.text='';this.draft.photos=[];this.go('bookings');this.open({type:'detail',id:r.id});}}finally{this.bookingSubmitting.set(false);}}
 notify(key:string){this.toast.set(key);clearTimeout(this.toastTimer);this.toastTimer=setTimeout(()=>this.toast.set(''),6500);}
 async action(op:string,id:string,extra:any={}){const r=await this.api({op,id,...extra});if(r){this.notify(actionFeedback(op,extra));}return r;}
 async upload(e:Event){const input=e.target as HTMLInputElement;if(!input.files||this.busy())return;this.busy.set(true);this.error.set('');this.uploadedPhotoKB.set(0);try{for(const file of Array.from(input.files).slice(0,Math.max(0,4-this.draft.photos.length))){this.uploadStatus.set('processingPhoto');const photo=await preparePhoto(file,'service');this.uploadStatus.set('uploadingPhoto');const body=new FormData();body.append('file',photo);const r=await fetch('/api/platform',{method:'POST',headers:{'X-CSRF-Token':this.data().csrf||''},body});const d=await r.json();if(!r.ok)throw Error(d.error||'fileError');this.draft.photos.push(d.id);this.uploadedPhotoKB.update(total=>total+Math.ceil(photo.size/1024));}}catch(error:any){this.error.set(['imageTooLarge','imageFormatError','imageProcessingError'].includes(error.message)?error.message:'fileError');}finally{this.uploadStatus.set('');this.busy.set(false);input.value='';}}
 removePhoto(id:string){this.draft.photos=this.draft.photos.filter((v:string)=>v!==id);}
 toggleService(id:string){this.profile.services=this.profile.services.includes(id)?this.profile.services.filter((v:string)=>v!==id):[...this.profile.services,id];}
 toggleDay(day:number){this.profile.days=this.profile.days.includes(day)?this.profile.days.filter((v:number)=>v!==day):[...this.profile.days,day];}
 weekday(n:number){return new Intl.DateTimeFormat(this.lang(),{weekday:'short'}).format(new Date(2026,0,4+n));}
 setAddress(value:{address:string,postcode:string,city:string},target:string){if(target==='profile')this.profile={...this.profile,address:value.address,area:value.postcode,city:value.city};else this.draft={...this.draft,...value};}
 async saveProfile(){if(await this.api({op:'profile',profile:{...this.profile,language:this.lang()}})){this.notify('noticeProfile');}}
 join(){this.signupRole='provider';if(!this.data().user){this.register.set(true);this.signupStep.set(0);}if(this.auth()){this.profile.provider=true;this.role.set('provider');this.go('account');}}
 support(kind='ticket'){if(this.auth())this.open({type:'support',kind});}
 async submitForm(){const m=this.modal();if(m.type==='review'&&(!Number.isInteger(this.formRating)||this.formRating<1||this.formRating>5)){this.error.set('chooseReviewStars');return;}const payload:any={op:m.type,id:m.id,text:this.formText};if(m.type==='support'){payload.op=m.kind||'ticket';payload.booking=m.id;}if(m.type==='review'){payload.rating=Number(this.formRating);payload.public=this.reviewPublic;payload.publicName=this.reviewPublic;}if(m.type==='extra')payload.amount=Number(this.formAmount);if(m.type==='reschedule')payload.date=new Date(this.formDate).toISOString();if(await this.api(payload)){if(m.id)this.open({type:'detail',id:m.id});else this.close();this.notify(actionFeedback(payload.op,payload));}}
 async sendMessage(){if(await this.action('message',this.modal().id,{text:this.message}))this.message='';}
 paymentState(b:any){return bookingPaymentState(b);}
 paymentBrand(s:any){return ({visa:'Visa',mastercard:'Mastercard',amex:'American Express',diners:'Diners Club',discover:'Discover',jcb:'JCB',unionpay:'UnionPay',eftpos_au:'EFTPOS'} as Record<string,string>)[s.brand]||this.t(s.method==='twint'?'payMethodTwint':s.method==='card'||s.method==='card_present'?'securePaymentCard':'payMethodOther');}
 paymentAmount(amount:number,currency:string){return new Intl.NumberFormat(this.lang()+'-CH',{style:'currency',currency:/^[a-z]{3}$/i.test(currency||'')?currency.toUpperCase():'CHF'}).format(amount/100);}
 paymentReceipt(s:any){try{const url=new URL(s?.receipt_url);return url.protocol==='https:'&&(url.hostname==='stripe.com'||url.hostname.endsWith('.stripe.com'))?url.href:'';}catch{return '';}}
 customerPaymentView(){return customerPaymentView(this.selected(),this.data().user?.id,this.route(),this.role(),!!this.modal()?.adminBooking);}
 canStartPayment(b:any){return canStartBookingPayment(b);}
 async chooseCash(){const b=this.selected();if(this.busy()||!this.customerPaymentView()||!b?.canSelectCash)return;this.busy.set(true);this.error.set('');try{const r=await fetch('/api/features',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.data().csrf||''},body:JSON.stringify({op:'cashSelect',id:b.id})});const d=await r.json();if(!r.ok)throw Error(d.error||'serverError');await this.refresh();}catch(e:any){this.error.set(e.message||'serverError');}finally{this.busy.set(false);}}
 async pay(method:string='dynamic'){const b=this.selected();if(!this.customerPaymentView()||!b||b.details?.payment_policy==='cash'||!['unpaid','unconfigured','pending','creating'].includes(this.paymentState(b)))return;this.checkoutBooking.set(b.id);}
 async confirmCancel(){const id=this.modal().id;if(await this.action('cancel',id))this.open({type:'detail',id});}
 private printPreviousTitle:string|null=null;
 restorePrintTitle(){if(this.printPreviousTitle!==null){document.title=this.printPreviousTitle;this.printPreviousTitle=null;}}
 receiptFilename(b:any){const ref=String(b.id||'booking').replace(/[^a-zA-Z0-9_-]/g,'').slice(0,64)||'booking';const date=new Date(b.date);let stamp='';if(!isNaN(date.getTime())){const parts=new Intl.DateTimeFormat('en',{timeZone:'Europe/Zurich',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(date);const part=(k:string)=>parts.find(p=>p.type===k)?.value||'';stamp='_'+part('year')+'-'+part('month')+'-'+part('day');}return 'FavoraGo_Buchungsbeleg_'+ref+stamp;}
 print(){const b=this.selected();if(this.modal()?.type!=='receipt'||!b)return;if(this.printPreviousTitle===null)this.printPreviousTitle=document.title;document.title=this.receiptFilename(b);window.print();}
isCustomer(){return this.selected()?.customer===this.data().user?.id;}isProvider(){return this.selected()?.provider===this.data().user?.id;}
 canCancel(){return !this.selected()?.paymentLocked&&!this.selected()?.details?.recurring_invoice&&['pending','offered','confirmed','quote_pending','quote_sent'].includes(this.selected()?.status);}
 switchRole(role:string){this.role.set(role);this.go(role==='customer'?'bookings':'jobs');}
 dashboard(){return ['bookings','jobs','account','earnings','notifications','admin','wallet'].includes(this.route());}
}
