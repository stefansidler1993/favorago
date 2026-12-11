<?php
// Keep paid visit count and original invoice; only future dates are selected.
function carriedVisitDates(array $snap,int $periodStart,int $now,array $occupied=[]):array {
 $count=(int)$snap['plan']['visits'];$hours=(int)$snap['plan']['hours'];
 if($count<1||$count>31||$hours<1||$hours>8)throw new RuntimeException('packageScheduleReview');
 $tz=new DateTimeZone('Europe/Zurich');$original=(new DateTimeImmutable($snap['first_date']))->setTimezone($tz);
 $minimum=max($periodStart,$now+3600,$original->getTimestamp());
 $date=(new DateTimeImmutable('@'.$minimum))->setTimezone($tz)->setTime((int)$original->format('H'),(int)$original->format('i'));
 $frequency=$snap['plan']['frequency']??'weekly';
 if($frequency==='monthly'){
  $date=$date->setDate((int)$date->format('Y'),(int)$date->format('n'),min((int)$original->format('j'),(int)$date->format('t')));
 }else{while($date->format('w')!==$original->format('w'))$date=$date->modify('+1 day');}
 $result=[];
 for($attempt=0;count($result)<$count&&$attempt<520;$attempt++){
  $start=$date->getTimestamp();$end=$start+$hours*3600;$blocked=$start<$minimum;
  foreach($occupied as $range)if($range['start_at']<$end&&$range['end_at']>$start){$blocked=true;break;}
  if(!$blocked){$result[]=$start;$occupied[]=['start_at'=>$start,'end_at'=>$end];}
  if($frequency==='monthly'){$next=$date->modify('first day of next month');$date=$next->setDate((int)$next->format('Y'),(int)$next->format('n'),min((int)$original->format('j'),(int)$next->format('t')));}
  else $date=$date->modify('+'.($frequency==='fortnightly'?14:7).' days');
 }
 if(count($result)!==$count)throw new RuntimeException('packageScheduleReview');
 return $result;
}
function recoverPaidScheduleCycles():void {
 global $db;
 // Includes paid rights from canceled subscriptions; no new billing is created.
 $rows=query("SELECT invoice FROM recurring_cycles WHERE status='needs_review' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.issue'))='packageScheduleReview' ORDER BY COALESCE(JSON_EXTRACT(data,'$.carry_retry_at'),0),created LIMIT 20")->fetchAll();
 foreach($rows as $row){
  query("UPDATE recurring_cycles SET data=JSON_SET(data,'$.carry_retry_at',?) WHERE invoice=?",[nowms(),$row['invoice']]);
  try{recurringWebhook('invoice.paid',['id'=>$row['invoice']]);}
  catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo paid visit recovery [invoice='.$row['invoice'].']: '.$e->getMessage());}
 }
}
