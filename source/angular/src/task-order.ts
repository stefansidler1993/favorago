// Keep the catalogue order stable while quantities and selected sizes change.
export function tasksByDuration(tasks:any[]):any[]{
 const duration=(task:any)=>typeof task.minutes==='number'&&Number.isFinite(task.minutes)&&task.minutes>0?task.minutes:0;
 return [...tasks].sort((a,b)=>Number(a.id==='other')-Number(b.id==='other')||duration(b)-duration(a));
}
