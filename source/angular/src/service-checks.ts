import {Component,Input,Output,EventEmitter,OnChanges,OnDestroy,signal} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {preparePhoto} from './image-upload';
import labels from './service-requirements-i18n.json';
@Component({selector:'fg-service-checks',standalone:true,imports:[FormsModule],templateUrl:'./service-checks.html',styleUrl:'./service-checks.css'})
export class ServiceChecks implements OnChanges,OnDestroy{
 @Input() booking:any;@Input() lang='de';@Input() csrf='';@Input() editable=false;
 @Output() updated=new EventEmitter<{version:number;pickup:any}|undefined>();@Output() working=new EventEmitter<boolean>();
 state=signal<any>(null);busy=signal(false);error=signal('');saved=signal(false);
 damage='';odometer:number|null=null;returnedOdometer:number|null=null;keysReturned=false;
 slots=['front','rear','left','right'];dirty=false;pickupPin='';earlyReturnOpen=false;
 private generation=0;private loadedKey='';private inspection='';private inspectionEpoch=0;
 t(k:string){return (labels as any)[this.lang]?.[k]||(labels as any).en[k]||k;}
 ngOnChanges(){
  const b=this.booking,checks=b.details?.service_checks;
  // Only the same assignment, appointment and signed inspection share a handover.
  const inspection=JSON.stringify([b.id,b.provider,this.editable,b.date,b.details?.wash_location?.revision,checks?.before?.recorded_at]);
  const key=JSON.stringify([inspection,b.status,b.version,checks?.pickup?.verified_at,checks?.return?.recorded_at]);
  if(key===this.loadedKey)return;
  if(this.inspection!==inspection){
   ++this.inspectionEpoch;this.inspection=inspection;this.state.set(null);this.error.set('');this.pickupPin='';
   this.damage='';this.odometer=null;this.returnedOdometer=null;this.keysReturned=false;
   this.dirty=false;this.saved.set(false);this.earlyReturnOpen=false;
  }else if(this.loadedStatus!==b.status){
   this.dirty=false;this.saved.set(false);this.earlyReturnOpen=false;
  }
  if(this.state()?.pickupPin)this.state.set(null);
  // Keep the in-progress entry during unrelated polls and the on-way update.
  if(!this.beforeStage()||this.pickupVerified())this.pickupPin='';
  this.loadedStatus=b.status;this.loadedKey=key;void this.load();
 }
 private loadedStatus='';
 ngOnDestroy(){++this.generation;++this.inspectionEpoch;this.pickupPin='';}
 private confirmed(s:any){
  return {...s,pickupReady:true,pickupPin:null,pickupExpires:null};
 }
 pickupVerified(s=this.state()){
  const p=this.booking.details?.service_checks?.pickup;
  return !!s?.pickupReady||!!(p?.verified_at&&this.booking.provider&&p.provider===this.booking.provider);
 }
 async load(){
  const gen=++this.generation;
  if(this.error()==='loadError')this.error.set('');
  try{
   const r=await fetch('/api/service-checks?booking='+encodeURIComponent(this.booking.id),{cache:'no-store'});
   if(!r.ok)throw Error();
   const s=await r.json();if(gen!==this.generation)return;
   const previous=this.state();
   if(Number(s.version)<Math.max(Number(this.booking.version)||0,Number(previous?.version)||0)){
    if(previous?.pickupReady)return;
    throw Error();
   }
   // A stale read must not undo an accepted POST for the same inspection.
   const sameCheck=previous?.checks?.before?.recorded_at===s.checks?.before?.recorded_at;
   const verified=s.requirements?.driving&&(this.pickupVerified(s)||(previous?.requirements?.driving&&previous.pickupReady&&sameCheck));
   if(verified){
    this.pickupPin='';
    if(['pickupInvalid','pickupLocked','servicePickupRequired'].includes(this.error()))this.error.set('');
   }
   this.state.set(verified?this.confirmed(s):s);
   if(!this.dirty){
    this.damage=s.checks?.before?.damage||'';this.odometer=s.checks?.before?.odometer??null;
    this.returnedOdometer=s.checks?.return?.odometer??null;this.keysReturned=s.checks?.return?.keys_returned===true;
   }
  }catch{
   if(gen===this.generation){
    if(this.state()?.pickupPin)this.state.set(null);
    this.error.set('loadError');
   }
  }
 }
 beforeStage(){return ['confirmed','onway'].includes(this.booking.status);}
 canBefore(){
  const s=this.state();
  return this.editable&&this.beforeStage()&&!(s?.requirements?.driving&&this.pickupVerified(s));
 }
 pickup(){return this.state()?.requirements?.answers?.transport==='pickup';}
 earlyReturn(){return this.pickup()&&this.beforeStage()&&this.pickupVerified();}
 pickupLocationPending(){return this.pickup()&&(!this.state()?.locationReady||!this.booking.details?.wash_location?.address);}
 photo(slot:string){return this.state()?.checks?.photos?.[slot];}
 photoCount(){return this.slots.filter(slot=>this.photo(slot)?.id).length;}
 edit(){this.dirty=true;this.saved.set(false);this.error.set('');}
 pinValid(){return /^[0-9]{6}$/.test(this.pickupPin);}
 validMileage(km:number|null,min=0){return km!==null&&Number.isInteger(km)&&km>=min&&km<=3000000;}
 pending(phase:'before'|'return'){
  const state=this.state();
  if(phase==='before'){
   if(this.photoCount()<4)return 'missingPhotos';
   if(!this.damage.trim())return 'missingDamage';
   if(state?.requirements?.driving&&!this.validMileage(this.odometer))return 'missingMileage';
  }else{
   if(!this.validMileage(this.returnedOdometer,state?.checks?.before?.odometer??0))return 'finalMileage';
   if(!this.keysReturned)return 'returnKeys';
  }
  return '';
 }
 async request(body:FormData|Record<string,unknown>){
  const form=body instanceof FormData;
  const r=await fetch('/api/service-checks',{method:'POST',headers:form?{'X-CSRF-Token':this.csrf}:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:form?body:JSON.stringify(body)});
  const result=await r.json().catch(()=>null);
  if(!r.ok||result?.ok!==true)throw Error(result?.error||'error');
  return result;
 }
 private fail(e:unknown){
  const key=e instanceof Error?e.message:'';
  const allowed=['prepaymentRequired','paymentReview','washLocationRequired','pickupInvalid','pickupLocked','serviceBeforeRequired','driverLicenseRequired','serviceReturnRequired','imageTooLarge','imageFormatError','imageProcessingError','fileError','conflict'];
  this.error.set(allowed.includes(key)?key:'error');
 }
 async upload(event:Event,slot:string){
  const input=event.target as HTMLInputElement;const file=input.files?.[0];if(!file||this.busy()||!this.canBefore())return;
  this.busy.set(true);this.working.emit(true);this.error.set('');this.saved.set(false);
  try{
   const form=new FormData();form.append('op','beforePhoto');form.append('booking',this.booking.id);form.append('slot',slot);
   form.append('file',await preparePhoto(file,'service'));await this.request(form);this.pickupPin='';await this.load();this.updated.emit();
  }catch(e){this.fail(e);}finally{input.value='';this.busy.set(false);this.working.emit(false);}
 }
 async verifyPickup(){
  if(this.busy()||!this.canBefore()||this.pickupLocationPending()||this.state()?.pickupPaymentBlock||!this.pinValid()||this.dirty||!this.state()?.beforeReady||!this.state()?.driverReady)return;
  this.busy.set(true);this.working.emit(true);this.error.set('');this.saved.set(false);
  const epoch=this.inspectionEpoch;
  try{
   const response=await this.request({op:'pickupPin',booking:this.booking.id,pin:this.pickupPin});
   if(epoch!==this.inspectionEpoch)return;
   this.pickupPin='';this.state.set(this.confirmed(this.state()));
   // Refresh both views without making verification depend on a second request.
   void this.load();this.updated.emit(response.pickup?response:undefined);
  }catch(e){if(epoch===this.inspectionEpoch)this.fail(e);}finally{this.busy.set(false);this.working.emit(false);}
 }
 async save(phase:'before'|'return'){
  if(this.busy()||this.pending(phase)||!this.editable)return;
  if(phase==='before'&&!this.canBefore())return;
  if(phase==='return'&&this.booking.status!=='active'&&!(this.earlyReturn()&&this.earlyReturnOpen))return;
  this.busy.set(true);this.working.emit(true);this.error.set('');this.saved.set(false);
  try{
   await this.request({op:'check',booking:this.booking.id,phase,damage:this.damage,odometer:phase==='before'?this.odometer:this.returnedOdometer,keys_returned:this.keysReturned});
   this.dirty=false;await this.load();this.saved.set(!this.error());this.updated.emit();
  }catch(e){this.fail(e);}finally{this.busy.set(false);this.working.emit(false);}
 }
}
