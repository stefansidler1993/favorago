import {Component, EventEmitter, Input, Output} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {ChfInputDirective} from './chf-input';
import {chf, chfPrefix} from './money';
import {Icon} from './icon';
import copy from './wash-settings-i18n.json';

const locations = ['center', 'authorized', 'onsite'] as const;
const assignees = ['favorago', 'provider'] as const;
const transfers = ['pickup', 'customer'] as const;
type WashOption = typeof locations[number] | typeof assignees[number] | typeof transfers[number];
export const DEFAULT_PICKUP_CENTS=1500;
const MAX_PICKUP_CENTS=100000;
export type WashPolicy = Record<WashOption,boolean> & {pickup_fee_cents:number};
type WashDraft = Record<WashOption,boolean> & {pickup_fee_cents:number|null};

function validFee(cents:number|null){
  return cents!==null&&Number.isInteger(cents)&&cents>=0&&cents<=MAX_PICKUP_CENTS;
}

export function washPolicy(saved?:Partial<WashPolicy>):WashPolicy {
  return {
    center:saved?.center ?? true,
    authorized:saved?.authorized ?? true,
    onsite:saved?.onsite ?? true,
    favorago:saved?.favorago ?? true,
    provider:saved?.provider ?? true,
    pickup:saved?.pickup ?? true,
    customer:saved?.customer ?? true,
    pickup_fee_cents:saved?.pickup_fee_cents ?? DEFAULT_PICKUP_CENTS
  };
}

export function washError(policy:WashDraft) {
  if(!locations.some(k=>policy[k]))return 'choosePlace';
  if(policy.center || policy.authorized){
    if(!transfers.some(k=>policy[k]))return 'chooseTransfer';
    if(!assignees.some(k=>policy[k]))return 'choosePerson';
  }
  return validFee(policy.pickup_fee_cents)?'':'invalidFee';
}

export function washLabels(lang:string) {
  return copy[lang as keyof typeof copy] ?? copy.de;
}

@Component({
  selector:'fg-wash-settings',
  standalone:true,
  imports:[Icon,FormsModule,ChfInputDirective],
  templateUrl:'./wash-settings.html',
  styleUrl:'./wash-settings.css'
})
export class WashSettings {
  @Input({required:true}) policy!:WashDraft;
  @Input() original?:WashPolicy;
  @Input() lang='de';
  @Input() disabled=false;
  @Output() policyChange=new EventEmitter<WashDraft>();
  readonly groups=[
    {key:'places',options:locations,problem:'choosePlace'},
    {key:'transfers',options:transfers,problem:'chooseTransfer'},
    {key:'people',options:assignees,problem:'choosePerson'}
  ] as const;
  get labels(){return washLabels(this.lang);}
  get error(){return washError(this.policy);}
  get offsite(){return this.policy.center||this.policy.authorized;}
  get restrictsAssignment(){
    return (['center','authorized',...assignees] as const).some(k=>this.original?.[k]&&!this.policy[k]);
  }
  readonly maxFee=MAX_PICKUP_CENTS/100;
  get prefix(){return chfPrefix(this.lang);}
  get fee(){return this.policy.pickup_fee_cents===null?null:this.policy.pickup_fee_cents/100;}
  get invalidMessage(){return this.labels.invalidFee.replace('{max}',chf(this.maxFee,this.lang));}
  private update(next:WashDraft){
    // Two input events can arrive before the next change-detection pass.
    // Always apply the second edit to the latest draft.
    this.policy=next;
    this.policyChange.emit(next);
  }
  setFee(francs:number|null){
    if(this.disabled)return;
    this.update({...this.policy,pickup_fee_cents:francs===null?null:Math.round(francs*100)});
  }
  setOption(key:WashOption,value:boolean){
    if(this.disabled)return;
    const next={...this.policy,[key]:value};
    if((!next.pickup||(!next.center&&!next.authorized))&&!validFee(next.pickup_fee_cents)){
      // A hidden invalid draft must neither prevent saving nor erase the saved price.
      next.pickup_fee_cents=this.original?.pickup_fee_cents??DEFAULT_PICKUP_CENTS;
    }
    this.update(next);
  }
}
