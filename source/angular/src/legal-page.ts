import {Component,Input} from '@angular/core';
import content from './legal-content.json';
import {Icon} from './icon';
type LegalLanguage='de'|'en'|'es'|'fr'|'it';
@Component({selector:'fg-legal-page',standalone:true,imports:[Icon],templateUrl:'./legal-page.html',styleUrl:'./legal-page.css'})
export class LegalPage {
 @Input() lang:LegalLanguage='de';
 @Input() compact=false;
 @Input() kind:'terms'|'privacy'='terms';
 get copy(){return content[this.lang]||content.de;}
 get sections(){return this.copy[this.kind];}
 sectionId(index:number){return 'legal-'+this.kind+'-'+index;}
 jump(index:number){const heading=document.getElementById(this.sectionId(index));if(heading){heading.focus({preventScroll:true});heading.scrollIntoView({block:'start',behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});}}
}
