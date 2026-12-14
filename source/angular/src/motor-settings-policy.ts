// Keep these defaults in sync with api/motor-policy.php. The server rechecks
// the selected task IDs against the catalogue when the booking is submitted.
export type MotorMode = 'none'|'optional'|'required';
export interface MotorPolicy {mode:MotorMode; task_ids:string[];}

export function motorPolicy(service:string,value?:Partial<MotorPolicy>|null):MotorPolicy {
  if(service==='carwash')return {mode:'none',task_ids:[]};
  const fallback=['shopping','moving','custom'].includes(service)?'optional':'none';
  const mode=value?.mode;
  return {
    mode:mode==='none'||mode==='optional'||mode==='required'?mode:fallback,
    task_ids:Array.isArray(value?.task_ids)?[...value.task_ids]:[]
  };
}

export function motorMode(service:string,details?:{motor_policy?:Partial<MotorPolicy>}|null,
                          tasks:readonly {id:string}[]=[]):MotorMode {
  const policy=motorPolicy(service,details?.motor_policy);
  return tasks.some(t=>policy.task_ids.includes(t.id))?'required':policy.mode;
}
