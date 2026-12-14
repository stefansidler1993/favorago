import {chfCents} from './money';
import {Component,Input} from '@angular/core';
import {visitNames210,type VisitPrice210} from './pricing210';
@Component({
 selector:'fg-price-summary210',standalone:true,
 template:`
 @if(visit;as p){
  @if(p.lines.length||p.interval!==60){
   <section aria-live="polite" class="visit-price" data-visit-price>
    <h4>{{copy.title}}</h4>
    <dl>
     <div><dt>{{copy.labor}}<small>{{p.minutes}} min × {{chf(p.rate)}} / h</small></dt><dd>{{chf(p.labor)}}</dd></div>
     @for(line of p.lines;track line.key){
      <div [attr.data-visit-fee]="line.key"><dt>{{copy[line.key]}}
       @if(line.bp){<small>+{{number(line.bp/100)}} %</small>}
       @if(line.hours){<small>&lt; {{line.hours}} h</small>}
       @if(line.km100&&line.unit){<small>{{number(line.km100/100)}} km × {{chf(line.unit)}} / km</small>}
      </dt><dd>+{{chf(line.cents)}}</dd></div>
     }
     <div class="subtotal"><dt>{{copy.total}}</dt><dd>{{chf(p.total)}}</dd></div>
    </dl>
    @if(p.interval!==60){<p>{{copy.round.replace('{n}',p.interval.toString())}}</p>}
    <p>{{copy.note}}</p>
   </section>
  }
 }`,
 styles:[`
 :host{display:contents}
 .visit-price{display:grid;gap:.55rem;background:#f6faff;border:1px solid #d4e6f8;border-radius:14px;padding:14px 16px;margin:12px 0;min-width:0;line-height:1.4;color:#15375a;overflow-wrap:anywhere}
 .visit-price h4,.visit-price p,.visit-price dl,.visit-price dd{margin:0}
 .visit-price h4{font-size:1rem}
 .visit-price dl{display:grid;gap:.5rem;font-size:.9rem}
 .visit-price dl>div{display:flex;justify-content:space-between;align-items:baseline;gap:6px;flex-wrap:wrap}
 .visit-price dd{font-weight:650;letter-spacing:-.01em;font-variant-numeric:tabular-nums}
 .visit-price dt{flex:1 1 96px}
 .visit-price small,.visit-price p{display:block;font-size:.8rem;color:#405e7a}
 .visit-price .subtotal{border-top:1px solid #d4e6f8;font-weight:700;color:#064c88;padding-top:8px}
 `]
})
export class PriceSummary210{
 @Input() lang='de';
 @Input() visit?:VisitPrice210|null;
 get copy(){return visitNames210[this.lang]??visitNames210.en;}
 chf(n:number){return chfCents(n,this.lang);}
 number(n:number){return new Intl.NumberFormat(this.lang+'-CH',{maximumFractionDigits:2}).format(n);}
}

