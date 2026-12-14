import {chfCents} from './money';
import {Component,Input,Output,EventEmitter,ElementRef,HostListener,OnInit,OnChanges,OnDestroy,signal} from '@angular/core';
import {NgTemplateOutlet} from '@angular/common';
import {FormsModule} from '@angular/forms';
import {StripeEmbedded} from './stripe-embedded';
import translations from './translations.localized';
import copy from './gift-i18n.json';
@Component({selector:'fg-gifts',standalone:true,imports:[FormsModule,NgTemplateOutlet,StripeEmbedded],host:{'[class.gift-public]':'!admin&&!booking'},templateUrl:'./gift-cards.html',styleUrl:'./gift-cards.css'})
export class GiftCards implements OnInit,OnChanges,OnDestroy {
 constructor(private host:ElementRef<HTMLElement>){}
 focusPanel(selector:string){requestAnimationFrame(()=>this.host.nativeElement.querySelector(selector)?.scrollIntoView({behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'nearest'}));}
 @Input() lang='de';@Input() csrf='';@Input() user:any;@Input() admin=false;@Input() booking:any;
 @Output() payDifference=new EventEmitter<void>();@Output() signUp=new EventEmitter<void>();@Output() signIn=new EventEmitter<void>();@Output() updated=new EventEmitter<void>();
 state=signal<any>({settings:{enabled:false,amounts:[5000,10000,15000,20000]},rows:[]});busy=signal(false);error=signal('');success=signal('');checkout=signal('');purchaseResult=signal('');
 form={amount:10000,recipient:'',email:'',buyerEmail:'',sender:'',message:'',terms:false};code='';private purchaseKey='';private signature='';private timer:any;private destroyed=false;private polls=0;wallet=signal(location.hash.includes('view=wallet'));suggestion=signal<number|null>(null);suggestionIds=[0,1,2,3];claimCode='';selectedCard='';adminQuery='';adminFilter='all';adminPage=1;mailBusy='';
 t(k:string){return (copy as any)[this.lang]?.[k]||(copy as any).en[k]||({signIn:(copy as any)[this.lang]?.login} as any)[k]||(copy as any)[this.lang]?.genericError;}
 messageBody(text:string){let body=text.trim();let changed=true;while(changed){changed=false;for(const lang of Object.values(copy)){const tag=lang.brandTagline;if(body.endsWith(tag)){body=body.slice(0,-tag.length).trimEnd();changed=true;}}}return body;}
 money(v:number){return chfCents(v,this.lang);}
 get headline(){
  const title=String(this.t('hero'));
  const split=title.indexOf('. ');
  return split<0?[title,'']:[title.slice(0,split+1),title.slice(split+2)];
 }
 // Input values use whole francs. Only the API boundary uses integer cents.
 amountDraft:(number|null)[]=[];
 private amountBase:number[]=[];
 amountFeedback=signal('');
 resetAmounts(cents:number[]=this.state().settings.amounts){
  this.amountBase=[...cents];
  this.amountDraft=cents.map(value=>value/100);
  this.amountFeedback.set('');
 }
 amountsEdited(){
  return this.amountDraft.length!==this.amountBase.length||
   this.amountDraft.some((value,i)=>value===null||value*100!==this.amountBase[i]);
 }
 amountsProblem(){
  if(!this.amountDraft.length||this.amountDraft.length>8||
   this.amountDraft.some(n=>n===null||!Number.isInteger(n)||n<1||n>1000))return 'giftAmountsInvalid';
  return new Set(this.amountDraft).size===this.amountDraft.length?'':'giftAmountsDuplicate';
 }
 addAmount(){
  if(this.amountDraft.length>=8)return;
  this.amountDraft.push(null);
  this.amountFeedback.set('');
  requestAnimationFrame(()=>this.host.nativeElement.querySelector<HTMLInputElement>('.gift-amount-editor .gift-value:last-child input')?.focus());
 }
 removeAmount(index:number){
  if(this.amountDraft.length>1)this.amountDraft.splice(index,1);
  this.amountFeedback.set('');
 }
 async saveAmounts(){
  if(!this.admin||!this.state().ready||this.busy()||this.giftLoading()||!this.amountsEdited()||this.amountsProblem())return;
  this.busy.set(true);this.error.set('');this.success.set('');this.amountFeedback.set('');
  try{
   const result=await this.api({op:'configureAmounts',amounts:this.amountDraft.map(n=>Number(n)*100),previous:this.amountBase});
   if(!Array.isArray(result.amounts))throw Error('genericError');
   this.state.update((d:any)=>({...d,settings:{...d.settings,amounts:result.amounts}}));
   this.resetAmounts(result.amounts);
   this.amountFeedback.set('giftAmountsSaved');
  }catch(e:any){
   if(e.message==='giftAmountsConflict'){
    this.resetAmounts();
    await this.load();
   }
   this.amountFeedback.set(e.message||'genericError');
  }finally{this.busy.set(false);}
 }
 private initialized=false;
 private loadVersion=0;
 loadFailed=signal(false);
 giftLoading=signal(false);
 text(key:string){return translations[this.lang]?.[key]||translations['en'][key];}
 ngOnInit(){this.initialized=true;if(this.user?.name)this.form.sender=this.user.name;void this.load().then(()=>{const id=location.hash.match(/gift_return=([a-f0-9]{32})/)?.[1];if(id)void this.refreshCard(id,true);});}
 ngOnChanges(){if(this.user?.name&&!this.form.sender)this.form.sender=this.user.name;if(this.user?.email&&!this.form.buyerEmail)this.form.buyerEmail=this.user.email;if(this.initialized)void this.load();}
 @HostListener('window:hashchange') routeChanged(){this.wallet.set(location.hash.includes('view=wallet'));}
 usableCards(){return this.state().rows.filter((r:any)=>r.redeemer&&r.status==='active'&&r.balance>0);}
 ngOnDestroy(){this.destroyed=true;clearTimeout(this.timer);}
 async api(body?:any){const r=await fetch('/api/gifts'+(!body&&this.admin?'?admin=1':''),body?{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify(body)}:{});const d=await r.json();if(!r.ok)throw Error(d.error||'genericError');return d;}
 async load(){
  const version=++this.loadVersion;
  this.giftLoading.set(true);
  if(this.loadFailed())this.error.set('');
  try{
   const d=await this.api();
   if(this.destroyed||version!==this.loadVersion)return;
   if(!Array.isArray(d?.rows)||!Array.isArray(d?.settings?.amounts))throw Error('genericError');
   // Only show amounts that can be purchased on this installation.
   if(!this.booking&&!this.admin&&d.settings.amounts.length&&!d.settings.amounts.includes(this.form.amount)){
    this.form.amount=d.settings.amounts[0];
   }
   if(this.admin&&!this.amountsEdited())this.resetAmounts(d.settings.amounts);
   this.state.set(d);this.loadFailed.set(false);
  }catch{
   if(this.destroyed||version!==this.loadVersion)return;
   this.error.set('genericError');this.loadFailed.set(true);this.focusPanel('.gift-alert');
  }finally{if(version===this.loadVersion)this.giftLoading.set(false);}
 }
 async action(body:any){if(this.busy())return;this.busy.set(true);this.error.set('');this.success.set('');try{const result=await this.api(body);await this.load();if(body.op==='resend'){if(result.mail?.error)this.error.set(this.admin?result.mail.error:'deliveryFailed');else if(result.mail?.failed)this.error.set(this.admin?'mailSendError':'deliveryFailed');else this.success.set(result.mail?.sent?(this.admin?'sentSmtp':'mailSent'):'resendQueued');if(this.error())this.focusPanel('.gift-alert');return;}const messages:Record<string,string>={configure:'settingsSaved',claim:'claimSuccess',resend:'resendQueued',release:'creditRemoved'};if(messages[body.op]&&!this.error())this.success.set(messages[body.op]);}catch(e:any){this.error.set(e.message);this.focusPanel('.gift-alert');}finally{this.busy.set(false);}}
 async buy(){if(this.busy()||!this.state().settings.enabled||!this.state().settings.amounts.includes(this.form.amount))return;this.purchaseResult.set('');this.polls=0;this.success.set('');this.busy.set(true);this.error.set('');try{const signature=JSON.stringify({...this.form,lang:this.lang});if(signature!==this.signature){this.signature=signature;this.purchaseKey=crypto.randomUUID();}const d=await this.api({op:'purchase',...this.form,lang:this.lang,requestKey:this.purchaseKey});this.checkout.set(d.id);await this.load();this.focusPanel('.gift-checkout-summary');}catch(e:any){
   if(e.message==='giftAmountChanged'||e.message==='giftDisabled'){
    this.form.terms=false;
    await this.load();
   }
   this.error.set(e.message);this.focusPanel('.gift-alert');
  }finally{this.busy.set(false);}}
 fetchSession=async()=>this.booking?this.api({op:'bookingSession',booking:this.booking.id}):this.api({op:'session',id:this.checkout()});
 async paid(){const current=this.checkout();this.checkout.set('');if(this.booking){this.updated.emit();return;}const id=current;if(id)await this.refreshCard(id,true);else await this.load();}
 async refreshCard(id:string,fromCheckout=false){if(fromCheckout)this.purchaseResult.set(id);await this.action({op:'sync',id});const row=this.state().rows.find((r:any)=>r.id===id);if(row?.status==='active'){this.purchaseResult.set(id);this.success.set('');this.focusPanel('.gift-confirmation');}else if(row?.status==='pending'&&this.purchaseResult()===id&&!this.destroyed&&this.polls++<12){clearTimeout(this.timer);this.timer=setTimeout(()=>this.refreshCard(id),5000);}}
 currentPurchase(){return this.state().rows.find((r:any)=>r.id===(this.purchaseResult()||this.checkout()));}
 anotherGift(){this.suggestion.set(null);clearTimeout(this.timer);this.purchaseResult.set('');this.checkout.set('');this.signature='';this.purchaseKey='';this.success.set('');this.error.set('');this.form={...this.form,recipient:'',email:'',message:'',terms:false};}
 async apply(){if(this.busy())return;this.busy.set(true);this.error.set('');try{const r=await this.api({op:'apply',booking:this.booking.id,code:this.code,card:this.selectedCard,lang:this.lang});this.code='';if(r.status==='paid'){this.success.set('giftPaid');this.updated.emit();}else{this.updated.emit();this.payDifference.emit();}}catch(e:any){this.error.set(e.message);this.focusPanel('.gift-alert');}finally{this.busy.set(false);}}
 async release(){await this.action({op:'release',booking:this.booking.id});if(!this.error()){this.checkout.set('');this.updated.emit();}}
 useSuggestion(){const i=this.suggestion();if(i!==null)this.form.message=this.t('suggestionText'+i);this.suggestion.set(null);}
 async claim(){if(!this.user){this.signIn.emit();return;}await this.action({op:'claim',code:this.claimCode});if(!this.error()){this.claimCode='';this.wallet.set(true);}}
 adminMatches(){const q=this.adminQuery.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();return this.state().rows.filter((r:any)=>(this.adminFilter==='all'||(this.adminFilter==='mail'?this.needsDelivery(r):r.status===this.adminFilter))&&(!q||[r.id,r.recipient,r.email,r.sender,r.buyer_email].join(' ').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().includes(q)));}
 adminPages(){return Math.max(1,Math.ceil(this.adminMatches().length/20));}
 adminRows(){return this.adminMatches().slice((this.adminPage-1)*20,this.adminPage*20);}
 needsDelivery(r:any){return r.status==='active'&&(r.deliveries?.recipient?.status!=='sent'||(!!r.buyer_email&&r.deliveries?.buyer?.status!=='sent'));}
 metric(kind:string){const rows=this.state().rows;return kind==='active'?rows.filter((r:any)=>r.status==='active').length:kind==='balance'?rows.filter((r:any)=>r.status==='active').reduce((a:number,r:any)=>a+Number(r.balance||0),0):kind==='mail'?rows.filter((r:any)=>this.needsDelivery(r)).length:rows.length;}
 mailReady(){const m=this.state().mail;return m?.smtp&&m?.mailer&&m?.pdf;}
 workerRecent(){const at=this.state().mail?.worker_at;return at&&Date.now()-Number(at)<300000;}
 async sendMail(row:any,target:string){this.mailBusy=row.id+target;try{await this.action({op:'resend',id:row.id,target});}finally{this.mailBusy='';}}
 visibleRows(){return this.state().rows.filter((r:any)=>this.admin||(this.wallet()?r.redeemer:!r.redeemer&&r.id!==this.purchaseResult()&&r.id!==this.checkout()));}
 whenTime(v:number){return new Intl.DateTimeFormat(this.lang,{dateStyle:'short',timeStyle:'short'}).format(new Date(Number(v)));}
 when(v:number){return new Intl.DateTimeFormat(this.lang,{dateStyle:'medium'}).format(new Date(Number(v)));}
 async download(id:string){if(this.busy())return;this.busy.set(true);this.error.set('');try{const r=await fetch('/api/gifts',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify({op:'pdf',id,lang:this.lang})});if(!r.ok)throw Error((await r.json()).error||'genericError');const blob=await r.blob();if(await blob.slice(0,5).text()!=='%PDF-')throw Error('genericError');const url=URL.createObjectURL(blob);const a=document.createElement('a');a.href=url;a.download='FavoraGo_Gutschein_'+id+'.pdf';a.click();this.success.set('downloadReady');setTimeout(()=>URL.revokeObjectURL(url),60000);}catch(e:any){this.error.set(e.message);this.focusPanel('.gift-alert');}finally{this.busy.set(false);}}
}
