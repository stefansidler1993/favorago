<?php
function removeServiceTasks(array $data, mixed $ids, string $service):array {
 if(!is_array($ids)||!count($ids)||count($ids)>50)throw new InvalidArgumentException('invalid');
 foreach($ids as $id)if(!is_string($id)||!preg_match('/^[a-zA-Z0-9_-]{1,80}$/',$id))throw new InvalidArgumentException('invalid');
 $plan=$data['task_plan']??defaultTaskPlan($service);$tasks=$plan['tasks']??[];
 $existing=array_column($tasks,'id');
 foreach($ids as $id)if(!in_array($id,$existing,true))throw new InvalidArgumentException('conflict');
 $remaining=array_values(array_filter($tasks,fn($t)=>!in_array($t['id'],$ids,true)));
 if(!count($remaining))throw new InvalidArgumentException('invalid');
 $plan['tasks']=$remaining;$data['task_plan']=$plan;return $data;
}
