import {DocumentUpload234} from './document-upload234';
import {keep233,retained234,retentionTag234,docRules233,slotOpen233,paused233,proofLabels233,months233,limit233} from './document-options233';
import {ChangeDetectorRef, Component, ElementRef, EventEmitter, inject, Input, OnChanges, OnDestroy, Output, signal, ViewChild} from '@angular/core';
import {Icon} from './icon';
import copy from './record-copy227.json';
import certCopy from './cert-copy232.json';
import ahvCopy from './ahv-copy231.json';

const officeUrls:Record<string,string>={
  "de": "https://www.ahv-iv.ch/de/Kontakte/Kantonale-Ausgleichskassen",
  "fr": "https://www.ahv-iv.ch/fr/Contacts/Caisses-cantonales-de-compensation",
  "it": "https://www.ahv-iv.ch/it/Contatti/Casse-cantonali-di-compensazione",
  "en": "https://www.ahv-iv.ch/en/Contacts/Cantonal-compensation-offices"
};

type Text = keyof typeof copy.es;
const operations = {
  submit:'recordSubmit',
  review:'recordReview',
  download:'recordDownload',
  remove:'recordRemove'
} as const;
const ahvOperations = {
  submit:'ahvSubmit',
  review:'ahvReview',
  download:'ahvDownload',
  remove:'ahvRemove'
} as const;
const certOperations = {
  submit:'certSubmit',
  review:'certReview',
  download:'certDownload',
  remove:'certRemove'
} as const;
type Action = keyof typeof operations;
const formats:Record<string,string> = {'application/pdf':'pdf','image/jpeg':'jpg','image/png':'png'};
const reasons = ['unreadable','incomplete','different','outdated'] as const;
interface RecordState {
  status:'missing'|'pending'|'reviewed'|'resubmit'|'unavailable';
  revision:string;
  hasFile:boolean;
  keep?:boolean;
  uploadedAt:number|null;
  expiresAt:number|null;
  reviewedAt:number|null;
  reason:''|typeof reasons[number];
}

export type CertKind232='specialty'|'safety'|'other';
export interface CertKey232 {service:string; kind:CertKind232;}
export interface CertState232 {available:boolean;items:Array<CertKey232 & RecordState>;}
export const emptyRecord232:RecordState={status:'missing',revision:'',hasFile:false,uploadedAt:null,expiresAt:null,reviewedAt:null,reason:''};

@Component({
  selector:'fg-record-check227',standalone:true,imports:[Icon,DocumentUpload234],
  templateUrl:'./record-check227.html',styleUrl:'./record-check227.css'
})
export class RecordCheck227 implements OnChanges,OnDestroy {
  @ViewChild('stage') private stage?:ElementRef<HTMLElement>;
  @ViewChild('notice') private notice?:ElementRef<HTMLElement>;
  @Input() state:RecordState|null = null;
  @Input() owner = '';
  @Input() admin = false;
  @Input() ahv = false;
  @Input() cert?:CertKey232 & {active:boolean;title:string};
  @Output() certChanged=new EventEmitter<CertState232>();
  @Input() lang = 'de';
  @Input() csrf = '';
  @Output() changed = new EventEmitter<RecordState>();

  readonly reasons = reasons;
  readonly working = signal<Action|null>(null);
  readonly error = signal<Text|null>(null);
  readonly saved = signal<Text|null>(null);
  readonly downloaded = signal(false);
  file:File|null = null;
  checked = false;
  reason = '';
  removing = false;
  private readonly view=inject(ChangeDetectorRef);
  private subject = '';
  private request?:AbortController;

  get ahvText(){return ahvCopy[this.lang as keyof typeof ahvCopy]||ahvCopy.en;}
  get certText(){return certCopy[this.lang as keyof typeof certCopy]||certCopy.en;}
  get family(){return this.cert?'cert':this.ahv?'ahv':'record';}
  get open(){return this.cert?this.cert.active&&slotOpen233(this.cert.service,this.cert.kind):docRules233()[this.family+'_enabled']!==false;}
  get paused(){return paused233(this.lang);}
  get months(){return months233(this.family,this.cert?.service);}
  readonly retained234=retained234;
  readonly retentionTag234=retentionTag234;
  get labels(){
    const base=copy[this.lang as keyof typeof copy]||copy.en;
    if(this.cert)return proofLabels233({...base,...this.certText,title:this.cert.title},this.months,this.family,this.lang);
    return proofLabels233(this.ahv?{...base,...this.ahvText}:base,this.months,this.family,this.lang);
  }
  get officialUrl(){
    return this.ahv?(officeUrls[this.lang]||officeUrls['de']):'https://www.strafregister.admin.ch/';
  }
  setChecked(checked:boolean){
    this.checked=checked;
    // A subsequent file or decision change must also reset the native checkbox within this frame.
    this.view.detectChanges();
  }
  decide(choice:string){
    if((this.ahv||this.cert)&&this.reason!==choice)this.checked=false;
    this.reason=choice;
  }
  date(time:number){
    return new Intl.DateTimeFormat(this.lang,{timeZone:'Europe/Zurich',dateStyle:'medium'}).format(time);
  }

  private context(){return JSON.stringify([keep233(this.family),this.months,this.open,limit233(),this.owner,this.admin,this.ahv,this.cert?.service,this.cert?.kind,this.cert?.title,this.cert?.active,this.csrf,this.state?.revision,this.state?.status,this.state?.hasFile]);}
  ngOnChanges(){
    // Polling returns a fresh object on each read. Preserve a selection only for the same revision and user.
    const next=this.context();
    if(next===this.subject)return;
    this.subject=next;
    this.request?.abort();
    this.working.set(null);
    this.clear();
  }
  ngOnDestroy(){this.request?.abort();}
  clear(){
    this.downloaded.set(false);
    this.file=null;
    this.removing=false;
    this.checked=false;
    this.reason='';
    this.error.set(null);
    this.saved.set(null);
  }
  private reveal(target:'stage'|'notice'){
    requestAnimationFrame(()=>{
      const node=this[target]?.nativeElement;
      if(!node?.isConnected||!node.getClientRects().length)return;
      const bounds=node.getBoundingClientRect();
      if(bounds.top<84||bounds.bottom>window.innerHeight-96){
        node.scrollIntoView({block:bounds.height>window.innerHeight-180?'start':'nearest',behavior:'instant'});
      }
    });
  }
  select(file:File){
    if(this.admin||!this.open||this.working()||!file)return;
    this.clear();
    if(file.size===0||file.size>limit233()*1024*1024||!/\.(pdf|jpe?g|png)$/i.test(file.name)||
       (file.type&&!Object.hasOwn(formats,file.type))){
      this.error.set('fileError');this.reveal('notice');return;
    }
    this.file=file;
    this.reveal('stage');
  }

  private async download(response:Response,signal:AbortSignal){
    const type=(response.headers.get('Content-Type')||'').split(';')[0].trim().toLowerCase();
    if(!Object.hasOwn(formats,type))throw Error('invalid');
    const file=await response.blob();
    if(signal.aborted)throw Error();
    if(!file.size)throw Error('invalid');
    const href=URL.createObjectURL(file);
    const link=document.createElement('a');
    link.download=(this.cert?'FavoraGo-'+this.cert.service+'-'+this.cert.kind+'.':this.ahv?'FavoraGo-AHV.':'FavoraGo-Privatauszug.')+formats[type];
    link.href=href;
    document.body.append(link);
    try{link.click();}finally{
      link.remove();
      setTimeout(()=>URL.revokeObjectURL(href),30000);
    }
  }

  async send(action:Action){
    const state=this.state;
    const cert=this.cert;
    const op=(cert?certOperations:this.ahv?ahvOperations:operations)[action];
    if(cert&&!cert.active&&(action==='submit'||action==='review'))return;
    if(!op||this.working()||!state||state.status==='unavailable'||!this.owner)return;
    const headers:Record<string,string>={'X-CSRF-Token':this.csrf};
    let body:FormData|string;
    let success:Text='recorded';
    if(action==='submit'){
      if(!this.open||this.admin||!this.file||!this.checked||this.removing)return;
      body=new FormData();
      body.append('op',op);
      body.append('revision',state.revision||'');
      body.append('consent','1');
      if(keep233(this.family))body.append('retention','keep');
      else if(this.months!==12)body.append('retention',String(this.months));
      if(cert){
        body.append('service',cert.service);
        body.append('kind',cert.kind);
      }
      body.append('file',this.file);
      success='uploaded';
    }else{
      const data={op,revision:state.revision,owner:this.admin?this.owner:undefined,
        ...(cert?{service:cert.service,kind:cert.kind}:{})};
      headers['Content-Type']='application/json';
      switch(action){
        case 'download':
          if(!state.hasFile)return;
          body=JSON.stringify(data);
          break;
        case 'remove':
          if(this.admin||!this.removing||(!state.hasFile&&state.status!=='reviewed'))return;
          body=JSON.stringify(data);
          success=state.hasFile?'removed':'removedNote';
          break;
        case 'review':
          if(!this.admin||!this.checked||state.status!=='pending'||!state.hasFile||!this.downloaded()||
            (this.reason&&!reasons.some(v=>v===this.reason)))return;
          body=JSON.stringify({...data,confirmed:true,status:this.reason?'resubmit':'reviewed',reason:this.reason});
          break;
      }
    }
    const controller=this.request=new AbortController();
    const {signal}=controller;
    const timeout=setTimeout(()=>controller.abort('timeout'),60000);
    this.working.set(action);
    this.error.set(null);
    this.saved.set(null);
    try{
      const response=await fetch('/api/service-checks',{method:'POST',headers,body,cache:'no-store',signal});
      if(signal.aborted)throw Error();
      if(response.ok&&action==='download'){
        await this.download(response,signal);
        if(!signal.aborted)this.downloaded.set(true);
        return;
      }
      const result=await response.json().catch(()=>null);
      if(signal.aborted)throw Error();
      if(response.status===413)throw Error('fileError');
      const collection:CertState232|undefined=result?.serviceProofs;
      let updated=this.ahv?result?.ahvProof:result?.recordCheck;
      if(cert){
        if(!collection?.available||!Array.isArray(collection.items))throw Error(result?.error);
        const match=collection.items.find(i=>i.service===cert.service&&i.kind===cert.kind);
        if(action==='remove'?!!match:!match)throw Error('conflict');
        updated=match??emptyRecord232;
      }
      if(!response.ok||action==='download'||!result?.ok||!updated?.status){
        throw Error(result?.error);
      }
      this.clear();
      this.state=updated;
      this.subject=this.context();
      this.saved.set(success);
      this.reveal('notice');
      if(cert)this.certChanged.emit(collection);
      else this.changed.emit(updated);
    }catch(e){
      if(this.request!==controller||(signal.aborted&&signal.reason!=='timeout'))return;
      const key=e instanceof Error?e.message:'';
      this.error.set(key==='conflict'||key==='fileError'||key==='forbidden'||key==='unavailable'?key:'serverError');
      this.reveal('notice');
    }finally{
      clearTimeout(timeout);
      if(this.request===controller){this.request=undefined;this.working.set(null);}
    }
  }
  reload(){location.reload();}
}
