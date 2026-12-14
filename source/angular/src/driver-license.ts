import {Component,EventEmitter,Input,Output,OnChanges,OnDestroy,signal} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {preparePhoto} from './image-upload';
import copy from './driver-license234.json';
import {Icon} from './icon';
import labels from './service-requirements-i18n.json';
@Component({selector:'fg-driver-license',standalone:true,imports:[FormsModule,Icon],templateUrl:'./driver-license.html',styleUrls:['./service-checks.css','./driver-license234.css']})
export class DriverLicense implements OnChanges,OnDestroy{
 @Input() owner='';@Input() admin=false;@Input() lang='de';@Input() csrf='';
 @Output() licenseStatus=new EventEmitter<string>();
 get tx(){return copy[this.lang as keyof typeof copy]||copy.en;}
 preview:Record<'front'|'back',string>={front:'',back:''};
 replacing=false;
 get count(){return Number(!!this.front)+Number(!!this.back);}
 get submitted(){const status=this.state()?.status;return !!status&&status!=='none';}
 get canReplace(){return ['approved','pending'].includes(this.state()?.status);}
 state=signal<any>(null);busy=signal(false);error=signal('');saved=signal(false);
 front:File|null=null;back:File|null=null;validUntil='';transmission='automatic';checked=false;reason='';
 readonly sides=['front','back'] as const;
 private generation=0;private subject='';
 t(k:string){return (labels as any)[this.lang]?.[k]||(labels as any).en[k]||k;}
 url(side=''){return '/api/service-checks?'+(this.owner?'owner='+encodeURIComponent(this.owner)+'&':'')+(side?'side='+side+'&v='+encodeURIComponent(this.state()?.revision||''):'license=1');}
 ngOnChanges(){
  const subject=this.owner+'-'+this.admin;
  if(this.subject===subject)return;
  this.subject=subject;this.state.set(null);this.saved.set(false);this.busy.set(false);this.reset();void this.load();
 }
 ngOnDestroy(){++this.generation;this.subject='';this.reset();}
 setPhoto(side:'front'|'back',file:File|null){
  if(this.preview[side])URL.revokeObjectURL(this.preview[side]);
  this[side]=file;
  this.preview[side]=file?URL.createObjectURL(file):'';
 }
 swap(){
  if(!this.front||!this.back||this.busy())return;
  [this.front,this.back]=[this.back,this.front];
  [this.preview.front,this.preview.back]=[this.preview.back,this.preview.front];
 }
 cancelReplacement(){
  if(this.busy())return;
  this.reset();this.error.set('');
 }
 reset(){this.setPhoto('front',null);this.setPhoto('back',null);this.replacing=false;this.checked=false;this.reason='';this.validUntil='';this.transmission='automatic';}
 async load(){
  const gen=++this.generation;this.error.set('');
  try{
   const r=await fetch(this.url(),{cache:'no-store'});if(!r.ok)throw Error();
   const d=await r.json();if(gen!==this.generation)return;
   if(this.state()?.revision!==d.license?.revision)this.reset();
   this.state.set(d.license);
   if(!this.admin)this.licenseStatus.emit(d.license?.status||'none');
  }catch{if(gen===this.generation)this.error.set('loadError');}
 }
 select(event:Event,side:'front'|'back'){
  if(this.busy())return;
  const input=event.target as HTMLInputElement;
  const file=input.files?.[0];if(!file)return;
  input.value='';this.saved.set(false);this.error.set('');
  if(!['image/jpeg','image/png','image/webp'].includes(file.type)){this.error.set('imageFormatError');this.setPhoto(side,null);return;}
  if(!file.size||file.size>25*1024*1024){this.error.set('imageTooLarge');this.setPhoto(side,null);return;}
  this.setPhoto(side,file);
 }
 today(){return new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Zurich',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());}
 async send(status=''){
  if(this.busy()||(!this.admin&&(!this.front||!this.back)))return;
  if(this.admin&&(!this.reason.trim()||(status==='approved'&&(!this.checked||!this.validUntil||this.validUntil<this.today()))))return;
  const subject=this.subject;
  this.busy.set(true);this.error.set('');this.saved.set(false);
  try{
   let body:any;const headers:Record<string,string>={'X-CSRF-Token':this.csrf};
   if(this.admin){
    headers['Content-Type']='application/json';
    body=JSON.stringify({op:'licenseReview',owner:this.owner,revision:this.state()?.revision||'',status,validUntil:this.validUntil,transmission:this.transmission,checked:this.checked,reason:this.reason});
   }else{
    body=new FormData();body.append('op','licenseSubmit');body.append('revision',this.state()?.revision||'');
    body.append('front',await preparePhoto(this.front!,'service'));body.append('back',await preparePhoto(this.back!,'service'));
   }
   if(subject!==this.subject)return;
   const r=await fetch('/api/service-checks',{method:'POST',headers,body});
   if(!r.ok){const e=await r.json().catch(()=>({}));throw Error(e.error);}
   if(subject!==this.subject)return;
   this.reset();await this.load();if(subject===this.subject&&!this.error())this.saved.set(true);
  }catch(e){
   if(subject!==this.subject)return;
   const key=e instanceof Error?e.message:'';
   this.error.set(['imageTooLarge','imageFormatError','imageProcessingError','fileError','conflict'].includes(key)?key:'error');
  }finally{if(subject===this.subject)this.busy.set(false);}
 }
 until(){const date=this.state()?.valid_until;return date?new Intl.DateTimeFormat(this.lang,{timeZone:'Europe/Zurich'}).format(new Date(date*1000)):'';}
}
