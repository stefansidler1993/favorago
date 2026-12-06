export function swissToday(now=new Date()):string{return new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Zurich',year:'numeric',month:'2-digit',day:'2-digit'}).format(now);}
export function addDays(day:string,n:number):string{const d=new Date(day+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+n);return d.toISOString().slice(0,10);}
export function monday(day:string):string{const d=new Date(day+'T12:00:00Z');return addDays(day,-((d.getUTCDay()+6)%7));}
export function periodRows(rows:any[],from:string,to:string):any[]{return rows.filter(r=>r.day>=from&&r.day<to).sort((a,b)=>b.day.localeCompare(a.day)||a.booking.localeCompare(b.booking));}
export function earnedTotal(rows:any[]):number{return rows.reduce((sum,r)=>sum+Math.max(0,Number(r.earned)||0),0);}
export function weekDays(rows:any[],start:string):any[]{return Array.from({length:7},(_,i)=>{const day=addDays(start,i);return {day,amount:earnedTotal(rows.filter(r=>r.day===day))};});}
