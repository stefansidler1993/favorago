<?php
// Called only after the booking row is locked by platform.php.
function updateTaskProgress(array $row,string $actor,array $request,int $now):array {
 if(($row['provider']??null)!==$actor)throw new RuntimeException('forbidden');
 if(($row['status']??'')!=='active'||!is_int($request['version']??null)||(int)$row['version']!==$request['version'])throw new RuntimeException('conflict');
 $d=json_decode($row['data'],true);$index=$request['task']??null;
 if(!is_int($index)||$index<0||!isset($d['task_selection'][$index])||!is_bool($request['done']??null))throw new RuntimeException('invalid');
 $d['task_progress'][(string)$index]=['task_id'=>$d['task_selection'][$index]['id']??'', 'done'=>$request['done'],'updated_at'=>$now,'updated_by'=>$actor];
 return $d;
}
