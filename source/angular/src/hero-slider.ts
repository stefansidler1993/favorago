import {Component,Input,Output,EventEmitter,OnInit,OnDestroy,signal} from '@angular/core';
import labels from './hero-slider-i18n.json';
@Component({selector:'fg-hero-slider',standalone:true,templateUrl:'./hero-slider.html',styleUrl:'./hero-slider.css'})
export class HeroSlider implements OnInit,OnDestroy {
 @Input() lang='de';@Input() reviews:any;@Output() choose=new EventEmitter<string>();
 expanded=signal(false);private touchX=0;private touchY=0;private lastSwipe=0;
 index=signal(0);reviewIndex=signal(0);paused=signal(false);hover=false;focused=false;
 readonly scenes=['cleaning','assembly','garden','carwash','companionship'];private timer?:ReturnType<typeof setInterval>;private motion?:MediaQueryList;
 get copy():any{return (labels as any)[this.lang]||labels.de;}
 get scene(){return this.scenes[this.index()];}
 get items():any[]{return this.reviews?.available?(this.reviews.items||[]).filter((r:any)=>r.text?.trim()):[];}
 get review(){return this.items[this.reviewIndex()%Math.max(this.items.length,1)];}
 ngOnInit(){this.motion=window.matchMedia('(prefers-reduced-motion: reduce)');this.paused.set(this.motion.matches);this.timer=setInterval(()=>{if(!this.expanded()&&!this.paused()&&!this.hover&&!this.focused&&!document.hidden&&!this.motion?.matches)this.move(1,false);},6500);}
 ngOnDestroy(){if(this.timer)clearInterval(this.timer);}
 move(delta:number,manual=true){this.index.set(((this.index()+delta)%this.scenes.length+this.scenes.length)%this.scenes.length);this.shiftReview(delta);if(manual)this.paused.set(true);}
 select(i:number){if(i>=0&&i<this.scenes.length&&i!==this.index())this.move(i-this.index());}
 focusOut(event:FocusEvent){this.focused=!!event.relatedTarget&&(event.currentTarget as HTMLElement).contains(event.relatedTarget as Node);}
 advance(){if(Date.now()-this.lastSwipe>500)this.move(1,false);}
 touchStart(e:TouchEvent){this.touchX=e.changedTouches[0].clientX;this.touchY=e.changedTouches[0].clientY;}
 touchEnd(e:TouchEvent){const x=e.changedTouches[0].clientX-this.touchX,y=e.changedTouches[0].clientY-this.touchY;if(Math.abs(x)>45&&Math.abs(x)>Math.abs(y)*1.5){this.lastSwipe=Date.now();this.move(x<0?1:-1,false);}}
 shiftReview(delta:number){this.expanded.set(false);const count=this.items.length;this.reviewIndex.update(i=>count?((i+delta)%count+count)%count:0);}
 nextReview(){this.shiftReview(1);}
}
