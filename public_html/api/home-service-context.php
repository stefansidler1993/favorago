<?php
/** Booking-only context. Never trusts client equipment flags or prices. */
function homeServiceContext(string $service, mixed $input, array $tasks, string $language,bool $unifiedSupplies=false): ?array {
 $config=json_decode(file_get_contents(__DIR__.'/home-service-config.json'),true,512,JSON_THROW_ON_ERROR);
 if(!in_array($service,$config['services'],true))return null;
 if(!is_array($input)||!in_array($input['pets']??null,['yes','no'],true))throw new InvalidArgumentException('homePetsRequired');
 $allowed=['dog','cat','bird','small','fish','reptile','other'];$petTypes=[];$petType=null;
 if($input['pets']==='yes'){
  if(array_key_exists('pet_types',$input)){
   if(!is_array($input['pet_types'])||!array_is_list($input['pet_types'])||count($input['pet_types'])<1||count($input['pet_types'])>7)throw new InvalidArgumentException('homePetTypeRequired');
   foreach($input['pet_types'] as $pet)if(!is_string($pet)||!in_array($pet,$allowed,true))throw new InvalidArgumentException('homePetTypeRequired');
   $petTypes=array_values(array_unique($input['pet_types']));$petType=count($petTypes)===1?$petTypes[0]:'multiple';
  }else{
   // Accept requests from the preceding client version and preserve old records.
   $petType=$input['pet_type']??'';
   if(!in_array($petType,[...$allowed,'dog_cat','multiple'],true))throw new InvalidArgumentException('homePetTypeRequired');
   $petTypes=$petType==='dog_cat'?['dog','cat']:[$petType];
  }
 }
 $notes=$input['notes']??'';
 if(!is_string($notes)||mb_strlen($notes)>400)throw new InvalidArgumentException('invalid');
 $notes=$input['pets']==='yes'?trim(strip_tags($notes)):'';
 $special=$service==='cleaning'&&count(array_intersect(array_column($tasks,'id'),$config['textile_tasks']))>0;
 // A V207 question about equipment already covers textile tools. Older callers
 // still supply the dedicated field for existing requests.
 $equipment=$special&&!$unifiedSupplies?($input['equipment']??'unknown'):null;
 if($special&&!$unifiedSupplies&&!in_array($equipment,['customer','provider','unknown'],true))throw new InvalidArgumentException('invalid');
 $all=json_decode(file_get_contents(__DIR__.'/home-service-i18n.json'),true,512,JSON_THROW_ON_ERROR);$l=$all[$language]??$all['en'];
 $text=$l['homePetsShort'].': '.$l[$input['pets']==='yes'?'homeYes':'homeNo'].($petTypes?' · '.implode(', ',array_map(fn($pet)=>$l['pet_'.$pet],$petTypes)):'').($notes?' · '.$notes:'');
 if($special){
  if(!$unifiedSupplies)$text.="\n".$l['homeEquipmentShort'].': '.$l['homeEquipment_'.$equipment];
  $text.="\n".$l['homeEquipmentHelp'];
 }
 return ['pets'=>$input['pets'],'pet_type'=>$petType,'pet_types'=>$petTypes,'notes'=>$notes,'equipment'=>$equipment,'equipment_confirmation_required'=>$special,'text'=>$text];
}
