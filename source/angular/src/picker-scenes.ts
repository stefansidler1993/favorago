import {originalTask,serviceScene,taskScene,type TaskScene} from './task-scenes';
import {sizeScene} from './size-picker';
import {normalizeSearch} from './service-search';
import {pickerCatalog} from './picker-catalog';
import visualKinds from './task-visuals.json';
import defaults from './task-defaults.json';

const kinds:Record<string,Record<string,string>>=visualKinds;
const sizes=['small','medium','large','xl'];
type Styles=Record<string,string>;
function styles(photo:TaskScene):Styles {
 return {backgroundImage:photo.image,backgroundSize:photo.size,backgroundPosition:photo.position};
}

export function pickerScene(service:string,task:any,size?:string):Styles|undefined{
 if(!task||!Object.hasOwn(defaults,service))return;
 // Prefer a photo of the work. The independent size controls still illustrate
 // each size, even when several different tasks deal with the same object.
 const photo=taskScene(service,task);
 if(photo)return styles(photo);
 const kind=kinds[service]?.[task.id];
 if(!kind||!originalTask(service,task))return;
 const sheet=sizeScene(kind);
 const index=sizes.indexOf(size||'');
 const preview=kind==='shoecabinet'?0:1;
 const column=index>=0?index:preview;
 return {backgroundImage:sheet.image,backgroundSize:sheet.grid,backgroundPosition:column*100/3+'% '+sheet.row};
}

// Resolve by exact localized caption only within one service. The match is for
// display only and never changes a task's id, scope, pricing or size controls.
const byName=new Map<string,Map<string,any>>();
function namedTask(service:string,task:any,lang:string) {
 if(!Object.hasOwn(defaults,service))return;
 const locale=task?.names?.[lang]?lang:'en';
 const key=service+'/'+locale;
 let names=byName.get(key);
 if(!names){
  names=new Map();
  const short=service==='cleaning'?{}:pickerCatalog(service,locale).short;
  for(const item of (defaults as any)[service].tasks){
   for(const caption of [item.names[locale],short[item.id]]){
    const normalized=normalizeSearch(caption);
    if(!normalized)continue;
    const ambiguous=names.has(normalized)&&names.get(normalized)!==item;
    names.set(normalized,ambiguous?null:item);
   }
  }
  byName.set(key,names);
 }
 return names.get(normalizeSearch(task?.names?.[locale]));
}

export function taskThumbnail(service:string,task:any,lang:string,customImage?:string):Styles {
 if(customImage)return {backgroundImage:'url('+JSON.stringify(customImage)+')',backgroundSize:'cover',backgroundPosition:'center'};
 const match=originalTask(service,task)?task:namedTask(service,task,lang);
 return pickerScene(service,match)??styles(serviceScene(service));
}
