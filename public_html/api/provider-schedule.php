<?php
const PROVIDER_TRAVEL_SECONDS=3600;
function travelBuffer210():int {return function_exists('rules210')?(int)(rules210('booking')['gap_minutes']??60)*60:PROVIDER_TRAVEL_SECONDS;}
function providerBusyInterval(array $booking,int $now):array{
 $d=$booking['details']??json_decode($booking['data']??'{}',true)??[];
 $run=$d['work_timing']??[];$start=(int)($run['started_at']??$booking['start_at']);
 $end=(int)($booking['end_at']??$start);
 if(isset($run['finished_at']))$end=(int)$run['finished_at'];
 elseif(isset($run['expected_end_at']))$end=max((int)$run['expected_end_at'],$booking['status']==='active'?$now:0);
 return ['start'=>$start,'work_end'=>$end,'end'=>$end+travelBuffer210()];
}
function providerScheduleConflicts(string $provider,int $start,int $end,string $exclude='',bool $offers=true,?int $now=null):array{
 $now??=time();global $db;$lock=isset($db)&&$db->inTransaction()?' FOR UPDATE':'';
 $rows=query("SELECT id,provider,offered,service,status,date,start_at,end_at,data FROM bookings WHERE (provider=? OR offered=?) AND id<>? AND (status IN ('offered','confirmed','onway','active','completion') OR (status='completed' AND JSON_EXTRACT(data,'$.work_timing.finished_at') IS NOT NULL)) ORDER BY start_at,id".$lock,[$provider,$provider,$exclude])->fetchAll();
 $found=[];
 foreach($rows as $r){
  if($r['status']==='offered'&&(!$offers||$r['offered']!==$provider))continue;
  if($r['status']!=='offered'&&$r['provider']!==$provider)continue;
  $span=providerBusyInterval($r,$now);
  if($span['start']<$end&&$span['end']>$start)$found[]=$r;
 }
 return $found;
}
function recordWorkTiming(array $booking,string $op,int $now):array{
 $d=json_decode($booking['data'],true);$run=$d['work_timing']??[];
 if($op==='start'){
  if(!in_array($booking['status'],['confirmed','onway'],true))throw new RuntimeException('conflict');
  $hours=(float)($d['hours']??0);if(!is_finite($hours)||$hours<=0||$hours>24)throw new RuntimeException('invalidSchedule');
  $run=['started_at'=>$now,'expected_end_at'=>$now+(int)ceil($hours*3600),'travel_seconds'=>travelBuffer210()];
 }elseif($op==='complete'){
  if($booking['status']!=='active')throw new RuntimeException('conflict');
  // An already-active legacy service has no known actual start.
  $run['finished_at']=$now;$run['travel_seconds']=travelBuffer210();
 }else throw new RuntimeException('invalidSchedule');
 $d['work_timing']=$run;return $d;
}
