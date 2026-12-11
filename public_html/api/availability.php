<?php
require_once __DIR__ . '/provider-schedule.php';
// Read-only schedule. Never accept a provider ID for the personal view.
function availabilityResponse(?array $u):never{
 global $cfg;
 if(!$u)out(['error'=>'signIn'],401);
 $all=($_GET['scope']??'mine')==='all';
 if($all&&(!isAdmin($u)||!allowStaff($u,'providers')))out(['error'=>'forbidden'],403);
 $tz=new DateTimeZone('Europe/Zurich');$date=$_GET['date']??(new DateTimeImmutable('now',$tz))->format('Y-m-d');
 $start=DateTimeImmutable::createFromFormat('!Y-m-d',$date,$tz);
 if(!$start||$start->format('Y-m-d')!==$date)out(['error'=>'invalid'],400);
 $end=$start->modify('+7 days');$page=max(1,min(10000,(int)($_GET['page']??1)));$offset=($page-1)*20;
 $where="JSON_EXTRACT(p.data,'$.provider')=true";$args=[];
 if(!$all){$where.=' AND p.id=?';$args[]=$u['id'];}
 elseif($q=clean($_GET['q']??'',100)){$where.=' AND u.name LIKE ?';$args[]='%'.$q.'%';}
 $total=(int)query("SELECT COUNT(*) FROM profiles p JOIN users u ON u.id=p.id WHERE $where",$args)->fetchColumn();
 if(!$all&&!$total)out(['error'=>'forbidden'],403);
 $profiles=query("SELECT p.id,p.data,p.approved,u.name FROM profiles p JOIN users u ON u.id=p.id WHERE $where ORDER BY u.name,p.id LIMIT 20 OFFSET $offset",$args)->fetchAll();
 $days=[];for($i=0;$i<7;$i++){$d=$start->modify("+$i days");$days[]=['date'=>$d->format('Y-m-d'),'weekday'=>(int)$d->format('w'),'start'=>$d->getTimestamp(),'end'=>$d->modify('+1 day')->getTimestamp()];}
 $rows=[];
 foreach($profiles as $p){
  $d=json_decode($p['data'],true)?:[];$enabled=!empty($d['available']);$approved=empty($cfg['require_provider_approval'])||!empty($p['approved']);$blocked=isBlocked($p['id']);
  $bookings=query("SELECT id,service,status,date,start_at,end_at,data FROM bookings WHERE (provider=? OR (offered=? AND status='offered')) AND status IN ('offered','confirmed','onway','active','completion','completed') ORDER BY start_at,id",[$p['id'],$p['id']])->fetchAll();
  $events=[];foreach($bookings as $e){
   $details=json_decode($e['data']??'{}',true)?:[];$span=providerBusyInterval($e,time());
   if($span['start']>=$end->getTimestamp()||$span['end']<=$start->getTimestamp())continue;
   unset($e['data']);$e['start_at']=$span['start'];$e['end_at']=$span['end'];$e['work_end']=$span['work_end'];
   $e['time_window']=$details['time_window']??null;$e['work_timing']=$details['work_timing']??null;$e['hours']=$details['hours']??null;$events[]=$e;
  }
  usort($events,fn($a,$b)=>$a['start_at']<=>$b['start_at']);
  $rows[]=['id'=>$p['id'],'name'=>$p['name'],'enabled'=>$enabled,'approved'=>$approved,'blocked'=>$blocked,'days'=>array_values(array_map('intval',$d['days']??[])),'events'=>$events];
 }
 header('Cache-Control: private, no-store');out(['days'=>$days,'rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>(int)ceil($total/20)]);
}
