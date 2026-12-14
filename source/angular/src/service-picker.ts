import {Component, ElementRef, Input, OnChanges, TemplateRef, ViewEncapsulation, inject} from '@angular/core';
import {NgTemplateOutlet} from '@angular/common';
import type {App} from './app';
import {catalog210Text,catalog210Config,catalog210Copy,catalog210Conflict} from './catalog210';
import {selectionOverlap} from './task-overlap';
import {Icon} from './icon';
import {PriceSummary210} from './price-summary210';
import {CleaningControls} from './cleaning-controls';
import {normalizeSearch} from './service-search';
import {needsBookedHours, estimateTasks} from './task-estimate';
import {pickerCatalog, type PickerCatalog} from './picker-catalog';
import {pickerScene,taskThumbnail} from './picker-scenes';
import {taskUnitLabel} from './picker-controls-labels';
import packages from './carwash-packages.json';
import property from './property-cleaning.json';
import pricing from './booking-pricing.json';
import labels from './cleaning-picker-i18n.json';

type Group='all'|'rooms'|'kitchen'|'windows'|'textiles'|'laundry'|'more';
type Room='rooms'|'bathrooms'|'kitchens'|'levels';
const places:Record<string,'house'|'apartment'|'office'>={clean_house:'house',clean_apartment:'apartment',clean_office:'office'};
const order:Record<Exclude<Group,'all'>,string[]>={
 rooms:['clean_bathrooms','clean_rooms','clean_tidying'],
 kitchen:['clean_kitchens','clean_ovens','clean_fridges','clean_microwave','clean_hood','clean_cupboard','clean_dishwasher','clean_dishes'],
 windows:['clean_windows','clean_blinds','clean_frames','clean_balcony'],
 textiles:['clean_sofa_deep','clean_mattress_deep','clean_carpet_deep'],
 laundry:['clean_beds','clean_laundry_wash','clean_laundry_dry','clean_laundry_fold','clean_ironing'],
 more:['other']
};
const keys:Exclude<Group,'all'>[]=['rooms','kitchen','textiles','windows','laundry','more'];
const featured=['clean_bathrooms','clean_kitchens','clean_rooms','clean_windows','clean_ovens','clean_fridges'];
const ids=[...new Set([...featured,...Object.values(order).flat()])];
@Component({
 selector:'fg-service-picker', standalone:true,imports:[PriceSummary210,Icon,NgTemplateOutlet,CleaningControls],
 templateUrl:'./service-picker.html',styleUrl:'./service-picker.css',encapsulation:ViewEncapsulation.None
})
export class ServicePicker implements OnChanges {
 @Input({required:true}) booking!:App;
 @Input({required:true}) plan:any;
 @Input({required:true}) service!:string;
 @Input({required:true}) lang!:string;
 @Input({required:true}) extras!:TemplateRef<any>;
 private host=inject<ElementRef<HTMLElement>>(ElementRef);
 readonly counts:Room[]=['rooms','bathrooms','kitchens','levels'];
 readonly sizes=['small','medium','large','xl'];
 tasks:any[]=[];
 individuals:any[]=[];
 groups:string[]=[];
 area='all';
 query='';
 active='';
 expanded=false;
 infoOpen=false;
 @Input() previewConfig?:any;
 config:any={};
 cards=new Map<string,any>();
 bundles:any[]=[];
 get extraCopy(){return catalog210Copy(this.lang);}
 get featuredLabel(){return String(this.booking.t('popular')).replace(/[\s:：]+$/u,'');}
 private original=new Set<string>();
 private images=new Map<string,Record<string,string>>();
 private categories=new Map<string,string>();
 private names=new Map<string,string>();
 private searchNames=new Map<string,string>();
 private priorities=new Map<string,number>();
 private byKey=new Map<string,any>();
 private packageTasks:any[]=[];
 private catalog?:PickerCatalog;
 private base!:typeof labels.es;
 get copy(){return this.base;}
 get title(){return this.catalog?.title||this.copy.title;}
 get placeholder(){return this.catalog?.placeholder||this.copy.placeholder;}
 get empty(){return this.catalog?.empty||this.copy.empty;}
 get picks():any[]{return this.booking.draft.task_picks;}
 get whole(){return this.picks.find(p=>this.booking.isProperty(p.id));}
 get selected(){return this.picks.map(p=>this.byId(p.id)).filter(Boolean);}
 get hasCore(){return this.service==='cleaning'&&this.picks.some(p=>property.included.includes(p.id));}
 get selectionCount(){return this.picks.length+' '+(this.picks.length===1?this.copy.singular:this.copy.plural);}
 get inlineNotes(){return !!this.active&&this.booking.taskNeedsNote(this.active);}
 get requiresNotes(){return this.picks.some(p=>this.booking.taskNeedsNote(p.id));}
 get hasPackage(){return this.picks.some(p=>this.isPackage(p.id));}
 get activePackage(){return this.isPackage(this.active)?this.byId(this.active):null;}
 get rate(){return Number(this.booking.rate(this.service));}
 get serviceInfo(){
  return this.service==='carwash'||this.service==='moving'?this.booking.t(this.service+'Scope'):'';
 }
 isPackage(id:string){return this.service==='carwash'&&Object.hasOwn(packages,id);}
 ngOnChanges(){
  this.base=(labels as Record<string,typeof labels.es>)[this.lang]||labels.es;
  this.catalog=this.service==='cleaning'?undefined:pickerCatalog(this.service,this.lang);
  this.tasks=this.plan.tasks||[];
  this.config=this.previewConfig||catalog210Config(this.service);
  this.cards=new Map((this.config.cards||[]).map((card:any)=>[card.task,card]));
  this.byKey=new Map(this.tasks.map(t=>[t.id,t]));
  this.original=new Set(this.tasks.filter(t=>this.booking.originalVisual(t)).map(t=>t.id));
  this.packageTasks=this.tasks.filter(t=>this.isPackage(t.id));
  this.individuals=this.tasks.filter(t=>!this.booking.isProperty(t.id)&&!this.isPackage(t.id));
  this.images.clear();this.categories.clear();this.names.clear();this.searchNames.clear();
  this.names.set('all',this.copy.all);
  const filters=this.catalog?.groups||keys.map(id=>({id,label:this.copy[id],ids:order[id]}));
  for(const g of filters){
   this.names.set(g.id,g.label);
   // A renamed task can have a new purpose. Only explicit custom groups apply to it.
   for(const id of g.ids)if(this.original.has(id))this.categories.set(id,g.id);
  }
  this.names.set('more',this.copy.more);
  const customGroups=[...(this.config.groups||[])].sort((a,b)=>a.order-b.order);
  const customIds:string[]=[];
  for(const group of customGroups){
   const label=catalog210Text(group.title,this.lang);
   if(!label)continue;
   const key='group-'+customIds.length;
   customIds.push(key);this.names.set(key,label);
   for(const id of group.tasks||[])this.categories.set(id,key);
  }
  this.bundles=(this.config.bundles||[]).map((bundle:any)=>({
   label:catalog210Text(bundle.title,this.lang),image:bundle.image,
   items:(bundle.tasks||[]).map((id:string)=>this.byId(id))
  })).filter((b:any)=>b.label&&b.items.length>=2&&b.items.every(Boolean));
  this.packageTasks=this.sortCards(this.packageTasks);
  const available=new Set(this.individuals.map(t=>this.group(t)));
  this.groups=['all',...[...customIds,...Array.from(this.names.keys()).filter(k=>!customIds.includes(k))].filter(k=>available.has(k))];
  const ranking=this.catalog?.featured||ids;
  this.priorities=new Map(ranking.map((id,i)=>[id,i]));
  for(const t of this.tasks){
   this.searchNames.set(t.id,normalizeSearch(this.label(t)+' '+this.booking.taskTitle(t)+' '+(this.groupLabel(this.group(t))||'')));
   this.images.set(t.id,taskThumbnail(this.service,t,this.lang,this.cards.get(t.id)?.image));
  }
  if(!this.booking.taskPick(this.active))this.active='';
  if(!this.groups.includes(this.area))this.area='all';
 }
 byId(id:string){return this.byKey.get(id);}
 label(t:any){
  if(this.original.has(t.id)){
   if(this.booking.isProperty(t.id))return this.copy[places[t.id]];
   if(this.catalog?.short[t.id])return this.catalog.short[t.id];
  }
  return this.booking.taskTitle(t);
 }
 scope(t:any,key:'description'|'excluded'){
  const own=catalog210Text(this.cards.get(t.id)?.[key],this.lang);
  if(own)return own;
  const known=this.booking.cleaningCopy(t,key);
  if(known)return known;
  if(!this.original.has(t.id)||!this.booking.taskScopes()[this.service]?.[t.id])return '';
  const content=this.booking.bookingTaskScope(t,this.service,key);
  return content===this.booking.taskTitle(t)?'':content;
 }
 private sortCards(list:any[],priority=(t:any)=>0){
  const order=(t:any)=>this.cards.get(t.id)?.order??50;
  const popular=(t:any)=>this.cards.get(t.id)?.popular?1:0;
  return list.sort((a,b)=>popular(b)-popular(a)||order(a)-order(b)||priority(a)-priority(b));
 }
 conflict(t:any){
  const id=catalog210Conflict(this.config,t.id,this.picks);
  return id?this.extraCopy[2]+' '+this.label(this.byId(id)):'';
 }
 bundlePicked(bundle:any){return bundle.items.every((item:any)=>this.booking.taskPick(item.id));}
 bundleBlocked(bundle:any){
  const all=new Map<string,any>(this.selected.map(t=>[t.id,t]));
  for(const t of bundle.items)all.set(t.id,t);
  const list=Array.from(all.values());
  if(list.length>50)return true;
  const whole=list.filter(t=>this.booking.isProperty(t.id));
  if(whole.length>1||(whole.length&&list.some(t=>this.service==='cleaning'&&property.included.includes(t.id))))return true;
  return list.some((t,i)=>!!catalog210Conflict(this.config,t.id,list)||list.slice(0,i).some(other=>selectionOverlap(t,other)));
 }
 chooseBundle(bundle:any){
  if(this.bundlePicked(bundle)||this.bundleBlocked(bundle))return;
  const previous=[...this.picks];
  for(const item of bundle.items)this.addDefault(item);
  if(!this.bundlePicked(bundle)||!previous.every(p=>this.booking.taskPick(p.id))){
   this.booking.draft.task_picks=previous;
   return;
  }
  this.edit(bundle.items.find((t:any)=>this.booking.needsHours(t))||bundle.items[0]);
 }
 group(t:any){return this.categories.get(t.id)||'more';}
 groupLabel(group:string){return this.names.get(group);}
 get term(){return normalizeSearch(this.query);}
 matches(t:any){return !this.term||this.searchNames.get(t.id)?.includes(this.term);}
 get spaces(){
  return this.service==='cleaning'?this.sortCards(Object.keys(places).map(id=>this.byId(id)).filter(t=>t&&this.matches(t))):[];
 }
 get washes(){return this.packageTasks.filter(t=>this.matches(t));}
 get visible(){
  const list=this.individuals.filter(t=>this.matches(t)&&(this.term||this.area==='all'||this.group(t)===this.area));
  if(this.term&&!list.length&&!this.spaces.length&&!this.washes.length){
   return this.individuals.filter(t=>normalizeSearch(this.scope(t,'description')).includes(this.term));
  }
  // Keep popular choices first and already included tasks available for inspection.
  const priority=(t:any)=>t.id==='other'?1000:(this.priorities.get(t.id)??this.priorities.size)
    +(this.booking.taskBlockedReason(t)?100:0);
  return this.sortCards(list,priority);
 }
 rows(tasks:any[]){
  const result:any[][]=[];
  for(let i=0;i<tasks.length;i+=2)result.push(tasks.slice(i,i+2));
  return result;
 }
 scene(t:any,size?:string,swatch=false){
  if(!swatch&&this.cards.get(t.id)?.image)return this.images.get(t.id);
  if(this.booking.isProperty(t.id)&&(swatch||this.original.has(t.id))){
   const x=Math.max(0,this.sizes.indexOf(size||'medium'))*100/3;
   const y=({house:50,apartment:0,office:100})[places[t.id]];
   return {backgroundImage:'url(/images/property-cleaning-bathrooms-v8.webp)',backgroundSize:'400% 300%',backgroundPosition:x+'% '+y+'%'};
  }
  if(this.catalog&&size&&this.booking.visualSize(t)){
   const key=t.id+'/'+size;
   if(!this.images.has(key)){
    const image=pickerScene(this.service,t,size);
    if(image)this.images.set(key,image);
   }
   return this.images.get(key)||this.images.get(t.id);
  }
  return this.images.get(t.id);
 }
 // Use the same price model, identifiers and booking draft as the other steps.
 changed(){
  this.booking.draft.cancellation_accepted=false;
  if(['pricedHoursRequired','pricedTooLong','taskOtherHelp','taskAlreadyIncluded'].includes(this.booking.error()))this.booking.error.set('');
  this.booking.bookingPriceChanged();
 }
 private node(selector:string){return this.host.nativeElement.querySelector<HTMLElement>(selector);}
 private reveal(selector:string,focus=false,top=false){
  requestAnimationFrame(()=>{
   const el=this.node(selector),body=this.node('.cl-catalog');
   if(!el||!body)return;
   if(focus)el.focus({preventScroll:true});
   const r=el.getBoundingClientRect(),box=body.getBoundingClientRect();
   const section=el.classList.contains('cl-editor')?el.closest('.cl-spaces')?.getBoundingClientRect():null;
   if(section&&section.height<=box.height-24&&(section.top<box.top||r.bottom>box.bottom)){
    body.scrollBy({top:section.top-box.top-12,behavior:'instant'});
    return;
   }
   if(top||r.top<box.top||r.bottom>box.bottom){
    const dy=r.height<box.height-28&&!top&&r.top>=box.top?r.bottom-box.bottom+12:r.top-box.top-12;
    body.scrollBy({top:dy,behavior:'instant'});
   }
  });
 }
 setGroup(g:string){
  this.area=g;this.query='';this.active='';this.expanded=false;
  this.reveal('.cl-filters');
 }
 search(value:string){
  this.query=value;this.area='all';this.expanded=false;this.active='';
  const body=this.node('.cl-catalog');if(body)body.scrollTop=0;
 }
 escape(event:Event){if(this.query){event.preventDefault();event.stopPropagation();this.clear();}}
 clear(){this.search('');this.node('#booking-task-search')?.focus({preventScroll:true});}
 private addDefault(t:any){
  if(this.booking.taskPick(t.id))return;
  this.booking.toggleTask(t.id);
  const pick=this.booking.taskPick(t.id);
  if(!pick)return;
  const card=this.cards.get(t.id);
  const property=this.booking.isProperty(t.id);
  if(property||this.booking.visualSize(t))this.booking.chooseSize(t,pick,card?.size||'medium');
  if(card&&!property&&!this.booking.needsHours(t)&&!(this.booking.visualSize(t)&&t.unit==='m2'))pick.quantity=card.quantity||1;
 }
 choose(t:any){
  if(this.booking.taskBlockedReason(t)||this.conflict(t))return;
  this.addDefault(t);
  if(!this.booking.taskPick(t.id))return;
  this.active=t.id;this.expanded=false;
  this.changed();
  this.reveal('.cl-editor',true);
 }
 selectSize(t:any,p:any,size:string){
  if(p.size_hint===size)return;
  this.booking.chooseSize(t,p,size);
  this.changed();
 }
 done(){
  const id=this.active;this.active='';
  this.reveal('[data-task="'+CSS.escape(id)+'"]',true);
 }
 remove(id:string){
  if(this.booking.taskPick(id))this.booking.toggleTask(id);
  if(this.active===id)this.active='';
  if(!this.picks.length)this.expanded=false;
  this.changed();
  if(!this.expanded)this.reveal('[data-task="'+CSS.escape(id)+'"]',true);
 }
 edit(t:any){this.query='';this.area='all';this.choose(t);}
 toggleSummary(){
  this.expanded=!this.expanded;
  requestAnimationFrame(()=>{
   if(this.expanded){
    this.node('.cl-body')?.scrollTo({top:0});
    this.node('.cl-body .cl-link')?.focus({preventScroll:true});
   }else this.node('[data-selection]')?.focus({preventScroll:true});
  });
 }
 openNotes(focus=true){
  this.expanded=false;
  const section=this.node('details.booking-optional') as HTMLDetailsElement|null;
  if(section)section.open=true;
  if(focus)this.reveal(this.requiresNotes?'.booking-optional textarea':'.booking-optional summary',true,true);
 }
 countLabel(t:any,k:Room){return k==='levels'?this.copy.levels:this.booking.t(this.booking.propertyCountLabel(t.id,k));}
 count(p:any,k:Room){return k==='levels'?p.property_levels:p.property_counts[k];}
 countId(t:any,k:Room){return k==='levels'?'levels-'+t.id:t.id+'-'+k;}
 stepCount(p:any,k:Room,delta:number){
  if(k==='levels')this.booking.changePropertyLevels(p,delta);
  else this.booking.changePropertyCount(p,k,delta);
  this.changed();
 }
 inputCount(p:any,k:Room,el:HTMLInputElement){
  const value=Number.isInteger(el.valueAsNumber)?el.valueAsNumber:null;
  if(k==='levels')p.property_levels=value;
  else p.property_counts[k]=value;
  this.changed();
 }
 describe(t:any,p:any){
  if(this.booking.isProperty(t.id))return this.booking.sizeSelectionTitle(t,p.size_hint);
  if(this.booking.needsHours(t))return p.booked_hours?this.booking.durationText(p.booked_hours):this.copy.duration;
  if(this.catalog&&this.original.has(t.id)){
   const unit=taskUnitLabel(this.service,t.id,this.lang);
   if(t.unit!=='m2'&&unit&&!p.size_hint){
    return unit+' × '+(p.quantity??'—')+(p.complexity==='complex'?' · '+this.booking.t('taskComplex'):'');
   }
   if(p.exact_area&&this.service==='garden')return p.exact_area+' m² × '+(p.quantity??'—');
  }
  const detail=p.size_hint?this.booking.sizeSelectionTitle(t,p.size_hint):this.booking.t(p.complexity==='complex'?'taskComplex':'taskStandard');
  return detail+' · '+(t.unit==='m2'?(p.quantity??'—')+' m²':'× '+(p.quantity??'—'));
 }
 get missingText(){return this.requiresNotes&&!this.booking.draft.text.trim();}
 get showTime(){return this.picks.some(p=>!needsBookedHours(this.service,this.byId(p.id),p))&&Number(this.plan.preparation)>0;}
 get explanation(){return this.showTime?this.copy.round.replace('{prep}',String(this.plan.preparation)):this.copy.roundOnly;}
 private get incomplete(){
  return this.picks.find(p=>!estimateTasks(this.plan,[p],this.service).valid);
 }
 fixIssue(){
  const task=this.byId(this.incomplete?.id);
  if(task)this.edit(task);
  else if(this.missingText&&this.booking.taskEstimate().valid)this.openNotes();
  else if(this.active)this.reveal('.cl-editor',true);
  else if(this.selected.length)this.edit(this.selected[this.selected.length-1]);
 }
 get issue(){
  if(!this.picks.length)return '';
  const estimate=this.booking.taskEstimate();
  if(estimate.hours>pricing.max_hours)return this.copy.tooLong;
  if(!estimate.valid){
   const task=this.byId(this.incomplete?.id);
   const message=task&&this.booking.needsHours(task)?this.copy.duration:this.copy.configure;
   return task?this.label(task)+' · '+message:message;
  }
  return this.missingText?this.copy.note:'';
 }
 get ready(){return this.picks.length>0&&!this.issue&&!this.booking.busy()&&!this.booking.bookingSubmitting();}
}

