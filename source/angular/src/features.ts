import {Component,Input,Output,EventEmitter,OnInit,OnDestroy,signal} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {serviceSearchScore} from './service-search';
import {swissToday,addDays,monday,periodRows,earnedTotal,weekDays} from './earnings-periods';
import {preparePhoto} from './image-upload';
import labels from './features-i18n.json';
import base from './translations.json';
@Component({selector:'fg-features',imports:[FormsModule],templateUrl:'./features.html',styleUrl:'./features.css'})
export class Features implements OnInit,OnDestroy {
 uploadStatus=signal('');uploadedPhotoKB=signal(0);
 @Input() initialTab='security';
 @Input() accountView:'settings'|'earnings'='settings';
 withdrawalReasons:Record<string,string>={};packageDates:Record<string,string>={};packageProvider='';packageDraft:any=null;packageLang='de';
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
 dayServiceCount(day:string){return this.earningsHistory().filter((r:any)=>r.day===day&&Number(r.earned)>0).length;}
 weekServiceCount(){return this.weekRows().filter((r:any)=>Number(r.earned)>0).length;}

 shiftWeek(n:number){const next=addDays(this.earningsWeek,n*7);if(next<=monday(swissToday()))this.earningsWeek=next;}
 currentWeek(){return this.earningsWeek===monday(swissToday());}
 weekEnd(){return addDays(this.earningsWeek,6);}
 months(){return [...new Set<string>([swissToday().slice(0,7),...this.earningsHistory().map((r:any)=>String(r.day).slice(0,7))])].sort().reverse();}
 monthRows(){return this.earningsHistory().filter((r:any)=>r.day.startsWith(this.earningsMonth+'-')).sort((a:any,b:any)=>b.day.localeCompare(a.day)||a.booking.localeCompare(b.booking));}
 monthTotal(){return earnedTotal(this.monthRows());}
 historyDate(day:string,kind='date'){return new Intl.DateTimeFormat(this.lang+'-CH',kind==='month'?{month:'long',year:'numeric',timeZone:'Europe/Zurich'}:kind==='weekday'?{weekday:'short',timeZone:'Europe/Zurich'}:{day:'numeric',month:'short',timeZone:'Europe/Zurich'}).format(new Date(day+'T12:00:00Z'));}
 payoutDate(v:number){if(!v)return '—';return new Intl.DateTimeFormat(this.lang+'-CH',{dateStyle:'medium',timeZone:'Europe/Zurich'}).format(new Date(v*1000));}
 newPackage(){this.packageLang=this.lang;this.packageDraft={active:false,details:{names:{},service:'cleaning',visits:4,hours:2,price_id:''}};}
 async savePackage(){for(const l of this.langs)if(!this.packageDraft.details.names[l]?.trim()){this.packageLang=l;this.error.set('translationsRequired');return;}if(await this.act('packageSave',this.packageDraft))this.packageDraft=null;}
 subscribePackage(p:any){const date=new Date(this.packageDates[p.id]);if(isNaN(date.getTime())){this.error.set('packageDateInvalid');return;}this.act('packageSubscribe',{plan:p.id,firstDate:date.toISOString(),provider:this.packageProvider});}
 reschedulePackage(c:any){const date=new Date(this.packageDates[c.invoice]);if(isNaN(date.getTime())){this.error.set('packageDateInvalid');return;}this.act('packageSchedule',{invoice:c.invoice,firstDate:date.toISOString()});}
 decideWithdrawal(r:any,decision:string){this.act('withdrawalDecision',{id:r.booking,version:+r.version,decision,reason:this.withdrawalReasons[r.booking]||''});}
 legacyWithdrawals(){return (this.data().withdrawalRequests||[]).filter((i:any)=>Number(i.legacyTransfer));}
 withdrawalConfirmation:any=null;
 withdrawalGroups(){const groups=new Map<string,any>();for(const item of this.data().withdrawalRequests||[]){if(Number(item.legacyTransfer)||!['requested','blocked','rejected'].includes(item.status))continue;let g=groups.get(item.provider);if(!g){g={provider:item.provider,name:item.name,items:[],amount:0};groups.set(item.provider,g);}g.items.push(item);g.amount+=Number(item.amount);}return [...groups.values()];}
 async approveBankGroup(){const g=this.withdrawalConfirmation;if(!g)return;if(await this.act('bankWithdrawalApprove',{provider:g.provider,items:g.items.map((i:any)=>({booking:i.booking,version:Number(i.version)}))}))this.withdrawalConfirmation=null;}
 @Input() mode='account';@Input() section='';@Input() lang='es';@Input() csrf='';@Input() booking:any=null;@Input() userId='';@Input() profile:any=null;
 @Output() verified=new EventEmitter<string>();@Output() updated=new EventEmitter<void>();
 cooldown=signal(0);private cooldownTimer?:ReturnType<typeof setInterval>;
 ngOnDestroy(){clearInterval(this.cooldownTimer);}
 editPhone(){this.sent=false;this.phoneOK=false;this.code='';this.verified.emit('');this.error.set('');}
 accountTab='security';serviceLang='es';serviceSearch='';languageNames:Record<string,string>={de:'Deutsch',en:'English',fr:'Français',it:'Italiano',es:'Español'};
 data=signal<any>({});busy=signal(false);error=signal('');success=signal(false);phone='';code='';sent=false;phoneOK=false;email='';password='';confirmation='';token='';purpose='';roleId='';role='support';edit:any=null;langs=['de','en','fr','it','es'];amount=0;reason='';reader='';requestKey=crypto.randomUUID();
 ngOnInit(){this.accountTab=this.initialTab;const p=new URLSearchParams(location.hash.split('?')[1]||'');this.token=p.get('token')||'';this.purpose=p.get('purpose')||'';if(this.mode==='account'&&this.accountView==='settings'&&(p.get('refresh')==='1'||p.get('return')==='1')){location.hash='earnings?'+p.toString();return;}if(this.mode==='account'||this.mode==='admin')this.load();if(this.mode==='account'&&p.get('refresh')==='1')this.error.set('connectRefreshLink');}
 t(k:string):string{return (labels as any)[this.lang]?.[k]||(base as any)[this.lang]?.[k]||(labels as any).en[k]||k;}
 money(v:any){return new Intl.NumberFormat(this.lang+'-CH',{style:'currency',currency:'CHF'}).format((Number(v)||0)/100);}
 async request(body?:any,section='account'){const r=await fetch('/api/features'+(body?'':'?section='+section),body?{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify(body)}:{});const d=await r.json();if(!r.ok)throw Error(d.error||'serverError');return d;}
 async load(){this.busy.set(true);try{this.data.set(await this.request(undefined,this.mode==='admin'?this.section:'account'));}catch(e:any){this.error.set(e.message);}finally{this.busy.set(false);}}
 async act(op:string,extra:any={}){if(this.busy())return;this.busy.set(true);this.error.set('');this.success.set(false);try{const d=await this.request({op,...extra});if(d.url){const u=new URL(d.url);if(u.protocol!=='https:'||!(u.hostname==='stripe.com'||u.hostname.endsWith('.stripe.com')))throw Error('paymentUnavailable');location.assign(u.href);return d;}this.success.set(true);this.updated.emit();if(this.mode==='account'||this.mode==='admin')await this.load();return d;}catch(e:any){this.error.set(e.message||'serverError');return null;}finally{this.busy.set(false);}}
 async sendPhone(){if(this.cooldown()>0||this.busy())return;this.phone=this.phone.replace(/[\s().-]/g,'').replace(/^00/,'+');if(await this.act('phoneSend',{phone:this.phone})){this.sent=true;this.phoneOK=false;this.code='';this.verified.emit('');this.cooldown.set(60);clearInterval(this.cooldownTimer);this.cooldownTimer=setInterval(()=>{this.cooldown.update(v=>Math.max(0,v-1));if(!this.cooldown())clearInterval(this.cooldownTimer);},1000);}}
 async checkPhone(){if(!/^\d{4,10}$/.test(this.code.trim())){this.error.set('codeInvalid');return;}this.code=this.code.trim();if(await this.act('phoneCheck',{phone:this.phone,code:this.code})){this.phoneOK=true;this.verified.emit(this.phone);}}
 newService(){this.serviceLang=this.lang;this.error.set('');this.success.set(false);this.edit={id:'',version:-1,active:true,details:{rate:null,names:{},descriptions:{},tax_code:''}};}
 editService(r:any){this.serviceLang=this.lang;this.error.set('');this.success.set(false);this.edit=structuredClone(r);for(const l of this.langs){this.edit.details.names[l] ||= (base as any)[l][r.id]||r.id;this.edit.details.descriptions[l] ||= (base as any)[l][r.id+'Desc']||'';}}
 serviceComplete(l:string){return !!this.edit?.details.names[l]?.trim();}
 completedLanguages(){return this.langs.filter(l=>this.serviceComplete(l)).length;}
 serviceRows(){return (this.data().rows||[]).map((s:any)=>({service:s,score:serviceSearchScore(this.serviceSearch,s.id,[...Object.values(s.details.names||{}),...Object.values(s.details.descriptions||{})])})).filter((s:any)=>s.score>0).sort((a:any,b:any)=>b.score-a.score).map((s:any)=>s.service);}

 async saveService(){const missing=this.langs.find(l=>!this.serviceComplete(l));if(missing){this.serviceLang=missing;this.error.set('translationsRequired');return;}
 if(!this.edit.id&&this.edit.version===-1){const n=this.edit.details.names.en.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'').slice(0,25);this.edit.id='s-'+(n||'service')+'-'+crypto.randomUUID().slice(0,6);}
 if(await this.act('serviceSave',this.edit))this.edit=null;}

 async avatar(e:Event){const input=e.target as HTMLInputElement;if(!input.files?.length||this.busy())return;this.busy.set(true);this.error.set('');this.success.set(false);this.uploadedPhotoKB.set(0);try{this.uploadStatus.set('processingPhoto');const photo=await preparePhoto(input.files[0],'avatar');this.uploadStatus.set('uploadingPhoto');const body=new FormData();body.append('avatar',photo);const r=await fetch('/api/features',{method:'POST',headers:{'X-CSRF-Token':this.csrf},body});const d=await r.json();if(!r.ok)throw Error(d.error||'fileError');this.uploadedPhotoKB.set(Math.ceil(photo.size/1024));this.updated.emit();this.success.set(true);}catch(e:any){this.error.set(e.message||'fileError');}finally{this.uploadStatus.set('');this.busy.set(false);input.value='';}}
 async push(){this.error.set('');try{if(!('serviceWorker' in navigator)||!('PushManager' in window)||!this.data().pushKey)throw Error('pushNotConfigured');const permission=await Notification.requestPermission();if(permission!=='granted')throw Error('pushDenied');const registration=await navigator.serviceWorker.register('/sw.js');await navigator.serviceWorker.ready;const key=this.data().pushKey;const s=key.replace(/-/g,'+').replace(/_/g,'/');const bytes=Uint8Array.from(atob(s.padEnd(Math.ceil(s.length/4)*4,'=')),c=>c.charCodeAt(0));const subscription=await registration.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:bytes});await this.act('pushSubscribe',{subscription:subscription.toJSON()});}catch(e:any){this.error.set(e.message||'serverError');}}
 async closeAccount(){if(await this.act('closeAccount',{password:this.password,confirmation:this.confirmation}))location.assign('/#home');}
 async refund(){if(await this.act('refund',{id:this.booking?.id||this.roleId,amount:Math.round(this.amount*100),reason:this.reason,requestKey:this.requestKey}))this.requestKey=crypto.randomUUID();}
 safeLink(url:string){try{const u=new URL(url);return u.protocol==='https:'&&(u.hostname==='stripe.com'||u.hostname.endsWith('.stripe.com'))?url:null;}catch{return null;}}
 json(v:any){return JSON.stringify(v,null,2);}
}
