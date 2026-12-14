import {DocumentMenu234,type MenuItem234} from './document-menu234';
import licenseLabels from './service-requirements-i18n.json';
import {visible233,notice233,slotOpen233,firstInvitation233} from './document-options233';
import {OwnCar233} from './own-car233';
import carCopy233 from './own-car233.json';
import {ServiceCertifications232} from './service-certifications232';
import certCopy232 from './cert-copy232.json';
import type {CertState232} from './record-check227';
import {WorkProof230} from './work-proof230';
import {proofAttention} from './work-proof-state230';
import ahvCopy from './ahv-copy231.json';
import accountCopy from './account229.json';
import recordCopy from './record-copy227.json';
import permitCopy from './permit-copy229.json';
import {RecordCheck227} from './record-check227';
import {Component, Input, signal, computed, ElementRef, ViewChild, HostListener} from '@angular/core';
import {FormsModule} from '@angular/forms';
import type {App} from './app';
import {Address} from './address';
import {DriverLicense} from './driver-license';
import {Icon} from './icon';

const copy={
  es:{
    reminders:'Recibir avisos de mis servicios', account:'Datos personales', change:'Cambiar',
    postal:'Para guardar tu perfil, indica el nombre y el código postal.',
    partner:'Perfil de colaborador', enable:'Ofrecer mis servicios',
    offer:'¿Qué servicios ofreces?', days:'¿Qué días puedes trabajar?',
    pending:'Cambios sin guardar', saving:'Guardando…',
    all:'Todas', unread:'Sin leer', read:'Leída', clear:'No tienes avisos sin leer', reset:'Ver todas'
  },
  de:{
    reminders:'Mitteilungen zu meinen Aufträgen erhalten', account:'Persönliche Angaben', change:'Ändern',
    postal:'Zum Speichern brauchst du deinen Namen und deine Postleitzahl.',
    partner:'Partnerprofil', enable:'Eigene Dienste anbieten',
    offer:'Welche Dienste bietest du an?', days:'An welchen Tagen kannst du arbeiten?',
    pending:'Ungespeicherte Änderungen', saving:'Wird gespeichert…',
    all:'Alle', unread:'Ungelesen', read:'Gelesen', clear:'Du hast alle Mitteilungen gelesen', reset:'Alle anzeigen'
  },
  en:{
    reminders:'Get updates about my services', account:'Personal details', change:'Change',
    postal:'Enter your name and postcode to save your profile.',
    partner:'Partner profile', enable:'Offer my services',
    offer:'What services do you offer?', days:'Which days can you work?',
    pending:'Unsaved changes', saving:'Saving…',
    all:'All', unread:'Unread', read:'Read', clear:'You’ve read all your notifications', reset:'View all'
  },
  fr:{
    reminders:'Recevoir les avis sur mes prestations', account:'Informations personnelles', change:'Modifier',
    postal:'Saisis ton nom et ton code postal pour enregistrer ton profil.',
    partner:'Profil partenaire', enable:'Proposer mes services',
    offer:'Quels services proposes-tu ?', days:'Quels jours peux-tu travailler ?',
    pending:'Modifications non enregistrées', saving:'Enregistrement…',
    all:'Toutes', unread:'Non lues', read:'Lue', clear:'Tu as lu toutes tes notifications', reset:'Tout afficher'
  },
  it:{
    reminders:'Ricevi aggiornamenti sui miei servizi', account:'Dati personali', change:'Modifica',
    postal:'Per salvare il profilo, inserisci il nome e il numero postale di avviamento.',
    partner:'Profilo collaboratore', enable:'Offrire i miei servizi',
    offer:'Quali servizi offri?', days:'In quali giorni puoi lavorare?',
    pending:'Modifiche non salvate', saving:'Salvataggio…',
    all:'Tutte', unread:'Non lette', read:'Letta', clear:'Hai letto tutte le notifiche', reset:'Mostra tutte'
  }
} as const;

@Component({
  selector:'fg-profile212',
  imports:[DocumentMenu234,FormsModule,Address,OwnCar233,DriverLicense,RecordCheck227,WorkProof230,ServiceCertifications232,Icon],
  templateUrl:'./profile212.html',
  styleUrl:'./profile212.css'
})
export class Profile212 {
  // The shell owns the edited profile, so switching pages does not reset a draft.
  @Input({required:true}) app!:App;
  readonly days=[1,2,3,4,5,6,0];
  readonly unreadOnly=signal(false);
  readonly failedAvatar=signal('');
  readonly saving=signal(false);
  private readonly serviceByBooking=computed(()=>{
    const d=this.app.data();
    const result=new Map<string,string>();
    for(const records of [d.bookings,d.paymentDrafts,d.jobs]){
      for(const b of records||[])if(b.service&&!result.has(b.id))result.set(b.id,b.service);
    }
    return result;
  });

  get text(){return copy[this.app.lang()];}
  t(key:string){return this.app.t(key);}
  avatar(id:string){return '/api/platform?file='+encodeURIComponent(id);}
  initials(){
    const data=this.app.data();
    const names=String(data.profile?.name||data.user?.name||'F').trim().split(/\s+/);
    return names.slice(0,2).map(v=>Array.from(v)[0]).join('').toLocaleUpperCase(this.app.lang())||'F';
  }
  weekday(n:number){return new Intl.DateTimeFormat(this.app.lang(),{weekday:'long'}).format(new Date(2026,0,4+n));}

  // Compare only the fields controlled here, excluding unrelated server updates.
  changed(){
    const before=this.app.data().profile, draft=this.app.profile;
    if(!before)return !!(draft.area||draft.provider||draft.address||draft.bio||draft.city||draft.name!==this.app.data().user?.name);
    return (draft.provider&&draft.hasOwnCar!==before.hasOwnCar) ||
      ['address','area','name','city','bio'].some(key=>(draft[key]??'')!==(before[key]??'')) ||
      ['provider','available','notifications','sms_reminders'].some(key=>!!draft[key]!==!!before[key]) ||
      ['services','days'].some(key=>(draft[key]||[]).length!==(before[key]||[]).length ||
        (draft[key]||[]).some((v:string|number)=>!before[key]?.includes(v)));
  }
  readonly active=signal<'profile'|'work'|'documents'>('profile');
  readonly selectedDoc=signal<'permit'|'ahv'|'record'|'license'|'cert'>('permit');
  readonly visitedDocuments=signal(false);
  readonly editing=signal(false);
  readonly confirmOff=signal(false);
  @ViewChild('docDetails') docs?:ElementRef<HTMLElement>;
  @ViewChild('accountForm') form?:ElementRef<HTMLFormElement>;
  @ViewChild(OwnCar233) car?:OwnCar233;
  get carLabels(){return carCopy233[this.app.lang()];}
  get needsCarAnswer(){return this.app.profile.provider&&typeof this.app.profile.hasOwnCar!=='boolean';}
  get savedCarMissing(){return typeof this.app.data().profile?.hasOwnCar!=='boolean';}
  completeCar(required=false){
    this.selectSection(this.app.role()==='provider'?'work':'profile');
    requestAnimationFrame(()=>this.car?.focus(required));
  }
  get labels(){return accountCopy[this.app.lang()];}
  get permitLabels(){return permitCopy[this.app.lang()];}
  get ahvLabels(){return ahvCopy[this.app.lang()];}
  ahvStatus(status:string){
    if(status==='missing')return this.ahvLabels.forProvider;
    return (this.ahvLabels as Record<string,string>)[status]||this.ahvLabels.unavailable;
  }
  docStatus(status:string,permit:boolean){
    const labels:Record<string,string>=permit?this.permitLabels:recordCopy[this.app.lang()];
    return labels[status] || labels['unavailable'];
  }
  readonly licenseStatus=signal('');
  readonly documentItems=computed<MenuItem234[]>(()=>{
    const data=this.app.data();
    const rows:MenuItem234[]=[];
    if(this.permitVisible)rows.push({id:'permit',label:this.permitLabels.title,state:data.workPermit.status,detail:this.docStatus(data.workPermit.status,true)});
    if(this.ahvVisible)rows.push({id:'ahv',label:this.ahvLabels.shortTitle,state:data.ahvProof.status==='missing'?'optional':data.ahvProof.status,detail:this.ahvStatus(data.ahvProof.status)});
    if(this.certVisible){
      const key=this.certProgress();
      rows.push({id:'cert',label:this.certLabels.shortTitle,state:key,detail:this.certLabels[key]});
    }
    if(this.recordVisible)rows.push({id:'record',label:this.labels.record,state:data.recordCheck.status,detail:this.docStatus(data.recordCheck.status,false)});
    const status=this.licenseStatus();
    const names:Record<string,string>=licenseLabels[this.app.lang()];
    rows.push({id:'license',label:this.labels.license,state:status,detail:names[status]||this.labels.vehicle});
    return rows;
  });
  get permitVisible(){return visible233('permit',this.app.data().workPermit);}
  get recordVisible(){return visible233('record',this.app.data().recordCheck);}
  get ahvVisible(){return visible233('ahv',this.app.data().ahvProof);}
  get certVisible(){const d=this.app.data();return visible233('cert',d.serviceProofs,d.profile?.services);}
  get certLabels(){return certCopy232[this.app.lang()];}
  certProgress(){
    const d=this.app.data();
    const proofs:CertState232|undefined=d.serviceProofs;
    if(!proofs?.available)return 'unavailable';
    const items=proofs.items.filter(i=>d.profile?.services?.includes(i.service));
    if(items.some(i=>i.status==='resubmit'&&slotOpen233(i.service,i.kind)))return 'resubmit';
    if(items.some(i=>i.status==='pending'))return 'pending';
    return items.some(i=>i.status==='reviewed')?'reviewed':'menu';
  }
  savedServicesChanged(){
    const selected:string[]=this.app.data().profile?.services||[];
    const draft:string[]=this.app.profile?.services||[];
    return draft.length!==selected.length||draft.some(id=>!selected.includes(id));
  }
  editServices(){
    this.selectSection('work');
    requestAnimationFrame(()=>{
      const row=this.form?.nativeElement.querySelector<HTMLElement>('#service-options');
      row?.scrollIntoView({block:'center',behavior:'instant'});
    });
  }
  actionsNeeded(){
    const d=this.app.data();
    return Number(this.certProgress()==='resubmit'||firstInvitation233(d))+
      Number(notice233('ahv',d.ahvProof?.status))+Number(notice233('permit',d.workPermit?.status))+
      Number(notice233('record',d.recordCheck?.status));
  }
  section(){
    const tab=this.active();
    if((tab==='work'&&this.app.role()!=='provider')||(tab==='documents'&&!this.app.data().profile?.provider))return 'profile';
    return tab;
  }
  doc(){
    const key=this.selectedDoc();
    if(key==='license'||key==='cert'&&this.certVisible||key==='ahv'&&this.ahvVisible||key==='record'&&this.recordVisible||key==='permit'&&this.permitVisible)return key;
    return this.permitVisible?'permit':this.ahvVisible?'ahv':this.recordVisible?'record':this.certVisible?'cert':'license';
  }
  ngOnInit(){
    this.readSection();
    const p=this.app.profile;
    this.editing.set(!p.name?.trim()||!/^\d{4}$/.test(p.area||''));
  }
  @HostListener('window:hashchange')
  readSection(){
    if(location.hash.split('?')[0]!=='#account')return;
    const query=new URLSearchParams(location.hash.split('?')[1]||'');
    const doc=query.get('doc');
    if(doc==='permit'||doc==='cert'||doc==='ahv'||doc==='record'||doc==='license'){
      this.selectedDoc.set(doc);
      this.visitedDocuments.set(true);
      this.active.set('documents');
    }else this.active.set(query.get('tab')==='work'?'work':'profile');
  }
  selectSection(tab:'profile'|'work'|'documents'){
    this.active.set(tab);
    if(tab==='documents'&&!this.visitedDocuments()){
      // Prioritise a request for a replacement, then a missing document, on first visit.
      const data=this.app.data();
      const permitPriority=notice233('permit',data.workPermit?.status)?proofAttention(data.workPermit?.status):0;
      const priority=notice233('record',data.recordCheck?.status)?(data.recordCheck?.status==='resubmit'?3:1):0;
      if(notice233('ahv',data.ahvProof?.status)&&data.ahvProof?.status==='resubmit'&&Math.max(priority,permitPriority)<3)this.selectedDoc.set('ahv');
      else if(this.certProgress()==='resubmit'&&Math.max(priority,permitPriority)<3)this.selectedDoc.set('cert');
      else if(priority>permitPriority)this.selectedDoc.set('record');
      else if(!permitPriority&&notice233('ahv',data.ahvProof?.status))this.selectedDoc.set('ahv');
      else if(!permitPriority&&firstInvitation233(data))this.selectedDoc.set('cert');
      this.visitedDocuments.set(true);
    }
    const suffix=tab==='documents'?'?doc='+this.doc():tab==='work'?'?tab=work':'';
    history.replaceState(history.state,'','#account'+suffix);
  }
  chooseDoc(doc:'permit'|'ahv'|'record'|'license'|'cert'){
    if(!this.visitedDocuments())this.visitedDocuments.set(true);
    this.selectedDoc.set(doc);
    this.selectSection('documents');
    requestAnimationFrame(()=>{
      const panel=this.docs?.nativeElement;
      if(panel&&(panel.getBoundingClientRect().top>window.innerHeight-250||panel.getBoundingClientRect().top<50))panel.scrollIntoView({block:'start',behavior:'instant'});
    });
  }
  startEditing(address=false){
    this.editing.set(true);
    requestAnimationFrame(()=>this.form?.nativeElement.querySelector<HTMLInputElement>(
      address?'input[autocomplete=address-line1]':'input[name=name]')?.focus());
  }
  discard(){
    const data=this.app.data();
    if(data.profile)this.app.profile=structuredClone(data.profile);
    else this.app.profile={name:data.user?.name||'',area:'',address:'',city:'',phone:'',services:[],days:[1,2,3,4,5],provider:false,available:true,bio:'',notifications:true};
    this.confirmOff.set(false);
    this.editing.set(!data.profile?.name?.trim()||!/^\d{4}$/.test(data.profile?.area||''));
  }
  updateDocument(field:'workPermit'|'ahvProof'|'recordCheck'|'serviceProofs',value:unknown){
    this.app.data.update((data:any)=>({...data,[field]:value}));
    // Do not overwrite unsaved name, address or availability during a document refresh.
    void this.app.refresh();
  }
  async save(form:HTMLFormElement){
    if(this.app.busy())return;
    const p=this.app.profile;
    // Bring the relevant section into view before asking the browser to focus an invalid field.
    if(!p.name?.trim()||!/^\d{4}$/.test(p.area||'')){
      this.selectSection('profile');
      this.editing.set(true);
      // A required answer on the hidden Work tab cannot receive focus yet.
      requestAnimationFrame(()=>form.querySelector<HTMLInputElement>('.personal-details input:invalid')?.reportValidity());
      return;
    }
    if(this.app.data().profile?.provider&&!p.provider&&(!this.confirmOff()||this.section()!=='work')){
      // A deactivation deletes private records. It must be saved from the visible work panel.
      if(this.app.role()==='provider'){
        this.selectSection('work');
        requestAnimationFrame(()=>form.reportValidity());
        return;
      }
      // A draft left in another role cannot turn off the partner profile.
      p.provider=true;
      this.confirmOff.set(false);
    }
    if(this.needsCarAnswer){
      this.completeCar(true);
      return;
    }
    if(!form.reportValidity())return;
    this.saving.set(true);
    try{
      await this.app.saveProfile();
      if(!this.app.error()&&!this.changed()){
        this.editing.set(false);
        this.confirmOff.set(false);
      }
    }finally{this.saving.set(false);}
  }
  isUnread(n:{seen?:number|string|boolean}){return !Number(n.seen);}
  messages(){
    const items=this.app.data().notifications;
    return this.unreadOnly()?items.filter(this.isUnread):items;
  }
  noticeService(id?:string){
    const key=id?this.serviceByBooking().get(id):'';
    if(!key)return '';
    const label=this.t(key);
    return label===key?'':label;
  }
  noticeIcon(n:{kind?:string,booking?:string}){
    const k=n.kind||'';
    if(k==='message'||k==='supportReply')return 'message';
    if(k.startsWith('withdrawal')||k.startsWith('package'))return 'wallet';
    if(k==='referralRewardReady'||k==='feedback210')return 'companionship';
    if(k==='welcome210'||k==='document210')return 'user';
    return n.booking?'calendar':'bell';
  }
}
