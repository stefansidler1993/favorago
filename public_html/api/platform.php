<?php
require __DIR__.'/bootstrap.php';
if(is_file(__DIR__.'/service-certifications232.php'))require_once __DIR__.'/service-certifications232.php';
require_once __DIR__.'/trust-core.php';
require_once __DIR__.'/wash-location.php';
require_once __DIR__.'/task-progress.php';
require_once __DIR__.'/completion-evidence.php';
require_once __DIR__.'/completion-policy.php';
require_once __DIR__.'/cancellation-rules.php';
require_once __DIR__.'/finance-core.php';
require_once __DIR__.'/coupons-core.php';
require_once __DIR__.'/booking-schedule.php';
require_once __DIR__.'/cleaning-frequency.php';
require_once __DIR__.'/home-service-context.php';
require_once __DIR__.'/business-contact.php';
require_once __DIR__.'/booking-access.php';
require_once __DIR__.'/public-reviews.php';
require_once __DIR__.'/marketing210.php';
require_once __DIR__.'/rules210/catalog.php';
startSession();$u=user();$services=array_keys($cfg['rates']);
$ready=!empty($cfg['payments_enabled'])&&!empty($cfg['rates_approved'])&&!empty($cfg['stripe_secret'])&&!empty($cfg['stripe_webhook_secret']);
try {
if($_SERVER['REQUEST_METHOD']==='GET'){
 if(isset($_GET['availability'])){require __DIR__.'/availability.php';availabilityResponse($u);}
 $result=['user'=>$u,'profile'=>null,'bookings'=>[],'paymentDrafts'=>[],'jobs'=>[],'notifications'=>[],'tickets'=>[],'csrf'=>$_SESSION['csrf'],'referralsEnabled'=>($cfg['referrals_enabled']??true)===true,'paymentsEnabled'=>$ready,'twintEnabled'=>$ready&&!empty($cfg['twint_enabled']),'rates'=>$cfg['rates'],'disabledServices'=>$cfg['disabled_services']??[],'catalogue'=>catalogue(),'staffRole'=>$u?staffRole($u):'','phoneVerificationRequired'=>true,'admin'=>$u?isAdmin($u):false];
 $result['rules210']=public210();
 $result['rulesVersion']=$GLOBALS['fg210']['version']??0;
 $result['allowedAreas']=$u&&$result['staffRole']&&$result['staffRole']!=='owner'?staffAreas210($u,$result['staffRole']):null;
 $result['insurance']=publicInsurancePolicy($cfg);
 $result['recurringFrequencies']=recurringFrequencySettings();$result['publicReviews']=publicReviews();$result['activeBanners']=activeBanners210();$result['subscriptionDiscount']=subscriptionDiscountSettings();$result['oneOffDiscount']=oneOffDiscountSettings();
 if(!$u)out($result);if(featuresReady()){$result['security']=security($u['id']);$result['cashEligible']=cashEligible($u['id']);}
 if(isset($_GET['file'])){
  $f=query('SELECT * FROM files WHERE id=?',[clean($_GET['file'],32)])->fetch();if(!$f)out(['error'=>'notFound'],404);
  $allowed=canReadTaskPhoto($u,$f);if(featuresReady()&&query("SELECT id FROM profiles WHERE JSON_UNQUOTE(JSON_EXTRACT(data,'$.avatar'))=?",[$f['id']])->fetch())$allowed=true;
  if(!$allowed)out(['error'=>'forbidden'],403);
  $path=dirname($configPath).'/uploads/'.$f['id'];if(!is_file($path))out(['error'=>'notFound'],404);
  header('Cache-Control: private, no-store');header('Content-Type: '.$f['mime']);header('X-Content-Type-Options: nosniff');readfile($path);exit;
 }
 $db->beginTransaction();
 foreach(query("SELECT id,customer FROM bookings WHERE status='offered' AND expires<? FOR UPDATE",[nowms()])->fetchAll() as $expired){
  query("UPDATE bookings SET data=JSON_REMOVE(data,'$.substitute_consent'),status='pending',offered=NULL,expires=NULL,version=version+1 WHERE id=?",[$expired['id']]);notice($expired['customer'],$expired['id'],'pending');
 }$db->commit();
 $pr=query('SELECT * FROM profiles WHERE id=?',[$u['id']])->fetch();$result['profile']=$pr?json_decode($pr['data'],true):null;
 if(!empty($result['profile']['sms_reminders'])&&!hash_equals($result['profile']['sms_recipient']??'',hash('sha256',$result['security']['phone']??'')))$result['profile']['sms_reminders']=false;
 unset($result['profile']['sms_recipient']);
 if(!empty($result['profile']['provider'])){
  $result['recordCheck']=recordMetadata227($u['id']);
  $result['workPermit']=permitMetadata229($u['id']);
  $result['ahvProof']=ahvMetadata231($u['id']);
  $result['serviceProofs']=function_exists('certMetadata232')?certMetadata232($u['id']):['available'=>false,'items'=>[]];
  // A local hint for this provider only. No Stripe call during page load.
  if(!empty($cfg['identity_enabled'])&&!empty($cfg['stripe_secret'])&&featuresReady()){
   try{
    $result['verification']['identity']=query("SELECT status FROM identity_checks WHERE id=?",[$u['id']])->fetchColumn()==='verified';
   }catch(PDOException $e){$result['verification']['identity']=false;}
  }
 }
 try{$result['loyalty']=marketingContext210($u['id']);}catch(Throwable $e){$result['loyalty']=['offers'=>[]];error_log('FavoraGo campaigns unavailable');}
 foreach(query('SELECT * FROM bookings WHERE customer=? OR provider=? ORDER BY created DESC',[$u['id'],$u['id']])->fetchAll() as $b){$b=unpackRow($b);
 if($b['customer']===$u['id']&&($phase210=phase210($b))&&($phase210!=='complete'||serviceReturnReady($b)))$b['action_pin']=pin210($b,$phase210,vehiclePinKey());
 if($b['status']==='completion'&&($completionDeadline=completionDeadline($b['details']))!==null)$b['details']['auto_confirm_at']=$completionDeadline;if($b['customer']===$u['id']&&hasCancellationPolicy($b['details']))$b['cancellationPreview']=cancellationQuote($b,query('SELECT * FROM payments WHERE booking=?',[$b['id']])->fetch()?:null,financial($b['id']),time());$who=$b['customer']===$u['id']?$b['provider']:$b['customer'];$cp=$who?query('SELECT data,approved FROM profiles WHERE id=?',[$who])->fetch():null;if($b['provider']===$u['id']&&empty($b['details']['phone'])&&$cp){$customerProfile=json_decode($cp['data'],true);$b['details']['phone']=$customerProfile['phone']??'';}$b['counterpart']=$cp?['name'=>json_decode($cp['data'],true)['name'],'avatar'=>json_decode($cp['data'],true)['avatar']??null]:null;$b['provider_verified']=$b['customer']===$u['id']&&$b['provider']&&$cp&&!empty($cp['approved'])&&!isBlocked($b['provider']);$b['messages']=array_map(fn($m)=>array_merge($m,['created'=>(int)$m['created']]),query('SELECT id,author,body,created FROM messages WHERE booking=? ORDER BY created',[$b['id']])->fetchAll());if(featuresReady()){$b['workPaymentReady']=bookingFundsReady($b);$b['paymentLocked']=bookingPaymentLocked($b['id']);$paymentRecord=query('SELECT id,status,method,amount FROM payments WHERE booking=?',[$b['id']])->fetch();$paymentStatus=$paymentRecord['status']??null;$b['paymentState']=in_array($b['details']['payment']??'', ['paid','cash_paid','cash_pending'],true)?$b['details']['payment']:($paymentStatus?:($b['details']['payment']??'unpaid'));$b['finance']=financial($b['id']);if($b['customer']===$u['id']&&$paymentRecord){$b['paymentReference']='FG-'.strtoupper(substr($paymentRecord['id'],0,12));$b['packagePayment']=$paymentRecord['method']==='package';$b['allocatedAmount']=(int)$paymentRecord['amount'];}$b['cashEligible']=$b['provider']?cashEligible($b['provider'],$b['customer']):false;$b['canSelectCash']=$b['customer']===$u['id']&&cashBookingSelectable($b,$b['details']);}if($b['customer']===$u['id']&&!empty($b['details']['preferred_provider'])){
 $b['preferredName']=query('SELECT name FROM users WHERE id=?',[$b['details']['preferred_provider']])->fetchColumn()?:'';
 $b['substituteOptions']=[];
 if($b['status']==='pending'&&$b['start_at']>time()&&bookingDispatchAllowed($b)){
  $candidateBooking=withoutPreferredProvider($b);
  foreach(query('SELECT p.*,u.name FROM profiles p JOIN users u ON u.id=p.id WHERE p.id<>? AND p.id<>?',[$u['id'],$b['details']['preferred_provider']])->fetchAll() as $p){
   if(!eligible($p,$candidateBooking))continue;
   if(providerScheduleConflicts($p['id'],(int)$b['start_at'],(int)$b['end_at']+travelBuffer210()))continue;
   $candidateProfile=json_decode($p['data'],true)?:[];
   $b['substituteOptions'][]=['id'=>$p['id'],'name'=>$p['name'],'avatar'=>$candidateProfile['avatar']??null];
  }
 }
 }if($b['customer']===$u['id']&&!empty($b['details']['recurring_requested'])&&workflowsReady()){
  $en=query("SELECT id,status,data FROM recurring_enrollments WHERE owner=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.plan.source_booking'))=? AND status NOT IN ('expired','incomplete_expired','canceled') ORDER BY created DESC LIMIT 1",[$u['id'],$b['id']])->fetch();
  if($en)$b['monthlyEnrollment']=['id'=>$en['id'],'status'=>$en['status']];
 }
 if(in_array($b['status'],['pending','offered','confirmed','onway'],true)&&motorRequired($b['service'],$b['details'])){
  $b['details']['motor_required']=true;
  if(!empty($b['details']['service_requirements']['version']))$b['details']['service_requirements']['motor_required']=true;
 }
 if($b['provider']===$u['id']&&in_array($b['status'],['confirmed','onway'],true)){
  $b['motor_eligible']=serviceProviderEligible($pr?:[],$b,true);
 }
 if($b['customer']!==$u['id'])$b=providerBookingView($b);
 elseif(isset($b['details']['service_requirements']))$b['details']['service_requirements']=publicSupplyRequirements($b['details']['service_requirements']);
 if(isSubmissionDraft($b)){$result['paymentDrafts'][]=$b;}else{$result['bookings'][]=$b;}}
 if($pr&&$result['profile']['provider'])foreach(query("SELECT * FROM bookings WHERE (status='pending' OR (status='offered' AND offered=?)) AND customer<>? AND start_at>? ORDER BY created DESC",[$u['id'],$u['id'],time()])->fetchAll() as $b)if(availableJobVisible($pr,$b)){$d=json_decode($b['data'],true);$result['jobs'][]=['id'=>$b['id'],'service'=>$b['service'],'postcode'=>$b['postcode'],'date'=>$b['date'],'status'=>$b['status'],'version'=>$b['version'],'providerView'=>true,'details'=>openJobDetails($d)+['motor_required'=>motorRequired($b['service'],$d)]];}
 $result['notifications']=array_map(fn($n)=>array_merge($n,['created'=>(int)$n['created'],'seen'=>(int)$n['seen']]),query('SELECT * FROM notifications WHERE owner=? ORDER BY created DESC LIMIT 50',[$u['id']])->fetchAll());
 $result['settledTotal']=adminTablesReady()?(int)query('SELECT COALESCE(SUM(amount),0) FROM manual_settlements WHERE provider=?',[$u['id']])->fetchColumn():0;
 $result['tickets']=array_map('unpackRow',query("SELECT * FROM tickets WHERE owner=? AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.kind')),'')<>'damage' ORDER BY created DESC",[$u['id']])->fetchAll());
 out($result);
}
if($_SERVER['REQUEST_METHOD']!=='POST')out(['error'=>'invalid'],405);
mutationGuard();
if(isset($_FILES['file'])){
 if(!$u)out(['error'=>'signIn'],401);$f=$_FILES['file'];
 if($f['error']!==UPLOAD_ERR_OK||$f['size']>5*1024*1024)out(['error'=>'fileError'],400);
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
 if(!in_array($mime,['image/jpeg','image/png','image/webp'],true)||!getimagesize($f['tmp_name']))out(['error'=>'fileError'],400);
 $evidence=clean($_POST['evidenceBooking']??'',32);$evidenceRow=null;$evidenceTask=null;
 if($evidence){$db->beginTransaction();$evidenceRow=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$evidence])->fetch();
  if(!$evidenceRow||$evidenceRow['provider']!==$u['id']){$db->rollBack();out(['error'=>'forbidden'],403);}
  $ed=json_decode($evidenceRow['data'],true);
  if(!completionPhotosAllowed($ed)){$db->rollBack();out(['error'=>'evidenceNotAuthorized'],403);}
  $isBefore210=!empty($ed['routing']['before'])&&in_array($evidenceRow['status'],['confirmed','onway'],true)&&($_POST['before']??'')==='1';
  if(!$isBefore210&&$evidenceRow['status']!=='active'){$db->rollBack();out(['error'=>'evidenceLimit'],409);}
  $evidenceTask=$isBefore210?null:evidenceTaskIndex($ed,$_POST['evidenceTask']??null);
  if($evidenceTask===null&&count($ed['completion_photos']??[])>=4){$db->rollBack();out(['error'=>'evidenceLimit'],409);}
 }
 $id=uid();$dir=dirname($configPath).'/uploads';if(!is_dir($dir))mkdir($dir,0700,true);if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$id)){if($db->inTransaction())$db->rollBack();out(['error'=>'fileError'],500);}
 query('INSERT INTO files VALUES(?,?,?,?)',[$id,$u['id'],clean($f['name'],150),$mime]);
 if($evidenceRow){if($isBefore210)$ed['service_checks']['photos']['before']=['id'=>$id,'provider'=>$u['id'],'uploaded_at'=>nowms()];else $ed=attachTaskEvidence($ed,['id'=>$id,'uploaded_at'=>nowms(),'uploaded_by'=>$u['id']],$evidenceTask);query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($ed),$evidence]);$db->commit();}
 out(['id'=>$id]);
}
$b=json_decode(file_get_contents('php://input'),true,64,JSON_THROW_ON_ERROR);$op=$b['op']??'';
if(function_exists('guardNew210'))guardNew210(is_string($op)?$op:'',$u??null);
if(in_array($op,['login','register'],true)){
 // A negative answer is valid. An omitted or coerced answer is not a declaration.
 if($op==='register'&&($b['role']??'customer')==='provider'&&!is_bool($b['hasOwnCar']??null))out(['error'=>'ownCarRequired'],400);
 $email=strtolower(clean($b['email']??'',254));$password=$b['password']??'';
 $bucket=hash('sha256',($_SERVER['REMOTE_ADDR']??'unknown').':'.gmdate('Y-m-d-H').':'.intdiv((int)gmdate('i'),15));
 query('INSERT INTO auth_attempts(bucket,attempts,expires) VALUES(?,1,?) ON DUPLICATE KEY UPDATE attempts=attempts+1',[$bucket,time()+900]);
 if(query('SELECT attempts FROM auth_attempts WHERE bucket=?',[$bucket])->fetchColumn()>20)out(['error'=>'tooManyAttempts'],429);
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)||!is_string($password)||strlen($password)<12||strlen($password)>128)out(['error'=>'authInvalid'],400);
 if($op==='register'){$name=clean($b['name']??'',100);if(!$name)out(['error'=>'invalid'],400);if(query('SELECT id FROM users WHERE email=?',[$email])->fetch())out(['error'=>'authInvalid'],400);requireFeatures();$phone=phoneNumber($b['phone']??'');$proof=$_SESSION['phone_proof']??[];if(($proof['phone']??'')!==$phone||($proof['expires']??0)<time())out(['error'=>'phoneRequired'],403);if(query('SELECT id FROM account_security WHERE phone=?',[$phone])->fetch())out(['error'=>'phoneInUse'],409);$referrer=referralInviteOwner($b['referral_code']??'', $phone, $email);$id=uid();$db->beginTransaction();query('INSERT INTO users VALUES(?,?,?,?,?)',[$id,$email,$name,password_hash($password,PASSWORD_DEFAULT),nowms()]);query('INSERT INTO account_security(id,phone) VALUES(?,?)',[$id,$phone]);recordReferral($referrer,$id,$phone);
$profile=['name'=>$name,'phone'=>$phone,'language'=>in_array($b['language']??'', ['de','en','fr','it','es'],true)?$b['language']:'de','provider'=>($b['role']??'customer')==='provider','available'=>false,'area'=>'','address'=>'','city'=>'','services'=>[],'days'=>[1,2,3,4,5],'bio'=>'','notifications'=>true];
if($profile['provider'])$profile['hasOwnCar']=$b['hasOwnCar'];
query('INSERT INTO profiles(id,data,updated) VALUES(?,?,?)',[$id,json_encode($profile),nowms()]);$db->commit();unset($_SESSION['phone_proof']);sendAccessLink(['id'=>$id],'verify');}
 else {$found=query('SELECT * FROM users WHERE email=?',[$email])->fetch();if(!$found||!password_verify($password,$found['password']))out(['error'=>'authInvalid'],400);$id=$found['id'];if(isBlocked($id))out(['error'=>'forbidden'],403);}
 session_regenerate_id(true);$_SESSION['user']=$id;$_SESSION['session_version']=(int)security($id)['session_version'];$_SESSION['csrf']=bin2hex(random_bytes(32));out(['ok'=>true]);
}
if(!$u)out(['error'=>'signIn'],401);
// The browser requests a check; only Stripe's server response can confirm payment.
if($op==='confirmCheckout'){
 $id=clean($b['id']??'',32);
 $owned=query('SELECT * FROM bookings WHERE id=? AND customer=?',[$id,$u['id']])->fetch();
 if(!$owned)out(['error'=>'forbidden'],403);
 throttle('confirm-checkout:'.$u['id'],20,60);
 require_once __DIR__.'/pending-payments.php';
 $payment=query('SELECT * FROM payments WHERE booking=?',[$id])->fetch();
 if($payment&&($payment['method']??'')!=='package'){
  recoverPendingBookingPayment($payment);
  if(($payment['status']??'')==='paid')dispatchPaidBooking($id);
 }
 out(['ok'=>true]);
}
if($op==='logout'){$_SESSION=[];session_destroy();out(['ok'=>true]);}
if(in_array($op,['approvePartner','resolveTicket'],true))out(['error'=>'forbidden'],403);
if($op==='birthday210'){
 throttle('birthday:'.$u['id'],15,3600);
 if(!is_string($b['value']??null))out(['error'=>'invalid'],400);
 marketingBirthday210($u['id'],$b['value']);out(['ok'=>true]);
}
if($op==='profile'){
 $p=$b['profile'];$name=clean($p['name']??'',100);$area=clean($p['area']??'',4);if(!$name||!preg_match('/^\d{4}$/',$area))out(['error'=>'invalid'],400);
 if(!empty($p['provider'])&&!is_bool($p['hasOwnCar']??null))out(['error'=>'ownCarRequired'],400);
 $db->beginTransaction();$old=query('SELECT data FROM profiles WHERE id=? FOR UPDATE',[$u['id']])->fetchColumn();$old=$old?json_decode($old,true):[];$p=['driver_license'=>$old['driver_license']??null,'avatar'=>$old['avatar']??null,'name'=>$name,'phone'=>verifiedPhone($u['id']),'address'=>clean($p['address']??'',300),'city'=>clean($p['city']??'',100),'area'=>$area,'language'=>in_array($p['language']??'',['de','en','it','fr','es'],true)?$p['language']:'de','provider'=>!empty($p['provider']),'available'=>!empty($p['available']),'services'=>array_values(array_intersect($services,$p['services']??[])),'days'=>array_values(array_filter($p['days']??[],fn($v)=>is_int($v)&&$v>=0&&$v<=6)),'bio'=>clean($p['bio']??''),'notifications'=>!empty($p['notifications'])];
 // Deliberately omit this private field for customer-only profiles, including deactivation.
 if($p['provider'])$p['hasOwnCar']=$b['profile']['hasOwnCar'];
 if(!empty($old['provider'])&&empty($p['provider'])){
  // An incomplete deployment must not leave certificates behind after closure.
  if(!function_exists('certForget232')){$db->rollBack();out(['error'=>'migrationRequired'],503);}
  recordForget227($u['id']);
  permitForget229($u['id']);
  ahvForget231($u['id']);
  certForget232($u['id']);
 }
 // Reminders use the currently verified number only. Changing it invalidates the previous consent.
 $target210=hash('sha256',$p['phone']);
 $prior210=($old['sms_reminders']??false)===true&&hash_equals($old['sms_recipient']??'',$target210);
 $request210=$b['profile']['sms_reminders']??null;
 $p['sms_reminders']=$p['notifications']&&($request210===null?$prior210:($request210===true&&($prior210||!empty(rules210('communications')['sms']))));
 if($p['sms_reminders']){
  $p['sms_recipient']=$target210;
  $p['sms_consent_at']=$prior210?($old['sms_consent_at']??nowms()):nowms();
 }
 query('UPDATE users SET name=? WHERE id=?',[$name,$u['id']]);
 query('INSERT INTO profiles(id,data,updated) VALUES(?,?,?) ON DUPLICATE KEY UPDATE data=VALUES(data),updated=VALUES(updated)',[$u['id'],json_encode($p),nowms()]);
 $db->commit();out(['ok'=>true]);
}
if($op==='seen'){query('UPDATE notifications SET seen=1 WHERE owner=?',[$u['id']]);out(['ok'=>true]);}
if($op==='coverageWait'){
 $service=clean($b['service']??'',32);$area=clean($b['postcode']??'',4);$coverage=routing210('coverage',$service);
 if(empty($coverage['waitlist'])||!in_array($service,$services,true)||!preg_match('/^[1-9]\d{3}$/D',$area)||zone210($coverage,$area)!==null)out(['error'=>'invalid'],400);
 throttle('coverage-wait:'.$u['id'],10,3600);$key=$service.'-'.$area;
 $db->beginTransaction();query('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']])->fetch();
 if(!query("SELECT id FROM tickets WHERE owner=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.waitlist'))=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.status'))='open' LIMIT 1",[$u['id'],$key])->fetchColumn())
  query('INSERT INTO tickets VALUES(?,?,?,?)',[uid(),$u['id'],json_encode(['contact'=>null,'text'=>'FavoraGo · '.$service.' · '.$area.' · '.clean($b['text']??'',250),'kind'=>'ticket','waitlist'=>$key,'status'=>'open','booking'=>'']),nowms()]);
 $db->commit();out(['ok'=>true]);
}
if(in_array($op,['ticket','business','deleteAccount'],true)){
 $contact=null;if($op==='business'){try{$contact=businessContact($b['contact']??null);}catch(InvalidArgumentException $e){out(['error'=>$e->getMessage()],400);}}
 if(!clean($b['text']??''))out(['error'=>'invalid'],400);$ref=clean($b['booking']??'',32);$db->beginTransaction();
 if($ref){$issueBooking=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$ref])->fetch();if(!$issueBooking||!in_array($u['id'],[$issueBooking['customer'],$issueBooking['provider']],true)){$db->rollBack();out(['error'=>'forbidden'],403);}$issueData=json_decode($issueBooking['data'],true);$issueData['completion_hold']=true;query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($issueData),$ref]);}
 $id=uid();query('INSERT INTO tickets VALUES(?,?,?,?)',[$id,$u['id'],json_encode(['contact'=>$contact,'text'=>clean($b['text']),'kind'=>$op,'status'=>'open','booking'=>$ref]),nowms()]);$db->commit();out(['ok'=>true,'id'=>$id]);
}
if(in_array($op,['couponApply','couponRemove'],true)){applyBookingCoupon($u,$b);}
if($op==='create'){
 verifiedPhone($u['id']);
 $d=$b['details']??null;$service=$b['service']??null;$key=clean($b['requestKey']??'',80);
 if(!is_array($d)||!is_string($service)||!in_array($service,$services,true)||in_array($service,$cfg['disabled_services']??[],true)||!$key)out(['error'=>'invalid'],400);
 if(($d['cancellation_accepted']??false)!==true)out(['error'=>'cancelPolicyRequired'],400);
 $prior=query('SELECT id FROM bookings WHERE request_key=? AND customer=?',[$key,$u['id']])->fetch();if($prior)out(['id'=>$prior['id']]);
 if(isset($b['rulesVersion'])&&$b['rulesVersion']!==($GLOBALS['fg210']['version']??0))out(['error'=>'conflict'],409);
 $cancelPolicy210=policy210Terms($service);
 if(!policy210Matches($d,$cancelPolicy210))out(['error'=>'conflict'],409);
 $taskCatalog=query('SELECT data,version,active FROM service_catalog WHERE id=?',[$service])->fetch();
 if(!$taskCatalog||!$taskCatalog['active'])out(['error'=>'invalid'],400);
 if(!is_int($d['task_version']??null)||$d['task_version']!==(int)$taskCatalog['version'])out(['error'=>'conflict'],409);
 $taskData=json_decode($taskCatalog['data'],true);$taskLanguage=in_array($d['language']??'', ['de','en','es','fr','it'],true)?$d['language']:'de';
 try{$taskResult=estimateTaskSelection($taskData['task_plan']??defaultTaskPlan($service),$d['task_picks']??null,$taskLanguage,$service);}catch(InvalidArgumentException $e){out(['error'=>$e->getMessage()],400);}
 $catalogRules=function_exists('rules210')?rules210('catalog',$service):[];
 try{$catalogAnswers=catalog210Snapshot($catalogRules,$taskResult['tasks'],$d,$taskLanguage);}
 catch(InvalidArgumentException $e){out(['error'=>$e->getMessage()],$e->getMessage()==='conflict'?409:400);}
 try{$frequency=cleaningFrequency($service,$d['cleaning_frequency']??'once',$taskLanguage);}catch(InvalidArgumentException $e){out(['error'=>'invalid'],400);}
 if(!bookingFrequencyEnabled($service,$frequency['value']??'once'))out(['error'=>'frequencyUnavailable'],409);
 try{$homeContext=homeServiceContext($service,$d['home_context']??null,$taskResult['tasks'],$taskLanguage,true);}catch(InvalidArgumentException $e){out(['error'=>$e->getMessage()],400);}
 $cfg['service_supply_settings'][$service]=serviceSupplySettings($service,$taskData);
 if($service==='carwash'&&array_intersect(['wash_settings','wash_location','service_requirements','driving','pickup_fee_cents'],array_keys($d)))out(['error'=>'serviceRequirementsRequired'],400);
 // The client chooses tasks, never the policy or the provider's approval status.
 $motorMode=motorMode(motorPolicy($service,$taskData),$taskResult['tasks']);
 $requirements=serviceRequirements($service,$d['service_answers']??null,$u['id'],nowms(),null,$service==='carwash'?washSettings($taskData):null,$motorMode);
 $offsiteWash=$service==='carwash'&&in_array($requirements['answers']['transport']??'',['pickup','arranged'],true);
 $supplyCents=confirmedSupplyFee($requirements,$d);
 $pickupCents=washPickupFeeCents($requirements);
 // A pre-V222 client must review the new price before it can place a pickup.
 if((isset($requirements['pickup_fee_cents'])||array_key_exists('expected_pickup_cents',$d))
   &&($d['expected_pickup_cents']??null)!==$pickupCents)throw new RuntimeException('conflict');
 $extraText=clean($d['text']??'',2000);foreach($taskResult['tasks'] as $task)if(($task['id']==='other'||($service==='custom'&&in_array($task['id'],['task_01','task_02','task_03','task_08','task_09'],true)))&&!$extraText)out(['error'=>'taskOtherHelp'],400);
 try{$access=$offsiteWash?['method'=>'customer','notes'=>'']:bookingAccess($d['access']??null);$contactPhone=bookingContactPhone($d['phone']??'');}catch(InvalidArgumentException $e){out(['error'=>$e->getMessage()],400);}
 $recurringRequested=supportsRecurringService($service)&&($frequency['value']??'once')!=='once';$quoteRequired=suppliesNeedQuote($requirements)||(float)($taskData['rate']??0)<=0||(!in_array($service,['carwash','moving'],true)&&!$recurringRequested&&!empty($homeContext['equipment_confirmation_required']))||$taskResult['quote'];$hours=$taskResult['hours'];$d['hours']=$hours;
 try{$schedule=bookingSchedule($d);}catch(InvalidArgumentException $e){out(['error'=>'invalidSchedule'],400);}$date=$schedule['date'];$start=$schedule['start'];
 if(!preg_match('/^\d{4}$/',$d['postcode']??'')||!clean($d['address']??'')||!$start||$start<time())out(['error'=>'invalid'],400);
 $d['text']=$taskResult['text'].($frequency?"\n".$frequency['text']:'').($homeContext?"\n".$homeContext['text']:'').($extraText?"\n\n".$extraText:'');
 $photos=array_slice($d['photos']??[],0,4);foreach($photos as $photo)if(!query('SELECT id FROM files WHERE id=? AND owner=?',[$photo,$u['id']])->fetch())out(['error'=>'fileError'],400);
 $preferred=clean($d['preferred_provider']??'',32);
 if($preferred&&!(routing210('partners',$service)['allow_preferred']??true))out(['error'=>'ineligible'],403);
 $routePolicy=snapshot210($service);
 if(isset($d['routing_preview'])&&$d['routing_preview']!=$routePolicy)out(['error'=>'conflict'],409);
 if($preferred&&!query("SELECT id FROM bookings WHERE customer=? AND provider=? AND status='completed' LIMIT 1",[$u['id'],$preferred])->fetch())out(['error'=>'ineligible'],403);
 $db->beginTransaction();query('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']])->fetch();$lockedCatalog=query('SELECT version,active FROM service_catalog WHERE id=? FOR UPDATE',[$service])->fetch();if(!$lockedCatalog||!$lockedCatalog['active']||(int)$lockedCatalog['version']!==(int)$taskCatalog['version']){$db->rollBack();out(['error'=>'conflict'],409);}$offer=null;$end=$schedule['end'];
 if($why=routeCheck210($service,$d['postcode'],$start,$end,$hours,'',true,(bool)$taskResult['quote'])){$db->rollBack();out(['error'=>$why],409);}
 // Assignment starts only after the server confirms payment.
 $id=uid();$status=$quoteRequired?'quote_pending':($recurringRequested?'subscription_pending':($offer?'offered':'pending'));
 if($recurringRequested&&isset($d['subscription_discount_preview'])&&subscriptionDiscountDefinition($d['subscription_discount_preview'])!==subscriptionDiscountSettings())throw new RuntimeException('conflict');
 if(!$recurringRequested&&isset($d['oneoff_discount_preview'])&&subscriptionDiscountDefinition($d['oneoff_discount_preview'])!==oneOffDiscountSettings())throw new RuntimeException('conflict');
 $details=['service_requirements'=>$requirements,'oneoff_discount'=>!$recurringRequested?oneOffDiscountSettings():['enabled'=>false,'percent'=>0],'subscription_discount'=>$recurringRequested?subscriptionDiscountSettings():['enabled'=>false,'percent'=>0],'submission_draft'=>!$quoteRequired,'dispatch_after_payment'=>true,'cancellation_policy'=>cancellationPolicy($u['id'],nowms(),$taskLanguage,$service),'completion_photo_consent'=>completionPhotoConsent($d['allow_completion_photos']??false,$u['id'],nowms()),'access'=>$access,'home_context'=>$homeContext,'cleaning_frequency'=>$frequency['value']??null,'frequency_preference_only'=>!$recurringRequested,'recurring_requested'=>$recurringRequested,'task_selection'=>$taskResult['tasks'],'task_preparation'=>$taskResult['preparation'],'task_minutes'=>$taskResult['minutes'],'task_version'=>(int)$taskCatalog['version'],'price_review_required'=>$quoteRequired,'duration_pending'=>$taskResult['quote'],'extra_description'=>$extraText,'time_window'=>$schedule['window'],'routing'=>$routePolicy,'auto_confirm_hours'=>$routePolicy['confirm_hours'],'payment_policy'=>'prepaid','preferred_provider'=>$preferred,'commission_percent'=>$cfg['commission_percent']??null,'address'=>clean($d['address'],300),'city'=>clean($d['city']??'',100),'text'=>clean($d['text'],20000),'phone'=>$contactPhone,'hours'=>$hours,'photos'=>$photos,'estimate'=>$quoteRequired?null:((int)round((float)$taskData['rate']*100)*$hours+$supplyCents+$pickupCents)/100,'payment'=>$ready?'unpaid':'unconfigured','review'=>null,'extra'=>null];
 if($catalogAnswers)$details['catalog_answers']=$catalogAnswers;
 if(function_exists('rules210')||$pickupCents>0){
  $details['commission_percent']=priceCommission210($service,$cfg['commission_percent']??null);
  if(!$quoteRequired)priceApply210($details,$d,$service,$start,priceCent210($taskData['rate']),$supplyCents,$recurringRequested,$pickupCents);
 }
 if(!$quoteRequired)$details=applyOneOffDiscount($details);
 if(!$quoteRequired&&!$recurringRequested&&!empty($d['campaign_preview']))$details=reserveMarketing210($details,$d,$u['id'],$id);
 query('INSERT INTO bookings(id,customer,offered,expires,service,postcode,date,start_at,end_at,status,data,created,request_key) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$id,$u['id'],$offer,$offer?nowms()+offerTime210($service):null,$service,$d['postcode'],$date,$start,$end,$status,json_encode($details),nowms(),$key]);if($quoteRequired)notice($u['id'],$id,$status);$db->commit();out(['id'=>$id]);
}
if(in_array($op,['start','complete'],true)&&isset($b['work_pin']))throttle('work-pin:'.$u['id'],10,600);
// Serialise all operations on a provider before taking a booking lock.
$db->beginTransaction();if($op==='photoConsent')query('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']])->fetch();
$lockedProfile=null;
if(in_array($op,['accept','approveSubstitute','onway','start','complete'],true))
 $lockedProfile=query('SELECT * FROM profiles WHERE id=? FOR UPDATE',[$op==='approveSubstitute'?clean($b['provider']??'',32):$u['id']])->fetch();
$row=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$b['id']??''])->fetch();if(!$row){$db->rollBack();out(['error'=>'notFound'],404);}
$d=json_decode($row['data'],true);$customer=$row['customer']===$u['id'];$provider=$row['provider']===$u['id'];
if(in_array($op,['accept','approveSubstitute','onway','start'],true))lockMotorPolicy($row['service']);
if($provider&&in_array($op,['onway','start'],true)&&($d['service_requirements']['answers']['transport']??'')==='pickup'&&serviceReturnReady($row)){
 $db->rollBack();out(['error'=>'conflict'],409);
}
if($provider&&in_array($op,['onway','start'],true)&&!serviceProviderEligible($lockedProfile?:[],$row,true)){
 $db->rollBack();out(['error'=>'driverLicenseRequired'],403);
}
if($provider&&in_array($op,['onway','start'],true)&&!washLocationReady($row)){
 $db->rollBack();out(['error'=>'washLocationRequired'],409);
}
if($provider&&in_array($op,['start','complete'],true)&&phase210($row)===$op){
 $pin=$b['work_pin']??'';
 if(!is_string($pin)||!preg_match('/^\d{6}$/D',$pin)||!hash_equals(pin210($row,$op,vehiclePinKey()),$pin)){$db->rollBack();out(['error'=>'pinMismatch210'],409);}
}
if($provider&&$op==='start'&&!empty($d['routing']['before'])&&completionPhotosAllowed($d)){
 $photo=$d['service_checks']['photos']['before']??[];
 if(($photo['provider']??'')!==$row['provider']||!preg_match('/^[a-f0-9]{32}$/D',$photo['id']??'')||!is_file(dirname($configPath).'/uploads/'.$photo['id'])){$db->rollBack();out(['error'=>'beforeMissing210'],409);}
}
if($op==='photoConsent'){
 if(!$customer||!in_array($row['status'],['pending','offered','confirmed','quote_pending','quote_sent','subscription_pending'],true)||!empty($d['recurring_invoice'])){$db->rollBack();out(['error'=>'forbidden'],403);}
 if(workflowsReady()&&query("SELECT id FROM recurring_enrollments WHERE owner=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.plan.source_booking'))=? AND status NOT IN ('expired','incomplete_expired','canceled') LIMIT 1",[$u['id'],$row['id']])->fetch()){$db->rollBack();out(['error'=>'conflict'],409);}
 $d['completion_photo_consent']=completionPhotoConsent($b['accepted']??false,$u['id'],nowms());
 query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$row['id']]);$db->commit();out(['ok'=>true]);
}
if($op==='evidenceRemove'){
 if(!$provider||$row['status']!=='active'){$db->rollBack();out(['error'=>'forbidden'],403);}
 $photo=clean($b['photo']??'',32);$d['completion_photos']=array_values(array_filter($d['completion_photos']??[],fn($p)=>$p['id']!==$photo));
 query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$row['id']]);$db->commit();out(['ok'=>true]);
}
if($op==='taskProgress'){
 try{$updated=updateTaskProgress($row,$u['id'],$b,nowms());}catch(RuntimeException $e){$db->rollBack();out(['error'=>$e->getMessage()],$e->getMessage()==='forbidden'?403:409);}
 query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($updated),$row['id']]);$db->commit();out(['ok'=>true]);
}
if($op==='approveSubstitute'){
 $target=clean($b['provider']??'',32);
 if(!$customer||!bookingDispatchAllowed($row)||$row['status']!=='pending'||empty($d['preferred_provider'])||(int)$row['version']!==($b['version']??-1)||$row['start_at']<=time()){$db->rollBack();out(['error'=>'conflict'],409);}
 $p=$lockedProfile;$candidate=withoutPreferredProvider($row);
 if(!$p||$target===$u['id']||!eligible($p,$candidate)||providerScheduleConflicts($target,(int)$row['start_at'],(int)$row['end_at']+travelBuffer210(),$row['id'])){$db->rollBack();out(['error'=>'taken'],409);}
 $d['substitute_consent']=['provider'=>$target,'customer'=>$u['id'],'date'=>$row['date'],'accepted_at'=>nowms()];
 query("UPDATE bookings SET data=?,status='offered',offered=?,expires=?,version=version+1 WHERE id=?",[json_encode($d),$target,nowms()+offerTime210($row['service']),$row['id']]);notice($target,$row['id'],'offered');notice($u['id'],$row['id'],'offered');$db->commit();out(['ok'=>true]);
}
if(in_array($op,['accept','start','onway'],true)&&!empty(financial($row['id'])['risk_hold'])){$db->rollBack();out(['error'=>'paymentReview'],409);}
if(in_array($op,['onway','start','complete','confirm'],true)&&!bookingFundsReady($row)){$db->rollBack();out(['error'=>'prepaymentRequired'],409);}
if($op==='accept'){
 if(!bookingDispatchAllowed($row)){$db->rollBack();out(['error'=>'prepaymentRequired'],409);}
 verifiedPhone($u['id']);
 $p=$lockedProfile;
 if(!$customer&&!serviceProviderEligible($p?:[],$row)){
  $db->rollBack();out(['error'=>'driverLicenseRequired'],403);
 }
 if(!$p||!eligible($p,$row)||$customer||$row['start_at']<=time()){ $db->rollBack();out(['error'=>'ineligible'],403);}
 $conflict=providerScheduleConflicts($u['id'],(int)$row['start_at'],(int)$row['end_at']+travelBuffer210(),$row['id']);
 if($conflict||!($row['status']==='pending'||($row['status']==='offered'&&$row['offered']===$u['id']&&$row['expires']>nowms()))){$db->rollBack();out(['error'=>'taken'],409);}
 // Remember a stricter catalogue rule applied to a previously created booking.
 if(motorRequired($row['service'],$d)&&empty($d['service_requirements']['motor_required'])&&empty($d['motor_required'])){
  query("UPDATE bookings SET data=JSON_SET(data,'$.motor_required',1) WHERE id=?",[$row['id']]);
 }
 query("UPDATE bookings SET provider=?,offered=NULL,expires=NULL,status='confirmed',version=version+1 WHERE id=?",[$u['id'],$row['id']]);notice($row['customer'],$row['id'],'confirmed');$db->commit();out(['ok'=>true]);
}
if($op==='decline'&&$row['status']==='offered'&&$row['offered']===$u['id']){query("UPDATE bookings SET data=JSON_REMOVE(data,'$.substitute_consent'),offered=NULL,expires=NULL,status='pending',version=version+1 WHERE id=?",[$row['id']]);notice($row['customer'],$row['id'],'pending');$db->commit();out(['ok'=>true]);}
if(!$customer&&!$provider){$db->rollBack();out(['error'=>'forbidden'],403);}
if(in_array($op,['cancel','reschedule','release'],true)&&serviceVehicleInCustody($row)){
 $db->rollBack();out(['error'=>'vehicleInCustody'],409);
}
if(!empty($d['recurring_requested'])&&in_array($op,['cancel','reschedule','extra'],true)&&recurringSourceLocked($row['id'])){$db->rollBack();out(['error'=>'recurringOfferRequired'],409);}
if($op==='reschedule'&&$customer&&!policy210ChangeAvailable($d)){$db->rollBack();out(['error'=>'conflict'],409);}
if($op==='reschedule'&&$customer&&hasCancellationPolicy($d)&&cancellationQuote($row,null,[],time())['fee_cents']>0){$db->rollBack();out(['error'=>'cancelLateChange'],409);}
if($op==='cancel'&&$customer&&hasCancellationPolicy($d)){
 if($row['status']==='cancelled'&&!empty($d['cancellation'])){$db->commit();out(['ok'=>true]);}
 if(!in_array($row['status'],cancellationStates(),true)){$db->rollBack();out(['error'=>'conflict'],409);}
 $payment=query('SELECT * FROM payments WHERE booking=? FOR UPDATE',[$row['id']])->fetch()?:null;
 $quote=cancellationQuote($row,$payment,financial($row['id']),time());
 if((int)$row['version']!==($b['version']??-1)||$quote['fee_cents']!==($b['expectedFee']??-1)||($b['confirmed']??false)!==true){$db->rollBack();out(['error'=>'cancelChanged'],409);}
 $d=recordCancellation($row,$quote,$u['id'],'',nowms());
 query("UPDATE bookings SET status='cancelled',data=?,offered=NULL,expires=NULL,version=version+1 WHERE id=?",[json_encode($d),$row['id']]);
 notice($row['customer'],$row['id'],'cancelled');if($row['provider'])notice($row['provider'],$row['id'],'cancelled');if($row['offered']&&$row['offered']!==$row['provider'])notice($row['offered'],$row['id'],'cancelled');
 $db->commit();out(['ok'=>true]);
}
if($op==='acceptQuote'){
 if(!empty($d['recurring_requested'])){$db->rollBack();out(['error'=>'recurringOfferRequired'],409);}
 if(!$customer||$row['status']!=='quote_sent'||(!empty($d['quote']['expires_at'])&&$d['quote']['expires_at']<=nowms())||(int)$row['version']!==($b['version']??-1)||$row['start_at']<=time()){$db->rollBack();out(['error'=>'conflict'],409);}
 if($why=routeCheck210($row['service'],$row['postcode'],$row['start_at'],$row['end_at'],$d['hours'],$row['id'],false)){$db->rollBack();out(['error'=>$why],409);}
 $d['estimate']=$d['quote']['amount'];$d=applyOneOffDiscount($d);$d['quote']['accepted']=nowms();query("UPDATE bookings SET status='pending',data=?,version=version+1 WHERE id=?",[json_encode($d),$row['id']]);notice($u['id'],$row['id'],'pending');$db->commit();out(['ok'=>true]);
}
if($op==='checkout'){
 if(giftsReady()&&($gift=query('SELECT * FROM gift_redemptions WHERE booking=?',[$row['id']])->fetch())){if(!$customer)throw new RuntimeException('forbidden');$db->commit();giftSyncBooking($row['id']);$gift=query('SELECT * FROM gift_redemptions WHERE id=?',[$gift['id']])->fetch();out(giftCheckout($gift,$u,true));}
 if(paymentDispatchPolicy($row)&&$row['status']!=='cancelled'&&(int)$row['start_at']<=time()){$db->rollBack();out(['error'=>'invalidSchedule'],409);}
 if(!empty($d['recurring_requested'])){$db->rollBack();out(['error'=>'recurringOfferRequired'],409);}
 $cancellationCharge=$row['status']==='cancelled'&&hasCancellationPolicy($d)&&($d['cancellation']['fee_cents']??0)>0&&empty($d['recurring_invoice']);
 if((($d['payment_policy']??'')==='cash'&&!$cancellationCharge)||!$customer||!$ready||(!in_array($row['status'],['pending','offered','confirmed','completed'],true)&&!$cancellationCharge)||$d['estimate']<=0||in_array($d['payment'],$cancellationCharge?['paid','cash_paid']:['paid','cash_pending','cash_paid'],true)){$db->rollBack();out(['error'=>'paymentUnavailable'],409);}
 $checkoutCents=$cancellationCharge?policy210LateCharge($d):(int)round($d['estimate']*100);
 if($cancellationCharge&&$checkoutCents<=0){$db->rollBack();out(['error'=>'paymentReview'],409);}
 stripePublishableKey();$method='dynamic';
 $payment=query('SELECT * FROM payments WHERE booking=?',[$row['id']])->fetch();
 if($payment&&(!in_array($payment['status'],['creating','pending'],true)||(int)$payment['amount']!==$checkoutCents)){$db->rollBack();out(['error'=>'paymentReview'],409);}
 if(($d['extra']['status']??'')==='pending'){$db->rollBack();out(['error'=>'conflict'],409);}
 if(($b['method']??'')==='existing'&&!$payment){$db->rollBack();out(['error'=>'paymentUnavailable'],409);}
 if($payment&&!empty($payment['session_id'])){$db->commit();out(existingCheckoutResult($payment));}
 $pid=$payment['id']??uid();$amount=$checkoutCents;
 if(!$payment&&$row['status']==='pending'&&isset($d['routing'])&&!empty(routing210('booking',$row['service'])['capacity'])&&($why=routeCheck210($row['service'],$row['postcode'],$row['start_at'],$row['end_at'],$d['hours'],$row['id'],false))){$db->rollBack();out(['error'=>$why],409);}
 if(!$payment)assertReferralReservation($d['promotion']??[],$u['id'],$row['id']);
 if(!$payment)query("INSERT INTO payments(id,booking,amount,status,created,method,language) VALUES(?,?,?,'creating',?,?,?)",[$pid,$row['id'],$amount,nowms(),$method,in_array($b['lang']??'', ['de','en','fr','it','es'],true)?$b['lang']:'auto']);
 // Persist idempotency identity before making an external request, including timeout retries.
 $db->commit();$db->beginTransaction();query('SELECT id FROM bookings WHERE id=? FOR UPDATE',[$row['id']])->fetch();
 $currentBooking=query('SELECT * FROM bookings WHERE id=?',[$row['id']])->fetch();$cd=json_decode($currentBooking['data'],true);if($currentBooking['status']==='cancelled'&&(!hasCancellationPolicy($cd)||policy210LateCharge($cd)!==$amount)){$db->rollBack();out(['error'=>'paymentReview'],409);}
 $payment=query('SELECT * FROM payments WHERE id=? FOR UPDATE',[$pid])->fetch();
 if(!empty($payment['session_id'])){$db->commit();out(existingCheckoutResult($payment));}
 $method=$payment['method'];
 // Keep the transaction lock until the idempotent Checkout session is saved.
 $key='checkout-v3-'.$pid;$oprow=query('SELECT * FROM money_operations WHERE request_key=?',[$key])->fetch();if(!$oprow){$params=checkoutParams($row,$payment,$u);$oprow=freezeOperation($row['id'],'checkout',$key,$amount,$params);}if($oprow['status']==='pending'&&(int)$oprow['created']<nowms()-23*3600000)throw new RuntimeException('reconciliationRequired');$db->commit();if(!empty($d['promotion']))stripeApi('v1/coupons',welcomeCouponParams($d['promotion'],$pid),'POST','welcome-coupon-'.$pid);$s=stripeApi('v1/checkout/sessions',json_decode($oprow['data'],true),'POST',$key);$db->beginTransaction();query('SELECT id FROM bookings WHERE id=? FOR UPDATE',[$row['id']]);
 query("UPDATE payments SET session_id=?,url=?,status=CASE WHEN status IN ('creating','pending') THEN 'pending' ELSE status END WHERE id=?",[$s['id'],$s['url']??null,$pid]);$db->commit();out(embeddedCheckoutResult($s));
}
if($op==='reviewHide'){
 if(!$customer||empty($d['review'])){$db->rollBack();out(['error'=>'forbidden'],403);}
 $d['review']['public']=false;
 query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$row['id']]);$db->commit();out(['ok'=>true]);
}
if($op==='message'){if(!clean($b['text']??'')||!$row['provider']){$db->rollBack();out(['error'=>'invalid'],400);}query('INSERT INTO messages VALUES(?,?,?,?,?)',[uid(),$row['id'],$u['id'],clean($b['text']),nowms()]);notice($customer?$row['provider']:$row['customer'],$row['id'],'message');$db->commit();out(['ok'=>true]);}
$next=$row['status'];$assigned=$row['provider'];$offered=$row['offered'];$date=$row['date'];$start=$row['start_at'];$end=$row['end_at'];
if($op==='cancel'&&$customer&&(!empty($d['recurring_invoice'])||bookingPaymentLocked($row['id']))){$db->rollBack();out(['error'=>'paymentReview'],409);}
if($op==='cancel'&&$customer&&in_array($next,['pending','offered','confirmed','quote_pending','quote_sent','subscription_pending'],true)){$next='cancelled';$offered=null;}
elseif($op==='reschedule'&&$customer&&in_array($next,['pending','offered','confirmed'],true)){$d['customer_date_changes']=(int)($d['customer_date_changes']??0)+1;$date=clean($b['date']??'',32);$start=strtotime($date);if(!$start||$start<time()){$db->rollBack();out(['error'=>'invalid'],400);}$end=$start+$d['hours']*3600;if($why=routeCheck210($row['service'],$row['postcode'],$start,$end,$d['hours'],$row['id'])){$db->rollBack();out(['error'=>$why],409);}if(!empty($d['pricing_time210'])&&priceNeedsNewBooking210($d,$start)){$db->rollBack();out(['error'=>'reprice210'],409);}unset($d['time_window']);$next='pending';$assigned=null;$offered=null;}
elseif($op==='release'&&$provider&&in_array($next,['confirmed','onway'],true)){$next='pending';$assigned=null;$offered=null;}
elseif($op==='onway'&&$provider&&$next==='confirmed')$next='onway';
elseif($op==='start'&&$provider&&in_array($next,['confirmed','onway'],true)){requireServiceStart($row,$lockedProfile?:[]);$d=recordWorkTiming($row,'start',time());$next='active';}
elseif($op==='complete'&&$provider&&$next==='active'){if(!serviceReturnReady($row))throw new RuntimeException('serviceReturnRequired');$d=recordWorkTiming($row,'complete',time());$next='completion';$d=reportedCompletion($d,nowms());}
elseif($op==='confirm'&&$customer&&$next==='completion'){if(!empty($d['completion_hold'])||bookingHasOpenIssue($row['id'])){$db->rollBack();out(['error'=>'paymentReview'],409);}$next='completed';$d['confirmed_at']=nowms();$d['confirmation_method']='customer';}
elseif($op==='review'&&$customer&&$next==='completed'&&empty($d['review'])){if(!is_int($b['rating'])||$b['rating']<1||$b['rating']>5){$db->rollBack();out(['error'=>'invalid'],400);}$reviewRules=rules210('reviews',$row['service']);
 $low=$b['rating']<=($reviewRules['low_rating']??3);
 if($low&&!empty($reviewRules['require_comment'])&&clean($b['text']??'',2000)===''){$db->rollBack();out(['error'=>'invalid'],400);}
 $d['review']=['attention'=>$low&&!empty($reviewRules['alert_low']),'moderation'=>['status'=>'pending'],'rating'=>$b['rating'],'text'=>clean($b['text']??'',2000),'public'=>($b['public']??false)===true,'public_name'=>($b['public']??false)===true&&($b['publicName']??false)===true,'author_name'=>(($b['public']??false)===true&&($b['publicName']??false)===true)?publicReviewShortName(clean($u['name']??'',150)):'','created'=>nowms()];}
elseif($op==='extra'&&empty($d['promotion'])&&!bookingPaymentLocked($row['id'])&&empty($d['recurring_invoice'])&&$provider&&in_array($next,['confirmed','onway','active'],true)&&($d['extra']['status']??'')!=='pending'){if(!is_numeric($b['amount']??null)||$b['amount']<=0||$b['amount']>10000||!clean($b['text']??'')){$db->rollBack();out(['error'=>'invalid'],400);}$percent=$d['commission_percent']??null;if($percent===null||$percent>=100){$db->rollBack();out(['error'=>'commissionMissing'],409);}$grossExtra=round((float)$b['amount']*100/(100-$percent),2);if($grossExtra>10000){$db->rollBack();out(['error'=>'invalid'],400);}$d['extra']=['text'=>clean($b['text']),'amount'=>$grossExtra,'status'=>'pending'];}
elseif($op==='extraDecision'&&!bookingPaymentLocked($row['id'])&&$customer&&($d['extra']['status']??'')==='pending'&&in_array($next,['confirmed','onway','active','completion'],true)){$d['extra']['status']=!empty($b['accept'])?'accepted':'declined';if(!empty($b['accept']))$d['estimate']+=$d['extra']['amount'];}
else{$db->rollBack();out(['error'=>'conflict'],409);}
$scheduleWarning=false;
if(in_array($op,['start','complete'],true)){
 $runtime=$row;$runtime['data']=json_encode($d);$runtime['status']=$next;
 $interval=providerBusyInterval($runtime,time());
 $collisions=providerScheduleConflicts($u['id'],$interval['start'],$interval['end'],$row['id'],true);
 $d['work_timing']['conflict_count']=count($collisions);$d['work_timing']['checked_at']=time();$scheduleWarning=(bool)$collisions;
}
if($next==='pending'){
 unset($d['substitute_consent']);
 if(!empty($d['service_requirements']['driving'])&&in_array($op,['release','reschedule'],true))unset($d['service_checks']);
}
if($next==='completed'&&($d['extra']['status']??'')==='pending'){$db->rollBack();out(['error'=>'conflict'],409);}
query('UPDATE bookings SET status=?,data=?,provider=?,offered=?,date=?,start_at=?,end_at=?,version=version+1 WHERE id=?',[$next,json_encode($d),$assigned,$offered,$date,$start,$end,$row['id']]);notice($row['customer'],$row['id'],$next);if($row['provider'])notice($row['provider'],$row['id'],$next);$db->commit();
$response=['ok'=>true,'schedule_warning'=>$scheduleWarning];
if(in_array($op,['start','complete'],true))$response['transition']=['id'=>$row['id'],'status'=>$next,'version'=>(int)$row['version']+1];
out($response);
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo operation: '.$e->getMessage());$key=in_array($e->getMessage(),array_merge(couponErrors(),referralErrors(),['conflict','serviceRequirementsRequired','serviceBeforeRequired','servicePickupRequired','serviceReturnRequired','driverLicenseRequired','forbidden','embeddedKeyMissing','legacyCheckoutPending','paymentReview','paymentUnavailable','reconciliationRequired']),true)?$e->getMessage():'serverError';out(['error'=>$key],$key==='serverError'?500:409);}
