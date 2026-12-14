import {Component,Input,OnDestroy,signal} from '@angular/core';
import {FormsModule} from '@angular/forms';
import type {App} from './app';
import {Address} from './address';
import {Icon} from './icon';
import labels from './home213-i18n.json';

const journey = {
 how:{title:'howTitle',intro:'howIntro',action:'find',second:'help',section:'journeyCustomerTitle',
      next:'journeyCustomerReady',body:'journeyCustomerNext',icons:['calendar','search','message'],
      images:['cleaning','garden','companionship'],prefix:'step'},
 partner:{title:'partnerTitle',intro:'partnerSub',action:'join',second:'help',section:'journeyPartnerTitle',
      next:'journeyPartnerReady',body:'journeyPartnerNext',icons:['user','search','check'],
      images:['garden','carwash','assembly'],prefix:'partnerStep'},
 business:{title:'businessHeadline',intro:'businessIntro',action:'businessContact',second:'how',section:'businessSection',
      next:'businessNext',body:'businessNextText',icons:['cleaning','assembly','digital'],
      images:['assembly','cleaning','carwash'],prefix:'businessCard'},
 about:{title:'aboutHeadline',intro:'aboutIntro',action:'find',second:'how',section:'aboutSection',
      next:'aboutNext',body:'aboutNextText',icons:['clock','message','shield'],
      images:['companionship','garden','cleaning'],prefix:'aboutCard'}
} as const;

@Component({
 selector:'fg-public219',standalone:true,imports:[Icon,FormsModule,Address],
 templateUrl:'./public219.html',styleUrl:'./public219.css'
})
export class Public219 implements OnDestroy {
 @Input({required:true}) app!:App;
 readonly steps=[1,2,3];
 readonly selected=signal<{route:string,index:number}|null>(null);
 t(key:string){return this.app.t(key);}
 copy(key:keyof typeof labels.en){return labels[this.app.lang()][key];}
 story(){return journey[this.app.route() as keyof typeof journey]||journey.how;}
 focusStep(){const p=this.selected();return p?.route===this.app.route()?p.index:0;}
 title(key:string){
  const value=this.t(key);
  const pos=value.search(/[.,] /);
  return pos>0?[value.slice(0,pos+1),value.slice(pos+2)]:[value,''];
 }
 action(){
  switch(this.app.route()){
   case 'business':this.app.support('business');break;
   case 'partner':this.app.join();break;
   default:this.app.go('services');
  }
 }
 open(id:string){this.app.open({type:'service',service:id});}
 showResults(){
  const heading=document.getElementById('service-results219');
  heading?.focus({preventScroll:true});
  heading?.scrollIntoView({block:'start',behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});
 }
 ngOnDestroy(){this.app.searchFocused=false;}
}
