<?php
// CHF are converted to integer cents before arithmetic. The exact same rounding
// is used by the customer preview, but no money value comes from the browser.
function priceCommission210(string $service, mixed $fallback):?float {
 $policy=function_exists('rules210')?rules210('pricing',$service):[];
 if(!empty($policy['override_commission']))return (float)$policy['commission'];
 return is_numeric($fallback)?(float)$fallback:null;
}
function priceDateBands210(array $schedule,int $start,int $bookedAt):array {
 $date=(new DateTimeImmutable('@'.$start))->setTimezone(new DateTimeZone('Europe/Zurich'));
 $day=$date->format('Y-m-d');$clock=$date->format('H:i');
 $from=$schedule['from'];$until=$schedule['until'];
 return [
  'sunday'=>$schedule['sunday']>0&&$date->format('w')==='0',
  'holiday'=>$schedule['holiday']>0&&in_array($day,$schedule['dates'],true),
  'night'=>$schedule['night']>0&&($from<$until?($clock>=$from&&$clock<$until):($clock>=$from||$clock<$until)),
  'urgent'=>$schedule['urgent']>0&&$start-$bookedAt<$schedule['hours']*3600
 ];
}
function priceNeedsNewBooking210(array $details,int $newStart):bool {
 $time=$details['pricing_time210']??null;
 if(!$time)return false;
 return priceDateBands210($time['schedule'],$newStart,time())!=$time['bands'];
}
function priceCent210(mixed $value):int{return (int)round((float)$value*100);}
function priceForVisit210(array $policy,array $booking,array $coverage,int $rate,float $minutes,string $postal,int $start,int $now,bool $recurring,int $pickupCents=0):?array {
 $interval=['quarter'=>15,'half'=>30,'hour'=>60][$policy['rounding']??'hour']??60;
 $floor=($booking['min_hours']??1)>1?60*(int)$booking['min_hours']:$interval;
 $billed=max($floor,(int)ceil($minutes/$interval)*$interval);
 $labor=(int)round($rate*$billed/60);
 $minimum=max(0,priceCent210($policy['minimum']??0)-$labor);
 $base=$labor+$minimum;
 $hours=(int)($policy['urgent_hours']??4);
 $schedule=[
  'sunday'=>priceCent210($policy['sunday_pct']??0),'holiday'=>priceCent210($policy['holiday_pct']??0),'night'=>priceCent210($policy['night_pct']??0),
  'from'=>$policy['night_from']??'20:00','until'=>$policy['night_until']??'06:00',
  'urgent'=>priceCent210($policy['urgent_fee']??0),'hours'=>$hours,
  'dates'=>empty($policy['holiday_pct'])?[]:array_values(array_column($booking['holidays']??[],'day'))
 ];
 $timed=!$recurring&&($schedule['sunday']||$schedule['holiday']||$schedule['night']||$schedule['urgent']);
 $bands=$timed?priceDateBands210($schedule,$start,$now):[];
 $list=[];
 if($minimum)$list[]=['key'=>'minimum','cents'=>$minimum];
 foreach(['sunday','holiday','night'] as $key){
  if(!empty($bands[$key]))$list[]=['key'=>$key,'cents'=>(int)round($base*$schedule[$key]/10000),'bp'=>$schedule[$key]];
 }
 if(!empty($bands['urgent']))$list[]=['key'=>'urgent','cents'=>$schedule['urgent'],'hours'=>$hours];
 $unit=priceCent210($policy['km_fee']??0);
 if($unit)foreach($coverage['zones']??[] as $zone){
  if(($zone['active']??true)&&in_array($postal,preg_split('/[\s,;]+/',$zone['postcodes']??'',-1,PREG_SPLIT_NO_EMPTY),true)){
   $excess=max(0,priceCent210($zone['distance']??0)-priceCent210($policy['included_km']??0));
   $cost=(int)round($unit*$excess/100);
   if($cost)$list[]=['key'=>'distance','cents'=>$cost,'km100'=>$excess,'unit'=>$unit];
   break;
  }
 }
 foreach($policy['zone_fees']??[] as $zone){
  if(in_array($postal,preg_split('/[\s,;]+/',$zone['postcodes']??'',-1,PREG_SPLIT_NO_EMPTY),true)){
   $fee=priceCent210($zone['fee']);if($fee)$list[]=['key'=>'zone','cents'=>$fee];break;
  }
 }
 // A single flat round-trip price per visit, independent of hours and time bands.
 if($pickupCents>0)$list[]=['key'=>'pickup','cents'=>$pickupCents];
 $summary=['minutes'=>$billed,'interval'=>$interval,'rate'=>$rate,'labor'=>$labor,'lines'=>$list,'total'=>$labor+array_sum(array_column($list,'cents'))];
 $time=$timed?['schedule'=>$schedule,'bands'=>$bands]:null;
 if($interval===60&&!$list&&!$time)return null;
 return ['summary'=>$summary,'time'=>$time];
}
function priceApply210(array &$details,array $request,string $service,int $start,int $rate,int $supply,bool $recurring,int $pickupCents=0):void {
 $rules=static fn(string $name)=>function_exists('rules210')?rules210($name,$service):[];
 $offer=priceForVisit210($rules('pricing'),$rules('booking'),$rules('coverage'),$rate,(float)$details['task_minutes'],$request['postcode'],$start,time(),$recurring,$pickupCents);
 $summary=$offer['summary']??null;
 $expected=$request['price_review210']??null;
 // Key order is immaterial to JSON consumers. Check every value by type.
 if(!pricePreviewMatches210($summary,$expected))throw new RuntimeException('conflict');
 if(!$summary)return;
 $details['pricing210']=$summary;
 if($offer['time'])$details['pricing_time210']=$offer['time'];
 $details['estimate']=($summary['total']+$supply)/100;
}
function pricePreviewMatches210(mixed $truth,mixed $sent):bool {
 if(!is_array($truth))return $truth===$sent;
 if(!is_array($sent)||count($truth)!==count($sent))return false;
 foreach($truth as $k=>$v)if(!array_key_exists($k,$sent)||!pricePreviewMatches210($v,$sent[$k]))return false;
 return true;
}

