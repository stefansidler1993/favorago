<?php
const REFERRAL_REWARD_CENTS=2000;
function referralValue210():int {
 return function_exists('rules210')?100*(int)(rules210('marketing')['reward_chf']??20):REFERRAL_REWARD_CENTS;
}
function referralsReady():bool {static $ready=null;if($ready!==null)return $ready;try{query('SELECT owner FROM referral_codes LIMIT 1');query('SELECT id FROM referral_rewards LIMIT 1');return $ready=true;}catch(Throwable $e){return $ready=false;}}
function referralsEnabled():bool {global $cfg;return referralsReady()&&($cfg['referrals_enabled']??true)===true;}
function referralErrors():array {return ['referralUnavailable','referralInvalid','referralMinimum','referralLocked','referralNoReward','referralBetterOffer'];}
function referralInviteOwner(mixed $code,string $phone,string $email):?string {
 if($code===null||$code==='')return null;
 if(!referralsEnabled())throw new RuntimeException('referralUnavailable');
 if(!is_string($code)||!preg_match('/^FG-[A-F0-9]{12}$/',strtoupper(trim($code))))throw new RuntimeException('referralInvalid');
 // These are fixed ASCII identifiers. Compare bytes across independently migrated tables.
 $r=query('SELECT c.owner,u.email,s.phone,s.closed FROM referral_codes c JOIN users u ON u.id=CAST(c.owner AS BINARY) JOIN account_security s ON s.id=CAST(c.owner AS BINARY) WHERE c.code=?',[strtoupper(trim($code))])->fetch();
 if(!$r||!empty($r['closed'])||empty($r['phone'])||$r['phone']===$phone||strtolower($r['email'])===strtolower($email)||isBlocked($r['owner'])||query('SELECT id FROM referral_rewards WHERE referred_phone_hash=?',[hash('sha256',$phone)])->fetch())throw new RuntimeException('referralInvalid');
 return $r['owner'];
}
// Called in the registration transaction, after the verified, unique phone is recorded.
function recordReferral(?string $owner,string $referred,string $phone):void {
 if(!$owner)return;if($owner===$referred)throw new RuntimeException('referralInvalid');
 query("INSERT INTO referral_rewards(id,owner,referred,referred_phone_hash,amount,status,created,updated) VALUES(?,?,?,?,?,'pending',?,?)",[uid(),$owner,$referred,hash('sha256',$phone),referralValue210(),nowms(),nowms()]);
}
function referralSourceEligible(array $b,array $payment,array $finance,string $owner,string $referred):bool {
 return ($b['status']??'')==='completed'&&($b['customer']??'')===$referred&&$owner!==$referred&&($b['provider']??'')!==$owner&&($b['provider']??'')!==$referred&&($payment['status']??'')==='paid'&&(int)($payment['amount']??0)>0&&!empty($finance['paid'])&&empty($finance['refunded'])&&empty($finance['disputed'])&&empty($finance['risk_hold']);
}
function referralSourceValid(array $reward):bool {
 $b=query('SELECT * FROM bookings WHERE id=?',[$reward['source_booking']])->fetch();if(!$b)return false;
 $p=query('SELECT status,amount FROM payments WHERE booking=?',[$b['id']])->fetch();
 return referralSourceEligible($b,$p?:[],financial($b['id']),$reward['owner'],$reward['referred']);
}
// No payment API calls: issue rewards only from settled, completed service records.
function refreshReferralRewards(?string $owner=null):void {
 global $db;if(!referralsReady())return;
 $filter=$owner?' AND r.owner=?':'';$args=$owner?[$owner]:[];
 $rows=query("SELECT r.id FROM referral_rewards r WHERE r.status='pending'".$filter." AND EXISTS(SELECT 1 FROM bookings b JOIN payments p ON p.booking=b.id WHERE b.customer=CAST(r.referred AS BINARY) AND b.status='completed' AND p.status='paid' AND p.amount>0) ORDER BY r.updated,r.id LIMIT 100",$args)->fetchAll();
 foreach($rows as $candidate){
  $db->beginTransaction();
  try{$r=query('SELECT * FROM referral_rewards WHERE id=? FOR UPDATE',[$candidate['id']])->fetch();
   if(!$r||$r['status']!=='pending'){$db->commit();continue;}
   $bookings=query("SELECT b.*,p.status payment_status,p.amount paid_amount FROM bookings b JOIN payments p ON p.booking=b.id WHERE b.customer=? AND b.status='completed' AND p.status='paid' AND p.amount>0 ORDER BY CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.confirmed_at')),b.created) AS UNSIGNED),b.id",[$r['referred']])->fetchAll();
   foreach($bookings as $b){if(!referralSourceEligible($b,['status'=>$b['payment_status'],'amount'=>$b['paid_amount']],financial($b['id']),$r['owner'],$r['referred']))continue;
    query("UPDATE referral_rewards SET status='earned',source_booking=?,earned_at=?,updated=? WHERE id=?",[$b['id'],nowms(),nowms(),$r['id']]);
    // In-app notification only; never send unsolicited messages to the invited person.
    query('INSERT INTO notifications(id,owner,booking,kind,created) VALUES(?,?,?,?,?)',[uid(),$r['owner'],'','referralRewardReady',nowms()]);break;
   }
   query('UPDATE referral_rewards SET updated=? WHERE id=?',[nowms(),$r['id']]);$db->commit();
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 $rows=query("SELECT r.id FROM referral_rewards r WHERE r.status IN ('earned','reserved')".$filter.' ORDER BY r.updated,r.id LIMIT 100',$args)->fetchAll();
 foreach($rows as $candidate){$db->beginTransaction();try{
  $r=query('SELECT * FROM referral_rewards WHERE id=? FOR UPDATE',[$candidate['id']])->fetch();if(!$r){$db->commit();continue;}
  if($r['status']==='earned'&&!referralSourceValid($r))query("UPDATE referral_rewards SET status='void',updated=? WHERE id=?",[nowms(),$r['id']]);
  if($r['status']==='reserved'){
   $p=query('SELECT status,amount FROM payments WHERE booking=?',[$r['booking']])->fetch();
   $cycle=$r['enrollment']?query('SELECT invoice FROM recurring_cycles WHERE enrollment=? AND amount>0 LIMIT 1',[$r['enrollment']])->fetch():false;
   if(($p&&(int)$p['amount']>0&&in_array($p['status'],['paid','partially_refunded','refunded','disputed'],true))||$cycle)query("UPDATE referral_rewards SET status='redeemed',redeemed_at=?,updated=? WHERE id=?",[nowms(),nowms(),$r['id']]);
   else{$b=query('SELECT status,data FROM bookings WHERE id=?',[$r['booking']])->fetch();$en=$r['enrollment']?query('SELECT status FROM recurring_enrollments WHERE id=?',[$r['enrollment']])->fetch():false;
    if(($b['status']??'')==='cancelled'&&(int)((json_decode($b['data']??'{}',true)['cancellation']['fee_cents']??0))===0&&(!$p||in_array($p['status'],['failed','expired','cancelled','canceled'],true))&&(!$en||in_array($en['status'],['expired','incomplete_expired','canceled'],true)))query("UPDATE referral_rewards SET status=?,booking=NULL,enrollment=NULL,updated=? WHERE id=?",[referralSourceValid($r)?'earned':'void',nowms(),$r['id']]);
   }
  }
  query('UPDATE referral_rewards SET updated=? WHERE id=?',[nowms(),$r['id']]);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}}
}
function referralAccount(array $u):array {
 global $cfg;if(!referralsReady())return ['ready'=>false];refreshReferralRewards($u['id']);
 $code=query('SELECT code FROM referral_codes WHERE owner=?',[$u['id']])->fetchColumn();
 if(!$code&&referralsEnabled()&&!empty(security($u['id'])['phone'])){query('INSERT IGNORE INTO referral_codes(owner,code,created) VALUES(?,?,?)',[$u['id'],'FG-'.strtoupper(bin2hex(random_bytes(6))),nowms()]);$code=query('SELECT code FROM referral_codes WHERE owner=?',[$u['id']])->fetchColumn();}
 $counts=array_fill_keys(['pending','earned','reserved','redeemed','void'],0);foreach(query('SELECT status,COUNT(*) total FROM referral_rewards WHERE owner=? GROUP BY status',[$u['id']])->fetchAll() as $row)$counts[$row['status']]=(int)$row['total'];
 $reserved=query("SELECT booking,amount FROM referral_rewards WHERE owner=? AND status='reserved' ORDER BY created LIMIT 100",[$u['id']])->fetchAll();
 $balance=0;$nextAmount=0;
 if($counts['earned']>0){
  $balance=(int)query("SELECT SUM(amount) FROM referral_rewards WHERE owner=? AND status='earned'",[$u['id']])->fetchColumn();
  $nextAmount=(int)query("SELECT amount FROM referral_rewards WHERE owner=? AND status='earned' ORDER BY earned_at,id LIMIT 1",[$u['id']])->fetchColumn();
 }
 return ['ready'=>true,'enabled'=>referralsEnabled(),'amount'=>referralValue210(),'balance'=>$balance,'nextAmount'=>$nextAmount,'code'=>$code?:'','url'=>$code?rtrim($cfg['origin'],'/').'/#services?ref='.rawurlencode($code):'','counts'=>$counts,'reserved'=>$reserved];
}
function referralPromotion(array $d,int $amount,string $id):array {
 $old=$d['promotion']??null;if($old&&($old['kind']??'')!=='oneoff')throw new RuntimeException('referralLocked');
 $monthly=!empty($d['recurring_requested']);$visits=$monthly?(['weekly'=>4,'fortnightly'=>2,'monthly'=>1][$d['cleaning_frequency']??'']??0):1;
 $gross=$old?(int)$old['original_cents']:(int)round((float)($d['estimate']??0)*100)*$visits;
 if($amount<100||$amount>50000||$amount%100!==0||!$visits||$gross<$amount+100)throw new RuntimeException('referralMinimum');
 $existing=$old?(int)$old['discount_cents']:($monthly?subscriptionDiscountAmount($gross,$d['subscription_discount']??[]):0);
 if($existing>=$amount)throw new RuntimeException('referralBetterOffer');
 return ['kind'=>'referral','code'=>'REFERRAL_'.intdiv($amount,100),'reward'=>$id,'discount_cents'=>$amount,'original_cents'=>$gross,'funded_by'=>'favorago','monthly'=>$monthly,'previous_estimate_cents'=>(int)round((float)$d['estimate']*100),'previous_promotion'=>$old];
}
function applyReferralReward(array $u,array $body):void {
 global $db;if(!referralsReady())throw new RuntimeException('referralUnavailable');refreshReferralRewards($u['id']);
 $id=clean($body['booking']??'',32);$remove=($body['op']??'')==='remove';
 $db->beginTransaction();query('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']])->fetch();
 $b=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$id])->fetch();$d=$b?json_decode($b['data'],true):[];
 if(!$b||$b['customer']!==$u['id'])throw new RuntimeException('forbidden');
 if(!in_array($b['status'],['pending','offered','confirmed','subscription_pending'],true)||!empty($d['recurring_invoice'])||!empty($d['price_review_required'])||($d['payment_policy']??'')==='cash'||($d['extra']['status']??'')==='pending'||query('SELECT id FROM payments WHERE booking=?',[$id])->fetch()||(!empty($d['recurring_requested'])&&recurringSourceLocked($id)))throw new RuntimeException('referralLocked');
 if($remove){
  $promo=$d['promotion']??[];if(($promo['kind']??'')!=='referral')throw new RuntimeException('referralLocked');
  $r=query('SELECT * FROM referral_rewards WHERE id=? AND owner=? FOR UPDATE',[$promo['reward'],$u['id']])->fetch();
  if(!$r||$r['status']!=='reserved'||$r['booking']!==$id||!referralEnrollmentReleased($r['enrollment']))throw new RuntimeException('referralLocked');
  if(empty($promo['monthly']))$d['estimate']=($promo['previous_estimate_cents']??$promo['original_cents'])/100;unset($d['promotion']);if(!empty($promo['previous_promotion']))$d['promotion']=$promo['previous_promotion'];
  query("UPDATE referral_rewards SET status=?,booking=NULL,enrollment=NULL,updated=? WHERE id=?",[referralSourceValid($r)?'earned':'void',nowms(),$r['id']]);
 }else{
  if(($d['promotion']['kind']??'')==='referral'){$db->commit();return;}
  $r=query("SELECT * FROM referral_rewards WHERE owner=? AND status='earned' ORDER BY earned_at,id LIMIT 1 FOR UPDATE",[$u['id']])->fetch();if(!$r||!referralSourceValid($r))throw new RuntimeException('referralNoReward');
  if(isset($body['expectedReward'])&&$body['expectedReward']!==(int)$r['amount'])throw new RuntimeException('conflict');
  $promo=referralPromotion($d,(int)$r['amount'],$r['id']);
  $current=!empty($promo['monthly'])?$promo['original_cents']-subscriptionDiscountAmount($promo['original_cents'],$d['subscription_discount']??[]):(int)round((float)$d['estimate']*100);
  if(!is_int($body['expectedAmount']??null)||$body['expectedAmount']!==$current)throw new RuntimeException('conflict');
  query("UPDATE referral_rewards SET status='reserved',booking=?,updated=? WHERE id=?",[$id,nowms(),$r['id']]);$d['promotion']=$promo;if(empty($promo['monthly']))$d['estimate']=($promo['original_cents']-$promo['discount_cents'])/100;
 }
 query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$id]);$db->commit();
}
// Validate again before the first payment is started, never alter an existing payment snapshot.
function assertReferralReservation(array $promo,string $customer,string $booking):void {
 if(($promo['kind']??'')!=='referral')return;
 $r=query('SELECT * FROM referral_rewards WHERE id=? AND owner=? FOR UPDATE',[$promo['reward']??'',$customer])->fetch();
 if(!$r||$r['status']!=='reserved'||$r['booking']!==$booking||(int)$r['amount']!==(int)($promo['discount_cents']??0))throw new RuntimeException('referralLocked');
 if(!referralSourceValid($r))throw new RuntimeException('referralNoReward');
}
function referralEnrollmentReleased(?string $id):bool {
 if(!$id)return true;
 $e=query('SELECT status FROM recurring_enrollments WHERE id=?',[$id])->fetch();
 return $e&&in_array($e['status'],['expired','incomplete_expired','canceled'],true)&&!query('SELECT invoice FROM recurring_cycles WHERE enrollment=? AND amount>0 LIMIT 1',[$id])->fetch();
}
function bindReferralEnrollment(array $promo,string $customer,string $reference,string $enrollment):void {
 assertReferralReservation($promo,$customer,$reference);
 $r=query('SELECT * FROM referral_rewards WHERE id=? AND owner=? FOR UPDATE',[$promo['reward']??'',$customer])->fetch();
 if(!$r||$r['status']!=='reserved'||$r['booking']!==$reference||!referralEnrollmentReleased($r['enrollment'])||(int)$r['amount']!==(int)$promo['discount_cents'])throw new RuntimeException('referralLocked');
 query('UPDATE referral_rewards SET enrollment=?,updated=? WHERE id=?',[$enrollment,nowms(),$r['id']]);
}
