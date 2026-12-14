import {Component,Input,inject,signal} from '@angular/core';
import {App} from './app';
import {taskPlan} from './task-estimate';
import {ServicePicker} from './service-picker';
import {catalog210Copy,catalog210Questions,catalog210Start} from './catalog210';

@Component({
 selector:'fg-catalog-preview',standalone:true,imports:[ServicePicker],
 template:`
  <button type="button" class="button outline" [disabled]="!service||!config" (click)="open(preview)">{{copy[6]}}</button>
  <dialog #preview class="cleaning-dialog booking-form-dialog" [attr.aria-label]="copy[5]" (close)="model.set(null)">
   <button type="button" class="close-dialog" (click)="preview.close()" [attr.aria-label]="copy[7]">×</button>
   <div class="dialog-content">
    @if(model();as booking){
     <div class="cl-form">
      <fg-service-picker [booking]="booking" [plan]="booking.bookingTaskPlan" [service]="booking.draft.service"
       [lang]="lang" [previewConfig]="snapshot" [extras]="notes"/>
     </div>
     <ng-template #notes let-hint="noteHint" let-title="noteTitle">
      <details class="booking-optional" [open]="!!questions().length||requiresText()">
       <summary>{{copy[5]}}</summary>
       <label>{{title}} <textarea [placeholder]="hint" maxlength="2000" [value]="booking.draft.text"
        (input)="booking.draft.text=$any($event.target).value;booking.bookingPriceChanged()"></textarea></label>
       @for(q of questions();track q.index){
        <label>{{q.question}} {{q.required?'*':''}}<textarea rows="2" maxlength="400"></textarea></label>
       }
      </details>
     </ng-template>
    }
   </div>
  </dialog>`,
 styles:[`
  :host{display:block}
  .dialog-content label{display:block;margin-top:.8rem;font-size:14px;color:#13476b;overflow-wrap:anywhere}
  .dialog-content textarea{display:block;margin:.4rem 0 .7rem;width:100%;font:inherit}
  .booking-optional{margin:14px 0;background:#f4f9fe;padding:14px;border-radius:12px}
  .booking-optional summary{font-size:14px;font-weight:650;cursor:pointer;color:#075eac}
 `]
})
export class CatalogPreview{
 @Input() service='';
 @Input() config:any;
 @Input() lang='de';
 @Input() catalogue:any[]=[];
 private readonly app=inject(App);
 readonly model=signal<App|null>(null);
 snapshot:any={};
 get copy(){return catalog210Copy(this.lang);}
 questions(){return catalog210Questions(this.snapshot,this.model()?.draft.task_picks||[],this.lang);}
 requiresText(){const local=this.model();return !!local?.draft.task_picks.some((p:any)=>local.taskNeedsNote(p.id));}
 open(dialog:HTMLDialogElement){
  if(!this.service||!this.config||dialog.open)return;
  this.snapshot=structuredClone(this.config);
  const entry=(this.catalogue||[]).find((s:any)=>s.id===this.service);
  const revision=signal(0);
  // Reuse the actual controls and pricing methods with an independent transient
  // draft. There is no booking form, submit handler, payment call or file input.
  const local:App=Object.assign(Object.create(this.app),{
   bookingTaskPlan:structuredClone(taskPlan(this.service,entry?.details)),
   draft:{service:this.service,task_picks:[],photos:[],text:'',service_answers:{},home_context:{},
    booking_day:catalog210Start(this.service,this.app.todaySwiss()),time_slot:'morning',exact_time:'09:00',
    postcode:'',address:'',city:'',date:'',cleaning_frequency:this.app.defaultFrequency(this.service)},
   error:signal(''),busy:signal(false),bookingSubmitting:signal(false),step:signal(0),
   bookingPriceRevision:revision,bookingPriceChanged:()=>revision.update(v=>v+1),priceClock210:{key:'',start:NaN},
   data:signal({...this.app.data(),catalogue:this.catalogue}),lang:signal(this.lang)
  });
  this.model.set(local);
  void this.app.loadTaskScopes();
  dialog.showModal();
 }
}
