import windows from './booking-windows.json';
export const bookingWindows=windows;
export function swissDateTime(day:string,clock:string):Date{
 if(!/^\d{4}-\d{2}-\d{2}$/.test(day)||!/^([01]\d|2[0-3]):[0-5]\d$/.test(clock))return new Date(NaN);
 const desired=day+'T'+clock+':00';const target=Date.parse(desired+'Z');if(!Number.isFinite(target)||new Date(target).toISOString().slice(0,19)!==desired)return new Date(NaN);let stamp=target;
 const formatter=new Intl.DateTimeFormat('en-GB',{timeZone:'Europe/Zurich',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'});
 for(let i=0;i<3;i++){const p=Object.fromEntries(formatter.formatToParts(new Date(stamp)).map(v=>[v.type,v.value]));const local=Date.parse(`${p['year']}-${p['month']}-${p['day']}T${p['hour']}:${p['minute']}:00Z`);if(local===target)return new Date(stamp);stamp+=target-local;}
 return new Date(NaN);
}
export function draftSchedule(d:any):any{
 const range=(windows as Record<string,string[]>)[d.time_slot];const clock=d.time_slot==='exact'?d.exact_time:range?.[0];
 const date=swissDateTime(d.booking_day||'',clock||'');
 return {date,details:{time_window:range?{slot:d.time_slot,day:d.booking_day,from:range[0],to:range[1]}:null}};
}
export function bookingTimeLabel(b:any,lang:string,label:(key:string)=>string):string{
 const date=new Date(b.date);if(!Number.isFinite(date.getTime()))return '—';const window=b.details?.time_window;
 if(window)return new Intl.DateTimeFormat(lang+'-CH',{dateStyle:'medium',timeZone:'Europe/Zurich'}).format(date)+' · '+(b.providerView?label('bookingTimeWindow')+': ':'')+label('slot_'+window.slot)+' · '+window.from+'–'+window.to;
 if(b.providerView)return new Intl.DateTimeFormat(lang+'-CH',{dateStyle:'medium',timeZone:'Europe/Zurich'}).format(date)+' · '+label('bookingExactTime')+': '+new Intl.DateTimeFormat(lang+'-CH',{timeStyle:'short',timeZone:'Europe/Zurich'}).format(date);
 return new Intl.DateTimeFormat(lang+'-CH',{dateStyle:'medium',timeStyle:'short',timeZone:'Europe/Zurich'}).format(date);
}
