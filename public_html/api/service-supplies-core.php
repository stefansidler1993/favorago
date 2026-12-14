<?php
function supplyCategories():array{return ['products','materials','equipment'];}

function supplyTranslations(mixed $raw,int $limit):array {
 $langs=['de','en','fr','it','es'];
 if(!is_array($raw)||array_diff(array_keys($raw),$langs))throw new InvalidArgumentException('invalid');
 $out=[];
 foreach($langs as $lang){
  $value=array_key_exists($lang,$raw)?$raw[$lang]:'';
  if(!is_string($value)||mb_strlen($value)>$limit)throw new InvalidArgumentException('invalid');
  $out[$lang]=trim($value);
 }
 return $out;
}

function supplyOptionDefaults():array {
 // Older services offered three choices. The company must be enabled explicitly.
 return ['customer_enabled'=>true,'provider_enabled'=>true,'favorago_enabled'=>false,'advice_enabled'=>true];
}

function normalizeSupplySettings(mixed $raw,array $previous=[]):array {
 if(!is_array($raw)||array_diff(array_keys($raw),supplyCategories()))throw new InvalidArgumentException('invalid');
 $options=supplyOptionDefaults();
 $defaults=$options+['fee_cents'=>null,'favorago_fee_cents'=>null,'descriptions'=>[],'instructions'=>[]];
 $allowed=array_merge(['enabled','required'],array_keys($defaults));
 $out=[];
 foreach(supplyCategories() as $key){
  $v=$raw[$key]??null;
  if(!is_array($v)||array_diff(array_keys($v),$allowed)||!is_bool($v['enabled']??null)||!is_bool($v['required']??null))throw new InvalidArgumentException('invalid');
  // Old editors omit newer fields. Keep their saved values under the catalogue row lock.
  $v+=array_intersect_key($previous[$key]??[],$defaults)+$defaults;
  $choices=array_intersect_key($v,$options);
  foreach($choices as $value)if(!is_bool($value))throw new InvalidArgumentException('invalid');
  if($v['enabled']&&!in_array(true,$choices,true))throw new InvalidArgumentException('invalid');
  // Null requires a quote. Zero means included at no extra cost.
  foreach(['fee_cents','favorago_fee_cents'] as $field){
   $fee=$v[$field];
   if($fee!==null&&(!is_int($fee)||$fee<0||$fee>1000000))throw new InvalidArgumentException('invalid');
  }
  $out[$key]=['enabled'=>$v['enabled'],'required'=>$v['required']]+$choices+[
   'fee_cents'=>$v['fee_cents'],'favorago_fee_cents'=>$v['favorago_fee_cents'],
   'descriptions'=>supplyTranslations($v['descriptions'],500),
   'instructions'=>supplyTranslations($v['instructions'],1000)
  ];
 }
 return $out;
}
function serviceSupplySettings(string $service,array $details=[]):array {global $cfg;
 if(array_key_exists('supply_settings',$details))return normalizeSupplySettings($details['supply_settings']);
 if(isset($cfg['service_supply_settings'][$service]))return normalizeSupplySettings($cfg['service_supply_settings'][$service]);
 static $defaults=null;
 $defaults??=json_decode(file_get_contents(__DIR__.'/service-supplies-defaults.json'),true,512,JSON_THROW_ON_ERROR);
 $out=[];
 foreach(supplyCategories() as $key)$out[$key]=['enabled'=>in_array($key,$defaults[$service]??[],true),'required'=>true];
 return normalizeSupplySettings($out);
}

// Pickup and return instructions are for the assigned worker and service managers.
function publicSupplySettings(array $settings):array {
 foreach($settings as $key=>$field)unset($settings[$key]['instructions']);
 return $settings;
}
function publicSupplyRequirements(array $requirements):array {
 if(isset($requirements['supplies']))$requirements['supplies']=publicSupplySettings($requirements['supplies']);
 return $requirements;
}

function serviceSupplyFields(string $service):array {
 $out=[];
 foreach(serviceSupplySettings($service) as $key=>$v)if($v['enabled']){
  $options=[];
  foreach(['customer','provider','favorago','advice'] as $who)if($v[$who.'_enabled'])$options[]='supply_'.$who;
  $field=['key'=>'supply_'.$key,'type'=>'select','options'=>$options,'required'=>$v['required'],
   'fee_cents'=>$v['fee_cents'],'favorago_fee_cents'=>$v['favorago_fee_cents'],'descriptions'=>$v['descriptions']];
  if($v['favorago_enabled'])$field['instructions']=$v['instructions'];
  $out[]=$field;
  $out[]=['key'=>'supply_'.$key.'_notes','type'=>'text','required'=>false];
 }
 return $out;
}
// Read fees only from the server's frozen fields, never from submitted answers.
function supplyCharges(array $requirements):array {
 $lines=[];$quote=false;
 foreach($requirements['supplies']??[] as $field){
  if(($field['type']??'')!=='select')continue;
  $key=$field['key'];$answer=$requirements['answers'][$key]??null;
  if($answer==='supply_advice')$quote=true;
  if($answer!=='supply_provider'&&$answer!=='supply_favorago')continue;
  $fee=$field[$answer==='supply_provider'?'fee_cents':'favorago_fee_cents']??null;
  if($fee===null){$quote=true;continue;}
  if(!is_int($fee)||$fee<0||$fee>1000000)throw new RuntimeException('invalid');
  $lines[$key]=$fee;
 }
 return ['items'=>$lines,'total_cents'=>array_sum($lines),'quote'=>$quote];
}
function supplyFeeCents(array $requirements):int {return supplyCharges($requirements)['total_cents'];}
function suppliesNeedQuote(array $requirements):bool {return supplyCharges($requirements)['quote'];}
function confirmedSupplyFee(array $requirements,array $input):int {
 $fee=supplyFeeCents($requirements);
 if(($fee>0||array_key_exists('expected_supply_cents',$input))&&($input['expected_supply_cents']??null)!==$fee)throw new RuntimeException('conflict');
 return $fee;
}
