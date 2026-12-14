<?php
require __DIR__.'/bootstrap.php';
if(is_file(__DIR__.'/service-certifications232.php'))require_once __DIR__.'/service-certifications232.php';
require_once __DIR__.'/finance-core.php';
require_once __DIR__.'/documents-core.php';
require_once __DIR__.'/service-task-delete.php';
startSession();$u=user();requireFeatures();
try {
 if($_SERVER['REQUEST_METHOD']==='GET') {
  $section=clean($_GET['section']??'account',30);
  if(!$u)out(['error'=>'signIn'],401);
  if($section==='account') {
   $a=query('SELECT stripe_id,data FROM provider_accounts WHERE id=?',[$u['id']])->fetch();
   out(['catalogue'=>catalogue(),'manualBankReady'=>manualBankReady(),'manualBank'=>providerBank($u['id']),'habitualProviders'=>query("SELECT DISTINCT u.id,u.name FROM bookings b JOIN users u ON u.id=b.provider WHERE b.customer=? AND b.status='completed'",[$u['id']])->fetchAll(),'recurring'=>recurringAccount($u['id']),'earnings'=>earningsOverview($u['id']),'verification'=>providerChecklist($u['id']),'canClose'=>!isAdmin($u),'security'=>array_merge(security($u['id']),['email'=>$u['email']]),'connect'=>$a?json_decode($a['data'],true):null,'cashEnabled'=>!empty($cfg['cash_enabled']),'cashEligible'=>cashEligible($u['id']),'cash'=>query('SELECT booking,amount,commission,status,created FROM cash_ledger WHERE provider=? ORDER BY created DESC',[$u['id']])->fetchAll(),'transfers'=>query("SELECT m.booking,m.amount,m.status,m.created FROM money_operations m JOIN bookings b ON b.id=m.booking WHERE b.provider=? AND m.kind='transfer' ORDER BY m.created DESC",[$u['id']])->fetchAll(),'subscriptions'=>array_map('unpackRow',query('SELECT * FROM billing_subscriptions WHERE owner=?',[$u['id']])->fetchAll()),'identity'=>query('SELECT status FROM identity_checks WHERE id=?',[$u['id']])->fetchColumn()?:'none','plans'=>array_map(fn($p)=>['id'=>$p['id'],'name'=>$p['name']],$cfg['billing_plans']??[]),'pushKey'=>$cfg['vapid_public_key']??'']);
  }
  if(!isAdmin($u))out(['error'=>'forbidden'],403);
  if($section==='packages'){if(!allowStaff($u,'services'))out(['error'=>'forbidden'],403);requireWorkflows();out(['rows'=>packageCatalogue(true),'recurringRequests'=>array_map('unpackRow',query("SELECT b.*,u.name FROM bookings b JOIN users u ON u.id=b.customer WHERE b.status IN ('quote_pending','subscription_pending') AND JSON_EXTRACT(b.data,'$.recurring_requested')=true ORDER BY b.created DESC LIMIT 100")->fetchAll())]);}
  if($section==='services'){
   if(!allowStaff($u,'services'))out(['error'=>'forbidden'],403);
   $rows=catalogue(true);
   // Emit empty locale maps as JSON objects, just like populated maps.
   foreach($rows as &$service){
    foreach(['names','descriptions'] as $field)$service['details'][$field]=(object)($service['details'][$field]??[]);
   }
   unset($service);
   out(['rows'=>$rows]);
  }
  if($section==='roles'){if(!ownerAdmin($u))out(['error'=>'forbidden'],403);out(['rows'=>query('SELECT r.*,u.name,u.email FROM staff_roles r JOIN users u ON u.id=r.id')->fetchAll()]);}
  if($section==='finance'){if(!allowStaff($u,'finance'))out(['error'=>'forbidden'],403);out(['catalogue'=>catalogue(),'manualBankReady'=>manualBankReady(),'cashDebts'=>query("SELECT provider,SUM(commission) amount FROM cash_ledger WHERE status<>'paid' GROUP BY provider")->fetchAll(),'workflowsReady'=>workflowsReady(),'bankWithdrawalsReady'=>bankWithdrawalsReady(),'bankWithdrawals'=>bankWithdrawalsReady()?bankWithdrawalHistory():[],'withdrawalRequests'=>bankWithdrawalCandidates(),'recurringReview'=>workflowsReady()?query("SELECT c.invoice,c.status,u.name FROM recurring_cycles c JOIN recurring_enrollments e ON e.id=c.enrollment JOIN users u ON u.id=e.owner WHERE c.status='needs_review' ORDER BY c.created DESC LIMIT 200")->fetchAll():[],'rows'=>query('SELECT m.*,u.name FROM money_operations m JOIN bookings b ON b.id=m.booking JOIN users u ON u.id=b.customer ORDER BY m.created DESC LIMIT 200')->fetchAll(),'cash'=>query('SELECT c.*,u.name FROM cash_ledger c JOIN users u ON u.id=c.provider ORDER BY c.created DESC LIMIT 200')->fetchAll(),'records'=>array_map('unpackRow',query('SELECT booking AS id,data,updated FROM financial_records ORDER BY updated DESC LIMIT 200')->fetchAll())]);}
  if($section==='export') {
   $table=clean($_GET['table']??'',20);$map=['bookings'=>'bookings','payments'=>'payments','users'=>'users','providers'=>'providers','tickets'=>'tickets','audit'=>'audit'];if(!isset($map[$table])||!allowStaff($u,'export')||!allowStaff($u,$map[$table]))out(['error'=>'forbidden'],403);
   $sql=match($table){'users'=>'SELECT id,name,email,created FROM users','providers'=>"SELECT u.id,u.name,u.email,p.approved,JSON_REMOVE(p.data,'$.hasOwnCar') AS data FROM users u JOIN profiles p ON p.id=u.id WHERE JSON_EXTRACT(p.data,'$.provider')=true",'audit'=>'SELECT * FROM admin_audit',default=>'SELECT * FROM '.$table};
   featureAudit($u['id'],'export',$table);header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="favorago-'.$table.'.csv"');echo "\xEF\xBB\xBF";$stream=fopen('php://output','w');$s=query($sql);$first=true;while($row=$s->fetch()){if($first){fputcsv($stream,array_keys($row),',','"','');$first=false;}fputcsv($stream,array_map(fn($v)=>preg_match('/^[\s]*[=+@-]/',(string)$v)?"'".$v:(string)$v,$row),',','"','');}exit;
  }
  out(['error'=>'invalid'],400);
 }
 if($_SERVER['REQUEST_METHOD']!=='POST')out(['error'=>'invalid'],405);
 mutationGuard();
 if(isset($_FILES['avatar'])) {
  if(!$u)out(['error'=>'signIn'],401);throttle('avatar:'.$u['id'],10,3600);$f=$_FILES['avatar'];if($f['error']!==UPLOAD_ERR_OK||$f['size']>3*1024*1024||!extension_loaded('gd'))out(['error'=>'fileError'],400);
  $info=@getimagesize($f['tmp_name']);if(!$info||$info[0]>6000||$info[1]>6000||!in_array($info['mime'],['image/jpeg','image/png','image/webp'],true))out(['error'=>'fileError'],400);
  $img=@imagecreatefromstring(file_get_contents($f['tmp_name']));if(!$img)out(['error'=>'fileError'],400);$size=min(imagesx($img),imagesy($img));$thumb=imagecreatetruecolor(400,400);imagecopyresampled($thumb,$img,0,0,(imagesx($img)-$size)/2,(imagesy($img)-$size)/2,400,400,$size,$size);
  $id=uid();$dir=dirname($configPath).'/uploads';if(!is_dir($dir))mkdir($dir,0700,true);if(!imagejpeg($thumb,$dir.'/'.$id,85))throw new RuntimeException('fileError');imagedestroy($img);imagedestroy($thumb);
  $db->beginTransaction();$pr=query('SELECT data FROM profiles WHERE id=? FOR UPDATE',[$u['id']])->fetchColumn();if(!$pr){$db->rollBack();unlink($dir.'/'.$id);out(['error'=>'profileFirst'],409);}$p=json_decode($pr,true);$p['avatar']=$id;query('INSERT INTO files VALUES(?,?,?,?)',[$id,$u['id'],'avatar.jpg','image/jpeg']);query('UPDATE profiles SET data=?,updated=? WHERE id=?',[json_encode($p),nowms(),$u['id']]);$db->commit();out(['ok'=>true,'avatar'=>$id]);
 }
 $b=json_decode(file_get_contents('php://input'),true,64,JSON_THROW_ON_ERROR);$op=$b['op']??'';
if(function_exists('guardNew210'))guardNew210(is_string($op)?$op:'',$u??null);
 if($op==='document'){if(!$u)out(['error'=>'signIn'],401);handleDocumentRequest($u,$b);}
 if(in_array($op,['phoneSend','phoneCheck'],true)) {
  $phone=phoneNumber($b['phone']??'');$ip=$_SERVER['REMOTE_ADDR']??'';throttle($op.':ip:'.$ip,$op==='phoneSend'?10:30,3600);throttle($op.':phone:'.$phone,$op==='phoneSend'?3:8,600);
  if($op==='phoneSend'){throttle('sms-global',(int)($cfg['sms_daily_limit']??100),86400);throttle('smscooldown:'.$phone,1,60);unset($_SESSION['phone_proof']);$r=twilioVerify($phone);$_SESSION['phone_challenge']=['phone'=>$phone,'expires'=>time()+600];out(['ok'=>true]);}
  $c=$_SESSION['phone_challenge']??[];if(($c['phone']??'')!==$phone||($c['expires']??0)<time()||!preg_match('/^\d{4,10}$/',$b['code']??''))out(['error'=>'codeInvalid'],400);
  $r=twilioVerify($phone,$b['code']);if(($r['status']??'')!=='approved')out(['error'=>'codeInvalid'],400);
  if($u){$found=query('SELECT id FROM account_security WHERE phone=? AND id<>?',[$phone,$u['id']])->fetch();if($found)out(['error'=>'phoneInUse'],409);query('INSERT INTO account_security(id,phone) VALUES(?,?) ON DUPLICATE KEY UPDATE phone=VALUES(phone)',[$u['id'],$phone]);}
  $_SESSION['phone_proof']=['phone'=>$phone,'expires'=>time()+600];unset($_SESSION['phone_challenge']);out(['ok'=>true]);
 }
 if($op==='resetRequest') {$email=strtolower(clean($b['email']??'',254));throttle('reset:'.($_SERVER['REMOTE_ADDR']??''),5,900);if(empty($cfg['smtp_host']))out(['error'=>'emailNotConfigured'],503);$row=query('SELECT id FROM users WHERE email=?',[$email])->fetch();if($row&&!security($row['id'])['closed'])sendAccessLink($row,'reset');out(['ok'=>true]);}
 if(in_array($op,['resetConfirm','verifyEmail'],true)) {
  throttle('token:'.($_SERVER['REMOTE_ADDR']??''),20,900);$password=$b['password']??'';if($op==='resetConfirm'&&(!is_string($password)||strlen($password)<12||strlen($password)>128))out(['error'=>'authInvalid'],400);
  $db->beginTransaction();$token=consumeToken(clean($b['token']??'',100),$op==='resetConfirm'?'reset':'verify');if(security($token['owner'])['closed'])throw new RuntimeException('tokenInvalid');
  query('INSERT IGNORE INTO account_security(id) VALUES(?)',[$token['owner']]);
  if($op==='resetConfirm'){query('UPDATE users SET password=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$token['owner']]);query('UPDATE account_security SET session_version=session_version+1 WHERE id=?',[$token['owner']]);query("UPDATE access_tokens SET used=1 WHERE owner=? AND purpose='reset'",[$token['owner']]);}else {
   query('UPDATE account_security SET email_verified=1 WHERE id=?',[$token['owner']]);
   if(function_exists('rules210')&&!empty(rules210('communications')['welcome'])){
    require_once __DIR__.'/communications210.php';
    welcomeCommunication210($token['owner']);
   }
  }
  $db->commit();out(['ok'=>true]);
 }
 if(!$u)out(['error'=>'signIn'],401);
 if(in_array($op,['passwordChange','sessionsRevoke'],true)) {
  throttle('security-change:'.$u['id'],5,900);
  $current=$b['currentPassword']??'';$next=$b['newPassword']??'';
  if(!is_string($current)||strlen($current)>128)out(['error'=>'authInvalid'],400);
  if($op==='passwordChange'&&(!is_string($next)||strlen($next)<12||strlen($next)>128||$next!==($b['confirmPassword']??null)))out(['error'=>'passwordMismatch'],400);
  $db->beginTransaction();
  $row=query('SELECT password FROM users WHERE id=? FOR UPDATE',[$u['id']])->fetch();
  if(!$row||!password_verify($current,$row['password']))throw new RuntimeException('authInvalid');
  query('INSERT IGNORE INTO account_security(id) VALUES(?)',[$u['id']]);
  if($op==='passwordChange'){
   query('UPDATE users SET password=? WHERE id=?',[password_hash($next,PASSWORD_DEFAULT),$u['id']]);
   query("UPDATE access_tokens SET used=1 WHERE owner=? AND purpose='reset'",[$u['id']]);
  }
  query('UPDATE account_security SET session_version=session_version+1 WHERE id=?',[$u['id']]);
  $version=(int)query('SELECT session_version FROM account_security WHERE id=?',[$u['id']])->fetchColumn();
  featureAudit($u['id'],$op,$u['id']);$db->commit();
  session_regenerate_id(true);$_SESSION['session_version']=$version;
  out(['ok'=>true]);
 }
 if($op==='emailSend'){if(security($u['id'])['email_verified'])out(['ok'=>true]);if(empty($cfg['smtp_host']))out(['error'=>'emailNotConfigured'],503);throttle('verify:'.$u['id'],3,3600);sendAccessLink($u,'verify');out(['ok'=>true]);}
 if($op==='pushSubscribe') {$d=$b['subscription']??[];$endpoint=$d['endpoint']??'';$host=parse_url($endpoint,PHP_URL_HOST);if(parse_url($endpoint,PHP_URL_SCHEME)!=='https'||!in_array($host,['fcm.googleapis.com','updates.push.services.mozilla.com','web.push.apple.com'],true)||!preg_match('/^[A-Za-z0-9_-]{20,200}$/',$d['keys']['p256dh']??'')||!preg_match('/^[A-Za-z0-9_-]{10,100}$/',$d['keys']['auth']??''))out(['error'=>'invalid'],400);query('INSERT INTO push_devices VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE owner=VALUES(owner),data=VALUES(data)',[hash('sha256',$endpoint),$u['id'],json_encode($d),nowms()]);out(['ok'=>true]);}
 if($op==='pushRemove'){query('DELETE FROM push_devices WHERE owner=?',[$u['id']]);out(['ok'=>true]);}
 if($op==='serviceTasksDelete') {
  if(!allowStaff($u,'services'))out(['error'=>'forbidden'],403);
  $id=clean($b['id']??'',40);$db->beginTransaction();
  $old=query('SELECT * FROM service_catalog WHERE id=? FOR UPDATE',[$id])->fetch();
  if(!$old||(int)$old['version']!==(int)($b['version']??-1))throw new RuntimeException('conflict');
  $before=json_decode($old['data'],true);$after=removeServiceTasks($before,$b['taskIds']??null,$id);
  if(isset($before['motor_policy']))$after['motor_policy']=motorPolicyForSave($id,[],$before,$after['task_plan']);
  query('UPDATE service_catalog SET data=?,version=version+1,updated=? WHERE id=?',[json_encode($after),nowms(),$id]);
  featureAudit($u['id'],'serviceTasksDelete',$id,['taskIds'=>$b['taskIds'],'before'=>$before,'after'=>$after]);
  $db->commit();out(['ok'=>true]);
 }
 if($op==='serviceSave') {
  if(!allowStaff($u,'services'))out(['error'=>'forbidden'],403);$id=clean($b['id']??'',40);$d=$b['details']??[];
  if(!preg_match('/^[a-z][a-z0-9_-]{1,39}$/',$id)||!is_array($d))out(['error'=>'invalid'],400);
  $onlySupplies=($b['suppliesOnly']??false)===true;
  $onlyWash=($b['washOnly']??false)===true;
  if(array_key_exists('motorOnly',$b)&&!is_bool($b['motorOnly']))out(['error'=>'invalid'],400);
  $onlyMotor=$b['motorOnly']??false;
  $partial=$onlyWash||$onlySupplies||$onlyMotor;
  if($id!=='carwash'&&($onlyWash||array_key_exists('wash_settings',$d)))out(['error'=>'invalid'],400);
  if($partial){
   if($onlyMotor&&!isset($d['motor_policy']))out(['error'=>'invalid'],400);
   if(($onlySupplies&&!isset($d['supply_settings']))||($onlyWash&&!isset($d['wash_settings'])))out(['error'=>'invalid'],400);
  }else{
   if(!is_numeric($d['rate']??null)||!is_finite((float)$d['rate'])||$d['rate']<0||$d['rate']>10000||($id!=='custom'&&$d['rate']==0))out(['error'=>'invalid'],400);
   $data=['rate'=>$id==='custom'?0:round((float)$d['rate'],2),'unit'=>'hour','names'=>[],'descriptions'=>[],'tax_code'=>clean($d['tax_code']??'',40)];
   foreach(['de','en','fr','it','es'] as $l){$name=clean($d['names'][$l]??'',100);if(!$name)out(['error'=>'translationsRequired'],400);$data['names'][$l]=$name;$data['descriptions'][$l]=clean($d['descriptions'][$l]??'',1000);}
   if(array_key_exists('frequency_settings',$d))$data['frequency_settings']=normalizeServiceFrequencySettings($d['frequency_settings']);
   if(array_key_exists('task_plan',$d)){try{$data['task_plan']=validateTaskPlan($d['task_plan']);validateUniqueTaskNames($data['task_plan']);}catch(InvalidArgumentException $e){out(['error'=>$e->getMessage()],400);}}
  }
  $db->beginTransaction();
  $old=query('SELECT * FROM service_catalog WHERE id=? FOR UPDATE',[$id])->fetch();
  if($old&&(int)$old['version']!==(int)($b['version']??-1))throw new RuntimeException('conflict');
  if(!$old&&($partial||($b['version']??-1)!==-1))throw new RuntimeException('conflict');
  $previous=$old?json_decode($old['data'],true,512,JSON_THROW_ON_ERROR):[];
  if($partial){
   // Read the other fields from the locked row, including any older task plans.
   $data=$previous;
   $b['active']=(bool)$old['active'];
  }else{
   if(!isset($data['frequency_settings']))$data['frequency_settings']=serviceFrequencySettings($id,$previous);
   if(!isset($data['task_plan']))$data['task_plan']=$previous['task_plan']??defaultTaskPlan($id);
  }
  if($id==='carwash'&&(!$partial||$onlyWash)){
   $data['wash_settings']=washSettings(array_key_exists('wash_settings',$d)?$d:$previous,$previous);
  }
  if(!$partial||$onlyMotor){
   $data['motor_policy']=motorPolicyForSave($id,$d,$previous,$data['task_plan']??defaultTaskPlan($id));
  }
  if(!$partial||$onlySupplies){
   $priorSupplies=serviceSupplySettings($id,$previous);
   $data['supply_settings']=array_key_exists('supply_settings',$d)?normalizeSupplySettings($d['supply_settings'],$priorSupplies):$priorSupplies;
  }
  query('INSERT INTO service_catalog VALUES(?,?,?,0,?) ON DUPLICATE KEY UPDATE data=VALUES(data),active=VALUES(active),version=version+1,updated=VALUES(updated)',[$id,json_encode($data),(int)!empty($b['active']),nowms()]);featureAudit($u['id'],'serviceSave',$id,['before'=>$old?$previous:null,'after'=>$data,'active'=>!empty($b['active'])]);$db->commit();out(['ok'=>true]);
 }
 if($op==='roleSave') {if(!ownerAdmin($u))out(['error'=>'forbidden'],403);$id=clean($b['id']??'',32);$role=$b['role']??'';if(!in_array($role,['support','operations','finance',''],true)||!query('SELECT id FROM users WHERE id=?',[$id])->fetch()||ownerAdmin(['id'=>$id]))out(['error'=>'invalid'],400);$db->beginTransaction();if($role)query('INSERT INTO staff_roles VALUES(?,?,?) ON DUPLICATE KEY UPDATE role=VALUES(role),updated=VALUES(updated)',[$id,$role,nowms()]);else query('DELETE FROM staff_roles WHERE id=?',[$id]);featureAudit($u['id'],'roleSave',$id,['role'=>$role]);$db->commit();out(['ok'=>true]);}
 if($op==='closeAccount') {
  if(isAdmin($u)||($b['confirmation']??'')!=='DELETE')out(['error'=>'forbidden'],403);$row=query('SELECT password FROM users WHERE id=?',[$u['id']])->fetch();if(!password_verify($b['password']??'',$row['password']))out(['error'=>'authInvalid'],403);
  $db->beginTransaction();query('SELECT id FROM profiles WHERE id=? FOR UPDATE',[$u['id']]);$open=query("SELECT id FROM bookings WHERE (customer=? OR provider=? OR offered=?) AND status NOT IN ('completed','cancelled') FOR UPDATE",[$u['id'],$u['id'],$u['id']])->fetch();$debt=query("SELECT booking FROM cash_ledger WHERE provider=? AND status<>'paid'",[$u['id']])->fetch();$unpaid=query("SELECT id FROM bookings WHERE provider=? AND status='completed' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.payment')) NOT IN ('paid','cash_paid')",[$u['id']])->fetch();$owed=query("SELECT b.id FROM bookings b JOIN payments p ON p.booking=b.id LEFT JOIN manual_settlements m ON m.booking=b.id LEFT JOIN financial_records f ON f.booking=b.id WHERE b.provider=? AND p.status='paid' AND m.id IS NULL AND (f.data IS NULL OR JSON_EXTRACT(f.data,'$.transfer_id') IS NULL)",[$u['id']])->fetch();$dispute=query("SELECT b.id FROM bookings b JOIN payments p ON p.booking=b.id WHERE (b.customer=? OR b.provider=?) AND p.status IN ('pending','creating','disputed','partially_refunded')",[$u['id'],$u['id']])->fetch();$recurring=workflowsReady()?query("SELECT id FROM recurring_enrollments WHERE owner=? AND status NOT IN ('canceled','expired','incomplete_expired')",[$u['id']])->fetch():false;if($open||$debt||$unpaid||$owed||$dispute||$recurring)throw new RuntimeException('activeWork');
  // An incomplete deployment must not leave certificates behind after closure.
  if(!function_exists('certForget232')){$db->rollBack();out(['error'=>'migrationRequired'],503);}
  recordForget227($u['id']);
  permitForget229($u['id']);
  ahvForget231($u['id']);
  certForget232($u['id']);
  // Accounting and transaction evidence are retained; account/profile PII is removed.
  query('UPDATE users SET name=?,email=?,password=? WHERE id=?',['Deleted account',$u['id'].'@deleted.invalid',password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT),$u['id']]);query('DELETE FROM profiles WHERE id=?',[$u['id']]);
  require_once __DIR__.'/marketing210.php';
  if(marketingReady210())query('DELETE FROM fg_marketing_profiles WHERE customer=?',[$u['id']]);
  if(manualBankReady())query('DELETE FROM provider_bank_details WHERE provider=?',[$u['id']]);query('DELETE FROM push_devices WHERE owner=?',[$u['id']]);query('DELETE FROM access_tokens WHERE owner=?',[$u['id']]);query('DELETE FROM mail_queue WHERE owner=?',[$u['id']]);query('INSERT INTO account_security(id,closed) VALUES(?,1) ON DUPLICATE KEY UPDATE closed=1,phone=NULL,email_verified=0,session_version=session_version+1',[$u['id']]);featureAudit($u['id'],'closeAccount',$u['id']);$db->commit();$_SESSION=[];session_destroy();out(['ok'=>true]);
 }
 if($op==='packageSchedule')schedulePaidCycle($u,$b);
 if($op==='packageSave')packageSave($u,$b);
 if($op==='automaticMonthlySubscribe')automaticMonthlySubscribe($u,$b);
 if($op==='packageSync')syncMyPackages($u);
 if($op==='packageSubscribe')packageSubscribe($u,$b);
 if($op==='packagePausePreview210'||$op==='packagePauseConfirm210')out(subscriptionPause210($u,$b,$op==='packagePauseConfirm210'));
 if($op==='packageRetentionPreview')out(previewSubscriptionRetention($u,$b));
 if($op==='packageRetentionAccept')out(acceptSubscriptionRetention($u,$b));
 if($op==='packageCancelRenewal')packageCancelRenewal($u,$b);
 if($op==='packageResume')packageResumeEnrollment($u,$b);
 handleFinance($op,$b,$u);
 out(['error'=>'invalid'],400);
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();$key=in_array($e->getMessage(),array_merge(couponErrors(),referralErrors(),['serviceSupplyQuoteRequired','serviceRequirementsRequired','serviceTransferQuoteRequired','frequencyOptionsRequired','frequencyUnavailable','retentionUnavailable','pauseUnavailable210','cancelWaiveFirst','recurringOfferRequired','verificationIncomplete','manualBankSetup','manualBankMigration','manualBankMissing','manualBankInvalid','embeddedKeyMissing','legacyCheckoutPending','paymentReview','cashOffsetsMigration','cashOffsetReview','authInvalid','documentUnavailable','documentPaymentPending','documentInvoicePending','documentSetupRequired','documentTaxReview','bankWithdrawalsMigration','bankWithdrawalActive','packageRefundReview','packagePriceInvalid','packageDateInvalid','packageAlreadyActive','packageCheckoutExpired','packageInvoiceReview','translationsRequired','commissionMissing','profileFirst','workflowsMigration','approvalRequired','noEligibleEarnings','ineligible','invalid','tokenInvalid','conflict','activeWork','providerUnavailable','paymentUnavailable','codeInvalid','reconciliationRequired']),true)?$e->getMessage():'serverError';error_log('FavoraGo features: '.$key);out(['error'=>$key],$key==='conflict'?409:400);}
