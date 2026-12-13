import {AfterViewInit,Component,ElementRef,EventEmitter,Input,OnDestroy,Output,ViewChild,signal} from '@angular/core';
import labels from './embedded-i18n.localized';
const scripts=new Map<string,Promise<void>>();
export function loadScript(src:string,ready:()=>boolean):Promise<void>{
 if(ready())return Promise.resolve();
 const prior=scripts.get(src);if(prior)return prior;
 const promise=new Promise<void>((resolve,reject)=>{
  const script=document.createElement('script');script.src=src;script.async=true;
  const timer=setTimeout(()=>finish(false),20000);
  const finish=(ok:boolean)=>{clearTimeout(timer);script.onload=null;script.onerror=null;if(ok)resolve();else{script.remove();scripts.delete(src);reject(Error('embeddedUnavailable'));}};
  script.onload=()=>finish(ready());script.onerror=()=>finish(false);document.head.appendChild(script);
 });scripts.set(src,promise);return promise;
}
@Component({selector:'fg-stripe-embedded',standalone:true,template:`
 <section class="embedded-surface" [attr.aria-busy]="loading()">
  <header><span class="embedded-security-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M12 3 4 6v5c0 5 8 10 8 10s8-5 8-10V6l-8-3Z"/><path d="m8 12 3 3 5-6"/></svg></span><div><h3>{{t(mode==='checkout'?'embeddedPayTitle':'embeddedBankTitle')}}</h3><p>{{t(mode==='checkout'?'embeddedPayHint':'embeddedBankHint')}}</p></div></header>
  @if(loading()){<p class="embedded-loading" role="status"><span class="search-spinner" aria-hidden="true"></span>{{t('embeddedLoading')}}</p>}
  @if(error()){<p role="alert">{{t(error())}}</p><button type="button" class="button outline" (click)="start()">{{t('embeddedRetry')}}</button>}
  @if(pending()){<p role="status">{{t('embeddedPending')}}</p>}
  <div #host class="embedded-host"></div>
  <button type="button" class="button outline" (click)="closed.emit()">{{t('embeddedClose')}}</button>
 </section>`,styles:[`:host{display:block;box-sizing:border-box;min-width:0;width:100%;max-width:100%}.embedded-surface{box-sizing:border-box;width:100%;min-width:0;margin:16px 0;padding:clamp(12px,1.5vw,20px);border:1px solid #cfe1ec;border-radius:24px;background:linear-gradient(180deg,#f3f9ff 0,#fff 160px);box-shadow:0 8px 24px #123d5c08}.embedded-surface header{display:flex;align-items:flex-start;gap:14px;padding-bottom:20px;border-bottom:1px solid #dce8f2}.embedded-surface header>div{min-width:0}.embedded-security-mark{display:grid;place-items:center;flex:0 0 44px;height:44px;background:#e6f6ee;border-radius:14px;color:#008a52}.embedded-security-mark svg{width:25px;height:25px}.embedded-surface header p{color:#536b80;line-height:1.6;margin:8px 0 0;font-size:14px}.embedded-host{box-sizing:border-box;min-width:0;width:100%;max-width:100%;height:auto;margin:16px 0}.embedded-host:empty{margin:0}.embedded-loading{display:flex;align-items:center;gap:12px;padding:18px 0;color:#38566e}.embedded-surface h3{color:#123751;margin:0;font-size:clamp(18px,2.4vw,22px);line-height:1.35}.embedded-surface>button{margin-top:16px}.embedded-surface [role=alert]{padding:14px;border-radius:12px;background:#fff3f1;color:#9b3326}.embedded-surface [role=status]:not(.embedded-loading){padding:16px;border-radius:12px;background:#edf6fc;color:#234e6c}@media(max-width:480px){.embedded-surface{padding:16px 12px;border-radius:18px}.embedded-surface header{gap:10px}.embedded-security-mark{flex-basis:36px;height:36px}.embedded-surface>button{width:100%}}`]})
export class StripeEmbedded implements AfterViewInit,OnDestroy{
 @Input() mode:'checkout'|'onboarding'|'management'='checkout';@Input() lang='de';
 @Input({required:true}) fetchSession!:()=>Promise<any>;
 @Output() updated=new EventEmitter<void>();@Output() closed=new EventEmitter<void>();
 @ViewChild('host',{static:true}) host!:ElementRef<HTMLElement>;
 loading=signal(true);error=signal('');pending=signal(false);
 private generation=0;private checkout:any;private connect:any;
 t(k:string){return (labels as any)[this.lang]?.[k]||(labels as any).en[k]||k;}
 ngAfterViewInit(){void this.start();}
 private clear(){this.checkout?.destroy();this.checkout=null;if(this.connect)void Promise.resolve(this.connect.logout()).catch(()=>{});this.connect=null;this.host.nativeElement.replaceChildren();}
 ngOnDestroy(){++this.generation;this.clear();}
 async start(){
  const generation=++this.generation;this.clear();this.loading.set(true);this.error.set('');this.pending.set(false);
  const active=()=>generation===this.generation;
  try{
   const data=await this.fetchSession();if(!active())return;
   if(!data)throw Error('embeddedUnavailable');
   if(data.pending){this.pending.set(true);return;}
   if(!data.clientSecret||!data.publishableKey)throw Error('embeddedUnavailable');
   if(this.mode==='checkout'){
    await loadScript('https://js.stripe.com/v3/',()=>typeof (window as any).Stripe==='function');if(!active())return;
    const checkout=await (window as any).Stripe(data.publishableKey,{locale:this.lang}).initEmbeddedCheckout({
     fetchClientSecret:async()=>data.clientSecret,
     onComplete:()=>{if(!active())return;this.checkout?.destroy();this.checkout=null;this.pending.set(true);this.updated.emit();}
    });if(!active()){checkout.destroy();return;}this.checkout=checkout;checkout.mount(this.host.nativeElement);
   }else{
    await loadScript('https://connect-js.stripe.com/v1.0/connect.js',()=>typeof (window as any).StripeConnect?.init==='function');if(!active())return;
    let first=data;
    this.connect=(window as any).StripeConnect.init({publishableKey:data.publishableKey,locale:this.lang,
     fetchClientSecret:async()=>{if(!active())throw Error('closed');const session=first||await this.fetchSession();first=null;if(!session?.clientSecret)throw Error('embeddedUnavailable');return session.clientSecret;},
     appearance:{overlays:'dialog',variables:{colorPrimary:'#0065b8',borderRadius:'12px',fontFamily:'Arial, sans-serif'}}
    });
    const banner=this.connect.create('notification-banner');this.host.nativeElement.appendChild(banner);
    const component=this.connect.create(this.mode==='onboarding'?'account-onboarding':'account-management');
    for(const item of [banner,component])item.setOnLoadError?.(()=>{if(active())this.error.set('embeddedUnavailable');});
    if(this.mode==='onboarding')component.setOnExit(()=>{if(active())this.updated.emit();});
    this.host.nativeElement.appendChild(component);
   }
  }catch(e:any){if(active())this.error.set((labels as any).en[e.message]?e.message:'embeddedUnavailable');}
  finally{if(active())this.loading.set(false);}
 }
}
