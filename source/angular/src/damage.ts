import {ChfInputDirective} from './chf-input';
import {chfCents} from './money';
import {Component,Input,OnInit,signal} from '@angular/core';
import {FormsModule} from '@angular/forms';
import labels from './damage-i18n.json';
import services from './translations.localized';
import {preparePhoto} from './image-upload';
@Component({selector:'fg-damage',imports:[ChfInputDirective,FormsModule],templateUrl:'./damage.html',styleUrl:'./damage.css'})
export class Damage implements OnInit {
 @Input() lang='de';@Input() csrf='';@Input() admin=false;
 rows=signal<any[]>([]);bookings=signal<any[]>([]);busy=signal(false);error=signal('');message=signal('');total=signal(0);page=1;expanded='';
 form={booking:'',date:'',category:'property',text:'',amount:null as number|null,photos:[] as string[]};
 requestKey=crypto.randomUUID().replaceAll('-','');stages=['received','review','info','submitted','resolved'];categories=['property','work','custody','keys','injury','financial','other'];edits:Record<string,any>={};
 t(k:string){return (labels as any)[this.lang]?.[k]||(labels as any).en[k]||(services as any)[this.lang]?.[k]||(labels as any)[this.lang].serverError;}
 service(k:string){return (services as any)[this.lang]?.[k]||k;}
 today(){return new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Zurich',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());}
 date(v:any){return new Intl.DateTimeFormat(this.lang+'-CH',{dateStyle:'medium',timeZone:'Europe/Zurich'}).format(new Date(typeof v==='number'?v:/^\d{4}-\d{2}-\d{2}$/.test(v)?v+'T12:00:00+01:00':v));}
 money(v:number){return chfCents(v,this.lang);}
 stage(r:any){return r.details.status==='resolved'?'resolved':r.details.stage||'received';}
 async ngOnInit(){this.form.date=this.today();this.form.booking=new URLSearchParams(location.hash.split('?')[1]||'').get('booking')||'';await this.load();}
 async request(body?:any){const response=await fetch('/api/damage.php?'+new URLSearchParams({admin:this.admin?'1':'0',page:String(this.page)}),body?{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify(body)}:{});const data=await response.json();if(!response.ok)throw Error(data.error||'serverError');return data;}
 loaded=signal(false);
 async read(){const d=await this.request();
 if(!Array.isArray(d?.rows)||!Array.isArray(d?.bookings)||!Number.isFinite(Number(d.total))||d.rows.some((r:any)=>!r?.details))throw Error('serverError');
 this.loaded.set(true);this.rows.set(d.rows);this.bookings.set(d.bookings);this.total.set(d.total);this.edits={};for(const r of d.rows)this.edits[r.id]={stage:this.stage(r),reference:r.details.insurer_reference||'',reply:''};}
 async load(){if(this.busy())return;this.busy.set(true);this.error.set('');try{await this.read();}catch(e:any){this.error.set(e.message||'serverError');}finally{this.busy.set(false);}}
 async paginate(delta:number){if(this.busy())return;this.page+=delta;await this.load();}
 async upload(event:Event){const input=event.target as HTMLInputElement;if(this.busy()||!input.files)return;this.busy.set(true);this.error.set('');try{for(const file of Array.from(input.files).slice(0,4-this.form.photos.length)){const image=await preparePhoto(file,'service');const body=new FormData();body.append('file',image);const r=await fetch('/api/platform',{method:'POST',headers:{'X-CSRF-Token':this.csrf},body});const d=await r.json();if(!r.ok)throw Error('fileError');this.form.photos.push(d.id);}}catch{this.error.set('fileError');}finally{input.value='';this.busy.set(false);}}
 async submit(){if(this.busy())return;this.busy.set(true);this.error.set('');this.message.set('');let sent=false;try{const d=await this.request({op:'create',...this.form,amount:this.form.amount===null||this.form.amount===undefined?null:Math.round(this.form.amount*100),requestKey:this.requestKey});sent=true;this.message.set('receivedMessage');this.expanded=d.id;this.form.text='';this.form.photos=[];this.form.amount=null;this.requestKey=crypto.randomUUID().replaceAll('-','');this.page=1;await this.read();}catch(e:any){this.error.set(e.message||'serverError');if(sent)this.message.set('receivedMessage');}finally{this.busy.set(false);}}
 async update(r:any){if(this.busy())return;this.busy.set(true);this.error.set('');this.message.set('');try{await this.request({op:this.admin?'update':'reply',id:r.id,revision:r.details.revision||1,...this.edits[r.id]});this.message.set('saved');await this.read();}catch(e:any){this.error.set(e.message||'serverError');}finally{this.busy.set(false);}}
}
