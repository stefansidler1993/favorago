<?php
declare(strict_types=1);

// This flag concerns driving during a job, never travelling to the job.
// Catalogue reads and booking snapshots do not require loading the task plan.
function motorPolicy(string $service,array $details=[]):array {
 if(!array_key_exists('motor_policy',$details)){
  $mode=in_array($service,['shopping','moving','custom'],true)?'optional':'none';
  return ['mode'=>$mode,'task_ids'=>[]];
 }
 $policy=$details['motor_policy'];
 if(!is_array($policy)||array_diff_key($policy,['mode'=>true,'task_ids'=>true]))throw new InvalidArgumentException('invalid');
 $mode=$policy['mode']??null;
 $ids=$policy['task_ids']??null;
 if(!in_array($mode,['none','optional','required'],true)||!is_array($ids)||!array_is_list($ids)||count($ids)>50)throw new InvalidArgumentException('invalid');
 if($service==='carwash'&&($mode!=='none'||$ids))throw new InvalidArgumentException('invalid');
 $seen=[];
 foreach($ids as $id){
  if(!is_string($id)||!preg_match('/^[a-z0-9_-]{1,60}$/D',$id)||isset($seen[$id]))throw new InvalidArgumentException('invalid');
  $seen[$id]=true;
 }
 return ['mode'=>$mode,'task_ids'=>$ids];
}

// Intersect a stored policy with the new plan after a task is removed.
// Never silently accept an unknown ID sent in an explicit policy edit.
function motorPolicyForSave(string $service,array $request,array $previous,array $plan):array {
 $explicit=array_key_exists('motor_policy',$request);
 $policy=motorPolicy($service,$explicit?$request:$previous);
 $existing=array_column($plan['tasks']??[],'id');
 $kept=[];
 foreach($policy['task_ids'] as $id){
  if(in_array($id,$existing,true))$kept[]=$id;
  elseif($explicit)throw new InvalidArgumentException('invalid');
 }
 $policy['task_ids']=$kept;
 return $policy;
}

// Pass only tasks already checked against the server-side plan.
function motorMode(array $policy,array $tasks=[]):string {
 foreach($tasks as $task){
  if(in_array($task['id']??null,$policy['task_ids'],true))return 'required';
 }
 return $policy['mode'];
}
