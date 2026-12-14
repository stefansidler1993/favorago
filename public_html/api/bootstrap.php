<?php
declare(strict_types=1);
require_once __DIR__.'/provider-schedule.php';
require_once __DIR__.'/provider-record227.php';
require_once __DIR__.'/routing210.php';
require_once __DIR__.'/service-requirements-core.php';
require_once __DIR__.'/supply-settlement.php';
require_once __DIR__.'/pricing210.php';
require_once __DIR__.'/subscription-discount.php';
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function out(array $data,int $status=200): never {http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
$configPath=getenv('FAVORAGO_CONFIG') ?: dirname(__DIR__,2).'/favorago-private/config.php';
if(!is_file($configPath)) out(['error'=>'setupRequired'],503);
$cfg=require $configPath;
require_once __DIR__.'/runtime-config.php';
$cfg=runtimeApply($cfg,$configPath);
$cfg['rates']=array_replace(['moving'=>49.9,'carwash'=>44.9],$cfg['rates']??[]);
try{$db=new PDO('mysql:host='.$cfg['db_host'].';port='.($cfg['db_port']??3306).';dbname='.$cfg['db_name'].';charset=utf8mb4',$cfg['db_user'],$cfg['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);}catch(Throwable $e){error_log('FavoraGo database unavailable');out(['error'=>'serverError'],503);}
function query(string $sql,array $args=[]): PDOStatement {global $db;$s=$db->prepare($sql);$s->execute($args);return $s;}
function uid():string{return bin2hex(random_bytes(16));}
function nowms():int{return (int)round(microtime(true)*1000);}
function clean(mixed $x,int $max=2000):string{return is_string($x)?mb_substr(trim($x),0,$max):'';}
function unpackRow(array $r):array{$r['details']=json_decode($r['data'],true,512,JSON_THROW_ON_ERROR);unset($r['data']);if(isset($r['created']))$r['created']=(int)$r['created'];return $r;}
function notice(string $owner,string $booking,string $kind):void{query('INSERT INTO notifications(id,owner,booking,kind,created) VALUES(?,?,?,?,?)',[uid(),$owner,$booking,$kind,nowms()]);if(featuresReady())enqueueEventMail($owner,$booking,$kind);}
function startSession():void {session_name('favorago_session');session_start(['cookie_secure'=>!(PHP_SAPI==='cli-server'&&getenv('FAVORAGO_LOCAL_HTTP')==='1'),'cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);if(!isset($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));}
function user():?array{if(!isset($_SESSION['user']))return null;$sec=security($_SESSION['user']);if($sec['closed']||(int)($sec['session_version']??0)!==(int)($_SESSION['session_version']??0)){unset($_SESSION['user']);return null;}if(isBlocked($_SESSION['user'])){unset($_SESSION['user']);return null;}return query('SELECT id,email,name FROM users WHERE id=?',[$_SESSION['user']])->fetch()?:null;}
function mutationGuard():void {global $cfg;if(($_SERVER['HTTP_ORIGIN']??'')!==rtrim($cfg['origin'],'/')||!hash_equals($_SESSION['csrf']??'',$_SERVER['HTTP_X_CSRF_TOKEN']??''))out(['error'=>'forbidden'],403);}
function isAdmin(array $u):bool{global $cfg;return staffRole($u)!=='';}
function eligible(array $profile,array $b):bool {global $cfg;$p=json_decode($profile['data'],true);$day=(int)(new DateTimeImmutable($b['date']))->setTimezone(new DateTimeZone('Europe/Zurich'))->format('w');return serviceProviderEligible($profile,$b)&&preferredAllows($profile['id'],$b)&&!isBlocked($profile['id'])&&$p['provider']&&$p['available']&&(!$cfg['require_provider_approval']||$profile['approved'])&&in_array($b['service'],$p['services'],true)&&in_array($day,$p['days'],true)&&profileMatches210($profile,$p,$b);}
function stripe(string $path,array $params=[],?string $key=null):array {global $cfg;$ch=curl_init('https://api.stripe.com/v1/'.$path);$headers=['Authorization: Bearer '.$cfg['stripe_secret']];if($key)$headers[]='Idempotency-Key: '.$key;curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>25,CURLOPT_HTTPHEADER=>$headers,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($params)]);$raw=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);if(!$raw||$code>=300)throw new RuntimeException('Payment provider request failed');return json_decode($raw,true,512,JSON_THROW_ON_ERROR);}

function adminTablesReady():bool{static $ready=null;if($ready!==null)return $ready;try{query('SELECT id FROM admin_settings LIMIT 1');query('SELECT id FROM user_controls LIMIT 1');query('SELECT id FROM admin_audit LIMIT 1');query('SELECT id FROM manual_settlements LIMIT 1');return $ready=true;}catch(Throwable $e){return $ready=false;}}
function isBlocked(string $id):bool{return adminTablesReady()&&(bool)query('SELECT blocked FROM user_controls WHERE id=?',[$id])->fetchColumn();}
if(adminTablesReady()){$settings=query('SELECT data FROM admin_settings WHERE id=1')->fetchColumn();$settings=$settings?json_decode($settings,true):[];foreach(['rates','rates_approved','disabled_services','commission_percent','cash_enabled','subscription_discount','oneoff_discount','recurring_frequencies'] as $key)if(array_key_exists($key,$settings))$cfg[$key]=$settings[$key];}

if(!array_key_exists('commission_percent',$cfg))$cfg['commission_percent']=30;

require_once __DIR__.'/rules210.php';
reload210();
if(!empty(rules210('general')['test_mode'])&&!testKey210($cfg)){
 $cfg['payments_enabled']=false;$cfg['stripe_secret']='';$cfg['stripe_publishable_key']='';$cfg['connect_enabled']=false;
}
require_once __DIR__.'/features-core.php';
if(featuresReady()){seedCatalogue();foreach(catalogue(true) as $s){$cfg['rates'][$s['id']]=$s['details']['rate'];$cfg['service_frequency_settings'][$s['id']]=$s['details']['frequency_settings'];$cfg['service_motor_policy'][$s['id']]=$s['details']['motor_policy'];$cfg['service_supply_settings'][$s['id']]=$s['details']['supply_settings'];if($s['id']==='carwash')$cfg['wash_settings']=$s['details']['wash_settings'];$cfg['service_names'][$s['id']]=$s['details']['names']??[];$cfg['disabled_services']=array_values(array_diff($cfg['disabled_services']??[],[$s['id']]));if(!$s['active'])$cfg['disabled_services'][]=$s['id'];}}

// Consent applies to the named replacement and this specific appointment only.
function preferredAllows(string $provider,array $booking):bool {
 $d=$booking['details']??json_decode($booking['data']??'{}',true);$preferred=$d['preferred_provider']??'';
 if(!$preferred||$preferred===$provider)return true;
 $consent=$d['substitute_consent']??[];
 return ($consent['provider']??'')===$provider&&($consent['date']??'')===($booking['date']??'');
}
function providerChecklist(string $id):array {
 $p=query('SELECT data,approved FROM profiles WHERE id=?',[$id])->fetch();$d=$p?json_decode($p['data'],true):[];$s=security($id);
 $identity=query('SELECT status FROM identity_checks WHERE id=?',[$id])->fetchColumn();
 $bank=query('SELECT data FROM provider_accounts WHERE id=?',[$id])->fetchColumn();$bank=$bank?json_decode($bank,true):[];
 $manualConfigured=false;if(function_exists('providerBank')){try{$manualConfigured=providerBank($id)!==null;}catch(Throwable $e){error_log('FavoraGo bank details unavailable');}}
 return ['manualBankConfigured'=>$manualConfigured,'phone'=>!empty($s['phone']),'email'=>!empty($s['email_verified']),'photo'=>!empty($d['avatar']),'identity'=>$identity==='verified','approval'=>!empty($p['approved']),'bank'=>!empty($bank['ready'])&&!empty($bank['payoutsEnabled'])];
}

function providerNet(array $d):?float {
 if(!isset($d['commission_percent']))return null;
 $gross=(int)round(($d['estimate']??0)*100);
 if(!empty($d['promotion'])&&empty($d['promotion']['monthly']))$gross+=(int)$d['promotion']['discount_cents'];
 if(($d['service_requirements']['supply_policy']??null)==='owner-v1'){
  if(!isset($d['estimate']))return null;
  $split=supplySettlement($gross,(float)$d['commission_percent'],$d['service_requirements']);
  return $split===null?null:$split['provider_total']/100;
 }
 return round($gross*(100-(float)$d['commission_percent'])/100)/100;
}
function providerBookingView(array $b):array {
 $d=$b['details'];$gross=$d['estimate']??0;$net=providerNet($d);
 // The billing address is private when the customer meets the provider at the wash site.
 if(($b['service']??'')==='carwash'&&($d['service_requirements']['answers']['transport']??'')==='arranged'){
  unset($d['access']);
  $d['address']=$d['wash_location']['address']??'';
 }
 $d['estimate']=$net;$d['provider_earnings']=$net;
 if(($d['service_requirements']['supply_policy']??null)==='owner-v1'&&$net!==null){
  $d['provider_supply_cents']=supplyOwnerAmounts($d['service_requirements'])['provider'];
 }
 if(isset($d['extra']['amount']))$d['extra']['amount']=providerNet(['estimate'=>$d['extra']['amount'],'commission_percent'=>$d['commission_percent']??null]);
 unset($d['pricing_time210'],$d['pricing210'],$d['oneoff_discount'],$d['subscription_discount'],$d['commission_percent'],$d['quote'],$d['promotion'],$d['cancellation'],$d['cancellation_policy']);
 unset($b['cancellationPreview']);
 if(($d['payment_policy']??'')==='cash'||in_array($d['payment']??'', ['cash_pending','cash_paid'],true)){
  $d['cash_total']=$gross;$d['cash_due']=$net===null?null:round($gross-$net,2);
 }
 $b['details']=$d;$b['providerView']=true;
 if(isset($b['finance']))$b['finance']=array_intersect_key($b['finance'],array_flip(['transfer_id','transfer_amount','transfer_reversed']));
 return $b;
}

require_once __DIR__.'/workflows-core.php';

require_once __DIR__.'/recurring-core.php';

require_once __DIR__.'/paid-dispatch.php';

// Same visibility rule for available jobs and their attached task photos.
function availableJobVisible(array $profile,array $booking):bool {
 return $booking['customer']!==$profile['id']&&(int)$booking['start_at']>time()
  &&($booking['status']==='pending'||($booking['status']==='offered'&&($booking['offered']??null)===$profile['id']&&(int)($booking['expires']??0)>nowms()))
  &&bookingDispatchAllowed($booking)&&eligible($profile,$booking);
}
function canReadTaskPhoto(array $user,array $file):bool {
 $checks=query("SELECT customer,provider FROM bookings WHERE JSON_SEARCH(data,'one',? ,NULL,'$.service_checks.photos.*.id') IS NOT NULL",[$file['id']])->fetchAll();
 if($checks){foreach($checks as $check)if(in_array($user['id'],[$check['customer'],$check['provider']],true)||allowStaff($user,'bookings')||allowStaff($user,'tickets'))return true;return false;}
 $proofs=query("SELECT customer,provider FROM bookings WHERE JSON_CONTAINS(data,?,'$.completion_photos')",[json_encode(['id'=>$file['id']])])->fetchAll();
 if($proofs){foreach($proofs as $proof)if(in_array($user['id'],[$proof['customer'],$proof['provider']],true)||allowStaff($user,'bookings')||allowStaff($user,'tickets'))return true;return false;}

 if(query("SELECT id FROM tickets WHERE JSON_UNQUOTE(JSON_EXTRACT(data,'$.kind'))='damage' AND JSON_CONTAINS(data,?,'$.photos') LIMIT 1",[json_encode($file['id'])])->fetch())return $file['owner']===$user['id']||allowStaff($user,'tickets');
 if($file['owner']===$user['id']||isAdmin($user))return true;
 $profile=query('SELECT * FROM profiles WHERE id=?',[$user['id']])->fetch();
 foreach(query("SELECT * FROM bookings WHERE JSON_CONTAINS(data,?,'$.photos')",[json_encode($file['id'])])->fetchAll() as $booking){
  if($booking['customer']===$user['id']||$booking['provider']===$user['id'])return true;
  if($profile&&availableJobVisible($profile,$booking))return true;
 }
 return false;
}
