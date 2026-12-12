<?php
// Offers are snapshotted before checkout; subsequent settings edits never change a contract.
function subscriptionDiscountDefinition(array $d):array {
 if(!is_bool($d['enabled']??null)||!is_numeric($d['percent']??null)||!is_finite((float)$d['percent'])||(float)$d['percent']<1||(float)$d['percent']>99)throw new RuntimeException('invalid');
 $mode=$d['mode']??'once';if(!in_array($mode,['once','forever','cycles','window'],true))throw new RuntimeException('invalid');
 $cycles=(int)($d['cycles']??1);if($mode==='cycles'&&($cycles<1||$cycles>120||!is_numeric($d['cycles']??null)||(float)$d['cycles']!=(float)$cycles))throw new RuntimeException('invalid');
 $start=(string)($d['starts_at']??'');$end=(string)($d['ends_at']??'');
 if($mode==='window'){try{$a=new DateTimeImmutable($start,new DateTimeZone('Europe/Zurich'));$b=new DateTimeImmutable($end,new DateTimeZone('Europe/Zurich'));}catch(Throwable $e){throw new RuntimeException('invalid');}if(!$start||!$end||$b<=$a)throw new RuntimeException('invalid');$start=$a->format(DATE_ATOM);$end=$b->format(DATE_ATOM);}
 return ['enabled'=>$d['enabled'],'percent'=>round((float)$d['percent'],2),'duration'=>'once','funded_by'=>'favorago','mode'=>$mode,'cycles'=>$cycles,'starts_at'=>$start,'ends_at'=>$end];
}
function subscriptionDiscountSettings():array {
 global $cfg;
 return subscriptionDiscountDefinition($cfg['subscription_discount']??['enabled'=>true,'percent'=>10]);
}
function subscriptionDiscountAmount(int $gross,array $offer,?int $at=null):int {
 if(($offer['mode']??'once')==='window'){try{$tz=new DateTimeZone('Europe/Zurich');$start=(new DateTimeImmutable($offer['starts_at'],$tz))->getTimestamp();$end=(new DateTimeImmutable($offer['ends_at'],$tz))->getTimestamp();}catch(Throwable $e){return 0;}$at??=time();if($at<$start||$at>=$end)return 0;}
 if(empty($offer['enabled'])||$gross<100)return 0;
 $percent=(float)($offer['percent']??0);
 if(!is_finite($percent)||$percent<1||$percent>99)return 0;
 $discount=(int)round($gross*$percent/100);
 return $gross-$discount>=100?$discount:0;
}
function packageDiscountOffer(array $p):array {
 // Old source bookings must not acquire an offer they never accepted.
 return !empty($p['source_booking'])?($p['source_details']['subscription_discount']??['enabled'=>false,'percent'=>0]):subscriptionDiscountSettings();
}
function subscriptionPromotion(int $gross,array $offer):?array {
 $discount=subscriptionDiscountAmount($gross,$offer);
 return $discount>0?['kind'=>'subscription','code'=>'SUBSCRIPTION_'.str_replace('.','_', (string)$offer['percent']),'percent'=>$offer['percent'],'discount_cents'=>$discount,'original_cents'=>$gross,'funded_by'=>'favorago','monthly'=>true,'rule'=>$offer]:null;
}

function oneOffDiscountSettings():array {
 global $cfg;
 return subscriptionDiscountDefinition(array_replace($cfg['oneoff_discount']??['enabled'=>true,'percent'=>10],['mode'=>'once']));
}
function applyOneOffDiscount(array $d):array {
 // Never stack promotions, discount recurring visits, or alter an existing snapshot.
 if(!empty($d['recurring_requested'])||!empty($d['recurring_invoice'])||!empty($d['promotion']))return $d;
 $gross=(int)round((float)($d['estimate']??0)*100);
 $offer=$d['oneoff_discount']??[];$discount=subscriptionDiscountAmount($gross,$offer);
 if($discount>0){$d['promotion']=['kind'=>'oneoff','code'=>'ONEOFF_'.str_replace('.','_', (string)$offer['percent']),'percent'=>$offer['percent'],'discount_cents'=>$discount,'original_cents'=>$gross,'funded_by'=>'favorago','monthly'=>false];$d['estimate']=($gross-$discount)/100;}
 return $d;
}
