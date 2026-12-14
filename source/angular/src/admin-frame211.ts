import {Component,ElementRef,EventEmitter,HostListener,Input,OnChanges,OnDestroy,OnInit,Output,SimpleChanges,ViewChild,signal} from '@angular/core';
import fieldNames from './admin-fields211.json';
import runtimeLabels from './runtime-settings-i18n.json';
import {controlText} from './control-i18n';
import {AdminIcon211,alerts211,Alert211,copy211,Destination211,Item211} from './admin-ui211';
import {AdminInsights211} from './admin-insights211';
export type {Destination211} from './admin-ui211';

const groups=[
 {title:'primary',items:['overview']},
 {title:'workspace',items:['bookings','users','providers','services','tickets','damage','reviews']},
 {title:'moneyGroup',items:['payments','finance','packages']},
 {title:'growth',items:['discounts','coupons','gifts']},
 {title:'configGroup',items:['roles','audit','settings','rules']}
];
const shortcuts:Item211[]=[
 {tab:'bookings',icon:'bookings',name:'jumpBookings'},
 {tab:'users',icon:'users',name:'jumpPeople'},
 {tab:'providers',icon:'providers',name:'jumpProviders'},
 {tab:'services',icon:'services',name:'jumpServices'},
 {tab:'payments',icon:'payments',name:'jumpPayments'},
 {tab:'finance',icon:'wallet',name:'jumpFinance'},
 {tab:'tickets',icon:'tickets',name:'jumpTickets',filter:'open'},
 {tab:'rules',area:'pricing',icon:'discounts',name:'jumpPricing'},
 {tab:'rules',area:'booking',icon:'rules',name:'jumpRules'},
 {tab:'coupons',icon:'coupons',name:'jumpCoupons'},
 {tab:'reviews',icon:'reviews',name:'jumpReviews'}
];
const areas=['booking','pricing','coverage','partners','documents','policy','marketing','reviews','catalog','communications','general'];
// Index only labels and field identifiers. Configuration values stay in the settings form.
const settingsFields:Record<string,string[]>={
 payments:['payments_enabled','twint_enabled','invoicing_enabled','tax_enabled','identity_enabled','billing_enabled',
  'terminal_enabled','stripe_publishable_key','stripe_api_version','stripe_secret','stripe_webhook_secret',
  'stripe_connect_webhook_secret','billing_plans','terminal_readers'],
 partners:['require_provider_approval','connect_enabled','connect_responsibilities_accepted'],
 referrals:['referrals_enabled'],
 sms:['twilio_sid','twilio_verify_service','twilio_token','sms_daily_limit'],
 email:['smtp_host','smtp_port','smtp_user','smtp_password','smtp_from'],
 push:['vapid_subject','vapid_public_key','vapid_private_key'],
 business:['document_company','insurance_policy']
};
const settingParts:Record<string,string[]>={
 billing_plans:['planId','planName','priceId'],
 document_company:['companyName','companyAddress','companyWeb','companyVat','companyVatId'],
 insurance_policy:['publishInsurance','insurer','per_claim_chf','annual_limit_chf','deductible_chf']
};
const normalize=(s:string)=>s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').trim();
@Component({
 selector:'fg-admin-frame',imports:[AdminIcon211,AdminInsights211],
 templateUrl:'./admin-frame211.html',styleUrl:'./admin-frame211.css'
})
export class AdminFrame211 implements OnInit,OnDestroy,OnChanges {
 @Input() tab='overview'; @Input() tabs:string[]=[]; @Input() busy=false; @Input() role='';
 @Input() canRefresh=false; @Input() accountName=''; @Input() lang='es'; @Input() overview:any;
 @Input() period=30; @Input() languages:ReadonlyArray<{id:string;name:string}>=[];
 @Input() label=(k:string)=>k;
 @Input() canLeave=()=>true;
 @Output() jump=new EventEmitter<Destination211>();
 @Output() periodChange=new EventEmitter<number>();
 @Output() signOut=new EventEmitter<void>();
 @Output() localeChange=new EventEmitter<string>();
 @Output() reload=new EventEmitter<void>();
 @ViewChild('palette') palette!:ElementRef<HTMLDialogElement>;
 @ViewChild('searchBox') searchBox!:ElementRef<HTMLInputElement>;
 @ViewChild('rail') rail!:ElementRef<HTMLElement>;
 @ViewChild('opener') opener!:ElementRef<HTMLButtonElement>;
 @ViewChild('focusTop') focusTop!:ElementRef<HTMLHeadingElement>;
 @ViewChild('notices') notices!:ElementRef<HTMLButtonElement>;
 readonly shortcut=/Mac|iPad|iPhone/.test(navigator.platform)?'⌘ K':'Ctrl K';
 menus=groups;
 quick:Item211[]=[];
 folded=new Set<string>();
 small=window.innerWidth<=960; compact=false; drawer=false;
 popup='';query='';cursor=0;
 private popTrigger?:HTMLElement;
 private timer?:number;private seq=0;private pending?:AbortController;
 totals=signal<Record<string,number>>({});
 alertError=signal(false);checking=signal(false);received=signal(false);
 t=(key:string)=>copy211(this.lang,key);
 get initial(){return this.accountName.trim().split(/\s+/).slice(0,2).map(p=>p.slice(0,1)).join('').toLocaleUpperCase()||'FG';}
 get collapsed(){return !this.small&&this.compact;}
 get alertRows():Alert211[]{
   const data=this.totals();
   return alerts211.filter(v=>this.tabs.includes(v.tab)&&Number(data[v.key])>0).map(v=>({...v,count:Number(data[v.key]),name:this.t(v.name)}));
 }
 get pendingCount(){return this.alertRows.reduce((n,a)=>n+a.count,0);}
 badge(tab:string){return this.alertRows.find(a=>a.tab===tab)?.count||0;}
 groupOf(tab:string){return this.menus.find(g=>g.items.includes(tab))?.title||'';}
 ngOnChanges(changes:SimpleChanges){
   if(changes['tabs']||changes['role']){
     this.menus=groups.map(g=>({...g,items:g.items.filter(a=>this.tabs.includes(a))})).filter(g=>g.items.length>0);
     this.quick=shortcuts.filter(d=>this.tabs.includes(d.tab));
     this.totals.set({});this.received.set(false);this.alertError.set(false);this.stopFetch();
     if(this.timer&&this.tab!=='overview')void this.fetchAlerts();
   }
   if(changes['tab'])this.folded.delete(this.groupOf(this.tab));
   if(changes['overview']&&this.overview){
     const a=this.overview.alerts;
     if(a&&typeof a==='object'){
       this.stopFetch();this.totals.set(a);this.received.set(true);this.alertError.set(false);
     }else if(this.timer)void this.fetchAlerts();
   }
 }
 ngOnInit(){
   try{this.compact=localStorage.getItem('fg-admin-rail')==='compact';}catch{}
   if(this.tab!=='overview'||(this.overview&&!this.received()))void this.fetchAlerts();
   this.timer=window.setInterval(()=>{if(!document.hidden)void this.fetchAlerts();},60000);
 }
 ngOnDestroy(){clearInterval(this.timer);this.stopFetch();}
 private stopFetch(){++this.seq;this.pending?.abort();this.checking.set(false);}
 async fetchAlerts(){
   if(this.checking()||!this.tabs.length)return;
   const n=++this.seq;
   this.pending=new AbortController();this.checking.set(true);
   try{
     const r=await fetch('/api/admin?section=alerts',{cache:'no-store',signal:this.pending.signal});
     if(!r.ok){if(n===this.seq&&[401,403].includes(r.status))this.totals.set({});throw Error();}
     const d=await r.json();
     if(!d?.alerts||typeof d.alerts!=='object')throw Error();
     if(n===this.seq){this.totals.set(d.alerts);this.received.set(true);this.alertError.set(false);}
   }catch{if(n===this.seq)this.alertError.set(true);}
   finally{if(n===this.seq)this.checking.set(false);}
 }
 collapse(){
   this.compact=!this.compact;
   try{localStorage.setItem('fg-admin-rail',this.compact?'compact':'full');}catch{}
 }
 fold(k:string){if(this.folded.has(k))this.folded.delete(k);else this.folded.add(k);}
 openDrawer(){
   this.popup='';this.drawer=true;
   requestAnimationFrame(()=>this.rail.nativeElement.querySelector<HTMLElement>('.af-dismiss')?.focus());
 }
 closeDrawer(restore=true){this.drawer=false;if(restore)requestAnimationFrame(()=>this.opener.nativeElement.focus());}
 @HostListener('window:resize') resize(){
   const small=window.innerWidth<=960;
   if(small!==this.small){this.drawer=false;this.popup='';this.small=small;}
 }
 go(d:Destination211){
   if(this.busy||!this.tabs.includes(d.tab))return;
   this.popup='';this.palette.nativeElement.close();this.closeDrawer(false);
   this.folded.delete(this.groupOf(d.tab));this.jump.emit(d);
   if(this.tab===d.tab&&!d.field)this.focusTop.nativeElement.focus({preventScroll:true});
 }
 leave(e:Event){
   if(!this.canLeave())e.preventDefault();
   else{this.popup='';this.drawer=false;}
 }
 toggle(which:string,el?:HTMLElement){
   this.popup=this.popup===which?'':which;
   this.popTrigger=el;
   if(this.popup==='alerts')void this.fetchAlerts();
 }
 seeAlerts(){
   this.toggle('alerts',this.notices.nativeElement);
   if(this.popup)this.notices.nativeElement.focus({preventScroll:true});
 }
 @HostListener('document:click',['$event']) outside(e:Event){
   if(this.popup&&!(e.target as HTMLElement)?.closest('.af-popzone,.af-see-alerts'))this.popup='';
 }
 @HostListener('document:focusin',['$event']) focusChange(e:Event){
   if(this.popup&&!(e.target as HTMLElement)?.closest('.af-popzone,.af-see-alerts'))this.popup='';
 }
 @HostListener('document:keydown',['$event']) keys(e:KeyboardEvent){
   if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'&&!document.querySelector('dialog[open]')){
     e.preventDefault();this.openSearch();return;
   }
   if(e.key==='Escape'){
     if(this.popup){this.popup='';this.popTrigger?.focus();}
     else if(this.drawer)this.closeDrawer();
   }
   if(e.key==='Tab'&&this.drawer){
     const nodes=Array.from(this.rail.nativeElement.querySelectorAll<HTMLElement>('button:not([disabled]),a[href]')).filter(n=>n.offsetWidth>0);
     const first=nodes[0],last=nodes[nodes.length-1];
     if(e.shiftKey&&document.activeElement===first){e.preventDefault();last?.focus();}
     else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first?.focus();}
   }
 }
 timeAt(ms:number){return new Intl.DateTimeFormat(this.lang+'-CH',{hour:'2-digit',minute:'2-digit',timeZone:'Europe/Zurich',hourCycle:'h23'}).format(Number(ms));}
 backdrop(e:MouseEvent){
   if(e.target===this.palette.nativeElement)this.palette.nativeElement.close();
 }
 openSearch(){
   this.closeDrawer(false);this.popup='';this.cursor=0;this.query='';
   this.palette.nativeElement.showModal();this.searchBox.nativeElement.focus();
 }
 get matches():Item211[]{
   const q=normalize(this.query);
   const list:Item211[]=this.tabs.map(tab=>({name:this.label(tab),icon:tab,tab,subtitle:this.t(this.groupOf(tab))}));
   if(this.tabs.includes('rules'))list.push(...areas.map(area=>({name:controlText(area,this.lang),icon:'rules',area,tab:'rules',subtitle:this.label('rules')})));
   if(!q)return list;
   const found=list.filter(v=>normalize(v.name+' '+v.subtitle).includes(q));
   if(this.tabs.includes('rules')&&q.length>1){
     const index=fieldNames as Record<string,Record<string,string>[]>;
     for(const area of areas)for(const entry of index[area]||[]){
       const name=entry[this.lang]||entry['es'];
       if(normalize(name).includes(q))found.push({name,area,field:entry['field'],tab:'rules',subtitle:controlText(area,this.lang),icon:'rules'});
     }
   }
   if(this.tabs.includes('settings')&&q.length>1){
     const labels=runtimeLabels as Record<string,Record<string,string>>;
     const copy=labels[this.lang]||labels['en'];
     const groupMatches:Item211[]=[];
     for(const [group,keys] of Object.entries(settingsFields)){
       const category=copy['group_'+group]||labels['en']['group_'+group];
       for(const field of keys){
         const name=copy[field]||labels['en'][field];
         if(!name)continue;
         const item={tab:'settings',field,name,icon:'settings',subtitle:this.label('settings')+' · '+category};
         const parts=settingParts[field]||[];
         const terms=[name,field,field.replaceAll('_',' '),...parts,...parts.map(k=>copy[k]||labels['en'][k])];
         if(q===field||q===normalize(name))found.unshift(item);
         else if(terms.some(term=>term&&normalize(term).includes(q)))found.push(item);
         else if(normalize(category).includes(q))groupMatches.push(item);
       }
     }
     found.push(...groupMatches);
   }
   for(const tab of ['bookings','users','providers','payments','tickets','audit','reviews'])if(this.tabs.includes(tab))
     found.push({tab,filter:'',icon:'search',q:this.query.trim(),name:this.t('searchWithin')+' '+this.label(tab),subtitle:this.query.trim()});
   return found;
 }
 searchKey(e:KeyboardEvent){
   const items=this.matches;
   if(e.key==='Enter'){e.preventDefault();if(items[this.cursor])this.go(items[this.cursor]);}
   if(['ArrowUp','ArrowDown'].includes(e.key)&&items.length){
     e.preventDefault();
     this.cursor=(this.cursor+(e.key==='ArrowUp'?-1:1)+items.length)%items.length;
     document.getElementById('af-hit-'+this.cursor)?.scrollIntoView({block:'nearest'});
   }
 }
}

