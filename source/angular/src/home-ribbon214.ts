import {Component,computed,Input,OnDestroy,OnInit,signal} from '@angular/core';
import type {App} from './app';
import {Icon} from './icon';
import labels from './ribbon214-i18n.json';

@Component({
 selector:'fg-home-ribbon214', standalone:true, imports:[Icon],
 templateUrl:'./home-ribbon214.html', styleUrl:'./home-ribbon214.css'
})
export class HomeRibbon214 implements OnInit, OnDestroy {
 @Input({required:true}) app!:App;
 readonly duration=5000;
 readonly paused=signal(false);
 readonly cycle=signal(0);
 readonly copy=computed(()=>labels[this.app.lang()]);
 readonly messages=computed(()=>{
  const data=this.app.data(),t=this.copy();
  const list=[{icon:'shield',text:t.profile},{icon:'check',text:t.price}];
  if(data.paymentsEnabled)list.push({icon:'card',text:data.twintEnabled?t.twint:t.payment});
  if(data.publicReviews?.available&&data.publicReviews.total>0)list.push({icon:'message',text:t.reviews});
  list.push({icon:'help',text:t.help});
  return list.map(({icon,text})=>{
   const [lead,body]=text.split(' · ');
   return {icon,lead,body};
  });
 });
 // The icon identifies each topic across languages and optional payment/review changes.
 private readonly selected=signal('shield');
 readonly current=computed(()=>this.messages().find(line=>line.icon===this.selected())??this.messages()[0]);
 readonly departing=signal<string|null>(null);
 readonly backwards=signal(false);
 private timer?:ReturnType<typeof setTimeout>;
 private motion?:MediaQueryList;
 private readonly respectMotion=()=>{
  if(this.motion?.matches){
   this.departing.set(null);
   this.paused.set(true);
   this.schedule();
  }
 };
 private readonly visibilityChanged=()=>{
  this.departing.set(null);
  this.schedule();
 };
 ngOnInit(){
  this.motion=window.matchMedia('(prefers-reduced-motion: reduce)');
  this.paused.set(this.motion.matches);
  this.motion.addEventListener('change',this.respectMotion);
  document.addEventListener('visibilitychange',this.visibilityChanged);
  this.schedule();
 }
 private schedule(){
  clearTimeout(this.timer);
  if(this.paused()||document.hidden)return;
  this.cycle.update(n=>n+1);
  this.timer=setTimeout(()=>this.move(1),this.duration);
 }
 move(by:1|-1){
  const items=this.messages(),current=this.current();
  const next=items[(items.indexOf(current)+by+items.length)%items.length];
  this.backwards.set(by<0);
  this.departing.set(this.motion?.matches?null:current.icon);
  this.selected.set(next.icon);
  this.schedule();
 }
 toggle(){
  this.paused.update(value=>!value);
  this.schedule();
 }
 ngOnDestroy(){
  clearTimeout(this.timer);
  this.motion?.removeEventListener('change',this.respectMotion);
  document.removeEventListener('visibilitychange',this.visibilityChanged);
 }
}
