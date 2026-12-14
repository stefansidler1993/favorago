<?php
// Settings are checked for both the shared configuration and service overrides.
function validate210_pricing(array $values):void {
 if(($values['night_pct']??0)>0){
  foreach(['night_from','night_until'] as $field)if(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$values[$field]??''))throw new InvalidArgumentException($field);
  if($values['night_from']===$values['night_until'])throw new InvalidArgumentException('night_until');
 }
 $seen=[];
 foreach($values['zone_fees']??[] as $zone){
  foreach(explode(',',$zone['postcodes']??'') as $part){
   $postal=trim($part);
   if(!preg_match('/^[1-9]\d{3}$/D',$postal)||isset($seen[$postal]))throw new InvalidArgumentException('zone_fees');
   $seen[$postal]=true;
  }
 }
}

