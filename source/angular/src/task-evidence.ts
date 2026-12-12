import {Component,Input,Output,EventEmitter,signal} from '@angular/core';
import {preparePhoto} from './image-upload';
import labels from './task-evidence-i18n.json';
@Component({selector:'fg-task-evidence',standalone:true,templateUrl:'./task-evidence.html',styleUrl:'./task-evidence.css'})
export class TaskEvidence {
 @Input() booking:any;@Input() index=0;@Input() taskName='';@Input() lang='de';@Input() csrf='';@Input() editable=false;@Input() blocked=false;
 @Output() updated=new EventEmitter<void>();@Output() working=new EventEmitter<boolean>();
 busy=signal(false);phase=signal('');error=signal('');success=signal(false);
 get copy():any{return (labels as any)[this.lang]||labels.de;}
 get photo():any{return (this.booking?.details?.completion_photos||[]).find((p:any)=>p.task_index===this.index);}
 async upload(event:Event){const input=event.target as HTMLInputElement;const file=input.files?.[0];if(!file||!this.editable||this.busy()||this.blocked){input.value='';return;}
 this.busy.set(true);this.working.emit(true);this.error.set('');this.success.set(false);
 try{this.phase.set('processing');const compressed=await preparePhoto(file,'service');this.phase.set('uploading');const body=new FormData();body.append('file',compressed);body.append('evidenceBooking',this.booking.id);body.append('evidenceTask',String(this.index));
 const response=await fetch('/api/platform',{method:'POST',headers:{'X-CSRF-Token':this.csrf},body});const data=await response.json();if(!response.ok)throw Error(data.error||'upload');this.success.set(true);this.updated.emit();
 }catch(e:any){this.error.set(e.message==='evidenceNotAuthorized'?'permission':['imageFormatError','imageTooLarge','imageProcessingError'].includes(e.message)?'format':'failure');}
 finally{input.value='';this.phase.set('');this.busy.set(false);this.working.emit(false);}}
 async remove(){if(!this.photo||!this.editable||this.busy()||this.blocked)return;this.busy.set(true);this.working.emit(true);this.error.set('');this.success.set(false);this.phase.set('removing');
 try{const response=await fetch('/api/platform',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':this.csrf},body:JSON.stringify({op:'evidenceRemove',id:this.booking.id,photo:this.photo.id})});if(!response.ok)throw Error();this.updated.emit();}catch{this.error.set('failure');}finally{this.phase.set('');this.busy.set(false);this.working.emit(false);}}
}
