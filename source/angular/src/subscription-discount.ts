import {discountDuration} from './discount-duration';
import {Component,Input} from '@angular/core';
import labels from './task-i18n.localized';
import oneOffLabels from './oneoff-i18n.json';
import {subscriptionSaving} from './subscription-discount-math';
@Component({selector:'fg-subscription-discount',standalone:true,template:`
 @if(saving()>0||(!oneOff&&offer?.enabled&&offer?.mode==='window'&&amount>0)){<section class="offer" aria-live="polite">
 <div class="offer-heading"><strong>{{t(oneOff?'oneOffTitle':'subOfferTitle')}}</strong><span>−{{offer.percent}} % · {{oneOff?t('oneOffBadge'):offerBadge()}}</span></div>
 <div class="offer-price"><span>{{oneOff?totalLabel():t('subOfferFirst')}}</span><div>@if(saving()>0){<del>{{money(amount)}}</del>} <strong>{{money(amount-saving())}}</strong></div></div>
 @if(saving()>0){<p class="saving">{{t('subOfferSaving')}} {{money(saving())}}</p>}
 @if(!oneOff&&(offer?.mode||'once')==='once'){<p class="renewal">{{t('subOfferRenewal')}}: <strong>{{money(amount)}} / {{t('month')}}</strong></p>}
 @if(!oneOff&&offer?.mode==='forever'){<p>{{t('discountEveryNote')}}</p>}
 @if(!oneOff&&offer?.mode==='cycles'){<p>{{t('discountCountNote')}}: <strong>{{offer.cycles}}</strong>. {{t('discountAfterNote')}}: <strong>{{money(amount)}}</strong></p>}
 @if(!oneOff&&offer?.mode==='window'){<p>{{t('discountWindowNote')}}: <strong>{{date(offer.starts_at)}} – {{date(offer.ends_at)}}</strong>. {{t('discountAfterNote')}}: <strong>{{money(amount)}}</strong></p>}
 <small>{{t('subOfferNoStack')}}</small></section>}
 `,styles:[`:host{display:block}.offer{margin:12px 0;padding:14px 16px;border:1px solid #a8d9bd;border-radius:14px;background:#f0faf4;color:#163e2d}.offer-heading,.offer-price{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}.offer-heading{margin-bottom:10px;font-size:14px}.offer-heading>span{background:#13754c;color:white;border-radius:20px;padding:5px 9px;font-size:12px;font-weight:700}.offer-price strong{font-size:23px;color:#106644}.offer-price del{font-size:13px;color:#63796c;margin-right:6px}.offer p{margin:6px 0;min-height:0;line-height:1.5;font-size:13px}.offer .saving{color:#106644;font-weight:700}.offer small{display:block;font-size:12px;line-height:1.5;color:#4c685a}`]})
export class SubscriptionDiscount {
 @Input() oneOff=false;@Input() lang='de';@Input() amount=0;@Input() offer:any;
 t(key:string){return (oneOffLabels as any)[this.lang]?.[key]||(labels as any)[this.lang]?.[key]||({month:{es:'mes',de:'Monat',en:'month',fr:'mois',it:'mese'} as any}.month[this.lang])||key;}
 totalLabel(){return ({es:'Total a pagar',en:'Total to pay',de:'Zu zahlen',fr:'Total à payer',it:'Totale da pagare'} as any)[this.lang]||'Total';}
 offerBadge(){if(this.offer?.mode==='cycles')return discountDuration(this.offer.cycles,this.t('discountCycles'));return this.t(({forever:'discountForever',cycles:'discountCycles',window:'discountWindow'} as any)[this.offer?.mode]||'subOfferBadge');}
 date(v:string){return new Intl.DateTimeFormat(this.lang,{timeZone:'Europe/Zurich',dateStyle:'medium',timeStyle:'short'}).format(new Date(v));}
 saving(){return subscriptionSaving(this.amount,this.offer);}
 money(cents:number){return new Intl.NumberFormat(this.lang,{style:'currency',currency:'CHF'}).format(cents/100);}
}
