import {Component,Input,OnInit,OnChanges,signal} from '@angular/core';
import {FormsModule} from '@angular/forms';
import copy from './availability-i18n.json';
@Component({selector:'fg-availability',imports:[FormsModule],templateUrl:'./availability.html',styleUrl:'./availability.css'})
export class Availability implements OnInit,OnChanges{
 @Input() lang='de';@Input() admin=false;@Input() label:(key:string)=>string=k=>k;
 data=signal<any>({rows:[],days:[],pages:0});busy=signal(false);error=signal(false);
 date=new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Zurich'}).format(new Date());q='';page=1;opened=false;private ready=false;private requestId=0;
 ngOnInit(){this.ready=true;void this.load();}
 ngOnChanges(){if(this.ready){this.page=1;void this.load();}}
 t(k:string){return (copy as any)[this.lang]?.[k]||(copy as any).de[k]||k;}
 async load(){const request=++this.requestId;this.busy.set(true);this.error.set(false);try{
 const params=new URLSearchParams({availability:'1',scope:this.admin?'all':'mine',date:this.date,page:String(this.page),q:this.q});
 const r=await fetch('/api/platform?'+params,{cache:'no-store'});if(!r.ok)throw Error();const d=await r.json();if(!Array.isArray(d?.rows)||!Array.isArray(d?.days))throw Error();if(request===this.requestId)this.data.set(d);
 }catch{if(request===this.requestId){this.data.set({rows:[],days:[],pages:0});this.error.set(true);}}finally{if(request===this.requestId)this.busy.set(false);}}
 move(n:number){const d=new Date(this.date+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+n);this.date=d.toISOString().slice(0,10);this.page=1;void this.load();}
 today(){this.date=new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Zurich'}).format(new Date());this.page=1;void this.load();}
 search(){this.page=1;void this.load();}
 dayLabel(day:any){return new Intl.DateTimeFormat(this.lang,{weekday:'short',day:'numeric',month:'short',timeZone:'UTC'}).format(new Date(day.date+'T12:00:00Z'));}
 events(p:any,d:any){return p.events.filter((e:any)=>e.start_at<d.end&&e.end_at>d.start);}
 state(p:any,d:any){return p.blocked?'blocked':!p.approved?'approval':!p.enabled?'paused':!p.days.includes(d.weekday)?'off':'available';}
 time(n:number){return new Intl.DateTimeFormat(this.lang,{hour:'2-digit',minute:'2-digit',timeZone:'Europe/Zurich'}).format(new Date(n*1000));}
 range(e:any,d:any){if(e.work_timing)return this.time(e.start_at)+' – '+this.time(e.work_timing.finished_at||e.work_timing.expected_end_at||e.work_end);if(e.time_window)return e.time_window.from+' – '+e.time_window.to;return this.time(e.start_at);}
 timingLabel(e:any){return this.t(e.work_timing?(e.work_timing.finished_at?'actual':'estimate'):e.time_window?'arrival':'exact');}
 freeAfter(e:any){return new Intl.DateTimeFormat(this.lang,{day:'numeric',month:'short',hour:'2-digit',minute:'2-digit',timeZone:'Europe/Zurich'}).format(new Date(e.end_at*1000));}

 changePage(n:number){this.page+=n;void this.load();}
}
