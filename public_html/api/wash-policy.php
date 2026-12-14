<?php
// Older editors may omit the transport switches or price. Keep the saved
// values from the locked row, including an explicitly free collection.
function washSettings(array $details=[],array $previous=[]):array {
 $modes=['pickup'=>true,'customer'=>true];
 $flags=['center'=>true,'authorized'=>true,'onsite'=>true,'favorago'=>true,'provider'=>true]+$modes;
 $defaults=$flags+['pickup_fee_cents'=>1500];
 if(!array_key_exists('wash_settings',$details))return $defaults;
 $raw=$details['wash_settings'];
 if(!is_array($raw)||array_diff_key($raw,$defaults))throw new InvalidArgumentException('invalid');
 if(!array_intersect_key($raw,$modes)){
  $raw+=array_intersect_key($previous['wash_settings']??[],$modes)+$modes;
 }
 foreach($flags as $key=>$_)if(!is_bool($raw[$key]??null))throw new InvalidArgumentException('invalid');
 if(!array_key_exists('pickup_fee_cents',$raw)){
  $raw['pickup_fee_cents']=$previous['wash_settings']['pickup_fee_cents']??$defaults['pickup_fee_cents'];
 }
 $fee=$raw['pickup_fee_cents'];
 if(!is_int($fee)||$fee<0||$fee>100000)throw new InvalidArgumentException('invalid');
 $away=$raw['center']||$raw['authorized'];
 if((!$away&&!$raw['onsite'])||($away&&!$raw['favorago']&&!$raw['provider'])
    ||($away&&!$raw['pickup']&&!$raw['customer']))throw new InvalidArgumentException('invalid');
 return array_replace($defaults,$raw);
}

// Amount for one complete round trip, always in integer rappen. Read only
// a contracted amount. Older pickups were priced by quote and stay inclusive.
function washPickupFeeCents(array $requirements):int {
 if(!array_key_exists('pickup_fee_cents',$requirements))return 0;
 $amount=$requirements['pickup_fee_cents'];
 if(!is_int($amount)||$amount<0||$amount>100000
    ||($requirements['answers']['transport']??null)!=='pickup'||($requirements['driving']??false)!==true
    ||(isset($requirements['wash_settings']['pickup_fee_cents'])&&$requirements['wash_settings']['pickup_fee_cents']!==$amount)){
  throw new RuntimeException('invalid');
 }
 return $amount;
}

// In V219 an off-site wash had no chosen category. Only already stored
// contracts may keep that flexibility. A new request must specify its category.
function legacyWashChoice(array $requirements):bool {
 return !array_key_exists('wash_kind_required',$requirements)
  && !array_key_exists('wash_kind',$requirements['answers']??[]);
}
function washKindMatches(array $requirements,string $kind):bool {
 return in_array($kind,['center','authorized'],true)
  && (legacyWashChoice($requirements)||($requirements['answers']['wash_kind']??null)===$kind);
}
function validWashPickup(array $answers):bool {
 $plate=$answers['plate']??null;
 return is_string($plate)&&mb_strlen($plate)<=32&&preg_match('/[\p{L}\p{N}]/u',$plate)===1
  &&preg_match('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u',$plate)===0
  &&in_array($answers['gearbox']??null,['manual','automatic'],true)
  &&($answers['driveConsent']??false)===true&&($answers['photoConsent']??false)===true;
}

function requireWashChoice(array $answers,array $settings,bool $legacy=false):void {
 $selected=$answers['wash_kind']??null;
 $transport=$answers['transport']??null;
 $offsite=($legacy&&$transport==='arranged'&&!array_key_exists('wash_kind',$answers))
  ?($settings['center']||$settings['authorized'])
  :(in_array($selected,['center','authorized'],true)&&$settings[$selected]);
 $away=$offsite&&!array_key_exists('site',$answers)&&($settings['favorago']||$settings['provider']);
 $allowed=match($transport){
  'onsite'=>!array_key_exists('wash_kind',$answers)&&$settings['onsite'],
  'arranged'=>$away&&$settings['customer'],
  'pickup'=>$away&&$settings['pickup']&&validWashPickup($answers),
  default=>false
 };
 $forbidden=['center','driving','wash_settings','wash_location','wash_kind_required','wash_address','address',
  'pickup','customer','transfer','pickup_fee_cents','expected_pickup_cents','providerCenter','customerCenter','motor_use','motor_gearbox'];
 if($transport!=='pickup')array_push($forbidden,'plate','gearbox','driveConsent');
 if(!$allowed||array_intersect($forbidden,array_keys($answers)))throw new RuntimeException('serviceRequirementsRequired');
}

// Block retired offers before Checkout. Keep the original data on completed
// bookings intact, including any applicable historical pickup and return checks.
function washPlanNeedsReview(array $plan):bool {
 if(($plan['service']??'')!=='carwash')return false;
 $requirements=$plan['source_details']['service_requirements']??[];
 $answers=$requirements['answers']??[];
 if(!is_array($answers)||($requirements['before_photos']??false)!==true||($answers['photoConsent']??false)!==true)return true;
 $pickup=($answers['transport']??null)==='pickup';
 if(($requirements['driving']??false)!==$pickup)return true;
 // Paid visits retain their original settings, including the requested category.
 try{
  washPickupFeeCents($requirements);
  requireWashChoice($answers,washSettings($requirements),legacyWashChoice($requirements));
 }
 catch(RuntimeException|InvalidArgumentException){return true;}
 return false;
}

function requireCurrentWashPlan(array $plan):void {
 global $cfg;
 if(($plan['service']??'')!=='carwash')return;
 if(washPlanNeedsReview($plan))throw new RuntimeException('serviceRequirementsRequired');
 $requirements=$plan['source_details']['service_requirements'];
 $settings=washSettings($cfg??[]);
 $frozen=washSettings($requirements);
 // Changes cannot reopen previously disabled choices. A new contract must
 // leave a valid destination, transport and coordinator in both sets of conditions.
 $common=[];
 foreach($settings as $key=>$enabled)if(is_bool($enabled))$common[$key]=$enabled&&$frozen[$key];
 requireWashChoice($requirements['answers'],$common,legacyWashChoice($requirements));
}
