<?php
require_once __DIR__.'/service-supplies-core.php';
require_once __DIR__.'/wash-location.php';
require_once __DIR__.'/motor-requirements.php';
function serviceRequirementSchema(string $service):array {static $all=null;$all??=json_decode(file_get_contents(__DIR__.'/service-requirements-schema.json'),true,512,JSON_THROW_ON_ERROR);return $all[$service]??[];}
function requirementApplies(array $field,array $answers):bool {if(empty($field['when']))return true;[$key,$values]=$field['when'];return in_array($answers[$key]??null,(array)$values,true);}
function serviceRequirements(string $service,mixed $answers,string $customer,int $at,?array $supplyFields=null,?array $washPolicy=null,?string $motorMode=null,bool $legacyWash=false):array {
 global $cfg;
 $fromCatalogue=$supplyFields===null;
 $supplyFields??=serviceSupplyFields($service);$schema=array_merge(serviceRequirementSchema($service),$supplyFields);
 $mode=$service==='carwash'?'none':($motorMode??currentMotorMode($service));
 if(!$schema&&$mode==='none'&&$answers===null)return [];
 if(!is_array($answers))throw new RuntimeException('serviceRequirementsRequired');
 $clean=motorAnswers($mode,$answers);
 if(!$schema&&!$clean)return [];
 if($service==='carwash'){
  $washPolicy=washSettings($washPolicy===null?($cfg??[]):['wash_settings'=>$washPolicy]);
  requireWashChoice($answers,$washPolicy,$legacyWash);
  if(isset($answers['wash_kind']))$clean['wash_kind']=$answers['wash_kind'];
 }
 foreach($schema as $field){if(!requirementApplies($field,$clean))continue;$key=$field['key'];$value=$answers[$key]??null;if(($field['required']??true)===false&&($value===null||$value===''))continue;
  if($field['type']==='check'){if($value!==true)throw new RuntimeException('serviceRequirementsRequired');}
  elseif($field['type']==='number'){if(!is_numeric($value)||!is_finite((float)$value)||(float)$value<$field['min']||(float)$value>$field['max'])throw new RuntimeException('serviceRequirementsRequired');$value=round((float)$value,2);}
  else{if(!is_string($value)||mb_strlen($value)>1000||trim($value)==='')throw new RuntimeException('serviceRequirementsRequired');$value=trim($value);if($field['type']==='select'&&!in_array($value,$field['options'],true))throw new RuntimeException('serviceRequirementsRequired');}
  $clean[$key]=$value;
 }
 // Only selected company supplies or pending advice may need internal logistics.
 foreach($supplyFields as $index=>$field){
  $answer=$clean[$field['key']]??null;
  if(!in_array($answer,['supply_favorago','supply_advice'],true))unset($supplyFields[$index]['instructions']);
 }
 $result=['version'=>'service-requirements-v207','supplies'=>$supplyFields,'answers'=>$clean,'customer'=>$customer,'recorded_at'=>$at,'before_photos'=>$service==='carwash','driving'=>false];
 if($mode!=='none')$result['motor_required']=$clean['motor_use']==='yes';
 if($service==='carwash'){
  $result['wash_settings']=$washPolicy;
  // The server derives the licence, inspection, PIN and return gates from the
  // validated transport choice. The caller cannot set or clear this flag.
  $result['driving']=$clean['transport']==='pickup';
  if($result['driving'])$result['pickup_fee_cents']=$washPolicy['pickup_fee_cents'];
 }
 if(isset($clean['wash_kind']))$result['wash_kind_required']=true;
 if($fromCatalogue&&$supplyFields)$result['supply_policy']='owner-v1';
 return $result;
}
function bookingServiceRequirements(array $booking):array {$d=$booking['details']??json_decode($booking['data']??'{}',true);return $d['service_requirements']??[];}
function recurringServiceRequirements(array $plan,mixed $answers,string $customer,int $at):array {
 $saved=$plan['source_details']['service_requirements']??[];
 if(!empty($saved['version'])){
  if(($saved['customer']??'')!==$customer)throw new RuntimeException('forbidden');
  requireCurrentWashPlan($plan);
  // Validate the original response, never a replacement sent with checkout.
  // A stricter current task policy can add a licence check without rewriting what
  // the customer answered. Older contracts did not ask the motor question.
  $savedMode=isset($saved['answers']['motor_use'])?'optional':'none';
  $legacyWash=$plan['service']==='carwash'&&legacyWashChoice($saved);
  $checked=serviceRequirements($plan['service'],$saved['answers']??null,$customer,(int)$saved['recorded_at'],$saved['supplies']??[],$saved['wash_settings']??null,$savedMode,$legacyWash);
  if($plan['service']==='carwash'){
   // Existing plans keep their own price, including legacy inclusive quotes.
   if(!array_key_exists('pickup_fee_cents',$saved['wash_settings']??[]))unset($checked['wash_settings']['pickup_fee_cents']);
   if(array_key_exists('pickup_fee_cents',$saved))$checked['pickup_fee_cents']=washPickupFeeCents($saved);
   else unset($checked['pickup_fee_cents']);
  }
  if(motorRequired($plan['service'],$plan['source_details']))$checked['motor_required']=true;
  if(empty($checked['version']))return $checked;
  $checked['version']=$saved['version'];
  if(($saved['supply_policy']??null)==='owner-v1'&&$checked['supplies'])$checked['supply_policy']='owner-v1';
  return $checked;
 }
 // Existing source bookings without a questionnaire predate service requirements.
 if(!empty($plan['source_booking'])){
  if($plan['service']==='carwash')throw new RuntimeException('serviceRequirementsRequired');
  return motorRequired($plan['service'],$plan['source_details']??[])?['motor_required'=>true]:[];
 }
 $r=serviceRequirements($plan['service'],$answers,$customer,$at);
 if(suppliesNeedQuote($r))throw new RuntimeException('serviceSupplyQuoteRequired');
 return $r;
}
function withoutPreferredProvider(array $booking):array {
 $d=$booking['details']??json_decode($booking['data']??'{}',true);unset($d['preferred_provider']);$booking['data']=json_encode($d);unset($booking['details']);return $booking;
}
function beforeServicePhotos(array $booking):bool {global $configPath;
 $d=$booking['details']??json_decode($booking['data'],true);$photos=$d['service_checks']['photos']??[];$ids=[];
 foreach(['front','rear','left','right'] as $slot){$p=$photos[$slot]??[];$id=$p['id']??'';
  if(!preg_match('/^[a-f0-9]{32}$/D',$id)||($p['provider']??'')!==$booking['provider']||in_array($id,$ids,true))return false;
  $f=query('SELECT owner,mime FROM files WHERE id=?',[$id])->fetch();if(!$f||$f['owner']!==$booking['provider']||!in_array($f['mime'],['image/jpeg','image/png','image/webp'],true)||!is_file(dirname($configPath).'/uploads/'.$id))return false;$ids[]=$id;
 }return true;
}
function serviceBeforeReady(array $booking):bool {
 $r=bookingServiceRequirements($booking);if(empty($r['before_photos']))return true;
 $d=$booking['details']??json_decode($booking['data'],true);$before=$d['service_checks']['before']??[];
 return ($r['answers']['photoConsent']??false)===true&&($before['provider']??'')===$booking['provider']&&!empty($before['recorded_at'])&&!empty($before['damage'])&&beforeServicePhotos($booking);
}
function requireServiceStart(array $booking,array $profile):void {
 if(!serviceProviderEligible($profile,$booking,true))throw new RuntimeException('driverLicenseRequired');
 if(!washLocationReady($booking))throw new RuntimeException('washLocationRequired');
 if(!serviceBeforeReady($booking))throw new RuntimeException('serviceBeforeRequired');
 if(!servicePickupReady($booking))throw new RuntimeException('servicePickupRequired');
 if((bookingServiceRequirements($booking)['answers']['transport']??null)==='pickup'){
  // Changes after handover prevent starting, but never erase custody:
  // the assigned person must still be able to record the return of the keys.
  $d=$booking['details']??json_decode($booking['data'],true);
  $p=$d['service_checks']['pickup'];
  if(serviceReturnReady($booking)||($p['wash_revision']??null)!==$d['wash_location']['revision']
     ||($p['inspected_at']??null)!==$d['service_checks']['before']['recorded_at'])throw new RuntimeException('conflict');
 }
}
function serviceReturnReady(array $booking):bool {
 if(empty(bookingServiceRequirements($booking)['driving']))return true;
 $d=$booking['details']??json_decode($booking['data'],true);$r=$d['service_checks']['return']??[];
 return ($r['provider']??'')===$booking['provider']&&($r['keys_returned']??false)===true&&isset($r['odometer'],$d['service_checks']['before']['odometer'])&&$r['odometer']>=$d['service_checks']['before']['odometer'];
}
function serviceCheckData(array $booking,string $provider,array $input,int $at):array {
 if(($booking['provider']??null)!==$provider)throw new RuntimeException('forbidden');$r=bookingServiceRequirements($booking);$d=json_decode($booking['data'],true);$phase=$input['phase']??'';
 $pickup=($r['answers']['transport']??null)==='pickup';
 if($phase==='before'){
  if($pickup&&servicePickupReady($booking))throw new RuntimeException('conflict');
  if(empty($r['before_photos'])||!in_array($booking['status'],['confirmed','onway'],true)||!beforeServicePhotos($booking))throw new RuntimeException('serviceBeforeRequired');
  $damage=$input['damage']??null;if(!is_string($damage)||trim($damage)===''||mb_strlen($damage)>1000)throw new RuntimeException('serviceBeforeRequired');
  $data=['provider'=>$provider,'recorded_at'=>$at,'damage'=>trim($damage)];
 }elseif($phase==='return'){
  // A verified handover may need to be reversed before starting, e.g.
  // when a driver loses authorisation. Never require a valid licence to return keys.
  $early=$pickup&&in_array($booking['status'],['confirmed','onway'],true);
  if(empty($r['driving'])||($booking['status']!=='active'&&!$early)||($input['keys_returned']??false)!==true
     ||($pickup&&(!servicePickupReady($booking)||serviceReturnReady($booking))))throw new RuntimeException('serviceReturnRequired');
  $data=['provider'=>$provider,'recorded_at'=>$at,'keys_returned'=>true];
 }else throw new RuntimeException('invalid');
 if(!empty($r['driving'])){$km=$input['odometer']??null;if(!is_int($km)||$km<0||$km>3000000||($phase==='return'&&(!isset($d['service_checks']['before']['odometer'])||$km<$d['service_checks']['before']['odometer'])))throw new RuntimeException($phase==='return'?'serviceReturnRequired':'serviceBeforeRequired');$data['odometer']=$km;}
 $d['service_checks'][$phase]=$data;return $d;
}

// No PIN or signing key is stored in booking details or public job projections.
function servicePickupReady(array $booking):bool {
 if(empty(bookingServiceRequirements($booking)['driving']))return true;
 $d=$booking['details']??json_decode($booking['data']??'{}',true);$p=$d['service_checks']['pickup']??[];
 return ($p['provider']??'')===($booking['provider']??null)&&!empty($p['verified_at']);
}
function vehiclePinKey():string {global $configPath;
 $path=dirname($configPath).'/vehicle-pin.key';$f=fopen($path,'c+b');if(!$f)throw new RuntimeException('serverError');
 try {if(!flock($f,LOCK_EX))throw new RuntimeException('serverError');$key=stream_get_contents($f);
  if($key===''){$key=random_bytes(32);rewind($f);if(fwrite($f,$key)!==32||!fflush($f))throw new RuntimeException('serverError');chmod($path,0600);}
  if(strlen($key)!==32)throw new RuntimeException('serverError');return $key;
 }finally{flock($f,LOCK_UN);fclose($f);}
}
function vehiclePickupPin(array $booking,int $epoch,string $key):string {
 // Rescheduling or changing the destination or inspection invalidates
 // the displayed PIN. Preserve the original signature for already contracted pre-V219 transfers.
 $data=$booking['details']??json_decode($booking['data']??'{}',true);
 $parts=[$booking['id'],$booking['customer'],$booking['provider'],$epoch];
 if(($data['service_requirements']['answers']['transport']??null)==='pickup'){
  $parts[]=(int)($booking['start_at']??strtotime($booking['date']??''));
  $parts[]=$data['wash_location']['revision']??null;
  $parts[]=$data['service_checks']['before']['recorded_at']??null;
 }
 $payload=json_encode($parts);
 return str_pad((string)(hexdec(substr(hash_hmac('sha256',$payload,$key),0,12))%1000000),6,'0',STR_PAD_LEFT);
}
function verifyVehiclePickup(array $booking,array $profile,mixed $pin,int $now,string $key):array {
 if(empty(bookingServiceRequirements($booking)['driving'])||!in_array($booking['status'],['confirmed','onway'],true))throw new RuntimeException('forbidden');
 if((bookingServiceRequirements($booking)['answers']['transport']??null)==='pickup'&&serviceReturnReady($booking))throw new RuntimeException('conflict');
 if(!serviceProviderEligible($profile,$booking,true))throw new RuntimeException('driverLicenseRequired');
 if(!washLocationReady($booking))throw new RuntimeException('washLocationRequired');
 if(!serviceBeforeReady($booking))throw new RuntimeException('serviceBeforeRequired');
 $d=$booking['details']??json_decode($booking['data'],true);if(servicePickupReady($booking))return ['data'=>$d,'error'=>null];
 $attempt=$d['service_checks']['pickup_attempts']??[];
 if(($attempt['provider']??'')!==$booking['provider']||$now>=(int)($attempt['reset_at']??0))$attempt=['provider'=>$booking['provider'],'count'=>0,'reset_at'=>$now+900];
 if($attempt['count']>=5)return ['data'=>$d,'error'=>'pickupLocked'];
 $epoch=intdiv($now,900);$valid=is_string($pin)&&preg_match('/^[0-9]{6}$/D',$pin)&&(hash_equals(vehiclePickupPin($booking,$epoch,$key),$pin)||hash_equals(vehiclePickupPin($booking,$epoch-1,$key),$pin));
 if(!$valid){$attempt['count']++;$d['service_checks']['pickup_attempts']=$attempt;return ['data'=>$d,'error'=>$attempt['count']>=5?'pickupLocked':'pickupInvalid'];}
 $d['service_checks']['pickup']=['provider'=>$booking['provider'],'verified_at'=>$now*1000];
 if(($d['service_requirements']['answers']['transport']??null)==='pickup'){
  $d['service_checks']['pickup']['wash_revision']=$d['wash_location']['revision'];
  $d['service_checks']['pickup']['inspected_at']=$d['service_checks']['before']['recorded_at'];
 }
 unset($d['service_checks']['pickup_attempts']);return ['data'=>$d,'error'=>null];
}

// A PIN handover and the start of billable work are two separate events.
// Do not let a change of assignment erase the handover in between.
function serviceVehicleInCustody(array $booking):bool {
 $r=bookingServiceRequirements($booking);
 return ($r['answers']['transport']??null)==='pickup'&&!empty($r['driving'])
  &&servicePickupReady($booking)&&!serviceReturnReady($booking);
}
