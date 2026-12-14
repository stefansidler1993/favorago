import {Component, EventEmitter, Input, Output} from '@angular/core';
import {Icon} from './icon';
import type {MotorPolicy,MotorMode} from './motor-settings-policy';
import copy from './motor-settings-i18n.json';

type Task={id:string;names?:Record<string,string>};

export function motorLabels(lang:string){
  return copy[lang as keyof typeof copy]??copy.de;
}

@Component({
  selector:'fg-motor-settings',
  standalone:true,
  imports:[Icon],
  templateUrl:'./motor-settings.html',
  styleUrl:'./motor-settings.css'
})
export class MotorSettings {
  @Input({required:true}) policy!:MotorPolicy;
  @Input({required:true}) tasks:Task[]=[];
  @Input() lang='de';
  @Input() disabled=false;
  @Output() policyChange=new EventEmitter<MotorPolicy>();
  readonly modes=[
    {key:'none',hint:'noneHelp'},
    {key:'optional',hint:'optionalHelp'},
    {key:'required',hint:'requiredHelp'}
  ] as const;

  get labels(){return motorLabels(this.lang);}
  get count(){return this.tasks.filter(t=>this.policy.task_ids.includes(t.id)).length;}
  taskName(task:Task,index:number){
    return task.names?.[this.lang]||task.names?.en||task.names?.de||this.labels.task+' '+(index+1);
  }
  choose(mode:MotorMode){
    if(!this.disabled)this.policyChange.emit({...this.policy,mode});
  }
  setTask(id:string,chosen:boolean){
    if(this.disabled||this.policy.mode==='required')return;
    const selected=new Set(this.policy.task_ids);
    if(chosen)selected.add(id);
    else selected.delete(id);
    this.policyChange.emit({...this.policy,task_ids:Array.from(selected)});
  }
}
