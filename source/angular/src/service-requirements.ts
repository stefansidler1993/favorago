import {ChfInputDirective} from './chf-input';
import {chf,chfCents} from './money';
import {Component,Input,Output,EventEmitter,OnChanges} from '@angular/core';
import {supplyFields,selectedSupplies,supplyOptionFee} from './service-supplies';
import {FormsModule} from '@angular/forms';
import schema from './service-requirements-schema.json';
import labels from './service-requirements-i18n.json';
// Preserve a customer's explicit choice when returning from the review step, but
// ask again if a task that previously forced driving has since been removed.
const autoDriving = new WeakSet<object>();
let motorGroupId=0;

@Component({selector:'fg-service-requirements',standalone:true,imports:[ChfInputDirective,FormsModule],templateUrl:'./service-requirements.html',styleUrl:'./service-checks.css'})
export class ServiceRequirements implements OnChanges{
 @Input() service='';@Input() model:any={};@Input() lang='de';@Input() readonly=false;@Input() washSettings:any;@Input() supplySettings:any;@Input() snapshot:any;
 @Input() baseLabel='';@Input() baseCents:number|null=null;@Input() discountCents=0;@Input() pendingPrice=false;
 @Input() omitSupplies=false;
 @Input() motorMode='none';
 readonly motorGroup='motor-use-'+(++motorGroupId);
 @Input() showFees=true;@Input() feesOnly=false;
 @Output() validChange=new EventEmitter<boolean>();@Output() changed=new EventEmitter<void>();
 t(k:string){return (labels as any)[this.lang]?.[k]||(labels as any).en[k]||k;}
 private washPolicy(){return this.snapshot?.wash_settings??this.washSettings??{};}
 readonly washGroup='wash-'+this.motorGroup;
 washChoices(){
  const p=this.washPolicy();
  const offsite=(p.favorago!==false||p.provider!==false)&&this.washRides().length>0;
  return [
   {key:'center',title:'washCenter',help:'washCenterHelp',enabled:offsite&&p.center!==false},
   {key:'authorized',title:'washSite',help:'washSiteHelp',enabled:offsite&&p.authorized!==false},
   {key:'onsite',title:'onsite',help:'washHomeHelp',enabled:p.onsite!==false}
  ].filter(item=>item.enabled);
 }
 washRides(){
  const p=this.washPolicy();
  return [
   {key:'pickup',title:'pickup',help:'washPickupHint',enabled:p.pickup!==false},
   {key:'arranged',title:'washSelf',help:'washSelfHint',enabled:p.customer!==false}
  ].filter(item=>item.enabled);
 }
 private washOptions(){
  const places=this.washChoices();
  const options=places.some(p=>p.key!=='onsite')?this.washRides().map(ride=>ride.key):[];
  if(places.some(p=>p.key==='onsite'))options.push('onsite');
  return options;
 }
 offsiteWash(){
  return this.service==='carwash'&&(this.model.transport==='pickup'||this.model.transport==='arranged');
 }
 washTransferLabel(){
  return this.t(this.model.transport==='pickup'?'washPickupSummary':'washSelfSummary');
 }
 // The parent already includes this one round-trip charge in its visit price.
 // A booking made before this fee existed must not inherit today's price.
 washFareCents(ride:string):number|null{
  if(this.service!=='carwash'||!this.showFees)return null;
  if(ride==='arranged'&&!this.snapshot)return 0;
  if(ride!=='pickup')return null;
  const cents=this.snapshot?this.snapshot.pickup_fee_cents:this.washSettings?.pickup_fee_cents??1500;
  return Number.isSafeInteger(cents)&&cents>=0&&cents<=100000?cents:null;
 }
 washFareLabel(cents:number){
  return cents===0?this.t('washNoFee'):this.t('washPickupRate').replace('{amount}',this.money(cents));
 }
 fieldLabel(key:string){
  return this.t(key==='driveConsent'&&this.model.transport==='pickup'?'washDriveConsent':key);
 }
 washAssignment(){
  const p=this.washPolicy();
  return this.t(p.favorago===false?'washProvider':p.provider===false?'washFavorago':'washTeam');
 }
 private washDestination(){
  const kind=this.model.wash_kind;
  if(kind==='center'||kind==='authorized')return this.t(kind==='center'?'washCenter':'washSite');
  // Bookings made in V219 left the precise type to the person assigning the address.
  const p=this.washPolicy();
  return this.t(p.center===false?'washSite':p.authorized===false?'washCenter':'arranged');
 }
 selectedWash(){
  if(this.model.transport==='onsite')return 'onsite';
  return this.offsiteWash()?this.model.wash_kind:'';
 }
 chooseWash(kind:string){
  if(!this.washChoices().some(item=>item.key===kind))return;
  this.setWashPlace(kind);
  this.notifyChange();
 }
 private clearPickup(){
  for(const key of ['plate','gearbox','driveConsent'])delete this.model[key];
 }
 private setWashPlace(kind:string){
  if(kind!==this.selectedWash())delete this.model.driveConsent;
  if(kind==='onsite'){
   this.model.transport='onsite';
   delete this.model.wash_kind;
  }else{
   const rides=this.washRides();
   // Retain an explicit choice between centres. Start a new off-site booking
   // with collection unless the administrator only allows self-delivery.
   if(!rides.some(r=>r.key===this.model.transport)){
    this.clearPickup();
    this.model.transport=rides[0].key;
   }
   this.model.wash_kind=kind;
   delete this.model.site;
  }
  if(this.model.transport!=='pickup')this.clearPickup();
 }
 private normalizeWash(){
  if(this.readonly||this.feesOnly||this.service!=='carwash')return;
  delete this.model.center;
  const places=this.washChoices(), selected=this.selectedWash();
  const kind=places.length===1?places[0].key:places.find(item=>item.key===selected)?.key;
  if(kind)this.setWashPlace(kind);
  else{
   delete this.model.transport;
   delete this.model.wash_kind;
   delete this.model.site;
   this.clearPickup();
  }
 }
 private normalizeMotor(){
  if(this.readonly||this.feesOnly)return;
  const required=this.service!=='carwash'&&this.motorMode==='required';
  if(required){
   if(this.model.motor_use!=='yes')autoDriving.add(this.model);
   this.model.motor_use='yes';
  }else{
   if(this.service==='carwash'||this.motorMode!=='optional'||autoDriving.has(this.model))delete this.model.motor_use;
   autoDriving.delete(this.model);
  }
  if(this.model.motor_use==='yes')this.model.motor_gearbox??='any';
  else delete this.model.motor_gearbox;
 }
 private motorFields(){
  if(this.service==='carwash')return [];
  const saved=this.readonly&&!!this.snapshot;
  const forced=saved?this.snapshot.motor_required===true:this.motorMode==='required';
  const use=this.answer('motor_use');
  if(!forced&&(saved||this.readonly?use!=='yes'&&use!=='no':this.motorMode!=='optional'))return [];
  const fields=[{key:'motor_use',type:'select',options:forced?['yes']:['yes','no']}];
  if(use==='yes')fields.push({key:'motor_gearbox',type:'select',options:['any','automatic','manual']});
  return fields;
 }
 private answer(key:string){
  if(this.readonly&&this.snapshot&&(key==='motor_use'||key==='motor_gearbox')){
   if(key==='motor_use'&&this.snapshot.motor_required===true)return 'yes';
   const value=this.snapshot.answers?.[key]??this.model[key];
   return key==='motor_gearbox'?value??'any':value;
  }
  return this.model[key];
 }
 fields():any[]{
  let fields:any[]=(schema as any)[this.service]||[];
  if(this.service==='carwash'){
   fields=fields.map(f=>f.key==='transport'?{...f,options:this.washOptions()}:f);
   // Preserve signed details on old records without making those modes bookable.
   if(this.readonly&&['customerCenter','providerCenter'].includes(this.model.transport)){
    fields.push({key:'center',type:'text'});
    if(this.model.transport==='providerCenter'){
     fields.push({key:'plate',type:'text'},{key:'gearbox',type:'select',options:['manual','automatic']},{key:'driveConsent',type:'check'});
    }
   }
  }
  const supplies=this.snapshot?this.snapshot.supplies||[]:supplyFields(this.service,this.supplySettings);
  return [...fields,...this.motorFields(),...supplies].filter(f=>!f.when||(Array.isArray(f.when[1])?f.when[1]:[f.when[1]]).includes(this.model[f.when[0]]));
 }
 validField(f:any){
  const value=this.answer(f.key);
  if(f.key==='transport'&&this.service==='carwash'&&!this.readonly){
   return f.options.includes(value)&&this.washChoices().some(item=>item.key===this.selectedWash());
  }
  if(f.key==='plate'&&this.model.transport==='pickup')return this.validPlate(value);
  if(f.required===false&&(value===undefined||value===null||value===''))return true;
  if(f.type==='check')return value===true;
  if(f.type==='number')return Number.isFinite(Number(value))&&Number(value)>=f.min&&Number(value)<=f.max;
  if(f.type==='select')return f.options.includes(value);
  return typeof value==='string'&&value.trim().length>0&&value.length<=1000;
 }
 validPlate(value:unknown){
  return typeof value==='string'&&Array.from(value).length<=32&&/[\p{L}\p{N}]/u.test(value)&&!/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u.test(value);
 }
 valid(){return this.fields().every(f=>this.validField(f));}
 progress(){const required=this.fields().filter(f=>f.required!==false);return {count:required.filter(f=>this.validField(f)).length,total:required.length};}
 visibleFields(){
  return this.fields().filter(f=>!this.readonly||(!(this.omitSupplies&&this.isSupply(f))&&this.answer(f.key)!==undefined&&this.answer(f.key)!==null&&this.answer(f.key)!==''));
 }
 isSupply(field:any){return field.key.startsWith('supply_');}
 isNotes(field:any){return this.isSupply(field)&&field.key.endsWith('_notes');}
 ngOnChanges(){this.normalizeWash();this.normalizeMotor();this.validChange.emit(this.valid());}
 private notifyChange(){this.normalizeWash();this.normalizeMotor();this.validChange.emit(this.valid());this.changed.emit();}
 update(key:string,value:any){
  if(this.service==='carwash'&&['vehicle','plate','gearbox','transport'].includes(key)&&this.model[key]!==value)delete this.model.driveConsent;
  this.model[key]=value;
  this.notifyChange();
 }
 price(){return selectedSupplies(this.fields(),this.model);}
 money(cents:number){return chfCents(cents,this.lang);}
 optionLabel(f:any,option:string){
  if(f.key==='motor_gearbox'&&option==='any')return this.t('motorAny');
  if(f.key==='transport'&&option==='arranged')return this.washDestination();
  if(option==='supply_customer')return this.t(option)+' · '+this.t('supply_free');
  if(option!=='supply_provider'&&option!=='supply_favorago')return this.t(option);
  const cents=supplyOptionFee(f,option);
  const price=cents===null?this.t('supply_quote'):cents===0?this.t('supply_included'):'+'+this.money(cents);
  return this.t(option)+' · '+price;
 }
 hasSupplies(){return this.fields().some(f=>f.key.startsWith('supply_'));}
 description(f:any){return f.descriptions?.[this.lang]||f.descriptions?.en||'';}
 display(f:any){
  if(f.key==='motor_use'||f.key==='motor_gearbox')return this.optionLabel(f,this.answer(f.key));
  if(f.key==='transport'&&this.offsiteWash())return this.washDestination();
  return this.model[f.key]===undefined||this.model[f.key]===''?'—':f.type==='check'?this.t(this.model[f.key]===true?'yes':'no'):f.type==='select'?this.t(this.model[f.key]):f.key==='budget'?chf(this.model[f.key],this.lang):this.model[f.key];}
}
