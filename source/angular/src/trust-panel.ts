import {chf} from './money';
import {Component,Input} from '@angular/core';
import copy from './trust-i18n.json';
@Component({selector:'fg-trust-panel',templateUrl:'./trust-panel.html',styleUrl:'./trust-panel.css'})
export class TrustPanel{
 @Input() bookingId='';@Input() lang='de';@Input() policy:any=null;@Input() compact=false;@Input() verified=false;@Input() partnerName='';
 @Input() publicSummary=false;
 t(k:string){
  if(k==='claimsValue'&&this.policy?.insurer!=='AXA')return 'FavoraGo';
  if(k==='checksHelp'&&this.publicSummary){
   const facts:Record<string,string>={
    de:'Prüfe die Deckungsgrenzen und Bedingungen für deinen Service.',
    en:'Check the coverage limits and conditions for your service.',
    es:'Consulta los límites y las condiciones de cobertura de tu servicio.',
    fr:'Vérifie les plafonds et les conditions de couverture de ton service.',
    it:'Consulta i massimali e le condizioni di copertura del tuo servizio.'
   };
   return facts[this.lang]||facts['en'];
  }
  return (copy as any)[this.lang]?.[k]||(copy as any).en[k]||k;
 }
 money(n:number){return chf(n,this.lang);}
}
