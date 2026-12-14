<?php
declare(strict_types=1);
require_once __DIR__.'/wash-policy.php';

function washLocationText(mixed $value,int $min,int $max):string {
 if(!is_string($value)||preg_match('/[\p{Cc}\p{Zl}\p{Zp}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u',$value)!==0)
  throw new RuntimeException('invalid');
 $text=preg_replace('/^\s+|\s+$/u','',$value);
 if(mb_strlen($text)<$min||mb_strlen($text)>$max||!preg_match('/[\p{L}\p{N}]/u',$text))
  throw new RuntimeException('invalid');
 return $text;
}

// Both off-site modes use a staff-confirmed address. A pickup additionally
// needs the customer's authorisation and the mandatory pre-drive inspection.
function washRequiresLocation(array $requirements):bool {
 return in_array($requirements['answers']['transport']??null,['arranged','pickup'],true);
}
function washTransportAllowed(array $requirements,array $policy):bool {
 $answers=$requirements['answers']??[];
 $pickup=($answers['transport']??null)==='pickup';
 if(!washRequiresLocation($requirements)||$pickup!==($requirements['driving']??false)
    ||($pickup&&($requirements['before_photos']??false)!==true))return false;
 try{
  requireWashChoice($answers,$policy,!$pickup&&legacyWashChoice($requirements));
  return true;
 }catch(RuntimeException){return false;}
}

// A saved destination is part of this visit. Later changes to the catalogue only
// affect new assignments and edits, not an address already sent to the customer.
function washLocationReady(array $booking):bool {
 if(($booking['service']??'')!=='carwash')return true;
 $d=$booking['details']??json_decode($booking['data']??'{}',true,512,JSON_THROW_ON_ERROR);
 $r=$d['service_requirements']??[];
 if(!washRequiresLocation($r))return true;
 $where=$d['wash_location']??[];
 $kind=$where['kind']??'';
 $by=$where['by']??'';
 if(!is_string($kind)||!washKindMatches($r,$kind)||!in_array($by,['favorago','provider'],true)
    ||!is_string($where['revision']??null)||!preg_match('/^[a-f0-9]{32}$/D',$where['revision']))return false;
 try{
  $policy=washSettings($r);
  washLocationText($where['name']??null,2,120);
  washLocationText($where['address']??null,5,240);
  return $policy[$kind]&&$policy[$by]&&washTransportAllowed($r,$policy);
 }catch(RuntimeException|InvalidArgumentException){return false;}
}

// Called inside the authenticated service-checks transaction. Serialize edits
// with assignment, reassignment, cancellation and the provider's departure.
function saveWashLocation(array $input,array $actor):array {
 $id=$input['booking']??null;
 if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new RuntimeException('invalid');
 $b=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$id])->fetch();
 if(!$b||$b['service']!=='carwash'||$actor['id']===$b['customer'])throw new RuntimeException('forbidden');
 $assigned=$b['provider']===$actor['id']&&$b['status']==='confirmed';
 $staff=allowStaff($actor,'bookings');
 if(!$assigned&&!$staff)throw new RuntimeException('forbidden');
 $d=json_decode($b['data'],true,512,JSON_THROW_ON_ERROR);
 $requirements=$d['service_requirements']??[];
 $saved=washSettings($requirements);
 if(!washTransportAllowed($requirements,$saved)||!empty($d['submission_draft']))throw new RuntimeException('forbidden');
 // The customer has already handed over the vehicle for this destination.
 if(!empty($requirements['driving'])&&!empty($d['service_checks']['pickup']['verified_at']))throw new RuntimeException('conflict');
 if(!in_array($b['status'],['pending','offered','confirmed','quote_pending','quote_sent','subscription_pending'],true))
  throw new RuntimeException('conflict');
 $kind=$input['kind']??null;
 if(!in_array($kind,['center','authorized'],true))throw new RuntimeException('invalid');
 if(!washKindMatches($requirements,$kind))throw new RuntimeException('forbidden');

 // Read the current policy under lock, even if bootstrap loaded an older copy.
 $row=query('SELECT data FROM service_catalog WHERE id=? LOCK IN SHARE MODE',['carwash'])->fetch();
 if(!$row)throw new RuntimeException('conflict');
 $current=washSettings(json_decode($row['data'],true,512,JSON_THROW_ON_ERROR));
 // The booked transport method is frozen. Recheck current staff permissions
 // and active locations without switching the customer's agreed transport.
 $canAssign=[
  'provider'=>$assigned&&$saved['provider']&&$current['provider'],
  'favorago'=>$staff&&$saved['favorago']&&$current['favorago']
 ];
 $by=$input['by']??($canAssign['provider']?'provider':'favorago');
 if(!is_string($by)||empty($canAssign[$by])||!$current[$kind]||!$saved[$kind])
  throw new RuntimeException('forbidden');
 $old=$d['wash_location']??[];
 if(($input['revision']??null)!==($old['revision']??''))throw new RuntimeException('conflict');
 $name=washLocationText($input['name']??null,2,120);
 $address=washLocationText($input['address']??null,5,240);
 if(($old['kind']??null)===$kind&&($old['name']??null)===$name&&($old['address']??null)===$address&&($old['by']??null)===$by)
  return $old;
 $where=['kind'=>$kind,'name'=>$name,'address'=>$address,'by'=>$by,'revision'=>uid(),'updated_at'=>nowms()];
 query("UPDATE bookings SET data=JSON_SET(data,'$.wash_location',JSON_EXTRACT(?,'$')),version=version+1 WHERE id=?",
  [json_encode($where,JSON_THROW_ON_ERROR),$id]);
 featureAudit($actor['id'],'washLocation',$id,[
  'by'=>$by,'kind'=>$kind,'previous_revision'=>$old['revision']??null,'revision'=>$where['revision']
 ]);
 // Notify only via the app. The destination itself stays in the private booking.
 foreach([$b['customer'],$b['provider']] as $recipient){
  if($recipient&&$recipient!==$actor['id'])
   query('INSERT INTO notifications(id,owner,booking,kind,created) VALUES(?,?,?,?,?)',[uid(),$recipient,$id,'washLocation',$where['updated_at']]);
 }
 return $where;
}
