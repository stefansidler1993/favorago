import {discountDuration} from './discount-duration';
import {Component,Input} from '@angular/core';
import {FormsModule} from '@angular/forms';
import labels from './oneoff-i18n.json';
@Component({selector:'fg-discount-rule',standalone:true,imports:[FormsModule],template:`
 <div class="fields"><label>{{t('discountMode')}}<select [ngModel]="rule.mode||'once'" (ngModelChange)="rule.mode=$event" [ngModelOptions]="{standalone:true}">@for(m of modes;track m){<option [value]="m">{{m==='cycles'?duration():t(modeLabel(m))}}</option>}</select></label>
 @if(rule.mode==='cycles'){<label>{{t('discountCount')}}<input type="number" min="1" max="120" step="1" required [(ngModel)]="rule.cycles" [ngModelOptions]="{standalone:true}"></label>}
 @if(rule.mode==='window'){<label>{{t('discountStart')}}<input type="datetime-local" required [ngModel]="dateValue(rule.starts_at)" (ngModelChange)="rule.starts_at=$event" [ngModelOptions]="{standalone:true}"></label><label>{{t('discountEnd')}}<input type="datetime-local" required [ngModel]="dateValue(rule.ends_at)" (ngModelChange)="rule.ends_at=$event" [ngModelOptions]="{standalone:true}"></label>}
 </div>`,styles:[`.fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin:14px 0}label{display:grid;gap:6px;font-size:14px}input,select{box-sizing:border-box;width:100%;min-height:42px;border:1px solid #c9dbe7;border-radius:9px;padding:8px;background:white;color:#173e57}`]})
export class DiscountRuleEditor {
 @Input() rule:any={};@Input() lang='de';modes=['once','forever','cycles','window'];
 t(k:string){return (labels as any)[this.lang]?.[k]||k;}
 duration(){return discountDuration(this.rule.cycles,this.t('discountCycles'));}
 modeLabel(m:string){return ({once:'discountOnce',forever:'discountForever',cycles:'discountCycles',window:'discountWindow'} as any)[m];}
 dateValue(v:string){if(!v)return '';if(!/[Z+]/.test(v.slice(10)))return v;const date=new Date(v);if(!Number.isFinite(date.getTime()))return '';const parts=new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Zurich',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).format(date);return parts.replace(' ','T');}
}
