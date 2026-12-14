<?php
function completionPhotosAllowed(array $data):bool {
 return ($data['completion_photo_consent']['accepted']??false)===true;
}
function completionPhotoConsent($accepted,string $customer,int $at):array {
 return ['accepted'=>$accepted===true,'customer'=>$customer,'recorded_at'=>$at,'version'=>'optional-task-photos-v2'];
}
function hasCompletionEvidence(array $booking):bool {
 global $configPath;
 $data=json_decode($booking['data'],true);
 foreach($data['completion_photos']??[] as $photo){
  if(!is_array($photo)||($photo['uploaded_by']??'')!==$booking['provider']||!preg_match('/^[a-f0-9]{32}$/D',$photo['id']??''))continue;
  $file=query('SELECT owner,mime FROM files WHERE id=?',[$photo['id']])->fetch();
  if($file&&$file['owner']===$booking['provider']&&in_array($file['mime'],['image/jpeg','image/png','image/webp'],true)&&is_file(dirname($configPath).'/uploads/'.$photo['id']))return true;
 }
 return false;
}

// Result photos are optional. Consent allows attaching them, never makes
// them a condition of completion. The separate vehicle inspection is unchanged.
function evidenceTaskIndex(array $data,$raw):?int {
 $tasks=$data['task_selection']??[];
 if(!$tasks){if($raw!==null&&$raw!=='')throw new RuntimeException('invalid');return null;}
 $index=filter_var($raw,FILTER_VALIDATE_INT);
 if($raw===null||$raw===''||$index===false||$index<0||!array_key_exists($index,$tasks))throw new RuntimeException('invalid');
 return $index;
}
function attachTaskEvidence(array $data,array $photo,?int $index):array {
 $photos=$data['completion_photos']??[];
 if($index!==null){
  $photo['task_index']=$index;
  $photo['task_id']=$data['task_selection'][$index]['id']??'';
  $photos=array_values(array_filter($photos,fn($p)=>!isset($p['task_index'])||(int)$p['task_index']!==$index));
 }elseif(count($photos)>=4)throw new RuntimeException('evidenceLimit');
 $photos[]=$photo;$data['completion_photos']=$photos;return $data;
}
