<?php
require_once __DIR__ . '/referrals-core.php';
// Money is stored as integer cents; percentage values use basis points.
function couponDefinition(array $input):array {
 $code=strtoupper(trim((string)($input['code']??'')));
 $kind=$input['kind']??'';$value=$input['value']??null;
 if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,31}$/',$code)||!in_array($kind,['fixed','percent'],true)||!is_numeric($value)||!is_finite((float)$value))throw new RuntimeException('couponInvalid');
 $units=(int)round((float)$value*100);
 if($units<1||$units>($kind==='percent'?10000:1000000))throw new RuntimeException('couponInvalid');
 $minimum=$input['minimum']??0;$maximumUses=$input['max_uses']??0;
 if(!is_numeric($minimum)||!is_finite((float)$minimum)||(float)$minimum<0||(float)$minimum>100000||filter_var($maximumUses,FILTER_VALIDATE_INT)===false||(int)$maximumUses<1||(int)$maximumUses>1000000)throw new RuntimeException('couponInvalid');
 $expiry=strtotime((string)($input['expires']??''));if(!$expiry||$expiry<=time())throw new RuntimeException('couponInvalid');
 return ['code'=>$code,'kind'=>$kind,'value'=>$units,'minimum'=>(int)round((float)$minimum*100),'max_uses'=>(int)$maximumUses,'expires'=>$expiry];
}
function couponDiscount(array $coupon,int $gross):int {
 if($gross<1||$gross<(int)$coupon['minimum'])throw new RuntimeException('couponMinimum');
 $discount=$coupon['kind']==='percent'?(int)round($gross*(int)$coupon['value']/10000):(int)$coupon['value'];
 // Keep a payable amount for the existing Stripe payment workflow.
 if($discount<1||$gross-$discount<100)throw new RuntimeException('couponAmount');
 return $discount;
}
function couponAdminList():array {
 if(!couponsReady())throw new RuntimeException('couponMigration');
 return query('SELECT c.*, (SELECT COUNT(*) FROM coupon_uses u WHERE u.coupon=c.id) AS uses FROM promotion_coupons c ORDER BY c.created DESC LIMIT 200')->fetchAll();
}
function couponAdminMutation(array $body,string $actor):void {
 global $db;
 $db->beginTransaction();
 if(($body['op']??'')==='couponCreate'){
  $c=couponDefinition($body);$id=uid();
  if(query('SELECT id FROM promotion_coupons WHERE code=? FOR UPDATE',[$c['code']])->fetch())throw new RuntimeException('couponExists');
  query('INSERT INTO promotion_coupons(id,code,kind,value,minimum,max_uses,expires,active,version,created) VALUES(?,?,?,?,?,?,?,1,1,?)',[$id,$c['code'],$c['kind'],$c['value'],$c['minimum'],$c['max_uses'],$c['expires'],nowms()]);
 }else{
  $id=(string)($body['id']??'');$c=query('SELECT * FROM promotion_coupons WHERE id=? FOR UPDATE',[$id])->fetch();
  if(!$c||(int)$c['version']!==($body['version']??null)||!is_bool($body['active']??null))throw new RuntimeException('conflict');
  query('UPDATE promotion_coupons SET active=?,version=version+1 WHERE id=?',[$body['active']?1:0,$id]);
 }
 audit($body['op'],$id,['code'=>$c['code'],'active'=>$body['active']??true]);
 $db->commit();
}
function couponsReady():bool {
 try{query('SELECT id FROM promotion_coupons LIMIT 1');return true;}catch(Throwable $e){return false;}
}
function couponErrors():array {return ['couponInvalid','couponExists','couponMinimum','couponAmount','couponUnavailable','couponFirstOrder','couponLocked','couponMigration'];}
// Caller holds the customer's user-row lock before locking any coupon.
function reserveWelcomeCoupon(string $code,string $customer,string $reference,int $gross,string $source=''):array {
 if(!couponsReady())throw new RuntimeException('couponMigration');
 $code=strtoupper(trim($code));
 $prior=query('SELECT * FROM coupon_uses WHERE customer=? FOR UPDATE',[$customer])->fetch();
 if($prior)throw new RuntimeException('couponFirstOrder');
 // An older order, even cancelled/refunded, is still a previous order.
 if(query("SELECT id FROM bookings WHERE customer=? AND id<>? AND (COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.submission_draft')),'false')<>'true' OR EXISTS(SELECT 1 FROM payments p WHERE p.booking=bookings.id AND p.status IN ('paid','partially_refunded','refunded','disputed'))) LIMIT 1",[$customer,$source])->fetch())throw new RuntimeException('couponFirstOrder');
 if(function_exists('workflowsReady')&&workflowsReady()&&query('SELECT id FROM recurring_enrollments WHERE owner=? LIMIT 1',[$customer])->fetch())throw new RuntimeException('couponFirstOrder');
 $c=query('SELECT * FROM promotion_coupons WHERE code=? FOR UPDATE',[$code])->fetch();
 if(!$c||!(int)$c['active']||(int)$c['expires']<=time()||count(query('SELECT booking FROM coupon_uses WHERE coupon=? FOR UPDATE',[$c['id']])->fetchAll())>=(int)$c['max_uses'])throw new RuntimeException('couponUnavailable');
 $discount=couponDiscount($c,$gross);
 query('INSERT INTO coupon_uses(booking,coupon,customer,discount,created) VALUES(?,?,?,?,?)',[$reference,$c['id'],$customer,$discount,nowms()]);
 return ['code'=>$c['code'],'coupon'=>$c['id'],'discount_cents'=>$discount,'original_cents'=>$gross,'funded_by'=>'favorago'];
}
function applyBookingCoupon(array $u,array $body):void {
 global $db;$id=clean($body['id']??'',32);
 $bucket=hash('sha256','coupon:'.$u['id'].':'.gmdate('Y-m-d-H'));
 query('INSERT INTO auth_attempts(bucket,attempts,expires) VALUES(?,1,?) ON DUPLICATE KEY UPDATE attempts=attempts+1',[$bucket,time()+3600]);
 if((int)query('SELECT attempts FROM auth_attempts WHERE bucket=?',[$bucket])->fetchColumn()>30)throw new RuntimeException('couponUnavailable');
 $db->beginTransaction();query('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']])->fetch();
 $r=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$id])->fetch();$d=$r?json_decode($r['data'],true):[];
 if(!$r||$r['customer']!==$u['id'])throw new RuntimeException('forbidden');
 if(!in_array($r['status'],['pending','offered','confirmed','subscription_pending'],true)||($d['payment_policy']??'')==='cash'||!empty($d['recurring_invoice'])||query('SELECT id FROM payments WHERE booking=?',[$id])->fetch()||!empty($d['price_review_required'])||($d['extra']['status']??'')==='pending')throw new RuntimeException('couponLocked');
 if(!empty($d['recurring_requested'])&&recurringSourceLocked($id))throw new RuntimeException('couponLocked');
 if(($body['op']??'')==='couponRemove'){
  if(empty($d['promotion'])||in_array($d['promotion']['kind']??'',['oneoff','subscription','referral'],true))throw new RuntimeException('couponLocked');
  $promo=$d['promotion'];query('SELECT id FROM promotion_coupons WHERE id=? FOR UPDATE',[$promo['coupon']])->fetch();
  $use=query('SELECT * FROM coupon_uses WHERE booking=? AND customer=? FOR UPDATE',[$id,$u['id']])->fetch();
  if(!$use||!empty($use['enrollment']))throw new RuntimeException('couponLocked');
  if(empty($promo['monthly']))$d['estimate']=(int)$promo['original_cents']/100;
  unset($d['promotion']);query('DELETE FROM coupon_uses WHERE booking=? AND customer=?',[$id,$u['id']]);
  query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$id]);$db->commit();out(['ok'=>true]);
 }
 if(!empty($d['promotion']))throw new RuntimeException('couponLocked');
 if(!empty($d['recurring_requested'])&&!empty($d['subscription_discount']['enabled']))throw new RuntimeException('couponLocked');
 $gross=(int)round(($d['estimate']??0)*100);
 $visits=!empty($d['recurring_requested'])?(['weekly'=>4,'fortnightly'=>2,'monthly'=>1][$d['cleaning_frequency']??'']??0):1;
 if($visits<1)throw new RuntimeException('couponLocked');
 $promo=reserveWelcomeCoupon((string)($body['code']??''),$u['id'],$id,$gross*$visits,$id);
 $promo['monthly']=!empty($d['recurring_requested']);$d['promotion']=$promo;
 if(!$promo['monthly'])$d['estimate']=($gross-$promo['discount_cents'])/100;
 query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$id]);$db->commit();out(['ok'=>true]);
}
function couponInvoiceDiscount(array $snap,array $invoice):int {
 if(function_exists('invoiceDiscountProposal'))return (int)(invoiceDiscountProposal($snap,$invoice)['discount_cents']??0);
 return ($invoice['billing_reason']??'')==='subscription_create'?(int)($snap['promotion']['discount_cents']??0):0;
}
function welcomeCouponParams(array $promo,string $reference):array {
 return ['id'=>'fg_welcome_'.$reference,'name'=>($promo['kind']??'')==='oneoff'?'FavoraGo · '.$promo['percent'].'% discount':(($promo['kind']??'')==='subscription'?'FavoraGo · '.$promo['percent'].'% subscription discount':'FavoraGo · '.$promo['code']),'amount_off'=>(int)$promo['discount_cents'],'currency'=>'chf','duration'=>'once','max_redemptions'=>1];
}
function bindWelcomeEnrollment(array $promo,string $customer,string $reference,string $enrollment):void {
 if(($promo['kind']??'')==='referral'){bindReferralEnrollment($promo,$customer,$reference,$enrollment);return;}
 $use=query('SELECT * FROM coupon_uses WHERE booking=? AND customer=? FOR UPDATE',[$reference,$customer])->fetch();
 if(!$use||$use['coupon']!==$promo['coupon']||(int)$use['discount']!==(int)$promo['discount_cents']||!empty($use['enrollment']))throw new RuntimeException('couponFirstOrder');
 query('UPDATE coupon_uses SET enrollment=? WHERE booking=?',[$enrollment,$reference]);
}
