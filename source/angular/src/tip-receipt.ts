import {Component,Input,ViewChild,ElementRef,OnChanges,OnDestroy,signal} from '@angular/core';
import {downloadTipReceipt} from './tip-receipt-download';
import labels from './tips-i18n.json';

@Component({selector:'fg-tip-receipt',standalone:true,templateUrl:'./tip-receipt.html',styleUrl:'./tip-receipt.css'})
export class TipReceipt implements OnChanges,OnDestroy{
 @Input({required:true}) booking='';@Input() lang='de';@Input() csrf='';
 source=signal(false);loading=signal(false);downloading=signal(false);error=signal('');downloadError=signal(false);
 private url='';private generation=0;private observer?:ResizeObserver;
 @ViewChild('frame') set frame(ref:ElementRef<HTMLIFrameElement>|undefined){if(ref&&this.url)ref.nativeElement.src=this.url;}
 t(k:string):string{return (labels as any)[this.lang]?.[k]||(labels as any).en[k]||k;}
 ngOnChanges(){void this.load();}
 ngOnDestroy(){++this.generation;this.clear();}
 private clear(){this.observer?.disconnect();this.observer=undefined;this.source.set(false);if(this.url)URL.revokeObjectURL(this.url);this.url='';}
 async load(){const generation=++this.generation;this.clear();this.loading.set(true);this.error.set('');this.downloadError.set(false);
  try{const response=await fetch('/api/tips?document=receipt&booking='+encodeURIComponent(this.booking)+'&lang='+encodeURIComponent(this.lang),{credentials:'same-origin',cache:'no-store'});
   if(!response.ok)throw Error();const data=await response.json();if(typeof data.html!=='string'||!data.html.startsWith('<!doctype html>'))throw Error();
   if(generation!==this.generation)return;
   // Only our authenticated server template becomes a local URL. The sandbox
   // blocks scripts/forms/popups; its CSP permits only inline styles and images.
   this.url=URL.createObjectURL(new Blob([data.html],{type:'text/html'}));this.source.set(true);
  }catch{if(generation===this.generation)this.error.set('tipReceiptLoadError');}finally{if(generation===this.generation)this.loading.set(false);}
 }
 fit(frame:HTMLIFrameElement){this.observer?.disconnect();const body=frame.contentDocument?.body;if(!body)return;
  const resize=()=>{frame.style.height=Math.ceil(body.getBoundingClientRect().height)+4+'px';};resize();this.observer=new ResizeObserver(resize);this.observer.observe(body);
 }
 async download(){if(this.downloading())return;this.downloading.set(true);this.downloadError.set(false);try{await downloadTipReceipt(this.booking,this.lang,this.csrf);}catch{this.downloadError.set(true);}finally{this.downloading.set(false);}}
}
