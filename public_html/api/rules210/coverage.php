<?php
function coverageCodes210(string $list):array {return preg_split('/[\s,;]+/',strtoupper(trim($list)),-1,PREG_SPLIT_NO_EMPTY);}
function validate210_coverage(array $v):void {
 $cantons=explode(' ','AG AI AR BE BL BS FR GE GL GR JU LU NE NW OW SG SH SO SZ TG TI UR VD VS ZG ZH');
 if(array_diff(coverageCodes210($v['blocked_cantons']),$cantons))throw new InvalidArgumentException('blocked_cantons');
 $seen=[];
 foreach($v['zones'] as $zone){
  $codes=coverageCodes210($zone['postcodes']);
  if(!$codes||!trim($zone['name'])||!in_array(strtoupper($zone['canton']),$cantons,true))throw new InvalidArgumentException('zones');
  foreach($codes as $code){
   if(!preg_match('/^[1-9]\d{3}$/D',$code)||isset($seen[$code]))throw new InvalidArgumentException('zones');
   $seen[$code]=true;
  }
 }
 if(!$seen&&($v['radius_km']||trim($v['blocked_cantons'])))throw new InvalidArgumentException('zones');
 $routes=[];foreach($v['distances'] as $pair){
  $a=$pair['origin'];$b=$pair['destination'];
  if(!preg_match('/^[1-9]\d{3}$/D',$a)||!preg_match('/^[1-9]\d{3}$/D',$b)||$a===$b||isset($routes[$a][$b])||$pair['km']<=0)throw new InvalidArgumentException('distances');
  $routes[$a][$b]=$routes[$b][$a]=true;
 }
}
