<?php
// Switzerland calendar dates are always computed server-side. A blank zone list retains legacy matching.
require_once __DIR__.'/rules210/coverage.php';
function routing210(string $group,?string $service=null):array {
 return function_exists('rules210')?rules210($group,$service):[];
}
function swiss210(int $stamp):DateTimeImmutable {
 return (new DateTimeImmutable('@'.$stamp))->setTimezone(new DateTimeZone('Europe/Zurich'));
}
function zone210(array $coverage,string $postcode):?array {
 if(empty($coverage['zones']))return ['active'=>true,'codes'=>[],'id'=>substr($postcode,0,2)];
 foreach($coverage['zones'] as $index=>$z){
  $codes=coverageCodes210($z['postcodes']);
  if(!in_array($postcode,$codes,true))continue;
  if(!$z['active']||in_array(strtoupper($z['canton']),coverageCodes210($coverage['blocked_cantons']??''),true))return null;
  if(!empty($coverage['radius_km'])&&$z['distance']>$coverage['radius_km'])return null;
  return ['active'=>true,'codes'=>$codes,'id'=>'z'.$index];
 }
 return null;
}
function distance210(array $coverage,string $from,string $to):?float {
 if($from===$to)return 0.0;
 foreach($coverage['distances']??[] as $r)if(($from===$r['origin']&&$to===$r['destination'])||($to===$r['origin']&&$from===$r['destination']))return (float)$r['km'];
 return null;
}
function calendar210(array $rules,int $start,int $end,float $hours,?int $now=null,bool $pendingDuration=false):bool {
 if($now!==null){
  $lead=empty($rules['allow_urgent'])?($rules['lead_hours']??0):0;
  if($start<$now+$lead*3600)return false;
  if(!empty($rules['horizon_days'])&&swiss210($start)->format('Y-m-d')>swiss210($now)->modify('+'.$rules['horizon_days'].' days')->format('Y-m-d'))return false;
 }
 if(!$pendingDuration&&($hours<($rules['min_hours']??1)||$hours>($rules['max_hours']??8)))return false;
 $a=swiss210($start);$b=swiss210($end-1);
 $day=$a->format('Y-m-d');$last=$b->format('Y-m-d');
 foreach($rules['holidays']??[] as $h)if($h['closed']&&$h['day']>=$day&&$h['day']<=$last)return false;
 if(empty($rules['windows']))return true;
 foreach($rules['windows'] as $w)if((string)$w['day']===$a->format('w'))return $day===$last&&$a->format('H:i')>=$w['opens']&&$b->format('H:i')<$w['closes'];
 return false;
}
// Count pending paid work and payment sessions in progress. Unsubmitted estimates never hold a slot.
function routeCheck210(string $service,string $postcode,int $start,int $end,float $hours,string $exclude='',bool $advance=true,bool $pendingDuration=false,bool $capacity=true):string {
 $cov=routing210('coverage',$service);$z=zone210($cov,$postcode);if(!$z)return 'zoneClosed210';
 $rules=routing210('booking',$service);
 if(!calendar210($rules,$start,$end,$hours,$advance?time():null,$pendingDuration))return 'windowClosed210';
 $season=routing210('catalog',$service);$day=swiss210($start)->format('Y-m-d');
 if((!empty($season['starts'])&&$day<$season['starts'])||(!empty($season['ends'])&&$day>$season['ends']))return 'windowClosed210';
 if(!$capacity||empty($rules['capacity']))return '';
 global $db;$locked=isset($db)&&$db->inTransaction();
 if($locked)query('SELECT id FROM service_catalog WHERE id=? FOR UPDATE',[$service])->fetch();
 $sql="SELECT b.id,b.postcode,b.data,p.status payment_status FROM bookings b LEFT JOIN payments p ON p.booking=b.id WHERE b.service=? AND b.id<>? AND b.start_at<? AND b.end_at>? AND b.status IN ('pending','offered','confirmed','onway','active')";
 $count=0;
 foreach(query($sql.($locked?' FOR UPDATE':''),[$service,$exclude,$end,$start])->fetchAll() as $r){
  $d=json_decode($r['data'],true);
  if(!empty($d['submission_draft'])&&!in_array($r['payment_status'],['creating','pending','paid'],true))continue;
  if((zone210($cov,$r['postcode'])['id']??null)===$z['id']&&++$count>=$rules['capacity'])return 'zoneFull210';
 }
 return '';
}
function snapshot210(string $service):array {
 $r=routing210('partners',$service);
 return ['before'=>$service!=='carwash'&&!empty($r['before']),'after'=>!empty($r['after']),'start_pin'=>!empty($r['start_pin']),'finish_pin'=>!empty($r['finish_pin']),'confirm_hours'=>(int)(routing210('booking',$service)['confirm_hours']??24)];
}
function offerTime210(string $service):int {return 60000*(int)(routing210('partners',$service)['offer_minutes']??15);}
function providerStats210(string $id,string $customer):array {
 static $cache=[];
 return $cache[$id][$customer]??=query("SELECT COUNT(*) jobs, AVG(CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.rating')) AS DECIMAL(5,2))) rating, SUM(customer=?) returning_jobs FROM bookings WHERE provider=? AND status='completed'",[$customer,$id])->fetch();
}
function profileMatches210(array $profile,array $p,array $b):bool {
 $c=routing210('coverage',$b['service']);$prefs=routing210('partners',$b['service']);$zone=zone210($c,$b['postcode']);$from=(string)($p['area']??'');$id=$profile['id'];
 if(!$zone||!preg_match('/^\d{4}$/D',$from))return false;
 $km=distance210($c,$from,$b['postcode']);
 if(!empty($prefs['radius_km'])){if($km===null||$km>$prefs['radius_km'])return false;}
 elseif($km===null&&($zone['codes']?!in_array($from,$zone['codes'],true):substr($b['postcode'],0,2)!==substr($from,0,2)))return false;
 if(!empty($prefs['required_docs'])){
  $docs=[];$date=swiss210((int)($b['end_at']??strtotime($b['date'])))->format('Y-m-d');
  foreach($prefs['documents']??[] as $d)if($d['provider']===$id&&$d['valid_until']>=$date)$docs[]=mb_strtolower(trim($d['document']));
  foreach(preg_split('/[,;]+/',$prefs['required_docs']) as $item)if(trim($item)!==''&&!in_array(mb_strtolower(trim($item)),$docs,true))return false;
 }
 if(!empty($prefs['min_rating'])){
  $rating=providerStats210($id,$b['customer']??'')['rating'];
  if($rating!==null&&(float)$rating<$prefs['min_rating'])return false;
 }
 if(!empty($prefs['max_day'])){
  $day=swiss210((int)($b['start_at']??strtotime($b['date'])))->setTime(0,0);
  $sql="SELECT id FROM bookings WHERE id<>? AND start_at>=? AND start_at<? AND ((provider=? AND status IN ('confirmed','onway','active','completion','completed')) OR (offered=? AND status='offered' AND expires>?))";
  global $db;
  if(count(query($sql.(isset($db)&&$db->inTransaction()?' FOR UPDATE':''),[$b['id']??'',$day->getTimestamp(),$day->modify('+1 day')->getTimestamp(),$id,$id,nowms()])->fetchAll())>=$prefs['max_day'])return false;
 }
 return true;
}
function orderProfiles210(array $profiles,array $booking):array {
 $svc=$booking['service']??'';$mode=routing210('partners',$svc)['assignment']??'standard';
 if($mode==='standard')return $profiles;
 if($mode==='open')return [];
 $c=routing210('coverage',$svc);$scores=[];
 foreach($profiles as $key=>$p){
  $identity=json_decode($p['data']??'{}',true);
  if(empty($identity['provider'])||empty($identity['available'])||!in_array($svc,$identity['services']??[],true)){unset($profiles[$key]);continue;}
  if($mode==='nearest')$scores[$key]=distance210($c,(string)($identity['area']??''),$booking['postcode'])??INF;
  else{$stats=providerStats210($p['id'],$booking['customer']??'');$scores[$key]=-(float)$stats[match($mode){'rating'=>'rating','repeat'=>'returning_jobs',default=>'jobs'}];}
 }
 asort($scores,SORT_NUMERIC);return array_map(fn($k)=>$profiles[$k],array_keys($scores));
}
function phase210(array $b):?string {
 $d=$b['details']??json_decode($b['data']??'{}',true);
 if(empty($b['provider']))return null;
 // Driving a customer's car requires the handover PIN. requireServiceStart()
 // checks the verified handover under lock, even if start_pin is disabled.
 $handover=($b['service']??'')==='carwash'&&!empty($d['service_requirements']['driving']);
 if(!$handover&&in_array($b['status'],['confirmed','onway'],true)&&!empty($d['routing']['start_pin']))return 'start';
 if($b['status']==='active'&&!empty($d['routing']['finish_pin']))return 'complete';
 return null;
}
function pin210(array $b,string $phase,string $key):string {
 $payload=json_encode(['service-action-210',$b['id'],$b['provider'],$b['customer'],$b['start_at'],$phase]);
 return str_pad((string)(hexdec(substr(hash_hmac('sha256',$payload,$key),0,12))%1000000),6,'0',STR_PAD_LEFT);
}
