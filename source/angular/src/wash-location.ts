import {Component, EventEmitter, Input, OnChanges, OnDestroy, Output, signal} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {Icon} from './icon';
import copy from './wash-location-i18n.json';

type Kind = 'center' | 'authorized';
type Staff = 'favorago' | 'provider';
type WashPolicy = Partial<Record<Kind | Staff | 'onsite' | 'pickup' | 'customer', boolean>>;
type WashPlace = {kind: Kind; name: string; address: string; by: Staff; revision: string; updated_at: number};
type Label = keyof typeof copy.en;
const editableStages = ['pending','offered','confirmed','quote_pending','quote_sent','subscription_pending'];

@Component({
 selector:'fg-wash-location', standalone:true, imports:[FormsModule,Icon],
 templateUrl:'./wash-location.html', styleUrl:'./wash-location.css'
})
export class WashLocation implements OnChanges, OnDestroy {
 @Input() booking:any;
 @Input() actor:Staff | 'customer'='customer';
 @Input() settings?:WashPolicy | null;
 @Input() lang='de';
 @Input() csrf='';
 @Output() updated=new EventEmitter<void>();

 readonly place=signal<WashPlace|null>(null);
 readonly busy=signal(false);
 readonly saved=signal(false);
 readonly error=signal<Label|null>(null);
 readonly kinds:Kind[]=['center','authorized'];
 editing=false;
 kind:Kind='center';
 name='';
 address='';
 private ownerKey='';
 private seenRevision='';
 private generation=0;

 t(key:Label){return (copy[this.lang as keyof typeof copy]??copy.en)[key];}
 visible(){
  return this.booking?.service==='carwash' &&
   (this.answers.transport==='arranged'||this.pickup) &&
   (this.actor!=='provider'||!!this.booking.provider);
 }
 get pickup(){return this.answers.transport==='pickup';}
 get handedOver(){
  const pickup=this.booking?.details?.service_checks?.pickup;
  return !!(this.pickup&&this.booking.provider&&pickup?.verified_at&&pickup.provider===this.booking.provider);
 }
 get pickupAddress(){
  const d=this.booking.details;
  const city=[this.booking.postcode,d.city].filter(Boolean).join(' ');
  return [d.address,city].filter(Boolean).join(', ');
 }
 get directions(){
  const address=this.place()?.address;
  if(!this.pickup||!address||this.actor!=='provider'||!['confirmed','onway','active'].includes(this.booking.status))return '';
  return 'https://www.google.com/maps/dir/?api=1&destination='+encodeURIComponent(address+', Switzerland');
 }
 beforeVisit(){return editableStages.includes(this.booking.status);}
 enabled(key:Kind|Staff){
  const policy:WashPolicy=this.booking.details.service_requirements.wash_settings??{};
  return (policy[key]??true)===true && (this.settings?.[key]??true)===true;
 }
 private get answers(){return this.booking?.details?.service_requirements?.answers??{};}
 get requestedKind():Kind|null{
  const kind=this.answers.wash_kind;
  return kind==='center'||kind==='authorized'?kind:null;
 }
 allowedKinds(){
  // Only legacy bookings without a choice may have the type selected by staff.
  const choices=Object.hasOwn(this.answers,'wash_kind')?this.kinds.filter(k=>k===this.requestedKind):this.kinds;
  return choices.filter(k=>this.enabled(k));
 }
 canEdit(){
  if(!this.visible()||this.booking.details.submission_draft||this.actor==='customer'||!this.enabled(this.actor))return false;
  const details=this.booking.details;
  const requirements=details.service_requirements;
  if(!!requirements.driving!==this.pickup)return false;
  if(this.pickup&&(!this.requestedKind||!this.answers.driveConsent||details.service_checks?.pickup?.verified_at))return false;
  if(this.actor==='provider' ? this.booking.status!=='confirmed' : !this.beforeVisit())return false;
  return this.allowedKinds().length>0;
 }
 ngOnChanges(){
  const key=[this.booking?.id,this.actor,this.answers.transport,this.requestedKind].join(':');
  const current:WashPlace|null=this.booking?.details?.wash_location??null;
  const revision=current?.revision??'';
  // Polls and language switches must not clear drafts. A conflicting edit must
  // never silently reuse somebody else's newer revision on the next save.
  if(this.ownerKey!==key||this.seenRevision!==revision){
   const same=this.ownerKey===key;
   const changed=same && revision!==(this.place()?.revision??'');
   const interrupted=changed && this.editing && !this.busy();
   this.ownerKey=key;
   this.seenRevision=revision;
   ++this.generation;
   this.busy.set(false);
   this.place.set(current);
   if(!same||changed){
    this.resetDraft();
    if(interrupted)this.error.set('changed');
   }
  }
  if(this.visible()&&!this.allowedKinds().includes(this.kind))this.kind=this.requestedKind??this.allowedKinds()[0]??'center';
 }
 ngOnDestroy(){++this.generation;}
 resetDraft(edit=false){
  const current=this.place();
  this.editing=edit;
  this.error.set(null);
  this.saved.set(false);
  this.name=current?.name??'';
  this.address=current?.address??'';
  this.kind=this.requestedKind??(this.visible()?(current&&this.enabled(current.kind)?current.kind:this.allowedKinds()[0]??'center'):'center');
 }
 valid(){
  const name=this.name.trim(), address=this.address.trim();
  const validText=(s:string,min:number,max:number)=>{
   const length=Array.from(s).length;
   return length>=min && length<=max && /[\p{L}\p{N}]/u.test(s) &&
    !/[\p{Cc}\p{Zl}\p{Zp}\u202a-\u202e\u2066-\u2069]/u.test(s);
  };
  return this.allowedKinds().includes(this.kind) && validText(name,2,120) && validText(address,5,240);
 }
 unchanged(){
  const current=this.place();
  return current?.kind===this.kind&&current.name===this.name.trim()&&current.address===this.address.trim();
 }
 async submit(){
  if(!this.canEdit()||this.busy()||this.unchanged()||this.error()==='conflict')return;
  if(!this.valid()){this.error.set('invalid');return;}
  this.busy.set(true);
  this.error.set(null);
  this.saved.set(false);
  const token=++this.generation;
  const data={op:'washLocation',booking:this.booking.id,revision:this.place()?.revision??'',by:this.actor,
   kind:this.kind,name:this.name.trim(),address:this.address.trim()};
  try{
   const response=await fetch('/api/service-checks',{method:'POST',
    headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify(data)});
   const result=await response.json();
   if(token!==this.generation)return;
   if(!response.ok||result.ok!==true||!result.location?.revision){
    this.error.set(['invalid','forbidden','conflict'].includes(result.error)?result.error:'failure');
    return;
   }
   this.place.set(result.location);
   this.editing=false;
   this.saved.set(true);
   this.updated.emit();
  }catch{
   if(token===this.generation)this.error.set('failure');
  }finally{
   if(token===this.generation)this.busy.set(false);
  }
 }
}
