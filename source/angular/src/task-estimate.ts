import {duplicateTaskSelection,uniqueCatalogueTasks} from './task-overlap';
import pricing from './booking-pricing.json';
import propertyCleaning from './property-cleaning.json';
import visualKinds from './task-visuals.json';
import visualAssets from './visual-assets.json';
import defaults from './task-defaults.json';
export function taskPlan(service:string,details:any){const plan=details?.task_plan||structuredClone((defaults as any)[service]||{preparation:0,tasks:[{id:'other',names:{es:'Otra tarea',en:'Other task',de:'Andere Aufgabe',fr:'Autre tâche',it:'Altra attività'},unit:'each',minutes:null,complex_minutes:null}]});return {...plan,tasks:uniqueCatalogueTasks(plan.tasks)};}
export function legacyEstimateTasks(plan:any,picks:any[],service=''){
 if(!Array.isArray(picks)||!picks.length||picks.length>50)return {valid:false,quote:true,minutes:0,hours:1};
 if(service==='cleaning'){const whole=picks.filter(p=>propertyCleaning.whole.includes(p?.id));if(whole.length>1||(whole.length&&picks.some(p=>propertyCleaning.included.includes(p?.id))))return {valid:false,quote:true,minutes:0,hours:1};for(const p of picks){if(propertyCleaning.whole.includes(p?.id)){if(!p.property_counts||typeof p.property_counts!=='object'||Array.isArray(p.property_counts)||Object.keys(p.property_counts).length!==3||!['rooms','bathrooms','kitchens'].every(k=>Number.isInteger(p.property_counts[k])&&p.property_counts[k]>=0&&p.property_counts[k]<=50)||p.quantity!==1||!Number.isInteger(p.property_levels)||p.property_levels<0||p.property_levels>propertyCleaning.max_levels||!['small','medium','large','xl','unknown'].includes(p.size_hint))return {valid:false,quote:true,minutes:0,hours:1};}else if(p?.property_levels!==undefined||p?.property_counts!==undefined)return {valid:false,quote:true,minutes:0,hours:1};}}
 let minutes=Number(plan.preparation)||0,quote=false;const seen=new Set<string>();
 for(const raw of picks){const pick={...raw};const task=plan.tasks.find((t:any)=>t.id===pick.id);if(!task||seen.has(pick.id)||!Number.isInteger(pick.quantity)||pick.quantity<1||pick.quantity>1000||!['standard','complex'].includes(pick.complexity))return {valid:false,quote:true,minutes:0,hours:1};seen.add(pick.id);if(pick.size_hint!==undefined){if(!['small','medium','large','xl','unknown','exact'].includes(pick.size_hint))return {valid:false,quote:true,minutes:0,hours:1};if(['xl','unknown'].includes(pick.size_hint))quote=true;else if(pick.size_hint==='exact'&&task.unit==='room'){if(!Number.isInteger(pick.exact_area)||pick.exact_area<1||pick.exact_area>1000)return {valid:false,quote:true,minutes:0,hours:1};if(pick.exact_area>30)quote=true;pick.complexity=pick.exact_area>20?'complex':'standard';}else if(['small','medium','large'].includes(pick.size_hint)){if(task.unit==='m2')pick.quantity=((visualAssets as any)[(visualKinds as any)[service]?.[task.id]]?.area||(service==='garden'?[25,75,150]:[10,20,30]))[['small','medium','large'].indexOf(pick.size_hint)];else pick.complexity=pick.size_hint==='large'?'complex':'standard';}}if(pick.quantity_unknown!==undefined&&typeof pick.quantity_unknown!=='boolean')return {valid:false,quote:true,minutes:0,hours:1};if(pick.quantity_unknown){if(task.unit!=='m2')return {valid:false,quote:true,minutes:0,hours:1};quote=true;}const value=pick.complexity==='complex'?task.complex_minutes:task.minutes;if(!Number.isFinite(value)||value<=0)quote=true;else minutes+=value*pick.quantity;}
 if(service==='garden'&&picks.some(p=>p.id==='garden_hedge'))quote=true;
 if(service==='cleaning'&&picks.some(p=>propertyCleaning.whole.includes(p.id)))quote=true;
 minutes=Math.round(minutes*100)/100;
 if(minutes>480)quote=true;
 return {valid:true,quote,minutes:quote?null:minutes,hours:quote?1:Math.max(1,Math.ceil(minutes/60))};
}

export function needsBookedHours(service:string,task:any,pick:any){return task.id==='other'||(service==='custom'&&pricing.open_custom.includes(task.id))||!(Number(task.minutes)>0)||(!pricing.property_ids.includes(task.id)&&(pick?.quantity_unknown||['unknown','xl'].includes(pick?.size_hint)));}
export function pricedMinutes(service:string,task:any,p:any):number|null{
 if(needsBookedHours(service,task,p))return Number.isInteger(p.booked_hours)&&p.booked_hours>=1&&p.booked_hours<=pricing.max_hours&&p.quantity===1?p.booked_hours*60:null;
 if(service==='cleaning'&&pricing.property_ids.includes(task.id)){
  const c=p.property_counts;const factor=(pricing.size_factor as any)[p.size_hint];if(!c||!factor||p.property_levels<1)return null;
  return Math.round(Math.max(pricing.min_property_minutes,Number(task.minutes)+(c.rooms-2)*pricing.room_minutes+(c.bathrooms-1)*pricing.bath_minutes+(c.kitchens-1)*pricing.kitchen_minutes+(p.property_levels-1)*pricing.level_minutes)*factor*100)/100;
 }
 if(['small','medium','large'].includes(p.size_hint)&&task.unit!=='m2'){
  if(!(visualKinds as any)[service]?.[task.id])return null;
  const sizes=task.size_minutes||{small:Math.round(Number(task.minutes)*.75*100)/100,medium:Number(task.minutes),large:Math.max(Number(task.complex_minutes)||0,Math.round(Number(task.minutes)*1.5*100)/100)};
  const values=['small','medium','large'].map(k=>sizes[k]);
  if(!values.every(v=>typeof v==='number'&&Number.isFinite(v)&&v>0&&v<=480)||!(values[0]<values[1]&&values[1]<values[2]))return null;
  return sizes[p.size_hint]*p.quantity;
 }
 let quantity=p.quantity,complex=p.complexity==='complex';
 if(['small','medium','large'].includes(p.size_hint)){if(task.unit==='m2')quantity=((visualAssets as any)[(visualKinds as any)[service]?.[task.id]]?.area||(service==='garden'?[25,75,150]:[10,20,30]))[['small','medium','large'].indexOf(p.size_hint)];else complex=p.size_hint==='large';}
 if(p.size_hint==='exact'&&task.unit==='room')complex=p.exact_area>20;
 const value=Number(complex?task.complex_minutes:task.minutes);if(!(value>0))return null;
 return value*quantity*(p.size_hint==='exact'&&task.unit==='room'?Math.max(1,Math.ceil(p.exact_area/30)):1);
}
export function estimateTasks(plan:any,picks:any[],service=''){
 const validated=legacyEstimateTasks(plan,picks,service);if(!validated.valid)return validated;if(duplicateTaskSelection(plan,picks))return {valid:false,quote:true,minutes:null,hours:1};
 let minutes=picks.every(p=>needsBookedHours(service,plan.tasks.find((t:any)=>t.id===p.id),p))?0:(Number(plan.preparation)||0);
 for(const p of picks){const task=plan.tasks.find((t:any)=>t.id===p.id);const value=pricedMinutes(service,task,p);if(value===null)return {valid:false,quote:true,minutes:null,hours:1};minutes+=value;}
 minutes=Math.round(minutes*100)/100;const hours=Math.max(1,Math.ceil(minutes/60));
 return {valid:hours<=pricing.max_hours,quote:false,minutes,hours};
}
