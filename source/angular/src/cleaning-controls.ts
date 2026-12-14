import {Component, EventEmitter, Input, Output, ViewEncapsulation} from '@angular/core';
import type {App} from './app';
import {SizePicker} from './size-picker';
import {needsBookedHours} from './task-estimate';
import pricing from './booking-pricing.json';
import assets from './visual-assets.json';
import {controlLabel, taskUnitLabel} from './picker-controls-labels';

@Component({
 selector:'fg-cleaning-controls',standalone:true,imports:[SizePicker],
 templateUrl:'./cleaning-controls.html',styleUrl:'./cleaning-controls.css',
 encapsulation:ViewEncapsulation.None
})
export class CleaningControls {
 @Input({required:true}) booking!:App;
 @Input({required:true}) task:any;
 @Input({required:true}) pick:any;
 @Output() changed=new EventEmitter<void>();
 readonly hours=Array.from({length:pricing.max_hours},(_,i)=>i+1);
 get service(){return this.booking.draft.service;}
 get lang(){return this.booking.lang();}
 get manual(){return needsBookedHours(this.service,this.task,this.pick);}
 get visual(){return this.booking.visualSize(this.task);}
 get kind(){return this.booking.sizeKind(this.task);}
 get sizeQuestion(){
  if(this.service==='carwash')return controlLabel('car',this.lang);
  if(this.service==='assembly')return controlLabel(this.kind==='bed'?'bed':'furnitureSize',this.lang);
  if(this.service==='garden'){
   if(this.kind==='hedge')return controlLabel('hedgeSize',this.lang);
   if(this.kind==='plant'||this.kind==='smallplant')return controlLabel('plantSize',this.lang);
   return controlLabel('zoneSize',this.lang);
  }
  return this.booking.t('sizeTitle');
 }
 get durationQuestion(){return controlLabel('duration',this.lang);}
 get roomAreaLabel(){return controlLabel('areaPerRoom',this.lang);}
 get zoneAreaLabel(){return controlLabel('areaPerZone',this.lang);}
 get zoneHint(){return controlLabel('zoneHint',this.lang);}
 get quantityLabel(){
  if(this.task.unit==='m2')return controlLabel('area',this.lang);
  const label=this.booking.cleaningCopy(this.task,'quantity');
  if(label)return label;
  if(this.task.unit==='room')return this.booking.t('apartmentQuantity');
  const original=this.booking.originalVisual(this.task);
  return (original&&taskUnitLabel(this.service,this.task.id,this.lang))||this.booking.t('taskQuantity');
 }
 // Lawn and terrace are normally priced per zone. For these tasks the measured
 // area selects the same size tier as the pictures. The quantity stays in zones.
 get byZone(){
  return this.service==='garden'&&this.visual&&this.task.unit==='each'&&
   (this.kind==='garden'||this.kind==='terrace');
 }
 get measuringZone(){
  return this.byZone&&(this.pick.size_hint==='exact'||this.pick.exact_area!=null);
 }
 get showCalculator(){
  return this.measuringZone||(!this.manual&&this.task.unit==='m2'&&(this.pick.size_hint==='exact'||!this.visual));
 }
 private lastZones=1;
 private setZoneArea(area:number|null){
  const limits=this.kind==='terrace'?assets.terrace.area:assets.garden.area;
  const valid=area!==null&&Number.isInteger(area)&&area>0&&area<=1000;
  const tier=valid?limits.findIndex(max=>area<=max):-1;
  const size=valid?(['small','medium','large'][tier]||'xl'):'exact';
  if(!this.manual&&this.pick.quantity>0)this.lastZones=this.pick.quantity;
  if(this.pick.size_hint!==size)this.booking.chooseSize(this.task,this.pick,size);
  this.pick.exact_area=area;
  if(!this.manual)this.pick.quantity=valid?this.lastZones:null;
  this.changed.emit();
 }
 selectSize(size:string){
  if(this.byZone&&size==='exact'){
   if(!this.measuringZone)this.setZoneArea(null);
   return;
  }
  if(size===this.pick.size_hint&&!this.measuringZone)return;
  if(this.byZone){
   if(!this.manual&&this.pick.quantity>0)this.lastZones=this.pick.quantity;
   delete this.pick.exact_area;
  }
  const area=this.pick.exact_area;
  this.booking.chooseSize(this.task,this.pick,size);
  if(this.manual)this.pick.quantity=1;
  else if(this.byZone)this.pick.quantity=this.lastZones;
  if(size==='exact'&&this.task.unit==='room'&&area!=null){
   this.pick.exact_area=area;
   this.booking.applyExactRoom(this.task,this.pick);
  }
  this.changed.emit();
 }
 step(delta:number){
  this.booking.changeTaskQuantity(this.pick,delta,this.task);
  this.changed.emit();
 }
 number(field:'quantity'|'exact_area'|'length'|'width',input:HTMLInputElement){
  const value=Number.isFinite(input.valueAsNumber)?input.valueAsNumber:null;
  if(field==='exact_area'&&this.byZone){this.setZoneArea(value);return;}
  this.pick[field]=value;
  if(field==='quantity'&&this.task.unit==='m2')this.pick.size_hint='exact';
  if(field==='exact_area')this.booking.applyExactRoom(this.task,this.pick);
  this.changed.emit();
 }
 useArea(){
  const area=this.booking.areaSize(this.pick);
  if(!area)return;
  if(this.byZone){this.setZoneArea(area);return;}
  this.booking.useArea(this.pick);
  this.changed.emit();
 }
 toggleUnknown(value:boolean){
  this.pick.quantity_unknown=value;
  this.pick.quantity=1;
  this.pick.booked_hours=null;
  this.changed.emit();
 }
 setHours(value:string){
  this.pick.booked_hours=value?Number(value):null;
  this.pick.quantity=1;
  this.changed.emit();
 }
}
