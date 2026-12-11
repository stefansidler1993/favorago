import {Component,Input} from '@angular/core';
import copy from './trust-i18n.json';
@Component({selector:'fg-trust-panel',templateUrl:'./trust-panel.html',styleUrl:'./trust-panel.css'})
export class TrustPanel{
 @Input() bookingId='';@Input() lang='de';@Input() policy:any=null;@Input() compact=false;@Input() verified=false;@Input() partnerName='';
 t(k:string){return (copy as any)[this.lang]?.[k]||(copy as any).en[k]||k;}
 money(n:number){return new Intl.NumberFormat(this.lang+'-CH',{style:'currency',currency:'CHF',maximumFractionDigits:0}).format(n);}
}
