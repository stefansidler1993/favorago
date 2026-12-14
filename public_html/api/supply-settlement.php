<?php
declare(strict_types=1);
require_once __DIR__.'/service-supplies-core.php';

// Only new bookings carry this policy. Never infer it from a live catalogue,
// since doing that could change a previously agreed payout or cash balance.
function supplyOwnerAmounts(array $requirements):array {
 $totals=['provider'=>0,'favorago'=>0];
 if(($requirements['supply_policy']??null)!=='owner-v1')return $totals;
 foreach(supplyCharges($requirements)['items'] as $key=>$cents){
  $owner=$requirements['answers'][$key]==='supply_provider'?'provider':'favorago';
  $totals[$owner]+=$cents;
 }
 return $totals;
}

// All values are CHF cents. Promotions paid by FavoraGo are restored by
// providerNet before this calculation. Round the labour share only once.
function supplySettlement(int $gross,float $percent,array $requirements):?array {
 $fees=supplyOwnerAmounts($requirements);
 $labor=$gross-$fees['provider']-$fees['favorago'];
 if($labor<0 || !is_finite($percent) || $percent<0 || $percent>100 || suppliesNeedQuote($requirements))return null;
 $basisPoints=(int)round($percent*100);
 $laborNet=intdiv($labor*(10000-$basisPoints)+5000,10000);
 return [
  'labor'=>$labor,'commission'=>$labor-$laborNet,
  'provider_supplies'=>$fees['provider'],'favorago_supplies'=>$fees['favorago'],
  'provider_total'=>$laborNet+$fees['provider'],
  'favorago_total'=>$labor-$laborNet+$fees['favorago']
 ];
}

// The administrator may resolve an advice request or enter a missing price.
// Explicit choices and existing prices remain binding, including a zero price.
// This operates on the original service snapshot, not the current settings.
function supplyResolveQuote(array $requirements,mixed $adjustments):array {
 if(!is_array($adjustments))throw new RuntimeException('invalid');
 if(($requirements['supply_policy']??null)!=='owner-v1'){
  if($adjustments)throw new RuntimeException('invalid');
  return $requirements;
 }
 $owners=['supply_customer','supply_provider','supply_favorago'];
 foreach($requirements['supplies']??[] as $i=>$field){
  if(($field['type']??null)!=='select')continue;
  $key=$field['key'];
  $old=$requirements['answers'][$key]??null;
  $advice=$old==='supply_advice';
  $column=$old==='supply_favorago'?'favorago_fee_cents':'fee_cents';
  if(!$advice&&(!in_array($old,['supply_provider','supply_favorago'],true)||isset($field[$column])))continue;
  $row=$adjustments[$key]??null;
  if(!is_array($row)||array_diff(array_keys($row),['answer','cents']))throw new RuntimeException('invalid');
  $answer=$row['answer']??null;$cents=$row['cents']??null;
  $options=$field['options']??[];
  $allowed=$advice?array_intersect($owners,$options):[$old];
  // An advice-only category gives the customer a bespoke proposal to approve.
  $bespoke=$advice&&!$allowed;
  if(!in_array($answer,$bespoke?$owners:$allowed,true)||!is_int($cents)||$cents<0||$cents>1000000)throw new RuntimeException('invalid');
  if($answer==='supply_customer'){
   if($cents!==0)throw new RuntimeException('invalid');
  }else{
   $column=$answer==='supply_favorago'?'favorago_fee_cents':'fee_cents';
   if(!$bespoke&&isset($field[$column])&&$field[$column]!==$cents)throw new RuntimeException('invalid');
   $field[$column]=$cents;
  }
  if($bespoke)$field['options'][]=$answer;
  if($answer!=='supply_favorago')unset($field['instructions']);
  $requirements['answers'][$key]=$answer;
  $requirements['supplies'][$i]=$field;
  unset($adjustments[$key]);
 }
 if($adjustments||suppliesNeedQuote($requirements))throw new RuntimeException('invalid');
 return $requirements;
}
