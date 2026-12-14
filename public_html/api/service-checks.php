<?php
require __DIR__.'/bootstrap.php';
startSession();$u=user();if(!$u)out(['error'=>'signIn'],401);$createdPaths=[];
// A customer should never hand over the keys if the service cannot start.
function pickupPaymentBlock(array $booking):?string {
 if(!empty(financial($booking['id'])['risk_hold']))return 'paymentReview';
 return bookingFundsReady($booking)?null:'prepaymentRequired';
}
function serviceUpload(array $f,string $dir):array {
 global $createdPaths;
 if(($f['error']??-1)!==UPLOAD_ERR_OK||($f['size']??0)>5*1024*1024)throw new RuntimeException('fileError');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
 if(!in_array($mime,['image/jpeg','image/png','image/webp'],true)||!getimagesize($f['tmp_name']))throw new RuntimeException('fileError');
 if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('fileError');
 $id=uid();$path=$dir.'/'.$id;if(!move_uploaded_file($f['tmp_name'],$path))throw new RuntimeException('fileError');$createdPaths[]=$path;
 return ['id'=>$id,'mime'=>$mime];
}
try{
 if($_SERVER['REQUEST_METHOD']==='GET'){
  if(isset($_GET['booking'])){
   $b=query('SELECT * FROM bookings WHERE id=?',[clean($_GET['booking'],32)])->fetch();
   if(!$b||(!in_array($u['id'],[$b['customer'],$b['provider']],true)&&!allowStaff($u,'bookings')&&!allowStaff($u,'tickets')))throw new RuntimeException('forbidden');
   $d=json_decode($b['data'],true);$p=$b['provider']?query('SELECT data FROM profiles WHERE id=?',[$b['provider']])->fetch():[];
   $r=$d['service_requirements']??[];
   $customer=$u['id']===$b['customer'];
   $pickup=($r['answers']['transport']??'')==='pickup';
   $beforeReady=serviceBeforeReady($b);
   $pickupReady=servicePickupReady($b);
   $locationReady=washLocationReady($b);
   $driverReady=serviceProviderEligible(['id'=>$b['provider']]+($p?:[]),$b,$pickup);
   $handoffPending=$pickup&&!$pickupReady&&in_array($b['status'],['confirmed','onway'],true);
   $paymentBlock=$handoffPending?pickupPaymentBlock($b):null;
   $pin=$expires=null;
   if($customer&&!empty($r['driving'])&&!empty($b['provider'])&&in_array($b['status'],['confirmed','onway'],true)
      &&!$pickupReady&&$locationReady&&$driverReady&&(!$pickup||($beforeReady&&!$paymentBlock))){
    $epoch=intdiv(time(),900);
    $pin=vehiclePickupPin($b,$epoch,vehiclePinKey());
    $expires=($epoch+2)*900;
   }
   out(['version'=>(int)($b['version']??0),'pickupCustomer'=>$customer,'pickupPin'=>$pin,'pickupExpires'=>$expires,'pickupReady'=>$pickupReady,'locationReady'=>$locationReady,'pickupPaymentBlock'=>$paymentBlock,
    'requirements'=>$b['provider']===$u['id']?$r:publicSupplyRequirements($r),'checks'=>$d['service_checks']??[],
    'beforeReady'=>$beforeReady,'driverReady'=>$driverReady,'returnReady'=>serviceReturnReady($b)]);
  }
  $owner=clean($_GET['owner']??$u['id'],32);if($owner!==$u['id']&&!allowStaff($u,'providers'))throw new RuntimeException('forbidden');
  $p=query('SELECT data FROM profiles WHERE id=?',[$owner])->fetchColumn();$p=$p?json_decode($p,true):[];$l=$p['driver_license']??[];
  if(isset($_GET['side'])){
   $side=$_GET['side'];if(!in_array($side,['front','back'],true)||empty($l['files'][$side]))throw new RuntimeException('notFound');$f=$l['files'][$side];
   if(!preg_match('/^[a-f0-9]{32}$/D',$f['id']??''))throw new RuntimeException('notFound');$path=dirname($configPath).'/driver-documents/'.$f['id'];if(!is_file($path))throw new RuntimeException('notFound');
   header('Content-Type: '.$f['mime']);header('X-Content-Type-Options: nosniff');readfile($path);exit;
  }
  unset($l['files']);if(($l['status']??'')==='approved'&&(int)($l['valid_until']??0)<time())$l['status']='expired';out(['license'=>$l]);
 }
 if($_SERVER['REQUEST_METHOD']!=='POST')out(['error'=>'invalid'],405);mutationGuard();throttle('service-checks:'.$u['id'],60,300);
 $input=$_FILES?$_POST:json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);$op=$input['op']??'';
 if(is_string($op)&&str_starts_with($op,'cert')){
  if(!is_file(__DIR__.'/service-certifications232.php')||!is_file(__DIR__.'/record-encryption227.php'))throw new RuntimeException('unavailable');
  require_once __DIR__.'/service-certifications232.php';
  require_once __DIR__.'/record-encryption227.php';
  if(!defined('CERT_VERSION_232')||!function_exists('certOperation232'))throw new RuntimeException('unavailable');
  recordReply227(certOperation232($u,$input,$_FILES));
 }
 if(is_string($op)&&(str_starts_with($op,'record')||str_starts_with($op,'permit')||str_starts_with($op,'ahv'))){
  require_once __DIR__.'/record-encryption227.php';
  if(str_starts_with($op,'ahv')){
   if(!defined('AHV_VERSION_231')||!function_exists('ahvOperation231'))throw new RuntimeException('unavailable');
   recordReply227(ahvOperation231($u,$input,$_FILES));
  }
  $permit=str_starts_with($op,'permit');
  // A partially deployed copy of the previous encryption helper only has the certificate key.
  if($permit&&(!defined('PERMIT_VERSION_229')||!function_exists('permitFields230')))throw new RuntimeException('unavailable');
  recordReply227($permit?permitOperation229($u,$input,$_FILES):recordOperation227($u,$input,$_FILES));
 }
 if($op==='washLocation'){
  $db->beginTransaction();
  $location=saveWashLocation($input,$u);
  $db->commit();
  out(['ok'=>true,'location'=>$location]);
 }
 if(in_array($op,['licenseSubmit','licenseReview'],true)){
  $owner=$op==='licenseSubmit'?$u['id']:clean($input['owner']??'',32);
  if($op==='licenseReview'&&($owner===$u['id']||!allowStaff($u,'providers')))throw new RuntimeException('forbidden');
  $db->beginTransaction();$row=query('SELECT data FROM profiles WHERE id=? FOR UPDATE',[$owner])->fetch();$p=$row?json_decode($row['data'],true):[];if(empty($p['provider']))throw new RuntimeException('forbidden');$old=$p['driver_license']??[];
  if(($input['revision']??'')!==($old['revision']??''))throw new RuntimeException('conflict');
  if($op==='licenseSubmit'){
   if(!isset($_FILES['front'],$_FILES['back']))throw new RuntimeException('fileError');
   $files=[];foreach(['front','back'] as $side)$files[$side]=serviceUpload($_FILES[$side],dirname($configPath).'/driver-documents');
   $l=['revision'=>uid(),'status'=>'pending','submitted_at'=>nowms(),'files'=>$files];
  }else{
   if(empty($old['files']['front'])||empty($old['files']['back']))throw new RuntimeException('invalid');
   $status=$input['status']??'';if(!in_array($status,['approved','rejected'],true))throw new RuntimeException('invalid');$reason=clean($input['reason']??'',1000);if(!$reason)throw new RuntimeException('invalid');
   $l=$old;$l['revision']=uid();$l['status']=$status;$l['reason']=$reason;$l['reviewed_by']=$u['id'];$l['reviewed_at']=nowms();$l['checked']=false;$l['valid_until']=0;$l['transmissions']=[];
   if($status==='approved'){
    $date=$input['validUntil']??'';if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))throw new RuntimeException('invalid');$dt=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Europe/Zurich'));if(!$dt||$dt->format('Y-m-d')!==$date||$dt->setTime(23,59,59)->getTimestamp()<=time()||($input['checked']??false)!==true)throw new RuntimeException('invalid');
    $transmission=$input['transmission']??'';if(!in_array($transmission,['automatic','both'],true))throw new RuntimeException('invalid');$l['checked']=true;$l['valid_until']=$dt->setTime(23,59,59)->getTimestamp();$l['transmissions']=$transmission==='both'?['manual','automatic']:['automatic'];
   }
   featureAudit($u['id'],'driverLicenseReview',$owner,['status'=>$l['status'],'revision'=>$l['revision'],'valid_until'=>$l['valid_until'],'transmissions'=>$l['transmissions'],'reason'=>$reason]);
  }
  $p['driver_license']=$l;query('UPDATE profiles SET data=?,updated=? WHERE id=?',[json_encode($p),nowms(),$owner]);$db->commit();out(['ok'=>true]);
 }
 $id=clean($input['booking']??'',32);$db->beginTransaction();query('SELECT id FROM profiles WHERE id=? FOR UPDATE',[$u['id']])->fetch();$b=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$id])->fetch();
 if(!$b||$b['provider']!==$u['id'])throw new RuntimeException('forbidden');$d=json_decode($b['data'],true);$resultError=null;
 $pickup=($d['service_requirements']['answers']['transport']??null)==='pickup';
 // Preserve the signed inspection once the customer has handed over the keys.
 if(!empty($d['service_requirements']['driving'])&&!empty($d['service_checks']['pickup']['verified_at'])
    &&($op==='beforePhoto'||($op==='check'&&($input['phase']??null)==='before')))throw new RuntimeException('conflict');
 if($op==='pickupPin'){
  if(!washLocationReady($b))throw new RuntimeException('washLocationRequired');
  if($pickup&&($block=pickupPaymentBlock($b)))
   throw new RuntimeException($block);
  $profile=query('SELECT data FROM profiles WHERE id=?',[$u['id']])->fetch();
  $result=verifyVehiclePickup($b,['id'=>$u['id']]+($profile?:[]),$input['pin']??null,time(),vehiclePinKey());
  $d=$result['data'];$resultError=$result['error'];
  if($pickup&&!$resultError&&!servicePickupReady($b)){
   $checks=$d['service_checks'];
   featureAudit($u['id'],'washPickup',$id,['verified_at'=>$checks['pickup']['verified_at'],
    'wash_revision'=>$checks['pickup']['wash_revision'],'odometer'=>$checks['before']['odometer']]);
  }
 }elseif($op==='beforePhoto'){
  $r=bookingServiceRequirements($b);$slot=$input['slot']??'';
  if(empty($r['before_photos'])||($r['answers']['photoConsent']??false)!==true||!in_array($b['status'],['confirmed','onway'],true)||!in_array($slot,['front','rear','left','right'],true)||!isset($_FILES['file']))throw new RuntimeException('forbidden');
  $f=serviceUpload($_FILES['file'],dirname($configPath).'/uploads');query('INSERT INTO files VALUES(?,?,?,?)',[$f['id'],$u['id'],'Vehicle '.$slot,$f['mime']]);
  $d['service_checks']['photos'][$slot]=['id'=>$f['id'],'provider'=>$u['id'],'uploaded_at'=>nowms()];unset($d['service_checks']['before'],$d['service_checks']['pickup']);
 }elseif($op==='check'){
  $d=serviceCheckData($b,$u['id'],$input,nowms());
  if($pickup&&$input['phase']==='return'){
   $checks=$d['service_checks'];
   featureAudit($u['id'],'washReturn',$id,['pickup_at'=>$checks['pickup']['verified_at'],
    'returned_at'=>$checks['return']['recorded_at'],'odometer'=>$checks['return']['odometer'],
    'keys_returned'=>$checks['return']['keys_returned'],'early'=>$b['status']!=='active']);
  }
 }else throw new RuntimeException('invalid');
 query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$id]);$db->commit();if($resultError)out(['error'=>$resultError],409);
 if($op==='pickupPin')out(['ok'=>true,'pickup'=>$d['service_checks']['pickup'],'version'=>(int)($b['version']??0)+1]);
 out(['ok'=>true]);
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();foreach($createdPaths as $path)if(is_file($path))unlink($path);$allowed=['forbidden','notFound','invalid','conflict','fileError','unavailable','identityUnavailable','prepaymentRequired','paymentReview','washLocationRequired','serviceBeforeRequired','serviceReturnRequired','driverLicenseRequired'];$key=in_array($e->getMessage(),$allowed,true)?$e->getMessage():'serverError';if($key==='serverError')error_log('FavoraGo service checks: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());out(['error'=>$key],$key==='forbidden'?403:($key==='notFound'?404:($key==='serverError'?500:($key==='unavailable'?503:409))));}
