<?php
// Shared helpers; loaded only after bootstrap. All secrets stay outside the document root.
require_once __DIR__.'/email-template.php';
require_once __DIR__.'/checkout-compat.php';
require_once __DIR__.'/task-estimate.php';
require_once __DIR__.'/recurring-services.php';
require_once __DIR__.'/service-supplies-core.php';
require_once __DIR__.'/wash-policy.php';
require_once __DIR__.'/motor-policy.php';
function featuresReady():bool {static $r=null;if($r!==null)return $r;try{query('SELECT id FROM account_security LIMIT 1');query('SELECT id FROM service_catalog LIMIT 1');return $r=true;}catch(Throwable $e){return $r=false;}}
function requireFeatures():void {if(!featuresReady())out(['error'=>'migrationRequired'],503);}
function security(string $id):array {return featuresReady()?(query('SELECT * FROM account_security WHERE id=?',[$id])->fetch()?:['phone'=>null,'email_verified'=>0,'session_version'=>0,'closed'=>0]):['phone'=>null,'email_verified'=>0,'session_version'=>0,'closed'=>0];}
function ownerAdmin(array $u):bool {global $cfg;return in_array($u['id'],$cfg['admin_user_ids']??[],true);}
function staffRole(array $u):string {if(ownerAdmin($u))return 'owner';return featuresReady()?(query('SELECT role FROM staff_roles WHERE id=?',[$u['id']])->fetchColumn()?:''):'';}
function allowStaff(array $u,string $area):bool {$r=staffRole($u);return $r==='owner'||in_array($area,staffAreas210($u,$r),true);}
function featureAudit(string $actor,string $action,string $target,array $data=[]):void {query('INSERT INTO admin_audit VALUES(?,?,?,?,?,?)',[uid(),$actor,$action,$target,json_encode($data),nowms()]);}
function throttle(string $scope,int $max,int $seconds):void {$key=hash('sha256',$scope.':'.intdiv(time(),$seconds));query('INSERT INTO auth_attempts VALUES(?,1,?) ON DUPLICATE KEY UPDATE attempts=attempts+1',[$key,time()+$seconds]);if((int)query('SELECT attempts FROM auth_attempts WHERE bucket=?',[$key])->fetchColumn()>$max)out(['error'=>'tooManyAttempts'],429);}
function phoneNumber(mixed $raw):string {$p=preg_replace('/[\s().-]/','',clean($raw,40));if(str_starts_with($p,'00'))$p='+'.substr($p,2);if(preg_match('/^0[1-9][0-9]{8}$/',$p))$p='+41'.substr($p,1);if(!preg_match('/^\+[1-9][0-9]{7,14}$/',$p))out(['error'=>'phoneInvalid'],400);return $p;}
function verifiedPhone(string $id):string {$p=security($id)['phone'];if(!$p)out(['error'=>'phoneRequired'],403);return $p;}
function providerApproved(string $id):bool {return !isBlocked($id)&&(bool)query("SELECT id FROM profiles WHERE id=? AND approved=1 AND JSON_EXTRACT(data,'$.provider')=true",[$id])->fetch();}
function cashEligible(string $id,?string $customer=null):bool {
 global $cfg;if(empty($cfg['cash_enabled'])||!providerApproved($id)||!security($id)['phone'])return false;
 $due=(int)query("SELECT COUNT(*) FROM cash_ledger WHERE provider=? AND (status='review' OR (status<>'paid' AND created<?))",[$id,nowms()-7*86400000])->fetchColumn();if($due)return false;
 if($customer===null)return true;
 if(!$customer||$customer===$id)return false;
 return (int)query("SELECT COUNT(*) FROM bookings WHERE provider=? AND customer=? AND status='completed'",[$id,$customer])->fetchColumn()>=(function_exists('rules210')?(int)(rules210('partners')['cash_jobs']??5):5);
}
function cashBookingSelectable(array $r,array $d):bool {
 return empty($d['dispatch_after_payment'])&&empty($d['promotion'])&&$r['status']==='confirmed'&&!empty($r['provider'])&&empty($d['recurring_invoice'])&&($d['payment_policy']??'')!=='cash'&&in_array($d['payment']??'', ['unpaid','unconfigured'],true)&&($d['estimate']??0)>0&&isset($d['commission_percent'])&&is_numeric($d['commission_percent'])&&$d['commission_percent']>=0&&$d['commission_percent']<=100&&($d['extra']['status']??'')!=='pending'&&!bookingPaymentLocked($r['id'])&&cashEligible($r['provider'],$r['customer']);
}
function cashBookingAuthorized(array $r,array $d):bool {
 $c=$d['cash_agreement']??[];
 return ($d['payment_policy']??'')==='cash'&&empty($d['recurring_invoice'])&&!empty($r['provider'])&&($c['provider']??'')===$r['provider']&&($c['customer']??'')===$r['customer']&&!empty($c['selected_at']);
}

function catalogue(bool $includeInstructions=false):array {
 if(!featuresReady())return [];
 return array_map(function($r)use($includeInstructions){
  $d=json_decode($r['data'],true);
  $d=array_replace(['task_plan'=>defaultTaskPlan($r['id'])],$d);
  $d['frequency_settings']=serviceFrequencySettings($r['id'],$d);
  $d['motor_policy']=motorPolicy($r['id'],$d);
  if($r['id']==='carwash')$d['wash_settings']=washSettings($d);
  else unset($d['wash_settings']);
  $settings=serviceSupplySettings($r['id'],$d);
  $d['supply_settings']=$includeInstructions?$settings:publicSupplySettings($settings);
  return ['id'=>$r['id'],'active'=>(bool)$r['active'],'version'=>(int)$r['version'],'details'=>$d];
 },query('SELECT * FROM service_catalog ORDER BY id')->fetchAll());
}
function seedCatalogue():void {global $cfg;foreach($cfg['rates'] as $id=>$rate)query('INSERT IGNORE INTO service_catalog VALUES(?,?,?,0,?)',[$id,json_encode(['rate'=>$rate,'names'=>[],'descriptions'=>[],'unit'=>'hour','tax_code'=>'','image'=>'']),in_array($id,$cfg['disabled_services']??[],true)?0:1,nowms()]);}
function httpJson(string $url,string $method,array $params,array $headers=[],?array $basic=null,bool $json=false):array {$ch=curl_init();if($method==='GET'&&$params)$url.='?'.http_build_query($params);$headers[]=$json?'Content-Type: application/json':'Content-Type: application/x-www-form-urlencoded';curl_setopt_array($ch,[CURLOPT_URL=>$url,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>25,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);if($method!=='GET')curl_setopt($ch,CURLOPT_POSTFIELDS,$json?json_encode($params):http_build_query($params));if($basic)curl_setopt($ch,CURLOPT_USERPWD,implode(':',$basic));$raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);$d=json_decode($raw?:'{}',true);if(!$raw||$status<200||$status>=300){error_log('FavoraGo external request status '.$status.' code '.($d['error']['code']??$d['code']??'unknown'));if(is_array($d)&&isCheckoutManagedPaymentsRejection($url,$status,$d))throw new CheckoutManagedPaymentsRejected('providerUnavailable');throw new RuntimeException('providerUnavailable');}return $d;}
function stripeApi(string $path,array $params=[],string $method='POST',?string $key=null,?string $account=null):array {
 global $cfg;if(empty($cfg['stripe_secret']))throw new RuntimeException('paymentUnavailable');
 $headers=['Authorization: Bearer '.$cfg['stripe_secret'],'Stripe-Version: '.($cfg['stripe_api_version']??'2026-11-18.endive')];
 if($account)$headers[]='Stripe-Account: '.$account;
 $send=function(array $payload,?string $requestKey)use($path,$method,$headers):array{
  $h=$headers;if($requestKey)$h[]='Idempotency-Key: '.$requestKey;
  return httpJson('https://api.stripe.com/'.$path,$method,$payload,$h,null,str_starts_with($path,'v2/'));
 };
 if($method==='POST'&&$path==='v1/checkout/sessions'&&$key!==null&&str_starts_with($key,'checkout-v3-')&&!array_key_exists('managed_payments',$params))return recoverLegacyCheckoutParams($params,$key,$send);
 return $send($params,$key);
}
function twilioVerify(string $phone,?string $code=null):array {global $cfg;if(function_exists('rules210')&&!empty(rules210('general')['test_mode']))out(['error'=>'smsNotConfigured'],503);$sid=$cfg['twilio_verify_service']??'';if(!preg_match('/^VA[a-fA-F0-9]{32}$/',$sid)||empty($cfg['twilio_sid'])||empty($cfg['twilio_token']))out(['error'=>'smsNotConfigured'],503);$params=['To'=>$phone];if($code!==null)$params['Code']=$code;else $params['Channel']='sms';return httpJson('https://verify.twilio.com/v2/Services/'.$sid.'/'.($code===null?'Verifications':'VerificationCheck'),'POST',$params,[],[$cfg['twilio_sid'],$cfg['twilio_token']]);}
function enqueueMail(string $owner,string $subject,string $body):void {if(featuresReady()&&(!function_exists('rules210')||empty(rules210('general')['test_mode'])))query('INSERT INTO mail_queue(id,owner,payload,created) VALUES(?,?,?,?)',[uid(),$owner,json_encode(['subject'=>$subject,'body'=>$body]),nowms()]);}
function sendAccessLink(array $u,string $purpose):void {global $cfg;$token=bin2hex(random_bytes(32));query('INSERT INTO access_tokens VALUES(?,?,?,?,0)',[hash('sha256',$token),$u['id'],$purpose,time()+1800]);$url=rtrim($cfg['origin'],'/').'/#security?purpose='.$purpose.'&token='.$token;enqueueEventMail($u['id'],'',$purpose,$url);}
function consumeToken(string $raw,string $purpose):array {global $db;$r=query('SELECT * FROM access_tokens WHERE token=? AND purpose=? AND used=0 AND expires>? FOR UPDATE',[hash('sha256',$raw),$purpose,time()])->fetch();if(!$r)throw new RuntimeException('tokenInvalid');query('UPDATE access_tokens SET used=1 WHERE token=?',[$r['token']]);return $r;}
function financial(string $booking):array {$v=query('SELECT data FROM financial_records WHERE booking=?',[$booking])->fetchColumn();return $v?json_decode($v,true):[];}
function saveFinancial(string $booking,array $d):void {query('INSERT INTO financial_records VALUES(?,?,?) ON DUPLICATE KEY UPDATE data=VALUES(data),updated=VALUES(updated)',[$booking,json_encode($d),nowms()]);}
