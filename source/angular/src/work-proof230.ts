import {docRules233,paused233,proofLabels233,permitLabels233,months233,limit233,keep233,retained234,retentionTag234} from './document-options233';
import {Component, ElementRef, ViewChild, EventEmitter, Input, OnChanges, OnDestroy, Output, signal} from '@angular/core';
import {Icon} from './icon';
import {DocumentUpload234} from './document-upload234';
import steps from './work-steps234.json';
import {proofOptions, type ProofType, type Situation, type WorkProof} from './work-proof-state230';
import proof from './permit-copy229.json';
import common from './record-copy227.json';

const links:Record<string,string>={
 de:'https://www.ch.ch/de/arbeit/als-auslander-in-der-schweiz-arbeiten/',
 en:'https://www.ch.ch/en/foreign-nationals-in-switzerland/working-in-switzerland/',
 fr:'https://www.ch.ch/fr/etrangers-en-suisse/travailler-en-suisse/',
 it:'https://www.ch.ch/it/stranieri-in-svizzera/lavorare-in-svizzera/'
};
const extensions:Record<string,string>={'application/pdf':'pdf','image/jpeg':'jpg','image/png':'png'};
type Action='permitSubmit'|'permitReuse'|'permitDownload'|'permitRemove';
type ErrorKey='fileError'|'unavailable'|'conflict'|'forbidden'|'identityUnavailable'|'serverError';

@Component({
 selector:'fg-work-proof230',standalone:true,imports:[Icon,DocumentUpload234],
 templateUrl:'./work-proof230.html',styleUrl:'./work-proof230.css'
})
export class WorkProof230 implements OnChanges,OnDestroy{
 @ViewChild('nextPanel') private nextPanel?:ElementRef<HTMLElement>;
 @ViewChild('confirmation') private confirmation?:ElementRef<HTMLElement>;
 @ViewChild('notice') private notice?:ElementRef<HTMLElement>;
 @ViewChild('choices') private choices?:ElementRef<HTMLElement>;
 @Input({required:true}) state!:WorkProof;
 @Input({required:true}) owner!:string;
 @Input({required:true}) csrf!:string;
 @Input() lang='de';
 @Input() identity=false;
 @Output() changed=new EventEmitter<WorkProof>();

 readonly situations=Object.keys(proofOptions) as Situation[];
 readonly working=signal<Action|null>(null);
 readonly saved=signal<'sent'|'removed'|null>(null);
 readonly error=signal<ErrorKey|null>(null);
 private request?:AbortController;
 private subject='';
 situation:Situation|''='';
 type:ProofType|''='';
 file:File|null=null;
 confirmed=false;
 reuse=false;
 replacing=false;
 removing=false;

 get copy(){return steps[this.lang as keyof typeof steps]||steps.en;}
 get step(){return this.file||this.reuse?3:this.situation?2:1;}
 get tx(){return permitLabels233(proof[this.lang as keyof typeof proof]||proof.en,this.lang);}
 get open(){return docRules233().permit_enabled!==false;}
 get paused(){return paused233(this.lang);}
 get canReuse(){return this.open&&this.identity&&docRules233().permit_reuse!==false;}
 get months(){return months233('permit');}
 get retentionTag(){return retentionTag234(this.lang);}
 get retained(){return retained234(this.lang);}
 get keep(){return keep233('permit');}
 get shared(){return proofLabels233(common[this.lang as keyof typeof common]||common.en,this.months);}
 get helpUrl(){return links[this.lang]||links['en'];}
 get options():readonly ProofType[]{return this.situation?proofOptions[this.situation]:[];}
 get showForm(){return this.replacing||['missing','expired','rejected','declared','resubmit','reviewed'].includes(this.state.status);}
 get legacy(){return ['declared','resubmit','reviewed'].includes(this.state.status);}
 hint(key:Situation){return this.tx[`${key}Hint`];}
 proofName(key:ProofType){return this.tx[`doc_${key}`];}
 get description(){
  switch(this.type){
   case 'passport':return this.tx.needs_passport;
   case 'id':return this.tx.needs_id;
   case 'exemption':return this.tx.needs_exemption;
   case 'c':return this.tx.needs_c;
   default:return this.tx.needs_permit;
  }
 }
 get feedback(){
  const reason=this.state.reason;
  if(reason==='proof'||reason==='outdated')return this.tx[reason];
  return reason?this.shared[reason]:this.tx.alertRejected;
 }
 date(value:number|string){
  const d=typeof value==='number'?new Date(value):new Date(value+'T12:00:00Z');
  return isNaN(d.valueOf())?'—':new Intl.DateTimeFormat(this.lang,{timeZone:'Europe/Zurich',dateStyle:'medium'}).format(d);
 }
 private context(){return JSON.stringify([this.open,this.canReuse,this.keep,this.months,limit233(),this.owner,this.csrf,this.state?.revision,this.state?.status,this.state?.hasFile]);}
 ngOnChanges(){
  const subject=this.context();
  if(subject!==this.subject){
   this.subject=subject;
   this.request?.abort();
   this.working.set(null);
   this.reset();
  }else if(!this.identity&&this.reuse)this.clearSelection();
 }
 ngOnDestroy(){this.request?.abort();}
 private clearSelection(){
  this.file=null;this.confirmed=false;this.reuse=false;
  this.error.set(null);this.saved.set(null);
 }
 reset(){
  this.clearSelection();
  this.type='';this.situation='';this.replacing=false;this.removing=false;
 }
 private revealStep(target:'nextPanel'|'confirmation'|'notice'|'choices'='nextPanel'){
  requestAnimationFrame(()=>{
   const node=this[target]?.nativeElement;
   if(!node?.isConnected||!node.getClientRects().length)return;
   const bounds=node.getBoundingClientRect();
   const bottom=window.innerHeight-96;
   if(bounds.top<84 || bounds.bottom>bottom){
    node.scrollIntoView({block:bounds.height>bottom-84?'start':'nearest',behavior:'instant'});
   }
  });
 }
 editSituation(){
  const selected=this.choices?.nativeElement.querySelector<HTMLButtonElement>('[aria-pressed=true]');
  selected?.focus({preventScroll:true});
  this.revealStep('choices');
 }
 beginReplacement(){
  this.reset();this.replacing=true;
  this.revealStep('choices');
 }
 choose(situation:Situation){
  if(this.working()||this.situation===situation)return;
  this.clearSelection();
  this.situation=situation;
  this.type=this.options.length===1?this.options[0]:'';
  this.revealStep();
 }
 select(type:ProofType){
  if(this.working()||!this.options.includes(type)||this.type===type)return;
  this.clearSelection();
  this.type=type;
  this.revealStep();
 }
 reuseIdentity(){
  if(this.working()||!this.canReuse||this.situation!=='swiss')return;
  this.clearSelection();this.type='';this.reuse=true;
  this.revealStep('confirmation');
 }
 chooseFile(file:File){
  if(!file||this.working()||!this.type)return;
  this.clearSelection();
  if(!file.size||file.size>limit233()*1024*1024||!/\.(pdf|jpe?g|png)$/i.test(file.name)||
     (file.type&&!Object.hasOwn(extensions,file.type))){
   this.error.set('fileError');this.revealStep('notice');return;
  }
  this.file=file;
  this.revealStep('confirmation');
 }
 cancelFile(){this.clearSelection();}
 private async download(r:Response,signal:AbortSignal){
  const mime=(r.headers.get('Content-Type')||'').split(';')[0].trim().toLowerCase();
  if(!Object.hasOwn(extensions,mime))throw Error('fileError');
  const blob=await r.blob();
  if(!blob.size||signal.aborted)throw Error('fileError');
  const link=document.createElement('a');
  const url=URL.createObjectURL(blob);
  link.href=url;link.download='FavoraGo-Work-Permit.'+extensions[mime];
  document.body.append(link);
  try{link.click();}finally{link.remove();setTimeout(()=>URL.revokeObjectURL(url),30000);}
 }
 async send(op:Action){
  const state=this.state;
  if(!this.open&&(op==='permitSubmit'||op==='permitReuse'))return;
  if(!state||state.status==='unavailable'||this.working()||!this.owner)return;
  const headers:Record<string,string>={'X-CSRF-Token':this.csrf};
  let body:string|FormData;
  if(op==='permitSubmit'){
   if(!this.confirmed||!this.file||!this.type||!this.options.includes(this.type)||!this.showForm||this.reuse)return;
   body=new FormData();
   body.append('op',op);body.append('revision',state.revision);
   if(this.keep)body.append('retention','keep');
   else if(this.months!==12)body.append('retention',String(this.months));
   body.append('consent','1');body.append('situation',this.situation);
   body.append('proofType',this.type);body.append('file',this.file);
  }else{
   if(op==='permitDownload'&&!state.hasFile)return;
   if(op==='permitRemove'&&(!this.removing||!state.revision))return;
   if(op==='permitReuse'&&(!this.canReuse||!this.confirmed||this.situation!=='swiss'||!this.reuse||this.file))return;
   headers['Content-Type']='application/json';
   body=JSON.stringify({op,revision:state.revision,...(op==='permitReuse'?{confirmed:true}:{})});
  }
  this.working.set(op);this.error.set(null);this.saved.set(null);
  const controller=this.request=new AbortController();
  const signal=controller.signal;
  const timer=setTimeout(()=>controller.abort('timeout'),60000);
  try{
   const response=await fetch('/api/service-checks',{method:'POST',headers,body,cache:'no-store',signal});
   if(response.ok&&op==='permitDownload'){
    await this.download(response,signal);return;
   }
   if(response.status===413)throw Error('fileError');
   const result=await response.json().catch(()=>null);
   if(signal.aborted)throw Error();
   if(!response.ok||op==='permitDownload'||!result?.ok||!result.workPermit?.status)throw Error(result?.error);
   this.reset();
   this.state=result.workPermit;
   this.subject=this.context();
   this.saved.set(op==='permitRemove'?'removed':'sent');
   this.changed.emit(result.workPermit);
   this.revealStep('notice');
  }catch(e){
   if(controller!==this.request||(signal.aborted&&signal.reason!=='timeout'))return;
   const key=e instanceof Error?e.message:'';
   const known=['conflict','fileError','unavailable','forbidden','identityUnavailable'];
   if(op==='permitReuse'){this.reuse=false;this.confirmed=false;}
   this.error.set(known.includes(key)?key as ErrorKey:'serverError');
   this.revealStep('notice');
  }finally{
   clearTimeout(timer);
   if(controller===this.request){this.request=undefined;this.working.set(null);}
  }
 }
 errorText(key:ErrorKey){
  if(key==='identityUnavailable'||key==='forbidden')return this.tx[key];
  return key==='unavailable'?this.tx.unavailableHelp:this.shared[key];
 }
 reload(){location.reload();}
}
