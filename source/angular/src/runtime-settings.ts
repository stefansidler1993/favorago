import {Component,Input,Output,EventEmitter,OnInit,OnChanges,SimpleChanges,signal} from '@angular/core';
import {ChfInputDirective} from './chf-input';
import {FormsModule} from '@angular/forms';
import {TwilioSid,sidIssue} from './twilio-sid';
import labels from './runtime-settings-i18n.json';
@Component({selector:'fg-runtime-settings',standalone:true,imports:[FormsModule,TwilioSid,ChfInputDirective],templateUrl:'./runtime-settings.html',styleUrl:'./runtime-settings.css'})
export class RuntimeSettings implements OnInit,OnChanges{
 @Input() lang='de';@Input() csrf='';@Output() updated=new EventEmitter<void>();
 data=signal<any>(null);loading=signal(false);error=signal('');saved=signal(false);auditWarning=signal(false);
 @Output() fieldChange=new EventEmitter<string>();
 readonly insuranceAmounts=['per_claim_chf','annual_limit_chf','deductible_chf'];
 private clickedField='';
 get groups():string[]{return [...new Set<string>((this.data()?.fields||[]).map((f:any)=>f.group))];}
 group='payments';values:any={};original:any={};secretMode:any={};secretValue:any={};reset:any={};readers='';
 t(k:string):string{return (labels as any)[this.lang]?.[k]||(labels as any).en[k]||k;}
 @Input() initialField='';
 readonly sidFields=['twilio_sid','twilio_verify_service'];
 sidKind(key:string){return key==='twilio_sid'?'AC':'VA';}
 private showSid(key:string){
  this.group='sms';
  setTimeout(()=>document.getElementById('config-'+key)?.focus());
 }
 async ngOnInit(){await this.load();}
 ngOnChanges(changes:SimpleChanges){
  if(changes['initialField']&&this.data()){
   const clicked=this.clickedField;
   this.clickedField='';
   if(this.initialField!==clicked)this.focusField(this.initialField);
  }
 }
 selectGroup(group:string){
  if(group===this.group)return;
  this.group=group;
  this.clickedField=this.fields()[0]?.key||'';
  this.fieldChange.emit(this.clickedField);
 }
 focusField(key:string,control=''){
  const field=this.data()?.fields?.find((f:any)=>f.key===key);
  if(!field)return;
  this.group=field.group;
  setTimeout(()=>{
   if(this.group!==field.group)return;
   const card=document.getElementById('setting-'+key);
   const target=control?document.getElementById(control):card?.querySelector<HTMLElement>('input:not(:disabled),select:not(:disabled),textarea:not(:disabled),button:not(:disabled)');
   card?.scrollIntoView({block:'start',behavior:'instant'});
   (target||card)?.focus({preventScroll:true});
  });
 }
 private businessIssue(key:string,control:string){
  this.error.set(key==='document_company'?'companyInvalid':'policyInvalid');
  this.focusField(key,control);
  return false;
 }
 private validateBusiness(){
  const draft=this.payload().values;
  const text=(s:any,multi=false)=>typeof s==='string'&&!!s.trim()&&s.trim()!=='0'&&!(multi?/[\x00-\x09\x0b-\x1f\x7f<>]/:/[\x00-\x1f\x7f<>]/).test(s);
  const company=draft.document_company;
  if(company){
   const fail=(field:string)=>this.businessIssue('document_company',field);
   if(!text(company.name))return fail('companyName');
   if(!text(company.address,true))return fail('companyAddress');
   if(company.website.trim()&&!/^(?:https?:\/\/)?(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\/?$/i.test(company.website.trim()))return fail('companyWeb');
   if(typeof company.vat_registered!=='boolean')return fail('companyVat');
   if(company.vat_registered&&!text(company.vat_id))return fail('companyVatId');
  }
  const policy=draft.insurance_policy;
  if(policy?.active){
   const fail=(field:string)=>this.businessIssue('insurance_policy',field);
   if(!text(policy.insurer))return fail('insurer');
   for(const k of this.insuranceAmounts){
    const amount=policy[k];
    if(!Number.isFinite(amount)||amount<0||amount>1e12||amount===0&&k!=='deductible_chf')return fail(k);
   }
   if(policy.annual_limit_chf<policy.per_claim_chf)return fail('annual_limit_chf');
   if(policy.deductible_chf>policy.per_claim_chf)return fail('deductible_chf');
  }
  return true;
 }
 fields(){return (this.data()?.fields||[]).filter((f:any)=>f.group===this.group);}
 apply(d:any){this.data.set(d);if(!this.groups.includes(this.group))this.group=this.groups[0]||'payments';this.values={};this.secretMode={};this.secretValue={};this.reset={};for(const f of d.fields||[]){if(f.type==='secret'){this.secretMode[f.key]='keep';this.secretValue[f.key]='';}else this.values[f.key]=structuredClone(f.value);}this.original=structuredClone(this.values);this.readers=(this.values.terminal_readers||[]).join('\n');}
 payload(){const values:any={},secrets:any={},reset:string[]=[];for(const f of this.data()?.fields||[]){if(this.reset[f.key]){reset.push(f.key);continue;}if(f.type==='secret'){const action=this.secretMode[f.key];if(action==='replace')secrets[f.key]={action,value:this.secretValue[f.key]};else if(action==='clear')secrets[f.key]={action};}else{const value=f.type==='readers'?this.readers.split(/[\n,]+/).map((s:string)=>s.trim()).filter(Boolean):this.values[f.key];if(JSON.stringify(value)!==JSON.stringify(this.original[f.key])){
   values[f.key]=value;
   if(f.key==='insurance_policy'&&!value.active)values[f.key]={...this.original[f.key],active:false};
   if(f.key==='document_company'&&!value.vat_registered)values[f.key]={...value,vat_id:''};
  }}}return {version:this.data()?.version,values,secrets,reset};}
 changes(){const p=this.payload();return Object.keys(p.values).length+Object.keys(p.secrets).length+p.reset.length;}
 async request(body?:any){const r=await fetch('/api/admin-config',body?{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify(body)}:{});let d;try{d=await r.json();}catch{throw Error('runtimeStorageError');}if(!r.ok)throw Error(d.error||'runtimeStorageError');return d;}
 async load(){if(this.loading())return;this.loading.set(true);this.error.set('');this.saved.set(false);try{const first=!this.data();this.apply(await this.request());this.auditWarning.set(false);if(first&&this.initialField)this.focusField(this.initialField);}catch(e:any){this.error.set((labels as any).en[e.message]?e.message:'runtimeStorageError');}finally{this.loading.set(false);}}
 async save(){if(this.loading()||!this.changes())return;
 if(!this.validateBusiness())return;
 const invalid=this.sidFields.find(key=>!this.reset[key]&&this.values[key]!==this.original[key]&&sidIssue(this.sidKind(key),this.values[key]));
 if(invalid){this.showSid(invalid);return;}
 this.loading.set(true);this.error.set('');this.saved.set(false);try{const d=await this.request(this.payload());this.apply(d);this.auditWarning.set(d.auditLogged===false);this.saved.set(true);this.updated.emit();}catch(e:any){this.error.set((labels as any).en[e.message]?e.message:'runtimeStorageError');}finally{this.loading.set(false);}}
 addPlan(){this.values.billing_plans.push({id:'',name:'',price_id:''});}
 removePlan(i:number){this.values.billing_plans.splice(i,1);}
}
