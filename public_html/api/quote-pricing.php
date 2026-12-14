<?php
function quotePricing(mixed $rate,mixed $hours,int $supplyCents=0):array {
 if(!is_int($hours)||$hours<1||$hours>8||!is_numeric($rate)||!is_finite((float)$rate)||(float)$rate<=0||(float)$rate>100000)throw new RuntimeException('invalid');
 $cents=(int)round((float)$rate*100);$total=$cents*$hours+$supplyCents;
 if($supplyCents<0||$cents<1||$total>10000000)throw new RuntimeException('invalid');
 return ['hours'=>$hours,'hourly_rate'=>$cents/100,'amount'=>$total/100];
}
