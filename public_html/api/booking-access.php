<?php
function bookingContactPhone(mixed $phone):string {
 if(!is_string($phone)||strlen($phone)>40)throw new InvalidArgumentException('contactPhoneInvalid');
 $phone=preg_replace('/[\s().-]+/u','',trim($phone));$phone=preg_replace('/^00/','+',$phone);
 if(!preg_match('/^\+[1-9][0-9]{6,14}$/D',$phone))throw new InvalidArgumentException('contactPhoneInvalid');return $phone;
}
function bookingAccess(mixed $access):array {
 if(!is_array($access)||!is_string($access['method']??null)||!in_array($access['method'],['customer','someone','keybox','outside','other'],true))throw new InvalidArgumentException('accessRequired');
 $notes=$access['notes']??'';if(!is_string($notes)||mb_strlen($notes)>1000)throw new InvalidArgumentException('accessNotesRequired');$notes=trim($notes);
 if(in_array($access['method'],['someone','keybox','other'],true)&&$notes==='')throw new InvalidArgumentException('accessNotesRequired');return ['method'=>$access['method'],'notes'=>$notes];
}

// Explicit projection for unassigned/open jobs: never expose access or phone.
function openJobDetails(array $d):array {
 return ['recurring_carried'=>!empty($d['recurring_carried']),'recurring_period_start'=>$d['recurring_period_start']??null,'recurring_period_end'=>$d['recurring_period_end']??null,'recurring_visit_number'=>$d['recurring_visit_number']??null,'recurring_visit_count'=>$d['recurring_visit_count']??null,'home_context'=>['pet_types'=>isset($d['home_context']['pet_types'])&&is_array($d['home_context']['pet_types'])?array_values(array_filter($d['home_context']['pet_types'],fn($pet)=>in_array($pet,['dog','cat','bird','small','fish','reptile','other','multiple'],true))):null,'pet_type'=>in_array($d['home_context']['pet_type']??null,['dog','cat','dog_cat','bird','small','fish','reptile','multiple','other'],true)?$d['home_context']['pet_type']:null,'pets'=>in_array($d['home_context']['pets']??null,['yes','no'],true)?$d['home_context']['pets']:null],'text'=>$d['text']??'','task_selection'=>array_map(fn($task)=>array_intersect_key($task,array_flip(['id','names','quantity','unit','booked_hours','quantity_unknown','size_hint','exact_area','property_counts','property_levels','complexity'])),array_filter($d['task_selection']??[],'is_array')),'is_recurring_visit'=>!empty($d['recurring_invoice']),'photos'=>$d['photos']??[],'time_window'=>$d['time_window']??null,'hours'=>$d['hours'],'estimate'=>providerNet($d),'provider_earnings'=>providerNet($d)];
}
