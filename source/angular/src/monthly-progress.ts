export function monthlyProgress(cycle:any,expected:number){
 const visits=Array.isArray(cycle?.visits)?cycle.visits:[];
 const completed=visits.filter((v:any)=>v.status==='completed').length;
 const cancelled=visits.filter((v:any)=>v.status==='cancelled').length;
 const pending=visits.filter((v:any)=>!['completed','cancelled'].includes(v.status)).length;
 const awaiting=visits.filter((v:any)=>v.status==='completion').length;
 return {included:expected,completed,pending,cancelled,awaiting,unscheduled:Math.max(0,expected-visits.length),percent:expected>0?Math.min(100,Math.round(completed/expected*100)):0};
}
