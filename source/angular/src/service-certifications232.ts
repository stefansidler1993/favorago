import {slotOpen233,serviceOpen233,docRules233} from './document-options233';
import {local210} from './rules210';
import {Component, EventEmitter, Input, OnChanges, Output, ViewChild, ElementRef} from '@angular/core';
import {Icon} from './icon';
import {RecordCheck227, type CertKind232, type CertState232, emptyRecord232} from './record-check227';
import text from './cert-copy232.json';
import {certificateLabel233} from './cert-label233';
import translations from './translations.localized';

const choices:CertKind232[]=['specialty','safety','other'];

@Component({
 selector:'fg-service-certifications232',standalone:true,imports:[RecordCheck227,Icon],
 templateUrl:'./service-certifications232.html',styleUrl:'./service-certifications232.css'
})
export class ServiceCertifications232 implements OnChanges {
 @Input({required:true}) state!:CertState232;
 @Input({required:true}) services:string[]=[];
 @Input({required:true}) owner='';
 @Input() admin=false;
 @Input() lang='de';
 @Input() csrf='';
 @Input() canEdit=false;
 @Output() changed=new EventEmitter<CertState232>();
 @Output() editServices=new EventEmitter<void>();
 @ViewChild(RecordCheck227) editor?:RecordCheck227;
 @ViewChild('list') list?:ElementRef<HTMLElement>;
 @ViewChild('servicesList') servicesList?:ElementRef<HTMLElement>;
 selected='';
 search='';
 collapsed=false;
 kind:CertKind232|''='';
 active:string[]=[];
 inactive:string[]=[];
 private subject='';

 get tx(){return text[this.lang as keyof typeof text]||text.en;}
 private normal(text:string){return text.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();}
 get matches(){
   const query=this.normal(this.search);
   return query?this.active.filter(id=>this.normal(this.serviceName(id)).includes(query)):this.active;
 }
 get rows(){return this.state?.items||[];}
 get options(){
   return this.admin||!this.active.includes(this.selected)
     ?choices.filter(k=>this.item(k)):choices.filter(k=>this.item(k)||slotOpen233(this.selected,k));
 }
 get locked(){return !!this.editor?.working();}
 serviceName(id:string){
   return translations[this.lang]?.[id]||id.replace(/[_-]/g,' ');
 }
 get instructions(){return local210(docRules233(this.selected).cert_help,this.lang);}
 label(key:CertKind232){
   return certificateLabel233(docRules233(this.selected),this.selected,key,this.lang);
 }
 item(key:CertKind232){
   return this.rows.find(i=>i.service===this.selected&&i.kind===key);
 }
 record(key:CertKind232){return this.item(key)||emptyRecord232;}
 count(id:string){return this.rows.filter(i=>i.service===id).length;}
 attention(id:string){return this.rows.some(i=>i.service===id&&(this.admin||slotOpen233(id,i.kind))&&i.status===(this.admin?'pending':'resubmit'));}
 ngOnChanges(){
   const next=JSON.stringify([this.owner,this.admin,this.csrf]);
   if(this.subject!==next){this.selected='';this.kind='';this.search='';this.collapsed=false;this.subject=next;}
   this.sync();
 }
 private sync(){
   const offered=[...new Set(this.services||[])];
   this.active=this.admin?offered.filter(id=>this.count(id)>0):offered.filter(id=>this.count(id)>0||serviceOpen233(id));
   this.inactive=this.admin?[]:[...new Set(this.rows.map(i=>i.service).filter(id=>!offered.includes(id)))];
   if(this.active.length<5)this.search='';
   if(!this.active.includes(this.selected)&&!this.inactive.includes(this.selected)){
     this.selected=this.active.find(id=>this.attention(id))||this.active.find(id=>docRules233(id).cert_reminder&&
       !this.rows.some(i=>i.service===id&&slotOpen233(id,i.kind)))||this.active[0]||this.inactive[0]||'';
     this.kind='';this.collapsed=false;
   }
   if(!this.kind||!this.options.includes(this.kind))this.kind=this.initialKind();
 }
 private initialKind():CertKind232|''{
   const priority=this.admin?'pending':'resubmit';
   return this.options.find(key=>(this.admin||slotOpen233(this.selected,key))&&this.item(key)?.status===priority)||
     this.options.find(key=>this.item(key)&&(this.admin||slotOpen233(this.selected,key)))||
     this.options.find(key=>slotOpen233(this.selected,key))||this.options[0]||'';
 }
 chooseService(id:string){
   if(this.locked)return;
   this.search='';
   this.collapsed=false;
   if(this.selected!==id){
     this.selected=id;
     this.kind=this.initialKind();
   }
   this.reveal();
 }
 chooseKind(kind:CertKind232){
   if(this.locked)return;
   this.collapsed=kind===this.kind&&!this.collapsed;
   this.kind=kind;
   if(this.collapsed)return;
   this.reveal();
 }
 private reveal(){
   requestAnimationFrame(()=>{
     const strip=this.servicesList?.nativeElement;
     const active=strip?.querySelector<HTMLElement>('[aria-pressed=true]');
     if(strip&&active&&strip.scrollHeight>strip.clientHeight){
       strip.scrollTop=active.offsetTop-(strip.clientHeight-active.offsetHeight)/2;
     }
     const row=this.list?.nativeElement.querySelector<HTMLElement>('.chosen232');
     if(row?.isConnected){
       const box=row.getBoundingClientRect();
       if(box.bottom>window.innerHeight-94||box.top<72)
         row.scrollIntoView({block:'start',behavior:'instant'});
     }
   });
 }
 updated(data:CertState232){
   this.state=data;
   this.sync();
   this.changed.emit(data);
 }
}
