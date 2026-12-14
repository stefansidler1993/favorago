import {chfCents,chfNumber} from './money';
import {Component,Input,Output,EventEmitter,OnChanges} from '@angular/core';
import {Alert211,AdminIcon211,copy211,Destination211} from './admin-ui211';

type Card={key:string;total:number;previous:number;values:number[];prior:number[];color:string;hue:string;spark:string;delta:number|null;};
const specs=[
 ['paid','payments','#076dd2','#eaf4ff'],
 ['bookings','bookings','#7655cd','#f1edff'],
 ['users','users','#068b92','#e3f7f8'],
 ['completed','bookings','#108759','#e3f7ee']
];
const snapshots=[
 ['users','accounts','users'],['providers','providers','providers'],['pending','waiting','bookings'],
 ['paid','paidTotal','payments'],['settled','settled','payments']
];
const shades:Record<string,string>={completed:'#109c76',cancelled:'#ed7083',pending:'#ed9e2b',active:'#2474df',confirmed:'#7b60cf',onway:'#15a6bd',completion:'#516ebb',quote_pending:'#bd688d',quote_sent:'#897657',subscription_pending:'#8097ae',offered:'#535e88'};
const total=(arr:number[])=>arr.reduce((s,n)=>s+n,0);
function path211(values:number[],limit:number,width:number,height:number){
 if(!values.length||!limit)return '';
 const dx=width/Math.max(1,values.length-1);
 const y=(i:number)=>(height-values[i]/limit*height).toFixed(2);
 let d='M0 '+y(0);
 for(let i=1;i<values.length;i++){
   const m=((i-.5)*dx).toFixed(2);
   d+=' C'+m+' '+y(i-1)+' '+m+' '+y(i)+' '+(i*dx).toFixed(2)+' '+y(i);
 }
 return d;
}
@Component({selector:'fg-admin-insights',imports:[AdminIcon211],templateUrl:'./admin-insights211.html',styleUrl:'./admin-insights211.css'})
export class AdminInsights211 implements OnChanges {
 @Input() data:any;
 @Input() tabs:string[]=[];
 @Input() lang='es';
 @Input() alerts:Alert211[]=[];
 @Input() ready=false;
 @Input() alertError=false;
 @Input() busy=false;
 @Input() label=(s:string)=>s;
 @Output() jump=new EventEmitter<Destination211>();
 @Output() openAlerts=new EventEmitter<void>();
 t=(s:string)=>copy211(this.lang,s);
 cards:Card[]=[];
 current?:Card;
 rows:any[]=[];oldRows:any[]=[];
 stats:{key:string,total:number,color:string}[]=[];
 snapshot:{key:string,name:string,tab:string,amount:number}[]=[];
 sum=0;donut='';top=0;
 info=false;compare=true;table=false;cursor=-1;
 line='';beforeLine='';max=1;axis:number[]=[];ticks:number[]=[];
 number=new Intl.NumberFormat('es-CH');
 percent=new Intl.NumberFormat('es-CH',{maximumFractionDigits:1});
 date=new Intl.DateTimeFormat('es-CH');
 detailDate=new Intl.DateTimeFormat('es-CH');
 dateTime=new Intl.DateTimeFormat('es-CH');
 compact=new Intl.NumberFormat('es-CH',{notation:'compact'});
 ngOnChanges(c:any){
   if(c['lang']){
     const locale=this.lang+'-CH';
     this.number=new Intl.NumberFormat(locale);
     this.percent=new Intl.NumberFormat(locale,{maximumFractionDigits:1});
     this.date=new Intl.DateTimeFormat(locale,{month:'short',day:'numeric',timeZone:'UTC'});
     this.detailDate=new Intl.DateTimeFormat(locale,{month:'short',day:'numeric',year:'numeric',timeZone:'UTC'});
     this.dateTime=new Intl.DateTimeFormat(locale,{month:'short',day:'numeric',hour:'2-digit',minute:'2-digit',timeZone:'Europe/Zurich',hourCycle:'h23'});
     this.compact=new Intl.NumberFormat(locale,{notation:'compact',maximumFractionDigits:1});
   }
   if(!c['data']&&!c['tabs'])return;
   const key=this.current?.key;
   this.cards=[];
   this.rows=this.data?.daily||[];this.oldRows=this.data?.previous||[];
   for(const [id,tab,color,hue] of specs){
     if(!this.tabs.includes(tab)||!this.rows.length||!this.rows.every(x=>Number.isFinite(x[id])))continue;
     const values=this.rows.map(x=>Number(x[id]));
     const prior=this.oldRows.map(x=>Number(x[id]||0));
     const amount=total(values),previous=total(prior);
     const delta=previous?100*(amount-previous)/previous:null;
     const spark=path211(values,Math.max(1,...values),100,32);
     this.cards.push({key:id,total:amount,previous,values,prior,color,hue,delta,spark});
   }
   this.current=this.cards.find(v=>v.key===key)||this.cards[0];this.draw();
   const counts=this.data?.counts||{};
   this.snapshot=snapshots.filter(([k,,tab])=>this.tabs.includes(tab)&&counts[k]!=null).map(([k,name,tab])=>({key:k,name,tab,amount:Number(counts[k])}));
   this.stats=(this.tabs.includes('bookings')?this.data?.statuses||[]:[]).map((s:any)=>({key:s.status,total:Number(s.total),color:shades[s.status]||'#8697b6'})).sort((a:any,b:any)=>b.total-a.total);
   this.sum=total(this.stats.map(s=>s.total));
   let angle=0;
   this.donut=this.sum?'conic-gradient('+this.stats.map(v=>{
     const start=angle;angle+=v.total*360/this.sum;
     return v.color+' '+start+'deg '+Math.max(start,angle-(this.stats.length>1?Math.min(1,(angle-start)*.15):0))+'deg, white '+angle+'deg';
   }).join(',')+')':'#eef3f8';
   this.top=Math.max(1,...(this.data?.popular||[]).map((x:any)=>Number(x.total)));
 }
 draw(){
   this.cursor=-1;
   const c=this.current;if(!c)return;
   const n=Math.max(...c.values,...(this.compare?c.prior:[]),1);
   const power=10**Math.floor(Math.log10(n/4));
   const step=Math.max(1,Math.ceil(([1,1.5,2,2.5,3,4,5,6,8,10].find(u=>4*power*u>=n)||10)*power));
   this.max=4*step;this.axis=[4,3,2,1,0].map(i=>i*step);
   this.line=path211(c.values,this.max,840,200);
   this.beforeLine=path211(c.prior,this.max,840,200);
   const count=c.values.length===7?7:5;
   this.ticks=Array.from({length:count},(_,i)=>Math.round((c.values.length-1)*i/(count-1)));
 }
 amount(k:string,n:number){
   return ['paid','settled'].includes(k)?chfCents(n,this.lang):this.number.format(n);
 }
 yLabel(n:number){
   const v=this.current?.key==='paid'?n/100:n;
   return v>=10000?this.compact.format(v):this.current?.key==='paid'?chfNumber(v,this.lang).replace(/[.,]00$/,''):this.number.format(v);
 }
 dateLabel(row:any,detail=false){return row?.date?(detail?this.detailDate:this.date).format(new Date(row.date+'T00:00:00Z')):'';}
 stamp(ms:number){return Number(ms)>0?this.dateTime.format(Number(ms)):'';}
 select(card:Card){this.current=card;this.table=false;this.draw();}
 toggleCompare(){this.compare=!this.compare;this.draw();}
 get empty(){return this.current?.total===0&&(!this.compare||!this.current.previous);}
 get pos(){return this.cursor*100/Math.max(this.rows.length-1,1);}
 focusPoint(e:PointerEvent){
   if(e.pointerType==='touch'&&e.type==='pointermove')return;
   const rect=(e.currentTarget as HTMLElement).getBoundingClientRect();
   this.cursor=Math.max(0,Math.min(this.rows.length-1,Math.round((e.clientX-rect.left)/rect.width*(this.rows.length-1))));
 }
 move(e:KeyboardEvent){
   if(e.key==='Escape'){this.cursor=-1;return;}
   const amount=({'ArrowRight':1,'ArrowLeft':-1,'ArrowUp':1,'ArrowDown':-1,'Home':-999,'End':999} as any)[e.key];
   if(!amount)return;
   e.preventDefault();this.cursor=Math.max(0,Math.min(this.rows.length-1,Math.max(this.cursor,0)+amount));
 }
 pointText(){
   const i=Math.max(this.cursor,0),c=this.current;
   if(!c)return '';
   return this.dateLabel(this.rows[i],true)+' · '+this.amount(c.key,c.values[i])+(this.compare&&c.prior.length?' · '+this.dateLabel(this.oldRows[i],true)+' · '+this.amount(c.key,c.prior[i]):'');
 }
 percentage(c:Card){
   if(c.delta===null)return c.total?this.t('new'):'—';
   if(c.delta===0)return '0 %';
   const p=Math.abs(c.delta);
   return (p<.1?'< '+this.percent.format(.1):this.percent.format(p))+' %';
 }
 share(n:number){return this.sum?this.percent.format(n/this.sum*100)+' %':'—';}
}
