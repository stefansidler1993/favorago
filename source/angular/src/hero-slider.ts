import {Component,computed,ElementRef,EventEmitter,input,Input,linkedSignal,OnDestroy,OnInit,Output,signal,ViewChild} from '@angular/core';
import labels from './hero-slider-i18n.json';

const images:Record<string,string>={
 cleaning:'/images/favorago-slider-cleaning-v182.webp',
 assembly:'/images/favorago-slider-assembly-v182.webp',
 garden:'/images/favorago-slider-garden-v182.webp',
 carwash:'/images/favorago-slider-carwash-v182.webp',
 companionship:'/images/favorago-slider-companionship-v182.webp'
};

interface Opinion214 {
 service:string;
 rating:number;
 text:string;
 authorName?:string;
}
interface ReviewFeed214 {
 available:boolean;
 total:number;
 items?:Opinion214[];
}

@Component({selector:'fg-hero-slider',standalone:true,templateUrl:'./hero-slider.html',styleUrl:'./hero-slider.css'})
export class HeroSlider implements OnInit, OnDestroy {
 @Input() lang='de';
 @Output() choose=new EventEmitter<string>();
 readonly cover=input<string>('');
 readonly ids=input.required<readonly string[]>();
 readonly services=input.required<{id:string;name:string}[]>();
 readonly reviews=input<ReviewFeed214|null>();
 readonly broken=signal('');
 readonly custom=computed(()=>!!this.cover()&&this.cover()!==this.broken());
 // An administrator's cover is independent of the examples and never links to an unrelated service.
 readonly scenes=computed(()=>this.custom()?['cover']:this.ids());
 readonly index=linkedSignal({source:this.scenes,computation:()=>0});
 readonly outgoing=linkedSignal({source:this.scenes,computation:()=>-1});
 readonly scene=computed(()=>this.scenes()[this.index()]);
 readonly name=computed(()=>this.services().find(c=>c.id===this.scene())?.name);
 readonly paused=signal(false);
 readonly expanded=signal(false);
 // Only published comments supplied by the public endpoint. Keep the service label
 // together with every quote, including reviews of services without a slide.
 readonly opinions=computed(()=>{
  const feed=this.reviews();
  if(!feed?.available||!(Number(feed.total)>0)||!Array.isArray(feed.items)||this.custom())return [];
  const services=this.services();
  return feed.items.flatMap(row=>{
   const service=services.find(item=>item.id===row?.service);
   if(!service||!Number.isInteger(row.rating)||row.rating<1||row.rating>5)return [];
   const text=typeof row.text==='string'?row.text.trim():'';
   if(!text||/\S+@\S+/.test(text))return [];
   const author=typeof row.authorName==='string'?row.authorName.trim():'';
   return [{id:service.id,service:service.name,text,rating:row.rating,author:author.includes('@')?'':author}];
  });
 });
 readonly reviewOffset=linkedSignal({source:this.scene,computation:()=>0});
 readonly review=computed(()=>{
  const rows=this.opinions();
  if(!rows.length)return null;
  const first=rows.findIndex(row=>row.id===this.scene());
  const start=first<0?this.index():first;
  return rows[(start+this.reviewOffset())%rows.length];
 });
 private reviewDialog?:HTMLDialogElement;
 @ViewChild('fullReview') set fullReview(ref:ElementRef<HTMLDialogElement>|undefined){
  this.reviewDialog=ref?.nativeElement;
  this.showReview();
 }
 private showReview(){
  const dialog=this.reviewDialog;
  if(dialog?.isConnected&&!dialog.open&&this.expanded())dialog.showModal();
 }
 read(){
  this.paused.set(true);
  this.expanded.set(true);
  // Reopening with Enter can precede delivery of the previous native close event.
  this.showReview();
 }
 private touchX=0;
 private touchY=0;
 private touching=false;
 private dragged=false;
 private timer?:ReturnType<typeof setInterval>;
 private motion?:MediaQueryList;
 private readonly motionChanged=()=>{if(this.motion?.matches)this.paused.set(true);};
 hover=false;
 focused=false;
 get copy():any{return (labels as any)[this.lang]||labels.de;}
 photo(id:string){return id==='cover'?this.cover():images[id];}
 showPhoto(i:number){
  return i===this.index() || i===this.outgoing() || (!this.paused() && i===(this.index()+1)%this.scenes().length);
 }
 ngOnInit(){
  this.motion=window.matchMedia('(prefers-reduced-motion: reduce)');
  this.motionChanged();
  this.motion.addEventListener('change',this.motionChanged);
  this.timer=setInterval(()=>{
   if(!this.paused()&&!this.hover&&!this.focused&&!this.touching&&!document.hidden)this.move(1,false);
  },7500);
 }
 ngOnDestroy(){
  if(this.timer)clearInterval(this.timer);
  this.motion?.removeEventListener('change',this.motionChanged);
 }
 move(delta:number,manual=true){
  const count=this.scenes().length;
  if(count<2)return;
  this.outgoing.set(this.index());
  this.index.update(i=>(i+delta+count)%count);
  if(manual)this.paused.set(true);
 }
 togglePlayback(){
  this.paused.update(p=>!p);
  if(!this.paused())this.focused=false;
 }
 focusOut(event:FocusEvent){
  this.focused=!!event.relatedTarget&&(event.currentTarget as HTMLElement).contains(event.relatedTarget as Node);
 }
 touchStart(e:TouchEvent){
  this.touching=e.touches.length===1;
  this.dragged=!this.touching;
  this.touchX=e.changedTouches[0].clientX;
  this.touchY=e.changedTouches[0].clientY;
 }
 touchCancel(){this.dragged=true;this.touching=false;}
 touchEnd(e:TouchEvent){
  if(!this.touching)return;
  this.touching=false;
  const x=e.changedTouches[0].clientX-this.touchX,y=e.changedTouches[0].clientY-this.touchY;
  this.dragged=Math.abs(x)>12||Math.abs(y)>12;
  if(Math.abs(x)>45&&Math.abs(x)>Math.abs(y)*1.5)this.move(x<0?1:-1);
 }
 pointerStart(){this.dragged=false;}
 openPhoto(event:MouseEvent){
  // A browser may synthesize a click at the end of a swipe. Keyboard clicks have detail zero.
  if(!this.custom()&&this.name()&&(!this.dragged||event.detail===0))this.choose.emit(this.scene());
  this.dragged=false;
 }
}
