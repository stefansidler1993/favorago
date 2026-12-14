import {Directive, ElementRef, forwardRef, Input, OnChanges} from '@angular/core';
import {ControlValueAccessor, NG_VALIDATORS, NG_VALUE_ACCESSOR, ValidationErrors, Validator} from '@angular/forms';
import {chf, chfNumber, parseChf} from './money';

const messages = {
  es: ['Introduce un importe válido con un máximo de dos decimales.', 'Mínimo', 'Máximo', 'Incremento'],
  de: ['Gib einen gültigen Betrag mit höchstens zwei Dezimalstellen ein.', 'Minimum', 'Maximum', 'Schrittweite'],
  fr: ['Saisissez un montant valide avec deux décimales au maximum.', 'Minimum', 'Maximum', 'Incrément'],
  it: ['Inserisci un importo valido con al massimo due decimali.', 'Minimo', 'Massimo', 'Incremento'],
  en: ['Enter a valid amount with up to two decimal places.', 'Minimum', 'Maximum', 'Increment']
};

// Display a grouped amount when idle. While editing, leave the caret and
// incomplete decimal text alone. The ngModel and API always use numbers.
@Directive({
  selector:'input[fgChf]',
  standalone:true,
  providers:[
    {provide:NG_VALUE_ACCESSOR,useExisting:forwardRef(()=>ChfInputDirective),multi:true},
    {provide:NG_VALIDATORS,useExisting:forwardRef(()=>ChfInputDirective),multi:true}
  ],
  host:{
    'inputmode':'decimal', '[attr.fgChf]':'fgChf',
    '[attr.min]':'min','[attr.max]':'max','[attr.step]':'step',
    '(input)':'edit()', '(blur)':'finish()', '(focus)':'start()'
  }
})
export class ChfInputDirective implements ControlValueAccessor, Validator, OnChanges {
  @Input() fgChf='de';
  // Retain the parsing language of an unfinished or invalid draft. Changing
  // language updates the presentation only and must never change ngModel.
  private inputLang='de';
  @Input() min: string|number|null = null;
  @Input() max: string|number|null = null;
  @Input() step: string|number|null = '0.01';
  private change: (value:number|null)=>void = ()=>{};
  private touch = ()=>{};
  private revalidate = ()=>{};
  private readonly input: HTMLInputElement;
  private error = '';
  constructor(ref:ElementRef<HTMLInputElement>){this.input=ref.nativeElement;}

  registerOnChange(fn:(value:number|null)=>void){this.change=fn;}
  registerOnTouched(fn:()=>void){this.touch=fn;}
  registerOnValidatorChange(fn:()=>void){this.revalidate=fn;}
  validate():ValidationErrors|null {return this.error?{chf:true}:null;}
  setDisabledState(disabled:boolean){this.input.disabled=disabled;}
  ngOnChanges(){
    const value=parseChf(this.input.value,this.inputLang);
    if(value!==undefined && this.fgChf!==this.inputLang){
      this.inputLang=this.fgChf;
      const grouped=this.input.readOnly||this.input!==this.input.ownerDocument.activeElement;
      if(value!==null)this.input.value=chfNumber(value,this.inputLang,grouped);
    }
    this.check(value);
    this.revalidate();
  }
  writeValue(value:number|null|undefined){
    if(this.input===this.input.ownerDocument.activeElement && (parseChf(this.input.value,this.inputLang)??null)===(value??null))return;
    this.inputLang=this.fgChf;
    this.input.value=value==null||String(value)===''?'':chfNumber(value,this.inputLang);
    this.check(parseChf(this.input.value,this.inputLang));
  }
  start(){
    if(this.input.readOnly)return;
    const value=parseChf(this.input.value,this.inputLang);
    if(value!=null)this.input.value=chfNumber(value,this.inputLang,false);
  }
  edit(){
    this.inputLang=this.fgChf;
    const value=parseChf(this.input.value,this.inputLang);
    this.check(value);
    this.change(value??null);
  }
  finish(){
    const value=parseChf(this.input.value,this.inputLang);
    this.check(value);
    if(value!==undefined)this.input.value=value===null?'':chfNumber(value,this.inputLang);
    this.touch();
  }
  private check(value:number|null|undefined){
    const lang=this.fgChf as keyof typeof messages;
    const copy=messages[lang]??messages.en;
    const min=this.min==null?0:Number(this.min);
    const max=this.max==null?Infinity:Number(this.max);
    const step=Number(this.step);
    let error='';
    if(value===undefined)error=copy[0];
    else if(value!==null){
      if(value<min)error=copy[1]+' '+chf(min,lang);
      else if(value>max)error=copy[2]+' '+chf(max,lang);
      else if(step>0 && (Math.round(value*100)-Math.round(min*100))%Math.round(step*100))error=copy[3]+' '+chf(step,lang);
    }
    this.error=error;
    this.input.setCustomValidity(error);
  }
}

