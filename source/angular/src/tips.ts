import {ChfInputDirective} from './chf-input';
import {chf,chfCents,chfPrefix} from './money';
import {Component,Input,Output,EventEmitter,OnChanges,OnDestroy,signal} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {StripeEmbedded,loadScript} from './stripe-embedded';
import {rules210} from './rules210';
import labels from './tips-i18n.json';
import {TipReceipt} from './tip-receipt';

@Component({selector:'fg-tips',standalone:true,imports:[ChfInputDirective,FormsModule,StripeEmbedded,TipReceipt],templateUrl:'./tips.html',styleUrl:'./tips.css'})
export class Tips implements OnChanges,OnDestroy{
 @Input() booking:any=null;@Input() mode:'booking'|'provider'|'providerBooking'|'admin'='booking';@Input() lang='de';@Input() csrf='';
 @Output() openBooking=new EventEmitter<string>();
 receiptOpen=signal(false);state=signal<any>(null);busy=signal(false);error=signal('');loadError=signal(false);diagnostic=signal('');loading=signal(false);checkout=signal<any>(null);
 kind:'percent'|'amount'='percent';percent:number|null=null;amount:number|null=null;anotherMethod=false;page=1;
 settle:any=null;reference='';settlementConfirmed=false;
 private timer?:ReturnType<typeof setTimeout>;private destroyed=false;private loadedKey='';private polls=0;private generation=0;
 tipLimits(){return typeof rules210==='function'?rules210('reviews'):{};}
 get currencyFirst(){return chfPrefix(this.lang);}
 tipMin(){return this.tipLimits().tip_min??1;}
 tipMax(){return this.tipLimits().tip_max??200;}
 tipPresets(){return String(this.tipLimits().tip_presets??'5,10,15,20').split(',').map(Number);}
 t(k:string):string{const msg=(labels as any)[this.lang]?.[k]||(labels as any).en[k]||(labels as any)[this.lang]?.tipReview||(labels as any).en.tipReview;return msg?.replace(/CHF (1|200)\b/g,(_:string,n:string)=>chf(n==='1'?this.tipMin():this.tipMax(),this.lang));}
 money(c:number){return chfCents(c,this.lang);}
 ngOnChanges(){const key=this.mode+':'+(this.booking?.id||'');if(key!==this.loadedKey){this.loadedKey=key;this.receiptOpen.set(false);this.checkout.set(null);this.percent=null;this.amount=null;this.polls=0;this.state.set(null);this.error.set('');this.loadError.set(false);this.diagnostic.set('');clearTimeout(this.timer);void this.load();}}
 ngOnDestroy(){this.destroyed=true;++this.generation;clearTimeout(this.timer);}
 async request(body?:any){const url='/api/tips'+(!body?(['booking','providerBooking'].includes(this.mode)?'?booking='+encodeURIComponent(this.booking.id)+(this.mode==='providerBooking'?'&view=provider':''):'?mode='+this.mode+'&page='+this.page):'');const r=await fetch(url,body?{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify(body)}:{});let d;try{d=await r.json();}catch{throw Error('tipLoadFailed');}if(!r.ok){const e:any=Error(d.error||'tipUnavailable');e.diagnostic=/^TIP-(SCHEMA|COLLATION|DB)-[0-9]+$|^TIP-PHP$/.test(d.diagnostic||'')?d.diagnostic:'';throw e;}return d;}
 async load(){const generation=++this.generation;this.loading.set(true);this.error.set('');this.loadError.set(false);this.diagnostic.set('');try{const s=await this.request();if(this.destroyed||generation!==this.generation)return;this.state.set(s);if(this.mode==='booking'&&s.tip&&['creating','awaiting','processing','failed'].includes(s.tip.status))this.schedule();}catch(e:any){if(!this.destroyed&&generation===this.generation){this.loadError.set(true);this.diagnostic.set(e.diagnostic||'');}}finally{if(!this.destroyed&&generation===this.generation)this.loading.set(false);}}
 tip(){return this.state()?.tip;}
 value(){return this.kind==='percent'?Math.round((this.state()?.base||0)*(this.percent||0)/100):Math.round((this.amount||0)*100);}
 hasValue(){return (this.kind==='percent'?this.percent:this.amount)!=null;}
 valid(){const value=this.value();return value>=this.tipMin()*100&&value<=this.tipMax()*100&&(this.kind!=='percent'||(Number.isInteger(this.percent)&&this.percent!>=1&&this.percent!<=100))&&(this.kind!=='amount'||Math.abs((this.amount||0)*100-value)<.00001);}
 changeKind(kind:'percent'|'amount'){this.kind=kind;this.error.set('');}
 newTipsEnabled(){return this.tipLimits().tips_enabled!==false&&this.state()?.tipsEnabled!==false&&this.error()!=='tipNotEnabled';}
 canChoose(){return this.newTipsEnabled()&&this.state()?.eligible===true&&(!this.tip()||this.tip().status==='canceled');}
 async give(){if(!this.canChoose()||this.busy()||this.loading()||this.loadError()||!this.valid())return;this.busy.set(true);this.error.set('');clearTimeout(this.timer);try{const expected=this.value();const d=await this.request({op:'start',booking:this.booking.id,confirmed:true,kind:this.kind,value:this.kind==='percent'?this.percent:expected,expectedBase:this.state().base,lang:this.lang,anotherMethod:this.anotherMethod});if(d.tip.amount!==expected)throw Error('tipChanged');await this.handle(d);}catch(e:any){this.error.set(e.message||'tipPaymentFailed');await this.reloadQuiet();}finally{this.busy.set(false);}}
 async handle(d:any){if(this.destroyed)return;this.state.update((s:any)=>({...s,tip:d.tip}));if(['paid','refunded','disputed','canceled','processing','review'].includes(d.tip.status)){this.schedule();return;}
  if(d.mode==='checkout'){this.checkout.set(d);return;}
  if(d.mode==='card'){
   await loadScript('https://js.stripe.com/v3/',()=>typeof (window as any).Stripe==='function');if(this.destroyed)return;
   const result=await (window as any).Stripe(d.publishableKey,{locale:this.lang}).confirmCardPayment(d.clientSecret,{payment_method:d.paymentMethod});
   await this.check();if(result.error&&this.tip()?.status!=='paid')this.error.set('tipPaymentFailed');
  }
 }
 async resume(){if(this.busy())return;this.busy.set(true);this.error.set('');try{await this.handle(await this.request({op:'resume',booking:this.booking.id,confirmed:true}));}catch(e:any){this.error.set(e.message);}finally{this.busy.set(false);}}
 fetchSession=async()=>this.checkout();
 async checkoutDone(){this.checkout.set(null);this.polls=0;await this.check();}
 async check(){clearTimeout(this.timer);const generation=this.generation;try{const d=await this.request({op:'status',booking:this.booking.id});if(this.destroyed||generation!==this.generation)return;this.state.update((s:any)=>({...s,tip:d.tip}));this.error.set('');if(d.tip.status==='paid')this.checkout.set(null);this.schedule();}catch(e:any){if(!this.destroyed&&generation===this.generation)this.error.set(e.message);}}
 private schedule(){clearTimeout(this.timer);if(!this.destroyed&&this.polls<8&&['creating','processing','awaiting'].includes(this.tip()?.status)){this.timer=setTimeout(()=>{this.polls++;void this.check();},2500);}}
 private async reloadQuiet(){try{const s=await this.request();if(!this.destroyed){this.state.set(s);if(s.tip?.status==='paid'){this.error.set('');this.checkout.set(null);}}}catch{}}
 async cancel(){if(this.busy())return;this.busy.set(true);this.error.set('');clearTimeout(this.timer);try{await this.request({op:'cancel',booking:this.booking.id});this.checkout.set(null);this.polls=0;await this.reloadQuiet();}catch(e:any){this.error.set(e.message);}finally{this.busy.set(false);}}
 receipt(value:string){try{const u=new URL(value);return u.protocol==='https:'&&(u.hostname==='stripe.com'||u.hostname.endsWith('.stripe.com'))?u.href:'';}catch{return '';}}
 selectSettlement(row:any){this.settle=row;this.reference='';this.settlementConfirmed=false;this.error.set('');}
 async recordSettlement(){if(this.busy()||!this.settlementConfirmed||this.reference.trim().length<3)return;this.busy.set(true);this.error.set('');try{await this.request({op:'settle',id:this.settle.id,amount:this.settle.amount,reference:this.reference,confirmed:true});this.settle=null;await this.load();}catch(e:any){this.error.set(e.message);}finally{this.busy.set(false);}}
 next(delta:number){this.page+=delta;void this.load();}
}
