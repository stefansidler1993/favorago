import feedback from './feedback-i18n.localized';
import {Component, ElementRef, EventEmitter, Input, Output, ViewChild, signal} from '@angular/core';
import {Icon} from './icon';
import copy from './own-car233.json';

@Component({
  selector:'fg-own-car233',
  standalone:true,
  imports:[Icon],
  template:`
    <fieldset [attr.aria-describedby]="scope+'-car-help'">
      <legend>
        <span class="heading">
          <fg-icon name="carwash"/><span>{{labels.question}}</span>
          @if(missing){<small>{{labels.required}}</small>}
        </span>
      </legend>
      <div class="choices" [class.invalid]="missing && attempted()">
        <label [class.selected]="value===true">
          <input #first type="radio" name="hasOwnCar" value="true" data-own-car="yes"
            [checked]="value===true" required autocomplete="off" (change)="choose(true)" (invalid)="attempted.set(true)">
          {{labels.yes}}
        </label>
        <label [class.selected]="value===false">
          <input type="radio" name="hasOwnCar" value="false" data-own-car="no"
            [checked]="value===false" required autocomplete="off" (change)="choose(false)" (invalid)="attempted.set(true)">
          {{labels.no}}
        </label>
      </div>
      <div [id]="scope+'-car-help'">
        @if(missing && attempted()){<p role="alert">{{requiredMessage}}</p>}
        <p>{{labels.hint}}</p>
      </div>
    </fieldset>
  `,
  styles:`
    :host{display:block;min-width:0;line-height:1.45;overflow-wrap:anywhere;scroll-margin-block:105px}
    :host([scope=signup]){margin-bottom:18px}
    fieldset{min-inline-size:0;padding:0;border:0;margin:0;color:#102945}
    legend{max-width:100%;padding:0;margin:0;font-size:15px;letter-spacing:-.012em;font-weight:700}
    .heading{display:flex;align-items:center;gap:5px 8px;flex-wrap:wrap}
    .heading span{min-width:0;flex:1 1 auto}
    .heading fg-icon{width:21px;height:21px;color:#0863c9;flex:none}
    .heading small{font-size:12px;color:#475e77;background:#eff4fa;border-radius:12px;padding:3px 8px;font-weight:620;letter-spacing:0}
    .choices{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;max-width:368px;margin-top:10px}
    .choices label{display:flex;align-items:center;justify-content:center;flex-direction:row;gap:9px;border:1px solid #cbd9e7;border-radius:12px;min-height:46px;cursor:pointer;margin:0;padding:9px;font-size:15px;font-weight:650;color:#27445e;background:#fff}
    .choices label:hover{background:#f5faff;border-color:#8ebcde}
    .choices label.selected{color:#075ab8;border-color:#0863c9;background:#edf6ff;box-shadow:inset 0 0 0 1px #0863c9}
    .choices input[type=radio]{appearance:auto;flex:0 0 19px;width:19px;min-width:19px;height:19px;min-height:19px;padding:0;margin:0;cursor:pointer;accent-color:#0863c9;box-shadow:none;scroll-margin-block:140px}
    .choices label:has(input:focus-visible){outline:3px solid #1971c8;outline-offset:3px}
    .choices.invalid label{border-color:#b7453c}
    fieldset p{font-size:13px;line-height:1.5;font-weight:450;color:#4d6580;margin:8px 0 0}
    fieldset p[role=alert]{font-weight:650;color:#a33025}
  `
})
export class OwnCar233 {
  @Input({required:true}) lang!:keyof typeof copy;
  @Input({required:true}) scope!:'signup'|'work'|'personal';
  @Input() value:boolean|null|undefined;
  @Output() valueChange=new EventEmitter<boolean>();
  @ViewChild('first') first?:ElementRef<HTMLInputElement>;
  readonly attempted=signal(false);
  get requiredMessage(){return feedback[this.lang]?.['ownCarRequired'];}
  get labels(){return copy[this.lang];}
  get missing(){return typeof this.value!=='boolean';}
  choose(value:boolean){
    this.attempted.set(false);
    this.valueChange.emit(value);
  }
  focus(required=false){
    this.attempted.set(required);
    const field=this.first?.nativeElement;
    field?.focus({preventScroll:true});
    field?.scrollIntoView({block:'center',behavior:'instant'});
  }
}
