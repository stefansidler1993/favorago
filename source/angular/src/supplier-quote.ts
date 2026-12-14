import {FormsModule} from '@angular/forms';
import {ChfInputDirective} from './chf-input';
import {chfCents} from './money';
import {Component, EventEmitter, Input, Output} from '@angular/core';
import labels from './service-requirements-i18n.json';
import admin from './supply-admin-i18n.json';
import {snapshotSupplyCents, supplyOptionFee} from './service-supplies';

type Choice={answer:string,cents:number|null};
export type SupplyQuoteValues=Record<string,Choice>;
const owners=['supply_customer','supply_provider','supply_favorago'];
function pendingRows(snapshot:any) {
 if(snapshot?.supply_policy!=='owner-v1')return [];
 return (snapshot.supplies||[]).filter((f:any)=>{
  const who=snapshot.answers?.[f.key];
  return f.type==='select'&&(who==='supply_advice'||(owners.slice(1).includes(who)&&supplyOptionFee(f,who)===null));
 });
}
export function supplyQuotedTotal(snapshot:any,values:SupplyQuoteValues={}):number|null {
 let total=snapshotSupplyCents(snapshot);
 for(const field of pendingRows(snapshot)){
  const v=values[field.key];
  if(!v?.answer||v.cents===null||!Number.isSafeInteger(v.cents)||v.cents<0||v.cents>1000000)return null;
  total+=v.cents;
 }
 return total;
}
@Component({
 selector:'fg-supplier-quote',standalone:true,imports:[FormsModule,ChfInputDirective],
 template:`
 @if(rows.length){
  <section class="supplier-quote">
   <h4>{{t('supply_heading')}}</h4>
   @for(field of rows;track field.key){
    <div class="supplier-row" [attr.data-quote-supply]="field.key">
     <label>{{t(field.key)}}
      @if(advice(field)){
       <select [attr.name]="'owner-'+field.key" required [value]="choice(field)"
        (change)="choose(field,$any($event.target).value)">
        <option value="">—</option>
        @for(option of allowed(field);track option){<option [value]="option">{{t(option)}}</option>}
       </select>
      }@else{<strong>{{t(choice(field))}}</strong>}
     </label>
     @if(choice(field);as who){
      @if(fixed(field,who)===null){
       <label>{{feeLabel}}
        <input type="text" [fgChf]="lang" min="0" max="10000" step="0.01" required inputmode="decimal"
         [attr.name]="'quote-'+field.key" [ngModel]="price(field)" [ngModelOptions]="{standalone:true}" (ngModelChange)="enter(field,$event)">
       </label>
      }@else{<strong>{{money(fixed(field,who)!)}}</strong>}
     }
    </div>
   }
   @if(visits&&total!==null){<p aria-live="polite">{{t('supply_monthlyExtras')}} · {{money(total)}} × {{visits}} = <strong>{{money(total*visits)}}</strong></p>}
  </section>
 }`,
 styles:[`
 :host{display:block;min-width:0}
 .supplier-quote{background:#f4f9fe;border:1px solid #cfe2ef;border-radius:14px;padding:14px;margin-block:12px;color:#173856}
 h4,p{margin:0;overflow-wrap:anywhere}
 .supplier-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(180px,100%),1fr));gap:10px;align-items:end;margin-top:10px}
 .supplier-row + .supplier-row,p{border-top:1px solid #d7e6f2;padding-top:10px}
 p{margin-top:10px}
 label{min-width:0;overflow-wrap:anywhere}input,select{box-sizing:border-box;width:100%;min-width:0}
 strong{display:block;padding-block:8px;color:#095683}p strong{display:inline}
 `]
})
export class SupplierQuote {
 @Input() snapshot:any;
 @Input() lang='de';
 @Input() visits:number|null=null;
 @Input() values:SupplyQuoteValues={};
 @Output() valuesChange=new EventEmitter<SupplyQuoteValues>();
 t(key:string){return (labels as any)[this.lang]?.[key]||key;}
 get feeLabel(){return (admin as any)[this.lang].label;}
 get rows():any[]{return pendingRows(this.snapshot);}
 get total(){return supplyQuotedTotal(this.snapshot,this.values);}
 advice(f:any){return this.snapshot.answers[f.key]==='supply_advice';}
 choice(f:any){return this.advice(f)?this.values?.[f.key]?.answer||'':this.snapshot.answers[f.key];}
 allowed(f:any){const on=owners.filter(o=>f.options.includes(o));return on.length?on:owners;}
 fixed(f:any,who:string){return who==='supply_customer'?0:f.options.includes(who)?supplyOptionFee(f,who):null;}
 choose(f:any,who:string){this.update(f,who,this.fixed(f,who));}
 price(f:any){const cents=this.values?.[f.key]?.cents;return cents==null?null:cents/100;}
 enter(f:any,value:number|null){
  this.update(f,this.choice(f),value!==null&&Number.isFinite(value)&&value>=0&&value<=10000?Math.round(value*100):null);
 }
 update(f:any,answer:string,cents:number|null){
  this.valuesChange.emit({...this.values,[f.key]:{answer,cents}});
 }
 money(cents:number){return chfCents(cents,this.lang);}
}
