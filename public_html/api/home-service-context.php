<?php
/** Booking-only context. Never trusts client equipment flags or prices. */
function homeServiceContext(string $service, mixed $input, array $tasks, string $language): ?array {
 $config=json_decode(file_get_contents(__DIR__.'/home-service-config.json'),true,512,JSON_THROW_ON_ERROR);
 if(!in_array($service,$config['services'],true))return null;
 if(!is_array($input)||!in_array($input['pets']??null,['yes','no'],true))throw new InvalidArgumentException('homePetsRequired');
 $notes=$input['notes']??'';
 if(!is_string($notes)||mb_strlen($notes)>400)throw new InvalidArgumentException('invalid');
 $notes=$input['pets']==='yes'?trim(strip_tags($notes)):'';
 $special=$service==='cleaning'&&count(array_intersect(array_column($tasks,'id'),$config['textile_tasks']))>0;
 $equipment=$special?($input['equipment']??'unknown'):null;
 if($special&&!in_array($equipment,['customer','provider','unknown'],true))throw new InvalidArgumentException('invalid');
 $all=json_decode(file_get_contents(__DIR__.'/home-service-i18n.json'),true,512,JSON_THROW_ON_ERROR);$l=$all[$language]??$all['en'];
 $text=$l['homePetsShort'].': '.$l[$input['pets']==='yes'?'homeYes':'homeNo'].($notes?' · '.$notes:'');
 if($special)$text.="\n".$l['homeEquipmentShort'].': '.$l['homeEquipment_'.$equipment]."\n".$l['homeEquipmentHelp'];
 return ['pets'=>$input['pets'],'notes'=>$notes,'equipment'=>$equipment,'equipment_confirmation_required'=>$special,'text'=>$text];
}
