// Featured whole-property services and carwash packages first; remaining tasks by duration.
// Keep the catalogue order stable while quantities and selected sizes change.
export function tasksByDuration(tasks:any[]):any[]{
 const featured=['clean_house','clean_apartment','clean_office','carwash_package_complete','carwash_package_exterior','carwash_package_interior','carwash_package_deep'];
 const priority=(task:any)=>{const index=featured.indexOf(task.id);return index<0?featured.length:index;};
 const duration=(task:any)=>typeof task.minutes==='number'&&Number.isFinite(task.minutes)&&task.minutes>0?task.minutes:0;
 return [...tasks].sort((a,b)=>priority(a)-priority(b)||Number(a.id==='other')-Number(b.id==='other')||duration(b)-duration(a));
}
