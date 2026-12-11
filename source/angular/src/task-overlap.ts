import packages from './carwash-packages.json';
export function taskNameKey(name:any):string{return typeof name==='string'?name.trim().replace(/\s+/gu,' ').toLocaleLowerCase('en'):'';}
export function tasksEquivalent(a:any,b:any):boolean{return !!a&&!!b&&(a.id===b.id||['de','en','es','fr','it'].some(l=>{const key=taskNameKey(a.names?.[l]);return !!key&&key===taskNameKey(b.names?.[l]);}));}
export function duplicateTaskSelection(plan:any,picks:any[]):boolean{if(!Array.isArray(picks))return false;const selected:any[]=[];for(const p of picks){const t=plan.tasks.find((v:any)=>v.id===p?.id);if(t&&selected.some(v=>selectionOverlap(v,t)))return true;if(t)selected.push(t);}return false;}

export function selectionOverlap(a:any,b:any):boolean{if(tasksEquivalent(a,b))return true;const pa=(packages as any)[a?.id],pb=(packages as any)[b?.id];return !!((pa&&pa.includes(b?.id))||(pb&&pb.includes(a?.id))||(pa&&pb&&pa.some((id:string)=>pb.includes(id))));}

export function taskConflictReason(task:any,selected:any[]):string {
 if(selected.some(t=>t?.id===task?.id))return '';
 if((packages as any)[task?.id])return '';
 if(selected.some(t=>tasksEquivalent(task,t)))return 'duplicateTaskSelection';
 if(selected.some(t=>(packages as any)[t?.id]?.includes(task?.id)))return 'taskIncludedInPackage';
 if(selected.some(t=>selectionOverlap(task,t)))return 'taskPackageOverlap';
 return '';
}

// Selecting a package upgrades the selection, retaining unrelated extras.
export function picksBeforePackage(plan:any,picks:any[],task:any):any[]{
 if(!(packages as any)[task?.id])return picks;
 return picks.filter(p=>!selectionOverlap(task,plan.tasks.find((t:any)=>t.id===p.id)));
}

// Collapse duplicate catalogue entries without changing saved booking snapshots.
export function uniqueCatalogueTasks(tasks:any[]):any[]{
 const unique:any[]=[];
 for(const task of tasks||[]){const index=unique.findIndex(existing=>tasksEquivalent(existing,task));if(index<0)unique.push(task);else if(task.id==='clean_microwave')unique[index]=task;}
 return unique;
}
