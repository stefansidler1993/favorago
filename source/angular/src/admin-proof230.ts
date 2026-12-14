import {retained234,retentionTag234} from './document-options233';
import {ChangeDetectorRef,Component,EventEmitter,inject,Input,OnChanges,OnDestroy,Output,signal} from '@angular/core';
import {Icon} from './icon';
import {proofOptions,type ProofType,type Situation,type WorkProof} from './work-proof-state230';
import proof from './permit-copy229.json';
import admin from './admin-proof-copy230.json';
import common from './record-copy227.json';

const formats:Record<string,string>={'application/pdf':'pdf','image/jpeg':'jpg','image/png':'png'};
const rejections=['unreadable','incomplete','different','outdated','proof'] as const;

@Component({
  selector:'fg-admin-proof230',standalone:true,imports:[Icon],
  templateUrl:'./admin-proof230.html',styleUrl:'./admin-proof230.css'
})
export class AdminProof230 implements OnChanges,OnDestroy{
  @Input({required:true}) state!:WorkProof;
  @Input({required:true}) owner!:string;
  @Input({required:true}) csrf!:string;
  @Input() lang='de';
  @Output() changed=new EventEmitter<WorkProof>();
  readonly retained234=retained234;
  readonly retentionTag234=retentionTag234;
  readonly situations=Object.keys(proofOptions) as Situation[];
  readonly rejections=rejections;
  readonly working=signal<'download'|'review'|null>(null);
  readonly error=signal<'conflict'|'forbidden'|'invalid'|'serverError'|'identityUnavailable'|null>(null);
  readonly saved=signal(false);
  readonly downloaded=signal(false);
  reason:WorkProof['reason']='';
  situation:WorkProof['situation']='';
  proofType:WorkProof['proofType']='';
  validUntil='';
  noExpiry=false;
  confirmed=false;
  private readonly view=inject(ChangeDetectorRef);
  private subject='';
  private request?:AbortController;
  get text(){return admin[this.lang as keyof typeof admin]||admin.en;}
  get labels(){return proof[this.lang as keyof typeof proof]||proof.en;}
  get shared(){return common[this.lang as keyof typeof common]||common.en;}
  get kinds():readonly ProofType[]{return this.situation?proofOptions[this.situation]:[];}
  get reused(){return this.state.source==='identity';}
  get legacyUpload(){return this.state.hasFile&&!this.state.situation&&!this.state.proofType;}
  get lockedDate(){return this.reused&&!!this.state.validUntil;}
  get canReview(){return this.state.status==='pending'&&(this.reused||this.state.hasFile&&this.downloaded());}
  get hasReference(){return /^vs_[a-zA-Z0-9_]+$/.test(this.state.identityReference||'');}
  get today(){return new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Zurich',year:'numeric',month:'2-digit',day:'2-digit'}).format(Date.now());}
  get valid(){
    if(!this.confirmed||this.working()||!this.canReview)return false;
    if(this.reason)return rejections.includes(this.reason);
    if(!this.proofType||!this.kinds.includes(this.proofType))return false;
    if(this.reused&&(!this.hasReference||this.situation!=='swiss'))return false;
    if(this.noExpiry)return this.situation==='other';
    return /^\d{4}-\d{2}-\d{2}$/.test(this.validUntil)&&this.validUntil>=this.today
      &&(!this.lockedDate||this.validUntil===this.state.validUntil);
  }
  kindLabel(type:ProofType){return this.labels[('doc_'+type) as keyof typeof this.labels];}
  date(value:number|string){
    // Calendar dates describe the last valid day in Switzerland, not UTC instants.
    const date=typeof value==='number'?new Date(value):new Date(value+'T12:00:00Z');
    return Number.isNaN(date.getTime())?'—':new Intl.DateTimeFormat(this.lang,{timeZone:'Europe/Zurich',dateStyle:'medium'}).format(date);
  }
  private context(){
    const s=this.state;
    return JSON.stringify([this.owner,this.csrf,s.status,s.revision,s.hasFile,s.source,s.situation,s.proofType,s.validUntil,s.identityReference]);
  }
  ngOnChanges(){
    const next=this.context();
    if(next===this.subject)return;
    this.subject=next;
    this.request?.abort();
    this.request=undefined;
    this.working.set(null);
    this.error.set(null);
    this.saved.set(false);
    this.downloaded.set(false);
    this.reason='';
    this.confirmed=this.noExpiry=false;
    this.situation=this.state.situation||'';
    this.proofType=this.state.proofType||'';
    this.validUntil=this.state.validUntil||'';
  }
  ngOnDestroy(){this.request?.abort();}
  setConfirmed(checked:boolean){
    this.confirmed=checked;
    // Sync the native checkbox before a second input can reset consent in the same frame.
    this.view.detectChanges();
  }
  setReason(value:string){
    this.confirmed=false;
    this.reason=this.rejections.find(r=>r===value)||'';
  }
  setSituation(value:string){
    if(!this.legacyUpload)return;
    this.confirmed=this.noExpiry=false;
    this.situation=this.situations.find(s=>s===value)||'';
    this.proofType=this.kinds.length===1?this.kinds[0]:'';
  }
  setProof(value:string){
    if(!this.legacyUpload)return;
    this.confirmed=false;
    this.proofType=this.kinds.find(p=>p===value)||'';
  }
  private async download(response:Response,signal:AbortSignal){
    const type=(response.headers.get('Content-Type')||'').split(';')[0].trim().toLowerCase();
    if(!Object.hasOwn(formats,type))throw Error();
    const file=await response.blob();
    if(signal.aborted||!file.size)throw Error();
    const link=document.createElement('a');
    const href=URL.createObjectURL(file);
    link.download='FavoraGo-Work-Proof.'+formats[type];
    link.href=href;
    document.body.append(link);
    try{link.click();}finally{
      link.remove();
      setTimeout(()=>URL.revokeObjectURL(href),30000);
    }
  }
  async send(action:'download'|'review'){
    if(this.working()||!this.owner||!this.state.revision)return;
    if(action==='download'?!this.state.hasFile:!this.valid)return;
    const data={owner:this.owner,revision:this.state.revision};
    const body=action==='download'?{...data,op:'permitDownload'}:{
      ...data,op:'permitReview',status:this.reason?'rejected':'verified',reason:this.reason,confirmed:true,
      validUntil:this.reason||this.noExpiry?null:this.validUntil,
      situation:this.reason&&this.legacyUpload?'':this.situation,proofType:this.reason&&this.legacyUpload?'':this.proofType
    };
    const controller=this.request=new AbortController();
    const {signal}=controller;
    const timeout=setTimeout(()=>controller.abort('timeout'),60000);
    this.working.set(action);
    this.error.set(null);
    this.saved.set(false);
    try{
      const response=await fetch('/api/service-checks',{method:'POST',cache:'no-store',signal,
        headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify(body)});
      if(signal.aborted)return;
      if(response.ok&&action==='download'){
        await this.download(response,signal);
        if(!signal.aborted)this.downloaded.set(true);
        return;
      }
      const result=await response.json().catch(()=>null);
      if(signal.aborted)return;
      if(!response.ok||action!=='review'||!result?.ok||!result.workPermit?.status)throw Error(result?.error);
      this.saved.set(true);
      this.state=result.workPermit;
      this.subject=this.context();
      this.changed.emit(this.state);
    }catch(e){
      if(this.request!==controller||signal.aborted&&signal.reason!=='timeout')return;
      const key=e instanceof Error?e.message:'';
      this.error.set(key==='conflict'||key==='forbidden'||key==='invalid'||key==='identityUnavailable'?key:'serverError');
    }finally{
      clearTimeout(timeout);
      if(this.request===controller){this.request=undefined;this.working.set(null);}
    }
  }
  reload(){location.reload();}
}
