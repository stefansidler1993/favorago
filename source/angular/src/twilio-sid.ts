import {Component,EventEmitter,Input,Output} from '@angular/core';
import {controlText} from './control-i18n';

export type SidKind = 'AC'|'VA'|'MG';
const formats: Record<SidKind,RegExp> = {
 AC:/^AC[0-9a-fA-F]{32}$/, VA:/^VA[0-9a-fA-F]{32}$/, MG:/^MG[0-9a-fA-F]{32}$/
};

export function sidIssue(kind:SidKind, value:string, required=false):string {
 if(!value)return required?'sidRequired':'';
 if(formats[kind].test(value))return '';
 const prefix=value.slice(0,2).toUpperCase();
 if(prefix!==kind && Object.hasOwn(formats,prefix))return 'sidWrong'+prefix;
 return 'sidFormat';
}

@Component({
 selector:'fg-twilio-sid',standalone:true,
 template:`
  <input #input [id]="inputId" type="text" dir="ltr" [value]="value" [disabled]="disabled"
   [attr.aria-label]="label" [attr.aria-invalid]="issue?'true':null" [attr.aria-describedby]="inputId+'-feedback'"
   autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" [placeholder]="kind+'…'"
   (input)="edit(input)">
  <p [id]="inputId+'-feedback'" aria-live="polite" [class.invalid]="!!issue">
   {{copy(issue || 'sidHelp'+kind)}}
  </p>
  @if(kind==='MG' && (issue==='sidWrongAC'||issue==='sidWrongVA')){
   <a target="_blank" rel="noopener" [href]="'#admin?tab=settings&field='+(issue==='sidWrongAC'?'twilio_sid':'twilio_verify_service')">{{copy('sidSettings')}} <span aria-hidden="true">↗</span></a>
  }
 `,
 styles:[`
  :host{display:block;min-width:0;color:#12304c;overflow-wrap:anywhere}
  input{display:block;box-sizing:border-box;width:100%;min-width:0;min-height:44px;padding:10px 12px;margin:0;border:1px solid #c7d9e8;border-radius:10px;background:white;color:inherit;font:500 14px/1.4 ui-monospace,monospace;scroll-margin-block:150px 210px}
  input:disabled{background:#f1f6fb;color:#566f84}
  input:focus-visible,a:focus-visible{outline:3px solid #1382cd;outline-offset:3px}
  input[aria-invalid=true]{border-color:#b64136;background:#fffaf9}
  p{color:#48637a;font-size:13px;line-height:1.5;margin:9px 0 0}
  p.invalid{color:#a52f25;font-weight:550}
  a{display:inline-block;font-size:13px;line-height:1.45;color:#005c9d;text-underline-offset:3px;font-weight:650;padding-top:9px}
  @media(max-width:620px){input{font-size:16px}}
 `]
})
export class TwilioSid {
 @Input({required:true}) kind!:SidKind;
 @Input({required:true}) inputId!:string;
 @Input({required:true}) label!:string;
 @Input() lang='es';
 @Input() value='';
 @Input() disabled=false;
 @Input() required=false;
 @Input() rejected=false;
 @Output() valueChange=new EventEmitter<string>();
 get issue(){return this.disabled?'':sidIssue(this.kind,this.value,this.required)||(this.rejected?'sidRejected':'');}
 copy(key:string){return controlText(key,this.lang).replace('{prefix}',this.kind);}
 edit(input:HTMLInputElement){
  // Strip only surrounding whitespace, before checking length. Never truncate a pasted SID.
  const value=input.value.trim();
  if(value!==input.value)input.value=value;
  this.valueChange.emit(value);
 }
}
