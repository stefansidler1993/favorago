import {docGroups234,docIcons234,docText234,docRangeError234,repeatedLabel234} from './document-control234';
import {certificateLabel233} from './cert-label233';
import {slots233} from './document-options233';
import {chf,chfNumber,chfPrefix} from './money';
import {ChfInputDirective} from './chf-input';
import {Component,Input,Output,EventEmitter,signal,ChangeDetectorRef,ElementRef,OnInit,HostListener,inject} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {NgTemplateOutlet} from '@angular/common';
import {TwilioSid,sidIssue} from './twilio-sid';
import {controlText} from './control-i18n';
import {CatalogPreview} from './catalog-preview';
import {taskThumbnail} from './picker-scenes';
import {local210} from './rules210';

const clone=(v:any)=>structuredClone(v);
const obj=(v:any)=>({...v});
const same=(a:any,b:any)=>JSON.stringify(a)===JSON.stringify(b);
const norm=(v:string)=>v.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
@Component({selector:'fg-control-center',standalone:true,imports:[FormsModule,NgTemplateOutlet,CatalogPreview,TwilioSid,ChfInputDirective],templateUrl:'./control-center.html',styleUrl:'./control-center.css'})
export class ControlCenter implements OnInit{
 @Input() initialField='';@Input() initialArea='';@Input() csrf='';@Input() lang='es';@Output() updated=new EventEmitter<void>();
 private cd=inject(ChangeDetectorRef);
 private host=inject<ElementRef<HTMLElement>>(ElementRef);
 readonly areas=['booking','pricing','coverage','partners','documents','policy','marketing','reviews','catalog','communications','general'];
 readonly docIcons=docIcons234;
 readonly rangeError=docRangeError234;
 docText(key:string){return docText234(key,this.lang);}
 get docGroups(){return docGroups234(this.groupFields);}
 get repeatedLabel(){return repeatedLabel234(this.effective,this.contentLang);}
 noDate(key:string){return key.endsWith('_months')&&this.draft.global[key.replace('_months','_keep')]===true;}
 docReady(group:string){
  return this.get(group+'_enabled')&&(group!=='cert'||slots233.some(s=>this.get('cert_'+s)));
 }
 suggestLabel(k:string){
  if(k==='cert_help')return this.docText('example');
  const slot=slots233.find(slot=>'cert_'+slot+'_name'===k);
  return slot&&this.service?certificateLabel233({},this.service,slot,this.contentLang):this.docText('defaults');
 }
 jumpDoc(key:string){
  const el=document.getElementById('fg210-'+key);
  if(el){el.focus({preventScroll:true});el.scrollIntoView({block:'start',behavior:'instant'});}
 }
 private checkDocumentDraft(){
  if(this.area!=='documents')return true;
  const show=(id:string,key:string,lang=this.contentLang)=>{
    this.service=id;this.contentLang=lang;this.invalidKey=key;this.reviewing=false;
    this.error.set('invalid');this.focus('field-'+key);return false;
  };
  for(const id of ['',...Object.keys(this.draft.services)]){
   const values=id?this.draft.services[id]:this.draft.global;
   for(const k of Object.keys(values)){
    if(this.schema[k]&&this.rangeError(this.schema[k],values[k]))return show(id,k);
   }
   const effective={...this.draft.global,...values};
   for(const lang of Object.keys(this.names)){
    const duplicate=repeatedLabel234(effective,lang);
    if(duplicate)return show(id,duplicate,lang);
   }
  }
  return true;
 }
 setKeep(key:string,input:HTMLInputElement){
  const keep=input.checked;
  const months=key.replace('_keep','_months');
  if(keep){
   // Correct incomplete edits before a locked input would otherwise become inaccessible.
   for(const id of ['',...Object.keys(this.draft.services)]){
    const values=id?this.draft.services[id]:this.draft.global;
    if(Object.hasOwn(values,months)&&this.rangeError(this.schema[months],values[months])){
     input.checked=false;this.service=id;this.invalidKey=months;this.error.set('invalid');this.focus('field-'+months);return;
    }
   }
  }
  this.put(key,keep);
 }
 readonly names:any={de:'Deutsch',es:'Español',en:'English',fr:'Français',it:'Italiano'};
 readonly keys=Object.keys;
 readonly copy=clone;
 money(value:number){return chf(value,this.lang);}
 budgetText(used:number,limit:number){
   return chfPrefix(this.lang)
     ?this.money(used)+' / '+chfNumber(limit,this.lang)
     :chfNumber(used,this.lang)+' / '+this.money(limit);
 }
 isChf(spec:any){return spec?.unit==='CHF'||spec?.unit==='CHF/km';}
 isModified(k:string){return !same(this.get(k),this.schema[k].default);}
 readonly icons:Record<string,string>={
  booking:'M5 4H19Q21 4 21 6V20H3V6Q3 4 5 4ZM3 9H21M7 2V6M17 2V6M7 13H10M14 16H17',
  pricing:'M3 4H13L21 12L12 21L3 12ZM8 8H8.1M11 14L15 10',
  coverage:'M12 22S4 15 4 9A8 8 0 1 1 20 9Q20 14 12 22ZM15 9A3 3 0 1 0 9 9A3 3 0 1 0 15 9',
  partners:'M3 20V18Q3 13 9 13Q15 13 15 18V20M13 7A4 4 0 1 0 5 7A4 4 0 1 0 13 7M17 4Q22 7 17 10M18 14Q21 15 21 20',
  documents:'M5 3H14L19 8V21H5ZM14 3V8H19M8 12H16M8 16H13',
  policy:'M3 9A9 9 0 1 1 4 17M3 3V9H9M12 7V12L16 14',
  marketing:'M3 9V15H9L20 20V4L9 9ZM9 9V15M5 15L7 21H10L9 16',
  reviews:'M12 2L15 9L22 10L17 15L18 22L12 18L5 22L7 15L2 10L9 9Z',
  catalog:'M3 3H10V10H3ZM14 3H21V10H14ZM3 14H10V21H3ZM14 14H21V21H14Z',
  communications:'M3 5H21V19H3ZM3 6L12 13L21 6',
  general:'M4 7H10M15 7H20M4 17H8M13 17H20M15 7A2.5 2.5 0 1 0 10 7A2.5 2.5 0 1 0 15 7M13 17A2.5 2.5 0 1 0 8 17A2.5 2.5 0 1 0 13 17'
 };
 data=signal<any>(null);loading=signal(false);error=signal('');saved=signal(false);pending=signal(false);upload=signal(false);
 area='booking';service='';query='';contentLang='es';draft:any={};baseline:any={};reviewing=false;history=false;restore:any=null;invalidKey='';expanded=new WeakSet<object>();
 t=(k:string)=>controlText(k,this.lang);
 label=(s:string,g=this.area)=>this.data()?.labels?.[g]?.[s]||s;
 ngOnInit(){
  if(this.areas.includes(this.initialArea))this.area=this.initialArea;
  this.contentLang=this.lang;
  void this.load().then(()=>{
    if(this.initialField&&Object.hasOwn(this.schema,this.initialField))this.focus('field-'+this.initialField);
  });
 }
 get certificatePreview(){
  const current=this.effective;
  if(!current.cert_enabled)return [];
  return slots233.filter(slot=>current['cert_'+slot]).map(slot=>certificateLabel233(current,this.service,slot,this.contentLang));
 }
 get schema():any{return this.data()?.schema?.[this.area]||{};}
 get catalogue():any[]{return this.data()?.catalogue||[];}
 get staff():any[]{return this.data()?.staff||[];}
 get scopes(){return Object.keys(this.schema).some(k=>this.schema[k].service);}
 get multilingual(){return Object.values(this.schema).some((s:any)=>s.type==='localized'||Object.values(s.columns||{}).some((c:any)=>c.type==='localized'));}
 get groupFields(){return Object.keys(this.schema).filter(k=>!this.service||this.schema[k].service);}
 get tasks(){return this.catalogue.find(c=>c.id===this.service)?.details?.task_plan?.tasks||[];}
 get logs(){return (this.data()?.history||[]).filter((r:any)=>r.area===this.area);}
 get controls(){return this.service?this.draft.services[this.service]||{}:this.draft.global;}
 get effective(){return {...this.defaults(this.schema),...this.draft.global,...(this.service?this.controls:{})};}
 private defaults(spec:any){return Object.fromEntries(Object.keys(spec).map(k=>[k,spec[k].default]));}
 private snapshot(){
  const area=this.data()?.config?.[this.area];
  const result:any={global:this.area==='catalog'?{}:{...this.defaults(this.schema),...obj(area?.global)},services:obj(area?.services)};
  return clone(result);
 }
 get changes(){
  const list:string[]=[];
  if(!this.draft.global)return list;
  for(const s of ['',...new Set([...Object.keys(this.draft.services),...Object.keys(this.baseline.services)])]){
   const a=s?this.draft.services[s]||{}:this.draft.global,b=s?this.baseline.services[s]||{}:this.baseline.global;
   for(const k of new Set([...Object.keys(a),...Object.keys(b)]))if(!same(a[k],b[k]))list.push((s?s+'.':'')+k);
  }
  return list;
 }
 desc(code:string){
  const parts=code.split('.'),k=parts.pop()!;
  return (parts.length?this.serviceName(parts[0])+' · ':'')+this.label(this.schema[k]?.label||k);
 }
 serviceName(id:string){const c=this.catalogue.find(s=>s.id===id);return local210(c?.details?.names,this.lang)||id;}
 defaultTaskImage(id:string) {
  const task=this.tasks.find((item:any)=>item.id===id);
  return task?taskThumbnail(this.service,task,this.contentLang):null;
 }
 taskName(id:string){return local210(this.tasks.find((v:any)=>v.id===id)?.names,this.lang)||id;}
 compareValue(code:string,config:any){
  const parts=code.split('.'),k=parts.pop()!,spec=this.schema[k],v=parts.length?config.services[parts[0]]?.[k]:config.global[k];
  if(v===undefined)return this.area==='catalog'?'—':this.t('inherited');
  if(this.area==='communications'&&k==='sms_sid')return v?'MG…'+v.slice(-4):'—';
  if(spec?.type==='bool')return v?this.t('on'):this.t('off');
  if(spec?.type==='number'){
   if(v===null)return '—';
   if(this.isChf(spec))return this.money(v)+(spec.unit==='CHF/km'?' / km':'');
   return v+(spec.unit?' '+spec.unit:'');
  }
  if(spec?.type==='select')return this.label(spec.options[v]);
  if(spec?.type==='rows')return String(v.length);
  if(spec?.type==='image')return v?this.t('image'):'—';
  if(spec?.type==='localized')return local210(v,this.contentLang).slice(0,80)||'—';
  return String(v||'—').slice(0,75);
 }
 summary(r:any){
  if(r.task)return this.taskName(r.task);
  if(r.person)return this.staff.find(a=>a.id===r.person)?.name||'';
  return local210(r.title||r.question,this.contentLang)||r.name||r.code||r.label||r.document||r.postcodes||r.day||r.origin||r.topic||'';
 }
 get results(){
  const q=norm(this.query.trim());if(!q)return [];
  return this.areas.flatMap(g=>Object.keys(this.data().schema[g]||{}).filter(k=>{
   const f=this.data().schema[g][k];return norm([this.t(g),this.label(f.label,g),this.label(f.help,g),...Object.values(f.columns||{}).map((a:any)=>this.label(a.label,g))].join(' ')).includes(q);
  }).map(k=>({g,k,title:this.label(this.data().schema[g][k].label,g)}))).slice(0,30);
 }
 canLeave(){return !this.pending()&&!this.upload()&&(!this.changes.length||confirm(this.t('leave')));}
 @HostListener('window:beforeunload',['$event']) beforeClose(e:BeforeUnloadEvent){if(this.changes.length){e.preventDefault();e.returnValue=true;}}
 change(g:string,k=''){
  if(this.pending()||this.upload())return;
  if(g!==this.area&&!this.canLeave())return;
  if(g!==this.area){this.area=g;this.service='';this.resetDraft();}
  if(k&&!this.schema[k]?.service)this.service='';
  this.query='';this.history=false;this.reviewing=false;this.restore=null;this.saved.set(false);
  this.focus(k?'field-'+k:'area-name');
 }
 focus(id:string){setTimeout(()=>{const e=document.getElementById('fg210-'+id);e?.focus({preventScroll:true});e?.scrollIntoView({block:'nearest'});});}
 chooseService(v:string){this.service=v;this.invalidKey='';this.error.set('');this.saved.set(false);this.reviewing=false;this.restore=null;}
 private resetDraft(){
  this.baseline=this.snapshot();this.draft=clone(this.baseline);
  this.error.set('');this.saved.set(false);this.invalidKey='';this.reviewing=false;this.restore=null;this.expanded=new WeakSet();
  if(this.area==='catalog'&&(!this.service||!this.catalogue.some(c=>c.id===this.service)))this.service=this.catalogue[0]?.id||'';
 }
 discard(){if(this.canLeave())this.resetDraft();}
 get locked(){return this.upload()||this.pending()||this.loading();}
 inherited(k:string){return !!this.service&&this.area!=='catalog'&&!Object.hasOwn(this.controls,k);}
 get(k:string){return Object.hasOwn(this.controls,k)?this.controls[k]:this.draft.global[k]??this.schema[k].default;}
 touch(){this.saved.set(false);this.error.set('');this.invalidKey='';this.reviewing=false;this.restore=null;}
 put(k:string,value:any){this.touch();if(this.service)(this.draft.services[this.service]??={})[k]=value;else this.draft.global[k]=value;}
 reset(k:string){
  this.touch();
  if(this.service){delete this.controls[k];if(!Object.keys(this.controls).length)delete this.draft.services[this.service];}
  else this.put(k,clone(this.schema[k].default));
 }
 set(k:string,v:any,row:any=null,col=''){if(row){this.touch();row[col]=v;}else this.put(k,v);}
 setText(k:string,raw:any,v:string,row:any,col:string){const a={...raw};if(v)a[this.contentLang]=v;else delete a[this.contentLang];this.set(k,a,row,col);}
 setTasks(k:string,raw:string[],id:string,row:any,col:string){this.set(k,raw.includes(id)?raw.filter(a=>a!==id):[...raw,id],row,col);}
 add(k:string){
  const row=clone(this.defaults(this.schema[k].columns));this.expanded.add(row);
  this.put(k,[...this.get(k),row]);this.focus('row-'+k+'-'+(this.get(k).length-1));
 }
 remove(k:string,i:number){this.put(k,this.get(k).filter((_:any,index:number)=>i!==index));}
 roleAllows(person:string,key:string){
  const role=this.staff.find(a=>a.id===person)?.role;
  return (({support:['tickets','export'],operations:['overview','bookings','users','providers','services','export'],finance:['overview','payments','finance','export']} as any)[role]||[]).includes(key);
 }
 prettyDate(n:number){return new Date(n).toLocaleString(this.lang+'-CH',{dateStyle:'medium',timeStyle:'short',timeZone:'Europe/Zurich'});}
 async image(e:Event,k:string,row:any,col:string){
  const el=e.target as HTMLInputElement,file=el.files?.[0];el.value='';if(!file)return;
  this.upload.set(true);
  try{
   if(!['image/png','image/jpeg','image/webp'].includes(file.type)||file.size>8388608)throw Error();
   const photo=await createImageBitmap(file);
   const factor=Math.min(1,(k==='hero_image'?1500:720)/Math.max(photo.width,photo.height));
   const canvas=document.createElement('canvas');canvas.width=Math.max(1,Math.round(photo.width*factor));canvas.height=Math.max(1,Math.round(photo.height*factor));
   canvas.getContext('2d')!.drawImage(photo,0,0,canvas.width,canvas.height);photo.close();
   let src=canvas.toDataURL('image/webp',.84);
   if(src.length>850000)src=canvas.toDataURL('image/jpeg',.67);
   if(src.length>850000)throw Error();
   this.set(k,src,row,col);
  }catch{this.error.set('imageError');}
  finally{this.upload.set(false);}
 }
 async load(verify=false){if(this.locked||(verify&&!this.canLeave()))return;this.loading.set(true);await this.request();}
 get sidError(){
  if(this.area!=='communications'||!this.schema.sms_sid||!this.draft.global)return '';
  return sidIssue('MG',this.get('sms_sid'),!!this.get('sms'));
 }
 get sidRejected(){return this.area==='communications'&&this.invalidKey==='sms_sid'&&this.error()==='invalid';}
 private checkAmounts(){
  // This editor has no enclosing form to trigger native validation.
  const invalid=this.host.nativeElement.querySelector<HTMLInputElement>('input[fgChf]:invalid');
  if(!invalid)return true;
  const section=invalid.closest('details');
  if(section)section.open=true;
  this.reviewing=false;
  invalid.scrollIntoView({block:'center'});
  invalid.reportValidity();
  return false;
 }
 private checkSms(){
  if(!this.sidError)return true;
  this.reviewing=false;
  this.focus('sms');
  return false;
 }
 review(r?:any){
  if(r&&this.changes.length){if(!this.canLeave())return;this.resetDraft();}
  if(!r&&(!this.checkSms()||!this.checkAmounts()||!this.checkDocumentDraft()))return;
  this.error.set('');this.invalidKey='';this.restore=r||null;this.reviewing=true;this.focus('review');
 }
 async save(){
  if(!this.reviewing||this.locked||(!this.restore&&(!this.checkSms()||!this.checkAmounts()||!this.checkDocumentDraft())))return;
  this.pending.set(true);
  const params:any={version:this.data().version,area:this.area};
  if(this.restore){params.action='restore';params.history=this.restore.version;}
  else{params.action='publish';params.config=this.draft;}
  await this.request(params);
 }
 async request(params?:any){
  this.error.set('');this.saved.set(false);this.invalidKey='';
  try{
   const res=await fetch('/api/rules-admin?lang='+encodeURIComponent(this.lang),{method:params?'POST':'GET',headers:params?{'Content-Type':'application/json','X-CSRF-Token':this.csrf}:{},body:params?JSON.stringify(params):undefined,signal:AbortSignal.timeout(30000)});
   const d=await res.json();
   if(!res.ok){this.invalidKey=d.field||'';this.error.set(({migrationRequired:'missing',conflict:'conflict',invalid:'invalid'} as any)[d.error]||'error');this.reviewing=false;this.focus(this.sidRejected?'sms':'field-'+this.invalidKey);return;}
   this.data.set(d);this.resetDraft();if(params){this.saved.set(true);this.updated.emit();}
  }catch{this.error.set('error');this.reviewing=false;}
  finally{this.loading.set(false);this.pending.set(false);this.cd.markForCheck();}
 }
}
