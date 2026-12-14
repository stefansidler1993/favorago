import {Component, Input, computed, signal} from '@angular/core';
import type {App} from './app';
import {TrustPanel} from './trust-panel';
import {Icon} from './icon';
import trustCopy from './trust-i18n.json';
import approvalCopy from './trust214-i18n.json';
import sliderCopy from './hero-slider-i18n.json';

interface PublicOpinion {
 service: string;
 rating: number;
 text: string;
 authorName?: string;
 created?: number;
}
const singular = {
 de:'geteilte Bewertung', en:'shared rating', es:'valoración compartida',
 fr:'évaluation partagée', it:'valutazione condivisa'
};

@Component({
 selector:'fg-home-trust213',standalone:true,imports:[TrustPanel,Icon],
 templateUrl:'./home-trust213.html',styleUrl:'./home-trust213.css'
})
export class HomeTrust213 {
 @Input({required:true}) app!:App;
 expanded=signal(false);
 opened=signal<string|null>(null);
 readonly stars=[1,2,3,4,5];
 t(key:string){return this.app.t(key);}
 get copy(){return sliderCopy[this.app.lang()];}
 // Explain the booking badge and customer options without assuming every provider is verified.
 get verifiedTitle(){return trustCopy[this.app.lang()].verifiedShort;}
 get approval(){return approvalCopy[this.app.lang()];}
 get one(){return singular[this.app.lang()];}

 // The public API only supplies a short name when publication was authorised.
 // Never infer a name from the signed-in account or from service records.
 readonly feed=computed(()=>{
  const source=this.app.data().publicReviews;
  if(!source?.available)return null;
  const items:PublicOpinion[]=Array.isArray(source.items)?source.items:[];
  const rows=items.filter(r=>Number.isInteger(r?.rating)&&r.rating>=1&&r.rating<=5).map((r,i)=>{
   const date=Number(r.created);
   const text=String(r.text??'').trim();
   return {
    key:i+'-'+r.service+'-'+date, service:r.service, rating:r.rating, text,
    author:r.authorName?.trim(), date:date>0&&Number.isFinite(new Date(date).getTime())?date:0,
    long:text.length>220||text.split('\n').length>4
   };
  });
  const total=Number(source.total);
  const score=Number(source.average);
  return {
   rows:total>0?rows:[],
   total:Number.isInteger(total)&&total>0?total:0,
   score:score>=1&&score<=5?score:null
  };
 });
 readonly policy=computed(()=>{
  const p=this.app.data().insurance;
  return p?.active===true&&Number.isFinite(p.per_claim_chf)&&p.per_claim_chf>0&&
    Number.isFinite(p.annual_limit_chf)&&p.annual_limit_chf>0?p:null;
 });
 more(list:HTMLElement,button:HTMLElement){
  this.expanded.update(value=>!value);
  this.opened.set(null);
  requestAnimationFrame(()=>{
   if(!list.isConnected)return;
   const target=this.expanded()?list.querySelector<HTMLElement>('article:nth-child(4)'):button;
   target?.focus({preventScroll:true});
   target?.scrollIntoView({block:'nearest',behavior:'instant'});
  });
 }
}
