// A deletion-only save must not validate unrelated legacy translations.
export function removedTaskIds(before:any,after:any):string[]|null {
 if(!before||!after||before.id!==after.id||before.version!==after.version)return null;
 const oldTasks=before.details?.task_plan?.tasks,newTasks=after.details?.task_plan?.tasks;
 if(!Array.isArray(oldTasks)||!Array.isArray(newTasks)||!newTasks.length)return null;
 const remaining=new Set(newTasks.map((t:any)=>t.id));
 const removed=oldTasks.filter((t:any)=>!remaining.has(t.id)).map((t:any)=>t.id);
 if(!removed.length)return null;
 const expected=structuredClone(before);expected.details.task_plan.tasks=oldTasks.filter((t:any)=>remaining.has(t.id));
 return JSON.stringify(expected)===JSON.stringify(after)?removed:null;
}
