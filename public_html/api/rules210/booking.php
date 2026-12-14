<?php
function validate210_booking(array $v):void {
 if($v['min_hours']>$v['max_hours'])throw new InvalidArgumentException('min_hours');
 if(!$v['allow_urgent']&&$v['horizon_days']&&$v['lead_hours']>$v['horizon_days']*24)throw new InvalidArgumentException('lead_hours');
 $days=[];
 foreach($v['windows'] as $w){
  if(isset($days[$w['day']])||!$w['opens']||!$w['closes']||strtotime($w['closes'])-strtotime($w['opens'])<3600*$v['min_hours'])throw new InvalidArgumentException('windows');
  $days[$w['day']]=true;
 }
 $seen=[];foreach($v['holidays'] as $h){
  if(!$h['day']||isset($seen[$h['day']]))throw new InvalidArgumentException('holidays');
  $seen[$h['day']]=true;
 }
}
