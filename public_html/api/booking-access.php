<?php
require_once __DIR__.'/supply-settlement.php';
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

// The locality is customer-editable. Never fall back to the street address.
// Reject apparent addresses and contact details; the postcode remains available.
function openJobLocality(array $d):?string {
 $city=$d['city']??null;
 if(!is_string($city))return null;
 $city=trim($city);
 if($city===''||mb_strlen($city)>100||!preg_match("~^[\\p{L}][\\p{L}\\p{M} .’'()/-]*$~uD",$city))return null;
 if(preg_match('~(?:strasse|straße|gasse|str\\.)$|^(?:rue|avenue|chemin|route|via|viale|calle)\\s~iu',$city))return null;
 if(is_string($d['address']??null)&&mb_strtolower($city)===mb_strtolower(trim($d['address'])))return null;
 return $city;
}

// Use only categorical answers from the booking snapshot. Never send the
// questionnaire, descriptions, fees or notes to providers before acceptance.
function openJobSupplies(array $requirements):array {
 $answers=$requirements['answers']??null;
 if(!is_array($answers))return [];
 $roles=[];
 foreach(['supply_products','supply_materials','supply_equipment'] as $key){
  $answer=$answers[$key]??null;
  if(in_array($answer,['supply_customer','supply_provider','supply_favorago','supply_advice'],true))$roles[$key]=$answer;
 }
 return $roles;
}

// Older descriptions may contain the generated pet note and repeated private
// fields. Keep the work description, but strip those copies in the open view.
function openJobText(array $d,array $requirements):string {
 $text=$d['text']??'';
 if(!is_string($text)||$text==='')return '';
 $private=[$d['address']??null,$d['access']['notes']??null,$d['home_context']['notes']??null];
 foreach(['supply_products_notes','supply_materials_notes','supply_equipment_notes','plate','center','destination'] as $field){
  $private[]=$requirements['answers'][$field]??null;
 }
 foreach($private as $value){
  if(!is_string($value)||trim($value)==='')continue;
  // A short note must not erase parts of unrelated task names.
  $literal=preg_quote(trim($value),'~');
  $text=preg_replace('~(?<![\p{L}\p{N}])'.$literal.'(?![\p{L}\p{N}])~iu','…',$text)??'';
 }
 // Contact numbers are stored internationally but can be repeated with spaces.
 $phone=$d['phone']??'';
 if(is_string($phone)&&preg_match('/^\+[1-9][0-9]{6,14}$/D',$phone)){
  $join='[\s().-]*';
  $digits=implode($join,str_split(substr($phone,1)));
  $pattern='(?:\+|00)'.$join.$digits;
  if(str_starts_with($phone,'+41'))$pattern.='|0'.$join.implode($join,str_split(substr($phone,3)));
  $text=preg_replace('~(?<!\d)(?:'.$pattern.')(?!\d)~u','…',$text)??'';
 }elseif(is_string($phone)&&trim($phone)!==''){
  $text=str_replace(trim($phone),'…',$text);
 }
 return trim($text);
}

function openJobDetails(array $d):array {
 $requirements=is_array($d['service_requirements']??null)?$d['service_requirements']:[];
 $home=is_array($d['home_context']??null)?$d['home_context']:[];
 $tasks=is_array($d['task_selection']??null)?$d['task_selection']:[];
 $taskKeys=array_flip(['id','names','quantity','unit','booked_hours','quantity_unknown','size_hint','exact_area','property_counts','property_levels','complexity','catalog_scope']);
 $net=providerNet($d);
 $public=[
  'driving_required'=>!empty($requirements['driving']),
  'recurring_carried'=>!empty($d['recurring_carried']),
  'recurring_period_start'=>$d['recurring_period_start']??null,
  'recurring_period_end'=>$d['recurring_period_end']??null,
  'recurring_visit_number'=>$d['recurring_visit_number']??null,
  'recurring_visit_count'=>$d['recurring_visit_count']??null,
  'home_context'=>[
   'pet_types'=>is_array($home['pet_types']??null)?array_values(array_filter($home['pet_types'],fn($pet)=>in_array($pet,['dog','cat','bird','small','fish','reptile','other','multiple'],true))):null,
   'pet_type'=>in_array($home['pet_type']??null,['dog','cat','dog_cat','bird','small','fish','reptile','multiple','other'],true)?$home['pet_type']:null,
   'pets'=>in_array($home['pets']??null,['yes','no'],true)?$home['pets']:null
  ],
  'text'=>openJobText($d,$requirements),
  'task_selection'=>array_values(array_map(fn($task)=>array_intersect_key($task,$taskKeys),array_filter($tasks,'is_array'))),
  'is_recurring_visit'=>!empty($d['recurring_invoice']),
  'photos'=>$d['photos']??[],
  'time_window'=>$d['time_window']??null,
  'hours'=>$d['hours']??null,
  'estimate'=>$net,
  'provider_earnings'=>$net
 ];
 if(($requirements['supply_policy']??null)==='owner-v1'&&$net!==null){
  $public['provider_supply_cents']=supplyOwnerAmounts($requirements)['provider'];
 }
 $city=openJobLocality($d);
 if($city!==null)$public['city']=$city;
 $supplies=openJobSupplies($requirements);
 if($supplies)$public['supply_responsibility']=$supplies;
 return $public;
}
