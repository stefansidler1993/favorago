<?php
require_once __DIR__.'/referrals-core.php';
function giftsReady():bool {try{query('SELECT id FROM gift_cards LIMIT 1');query('SELECT id FROM gift_redemptions LIMIT 1');query('SELECT id FROM gift_refunds LIMIT 1');query('SELECT card FROM gift_deliveries LIMIT 1');query('SELECT card FROM gift_buyer_deliveries LIMIT 1');return true;}catch(Throwable $e){return false;}}
const GIFT_DEFAULT_AMOUNTS_233=[5000,10000,15000,20000];

// All persisted and API amounts are integer CHF cents. Choices are whole francs.
function giftAmounts233(mixed $amounts):array {
 if(!is_array($amounts)||!array_is_list($amounts)||!$amounts||count($amounts)>8)throw new RuntimeException('giftAmountsInvalid');
 foreach($amounts as $amount){
  if(!is_int($amount)||$amount<100||$amount>100000||$amount%100!==0)throw new RuntimeException('giftAmountsInvalid');
 }
 if(count(array_unique($amounts))!==count($amounts))throw new RuntimeException('giftAmountsDuplicate');
 sort($amounts,SORT_NUMERIC);
 return $amounts;
}
function giftSettings(bool $lock=false):array {
 $row=query('SELECT data FROM admin_settings WHERE id=1'.($lock?' FOR UPDATE':''))->fetchColumn();
 $d=$row?json_decode($row,true,512,JSON_THROW_ON_ERROR):[];
 return ['enabled'=>!empty($d['gift_cards_enabled']),'amounts'=>giftAmounts233($d['gift_card_amounts']??GIFT_DEFAULT_AMOUNTS_233)];
}
function giftSaveAmounts233(array $user,array $body):array {
 global $db;
 if(staffRole($user)!=='owner')throw new RuntimeException('forbidden');
 $amounts=giftAmounts233($body['amounts']??null);
 $db->beginTransaction();
 try {
  $row=query('SELECT data FROM admin_settings WHERE id=1 FOR UPDATE')->fetchColumn();
  if(!$row)throw new RuntimeException('giftMigration');
  $data=json_decode($row,true,512,JSON_THROW_ON_ERROR);
  $old=giftAmounts233($data['gift_card_amounts']??GIFT_DEFAULT_AMOUNTS_233);
  if(($body['previous']??null)!==$old)throw new RuntimeException('giftAmountsConflict');
  if($old!==$amounts){
   $data['gift_card_amounts']=$amounts;
   query('UPDATE admin_settings SET data=?,version=version+1 WHERE id=1',[json_encode($data,JSON_THROW_ON_ERROR)]);
   featureAudit($user['id'],'giftAmounts','',['amounts'=>$amounts]);
  }
  $db->commit();
  return ['ok'=>true,'amounts'=>$amounts];
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function giftCodeNormal(string $code):string {return strtoupper(preg_replace('/[^a-zA-Z0-9]/','',$code));}
function giftKey():string {global $cfg;$key=base64_decode($cfg['gift_cards_key']??$cfg['bank_details_key']??'',true);if($key===false||strlen($key)!==32)throw new RuntimeException('giftSetup');return $key;}
function giftSeal(string $code):string {$iv=random_bytes(12);$tag='';$out=openssl_encrypt($code,'aes-256-gcm',giftKey(),OPENSSL_RAW_DATA,$iv,$tag,'favorago-gift-v1');if($out===false)throw new RuntimeException('giftSetup');return base64_encode($iv.$tag.$out);}
function giftOpen(string $sealed):string {$raw=base64_decode($sealed,true);if(!$raw||strlen($raw)<29)throw new RuntimeException('giftSetup');$plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',giftKey(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'favorago-gift-v1');if($plain===false)throw new RuntimeException('giftSetup');return $plain;}
function giftPlan(int $amount,int $balance):array {if($amount<100||$balance<1)throw new RuntimeException('giftUnavailable');$credit=min($amount,$balance);$cash=$amount-$credit;if($cash>0&&$cash<100){$credit=max(0,$amount-100);$cash=$amount-$credit;}if(!$credit)throw new RuntimeException('giftUnavailable');return ['credit'=>$credit,'cash'=>$cash];}
function giftGuest():array {
 if(empty($_SESSION['gift_guest_id']))$_SESSION['gift_guest_id']=bin2hex(random_bytes(16));
 return ['id'=>$_SESSION['gift_guest_id'],'email'=>'','name'=>'','guest'=>true];
}
function giftBuyerCanRead(array $row,?array $user,array $guest):bool {
 return $row['owner']===$guest['id']||($user&&$row['owner']===$user['id']);
}
function giftPublic(array $row,?array $viewer=null,bool $admin=false):array {
 $d=json_decode($row['data'],true);$redeemer=$viewer&&($row['claimed_by']??null)===$viewer['id'];
 $result=['id'=>$row['id'],'amount'=>(int)$row['amount'],'status'=>$row['status'],'recipient'=>$d['recipient'],'email'=>$d['email'],'message'=>$d['message'],'sender'=>$d['sender'],'created'=>(int)$row['created'],'redeemer'=>(bool)$redeemer,'delivery'=>'pending'];
 $recipientDelivery=giftMailStatus('gift_deliveries',$row['id']);$result['delivery']=$recipientDelivery['status']??'pending';
 if($admin){$result['buyer_email']=$d['buyer_email']??'';$result['deliveries']=['recipient'=>$recipientDelivery,'buyer'=>giftMailStatus('gift_buyer_deliveries',$row['id'])];}
 if($redeemer||$admin){$result['balance']=(int)$row['balance'];$result['reserved']=(int)query("SELECT COALESCE(SUM(credit),0) FROM gift_redemptions WHERE card=? AND status='pending'",[$row['id']])->fetchColumn();}
 if($redeemer){unset($result['email']);$result['history']=query("SELECT r.id,r.booking,r.credit,r.status,r.created,b.service,b.date,(SELECT COALESCE(SUM(f.credit),0) FROM gift_refunds f WHERE f.redemption=r.id AND f.status='succeeded') AS credit_refunded FROM gift_redemptions r LEFT JOIN bookings b ON b.id=r.booking WHERE r.card=? AND r.owner=? ORDER BY r.created DESC LIMIT 100",[$row['id'],$viewer['id']])->fetchAll();}
 return $result;
}
function giftClaim(array $u,string $code):void {global $db;
 $hash=hash('sha256',giftCodeNormal(clean($code,100)));$card=query('SELECT * FROM gift_cards WHERE code_hash=?',[$hash])->fetch();if(!$card)throw new RuntimeException('giftUnavailable');giftRefreshPurchase($card['id']);
 $db->beginTransaction();$card=query('SELECT * FROM gift_cards WHERE id=? FOR UPDATE',[$card['id']])->fetch();
 if($card['status']!=='active'||($card['claimed_by']&&$card['claimed_by']!==$u['id']))throw new RuntimeException('giftUnavailable');
 query('UPDATE gift_cards SET claimed_by=?,updated=? WHERE id=?',[$u['id'],nowms(),$card['id']]);$db->commit();
}
function giftPurchase(array $u,array $b):array {global $db;
 $amount=$b['amount']??0;$key=clean($b['requestKey']??'',80);if(!is_int($amount)||!preg_match('/^[a-zA-Z0-9-]{16,80}$/',$key)||($b['terms']??false)!==true)throw new RuntimeException('giftInvalid');
 $data=['recipient'=>clean($b['recipient']??'',100),'email'=>clean($b['email']??'',254),'message'=>clean($b['message']??'',500),'sender'=>clean($b['sender']??'',100),'lang'=>in_array($b['lang']??'', ['de','en','es','fr','it'],true)?$b['lang']:'de','terms_version'=>'gift-v2-no-expiry','buyer_email'=>!empty($u['guest'])?clean($b['buyerEmail']??'',254):$u['email'],'guest'=>!empty($u['guest'])];
 if(!$data['recipient']||!$data['sender']||!filter_var($data['email'],FILTER_VALIDATE_EMAIL)||!filter_var($data['buyer_email'],FILTER_VALIDATE_EMAIL))throw new RuntimeException('giftInvalid');
 $db->beginTransaction();if(empty($u['guest']))query('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']]);$row=query('SELECT * FROM gift_cards WHERE owner=? AND request_key=?',[$u['id'],$key])->fetch();
 if($row){if((int)$row['amount']!==$amount||json_decode($row['data'],true)!=$data)throw new RuntimeException('conflict');$db->commit();return $row;}
 // An identical retry must find the original purchase even after its price is retired.
 // Serialize new purchases with changes to the owner's list of gift card amounts.
 $settings=giftSettings(true);
 if(!$settings['enabled'])throw new RuntimeException('giftDisabled');
 if(!in_array($amount,$settings['amounts'],true))throw new RuntimeException('giftAmountChanged');
 financeEnabled('payments_enabled');stripePublishableKey();giftKey();
 $id=uid();$code='FG-'.implode('-',str_split(strtoupper(bin2hex(random_bytes(12))),6));query("INSERT INTO gift_cards(id,owner,request_key,amount,code_hash,secret,data,created,updated) VALUES(?,?,?,?,?,?,?,?,?)",[$id,$u['id'],$key,$amount,hash('sha256',giftCodeNormal($code)),giftSeal($code),json_encode($data),nowms(),nowms()]);$db->commit();return query('SELECT * FROM gift_cards WHERE id=?',[$id])->fetch();
}
function giftCheckout(array $row,array $u,bool $redemption=false):array {global $cfg,$db;
 $table=$redemption?'gift_redemptions':'gift_cards';$meta=$redemption?'gift_redemption':'gift_card';
 if($row['owner']!==$u['id'])throw new RuntimeException('forbidden');
 if($row['status']!=='pending')return ['pending'=>true];
 if(!empty($row['session_id']))return embeddedCheckoutResult(stripeApi('v1/checkout/sessions/'.$row['session_id'],[],'GET'));
 if((int)$row['created']<nowms()-23*3600000)throw new RuntimeException('reconciliationRequired');
 $d=json_decode($row['data'],true);$amount=(int)$row[$redemption?'cash':'amount'];
 $params=['mode'=>'payment','client_reference_id'=>$row['id'],'metadata'=>[$meta=>$row['id']],'payment_intent_data'=>['metadata'=>[$meta=>$row['id']],'receipt_email'=>$redemption?$u['email']:($d['buyer_email']??$u['email'])],'line_items'=>[['price_data'=>['currency'=>'chf','unit_amount'=>$amount,'product_data'=>['name'=>$redemption?'FavoraGo · Service balance / Restbetrag':'FavoraGo · Gutschein / Gift card']],'quantity'=>1]],'locale'=>$d['lang']??'de','ui_mode'=>'embedded_page','redirect_on_completion'=>'if_required','return_url'=>$cfg['origin'].($redemption?'/#bookings?payment_return=1':'/#gifts?gift_return='.$row['id'])];
 if(!empty($d['guest']))$params['customer_email']=$d['buyer_email'];else $params['customer']=stripeCustomer($u);
 $params=array_replace($params,embeddedMethodPolicy());$s=stripeApi('v1/checkout/sessions',$params,'POST','fg-gift-'.$row['id']);
 query("UPDATE $table SET session_id=?,updated=? WHERE id=? AND session_id IS NULL",[$s['id'],nowms(),$row['id']]);
 if($redemption)query("UPDATE payments SET session_id=? WHERE booking=? AND method='gift' AND status='pending'",[$s['id'],$row['booking']]);
 return embeddedCheckoutResult($s);
}
function giftSessionPaid(array $s,array $r,bool $redemption):bool {
 $key=$redemption?'gift_redemption':'gift_card';$expected=(int)$r[$redemption?'cash':'amount'];
 if(($s['id']??'')!==$r['session_id']||($s['mode']??'')!=='payment'||($s['currency']??'')!=='chf'||($s['client_reference_id']??'')!==$r['id']||($s['metadata'][$key]??'')!==$r['id']||(int)($s['amount_total']??-1)!==$expected)throw new RuntimeException('paymentReview');
 return ($s['payment_status']??'')==='paid'&&!empty($s['payment_intent']);
}
function giftRefreshPurchase(string $id):void {global $db;
 $r=query('SELECT * FROM gift_cards WHERE id=?',[$id])->fetch();if(!$r||!$r['session_id'])return;
 $s=stripeApi('v1/checkout/sessions/'.$r['session_id'],[],'GET');$paid=giftSessionPaid($s,$r,false);
 if($paid){$pi=stripeApi('v1/payment_intents/'.$s['payment_intent'],['expand'=>['latest_charge']],'GET');$ch=$pi['latest_charge']??[];$risk=!empty($ch['disputed'])||!empty($ch['amount_refunded'])||intentRiskHeld($pi['id']);if(($pi['status']??'')!=='succeeded'||(int)$pi['amount_received']!==(int)$r['amount'])throw new RuntimeException('paymentReview');
 $db->beginTransaction();$r=query('SELECT * FROM gift_cards WHERE id=? FOR UPDATE',[$id])->fetch();
 if($r['status']==='pending'&&!$risk){query("UPDATE gift_cards SET balance=amount,status='active',intent_id=?,updated=? WHERE id=?",[$pi['id'],nowms(),$id]);query('INSERT IGNORE INTO gift_deliveries(card,updated) VALUES(?,?)',[$id,nowms()]);$details=json_decode($r['data'],true);if(!empty($details['buyer_email']))query('INSERT IGNORE INTO gift_buyer_deliveries(card,updated) VALUES(?,?)',[$id,nowms()]);}
 elseif($risk)query("UPDATE gift_cards SET status='review',intent_id=?,updated=? WHERE id=?",[$pi['id'],nowms(),$id]);
 $db->commit();
 }elseif(($s['status']??'')==='expired')query("UPDATE gift_cards SET status='expired',updated=? WHERE id=? AND status='pending'",[nowms(),$id]);
 else query('UPDATE gift_cards SET updated=? WHERE id=?',[nowms(),$id]);
}
function giftApply(array $u,array $b):array {global $db;
 $id=clean($b['booking']??'',32);$hash=hash('sha256',giftCodeNormal(clean($b['code']??'',100)));$card=!empty($b['card'])?query('SELECT * FROM gift_cards WHERE id=? AND claimed_by=?',[clean($b['card'],32),$u['id']])->fetch():query('SELECT * FROM gift_cards WHERE code_hash=?',[$hash])->fetch();if(!$card)throw new RuntimeException('giftUnavailable');giftRefreshPurchase($card['id']);
 $db->beginTransaction();$booking=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$id])->fetch();if(!$booking||$booking['customer']!==$u['id'])throw new RuntimeException('forbidden');
 $old=query('SELECT * FROM gift_redemptions WHERE booking=?',[$id])->fetch();if($old){if($old['card']!==$card['id'])throw new RuntimeException('conflict');$db->commit();return $old;}
 $d=json_decode($booking['data'],true);if(!in_array($booking['status'],['pending','offered','confirmed'],true)||(int)$booking['start_at']<=time()||!empty($d['recurring_requested'])||!empty($d['recurring_invoice'])||!empty($d['cancellation'])||($d['payment_policy']??'')==='cash'||query('SELECT id FROM payments WHERE booking=?',[$id])->fetch()||!empty($d['extra']['status']))throw new RuntimeException('giftBookingUnavailable');
 $card=query('SELECT * FROM gift_cards WHERE id=? FOR UPDATE',[$card['id']])->fetch();if($card['status']!=='active'||($card['claimed_by']&&$card['claimed_by']!==$u['id']))throw new RuntimeException('giftUnavailable');
 assertReferralReservation($d['promotion']??[],$u['id'],$id);
 $amount=(int)round(($d['estimate']??0)*100);$plan=giftPlan($amount,(int)$card['balance']);$rid=uid();$lang=in_array($b['lang']??'', ['de','en','es','fr','it'],true)?$b['lang']:'de';
 query('UPDATE gift_cards SET balance=balance-?,claimed_by=?,updated=? WHERE id=?',[$plan['credit'],$u['id'],nowms(),$card['id']]);
 query('INSERT INTO gift_redemptions(id,card,booking,owner,amount,credit,cash,data,created,updated) VALUES(?,?,?,?,?,?,?,?,?,?)',[$rid,$card['id'],$id,$u['id'],$amount,$plan['credit'],$plan['cash'],json_encode(['lang'=>$lang]),nowms(),nowms()]);
 query("INSERT INTO payments(id,booking,amount,status,created,method,language) VALUES(?,?,?,'pending',?,'gift',?)",[uid(),$id,$amount,nowms(),$lang]);
 $d['payment']='pending';$d['payment_policy']='prepaid';$d['gift_card']=['credit'=>$plan['credit'],'cash'=>$plan['cash'],'id'=>$rid];query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$id]);$db->commit();
 if(!$plan['cash'])giftSettle($rid,null);
 return query('SELECT * FROM gift_redemptions WHERE id=?',[$rid])->fetch();
}
function giftSettle(string $id,?string $intent):void {global $db;
 $r=query('SELECT * FROM gift_redemptions WHERE id=?',[$id])->fetch();if(!$r)return;
 $db->beginTransaction();$b=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$r['booking']])->fetch();$r=query('SELECT * FROM gift_redemptions WHERE id=? FOR UPDATE',[$id])->fetch();$c=query('SELECT * FROM gift_cards WHERE id=? FOR UPDATE',[$r['card']])->fetch();
 if($r['status']!=='pending'){$db->commit();return;}if((int)$r['cash']>0&&!$intent)throw new RuntimeException('paymentReview');if($c['status']!=='active')throw new RuntimeException('paymentReview');
 $d=json_decode($b['data'],true);if((int)round($d['estimate']*100)!==(int)$r['amount'])throw new RuntimeException('paymentReview');
 query("UPDATE gift_redemptions SET status='paid',intent_id=?,updated=? WHERE id=?",[$intent,nowms(),$id]);query("UPDATE payments SET status='paid',intent_id=? WHERE booking=? AND method='gift'",[$intent?:$c['intent_id'],$b['id']]);
 $d['payment']='paid';query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$b['id']]);
 $f=financial($b['id']);$f=array_replace($f,['paid'=>true,'gross'=>(int)$r['amount'],'refunded'=>0,'disputed'=>false,'gift_credit'=>(int)$r['credit'],'gift_cash'=>(int)$r['cash'],'dispatch_payment_verified'=>true,'payment_summary'=>['method'=>'gift','amount'=>(int)$r['amount'],'currency'=>'chf','created'=>time(),'gift_credit'=>(int)$r['credit'],'card_amount'=>(int)$r['cash']]]);saveFinancial($b['id'],$f);notice($r['owner'],$b['id'],'paid');$db->commit();dispatchPaidBooking($b['id']);
}
function giftRelease(string $id):void {global $db;
 $r=query('SELECT * FROM gift_redemptions WHERE id=?',[$id])->fetch();if(!$r||$r['status']!=='pending')return;
 $db->beginTransaction();$b=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$r['booking']])->fetch();$r=query('SELECT * FROM gift_redemptions WHERE id=? FOR UPDATE',[$id])->fetch();if($r['status']!=='pending'){$db->commit();return;}query('SELECT id FROM gift_cards WHERE id=? FOR UPDATE',[$r['card']]);query('UPDATE gift_cards SET balance=balance+?,updated=? WHERE id=?',[$r['credit'],nowms(),$r['card']]);$d=json_decode($b['data'],true);unset($d['gift_card']);$d['payment']='unpaid';query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$b['id']]);query("DELETE FROM payments WHERE booking=? AND method='gift' AND status='pending'",[$b['id']]);query("UPDATE gift_redemptions SET status='released',booking=NULL WHERE id=?",[$id]);$db->commit();
}
function giftSyncBooking(string $booking):array {
 $r=query('SELECT * FROM gift_redemptions WHERE booking=?',[$booking])->fetch();if(!$r)return financial($booking);
 query('UPDATE gift_redemptions SET updated=? WHERE id=?',[nowms(),$r['id']]);
 giftRefreshPurchase($r['card']);
 if($r['status']==='pending'){
  if(!(int)$r['cash'])giftSettle($r['id'],null);
  elseif($r['session_id']){$s=stripeApi('v1/checkout/sessions/'.$r['session_id'],[],'GET');if(giftSessionPaid($s,$r,true)){$pi=stripeApi('v1/payment_intents/'.$s['payment_intent'],[],'GET');if(($pi['status']??'')==='succeeded'&&(int)$pi['amount_received']===(int)$r['cash'])giftSettle($r['id'],$pi['id']);}elseif(($s['status']??'')==='expired')giftRelease($r['id']);}
 }
 $f=financial($booking);$card=query('SELECT status FROM gift_cards WHERE id=?',[$r['card']])->fetchColumn();if($card!=='active'){$f['risk_hold']=true;saveFinancial($booking,$f);}
 if($r['intent_id']){$pi=stripeApi('v1/payment_intents/'.$r['intent_id'],['expand'=>['latest_charge']],'GET');$ch=$pi['latest_charge']??[];if(!empty($ch['disputed'])||(int)($ch['amount_refunded']??0)>(int)query("SELECT COALESCE(SUM(cash),0) FROM gift_refunds WHERE redemption=? AND status IN ('pending','succeeded')",[$r['id']])->fetchColumn()){$f['risk_hold']=true;saveFinancial($booking,$f);}}
 return $f;
}
function giftRefund(array $b,array $u):void {global $db;
 $id=clean($b['id']??'',32);$amount=$b['amount']??0;$key=clean($b['requestKey']??'',80);$reason=clean($b['reason']??'',1000);
 if(!is_int($amount)||$amount<1||!preg_match('/^[a-zA-Z0-9-]{16,80}$/',$key)||!$reason)throw new RuntimeException('invalid');
 giftSyncBooking($id);$db->beginTransaction();$booking=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$id])->fetch();$r=query('SELECT * FROM gift_redemptions WHERE booking=? FOR UPDATE',[$id])->fetch();$f=financial($id);
 if(!$r||$r['status']!=='paid'||bankWithdrawalBusy($id)||query("SELECT id FROM money_operations WHERE booking=? AND kind='transfer' AND status='pending'",[$id])->fetch())throw new RuntimeException('paymentReview');
 $old=query('SELECT * FROM gift_refunds WHERE id=?',[$key])->fetch();
 if($old){if($old['redemption']!==$r['id']||(int)$old['amount']!==$amount)throw new RuntimeException('conflict');$db->commit();giftProcessRefund($key);return;}
 if(!empty($f['risk_hold']))throw new RuntimeException('paymentReview');
 $pending=(int)query("SELECT COALESCE(SUM(amount),0) FROM gift_refunds WHERE redemption=? AND status='pending'",[$r['id']])->fetchColumn();
 if($amount>(int)$r['amount']-(int)$r['refunded']-$pending)throw new RuntimeException('conflict');
 $d=json_decode($booking['data'],true);if(!empty($d['cancellation'])&&hasCancellationPolicy($d)){$p=query('SELECT * FROM payments WHERE booking=?',[$id])->fetch();$quote=cancellationQuote($booking,$p,$f,time());if($amount>$quote['refund_due_cents']-$pending)throw new RuntimeException('cancelWaiveFirst');}
 $allocated=(int)query("SELECT COALESCE(SUM(cash),0) FROM gift_refunds WHERE redemption=? AND status IN ('pending','succeeded')",[$r['id']])->fetchColumn();$cash=min($amount,max(0,(int)$r['cash']-$allocated));$credit=$amount-$cash;
 query('INSERT INTO gift_refunds(id,redemption,amount,credit,cash,reason,created) VALUES(?,?,?,?,?,?,?)',[$key,$r['id'],$amount,$credit,$cash,$reason,nowms()]);$f['risk_hold']=true;saveFinancial($id,$f);featureAudit($u['id'],'giftRefundRequested',$id,['amount'=>$amount,'credit'=>$credit,'cash'=>$cash]);$db->commit();giftProcessRefund($key);
}
function giftProcessRefund(string $key):void {global $db;
 $op=query('SELECT * FROM gift_refunds WHERE id=?',[$key])->fetch();if(!$op||$op['status']!=='pending')return;$r=query('SELECT * FROM gift_redemptions WHERE id=?',[$op['redemption']])->fetch();
 if((int)$op['cash']>0){if(!$r['intent_id'])throw new RuntimeException('paymentReview');if(!$op['external_id']&&(int)$op['created']<nowms()-23*3600000)throw new RuntimeException('reconciliationRequired');$s=$op['external_id']?stripeApi('v1/refunds/'.$op['external_id'],[],'GET'):stripeApi('v1/refunds',['payment_intent'=>$r['intent_id'],'amount'=>(int)$op['cash'],'metadata'=>['gift_redemption'=>$r['id']]],'POST','gift-refund-'.$key);query('UPDATE gift_refunds SET external_id=? WHERE id=?',[$s['id'],$key]);if(in_array($s['status'],['failed','canceled'],true)){query("UPDATE gift_refunds SET status='failed' WHERE id=?",[$key]);return;}if($s['status']!=='succeeded')return;}
 $db->beginTransaction();$booking=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$r['booking']])->fetch();$r=query('SELECT * FROM gift_redemptions WHERE id=? FOR UPDATE',[$r['id']])->fetch();$op=query('SELECT * FROM gift_refunds WHERE id=? FOR UPDATE',[$key])->fetch();if($op['status']!=='pending'){$db->commit();return;}
 query('SELECT id FROM gift_cards WHERE id=? FOR UPDATE',[$r['card']]);query('UPDATE gift_cards SET balance=balance+?,updated=? WHERE id=?',[$op['credit'],nowms(),$r['card']]);$refunded=(int)$r['refunded']+(int)$op['amount'];query('UPDATE gift_redemptions SET refunded=?,updated=? WHERE id=?',[$refunded,nowms(),$r['id']]);query("UPDATE gift_refunds SET status='succeeded' WHERE id=?",[$key]);$status=$refunded>=(int)$r['amount']?'refunded':'partially_refunded';query('UPDATE payments SET status=? WHERE booking=?',[$status,$r['booking']]);$d=json_decode($booking['data'],true);$d['payment']=$status;query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$r['booking']]);$f=financial($r['booking']);$f['refunded']=$refunded;$f['payment_summary']['refunded']=$refunded;saveFinancial($r['booking'],$f);$db->commit();reconcileReversal($r['booking']);
}
function giftWebhook(string $type,array $o):bool {
 if(!giftsReady())return false;
 if(str_starts_with($type,'checkout.session.')){
  if(!empty($o['metadata']['gift_card'])){giftRefreshPurchase($o['metadata']['gift_card']);return true;}
  if(!empty($o['metadata']['gift_redemption'])){$r=query('SELECT booking FROM gift_redemptions WHERE id=?',[$o['metadata']['gift_redemption']])->fetch();if($r&&$r['booking'])giftSyncBooking($r['booking']);return true;}
 }
 $intent=$o['payment_intent']??(str_starts_with($type,'payment_intent.')?($o['id']??null):null);
 if(!$intent&&!empty($o['charge'])){$ch=stripeApi('v1/charges/'.$o['charge'],[],'GET');$intent=$ch['payment_intent']??null;}
 if($intent)foreach(query('SELECT id FROM gift_cards WHERE intent_id=?',[$intent])->fetchAll() as $c){giftRefreshPurchase($c['id']);if(str_starts_with($type,'radar.early_fraud_warning.'))query("UPDATE gift_cards SET status='review',updated=? WHERE id=?",[nowms(),$c['id']]);foreach(query('SELECT booking FROM gift_redemptions WHERE card=? AND booking IS NOT NULL',[$c['id']])->fetchAll() as $r){giftSyncBooking($r['booking']);reconcileReversal($r['booking']);}}
 return false;
}
function giftWorker():void {global $db;
 if(!giftsReady())return;
 query("UPDATE admin_settings SET data=JSON_SET(data,'$.gift_mail_worker_at',?) WHERE id=1",[nowms()]);
 foreach(query("SELECT id FROM gift_cards WHERE status='pending' AND session_id IS NOT NULL ORDER BY updated LIMIT 50")->fetchAll() as $c)try{giftRefreshPurchase($c['id']);}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo gift purchase: '.$e->getMessage());}
 foreach(query("SELECT booking FROM gift_redemptions WHERE status='pending' AND booking IS NOT NULL ORDER BY updated LIMIT 50")->fetchAll() as $r)try{giftSyncBooking($r['booking']);}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo gift redemption: '.$e->getMessage());}
 foreach(query("SELECT id FROM gift_refunds WHERE status='pending' ORDER BY created LIMIT 50")->fetchAll() as $r)try{giftProcessRefund($r['id']);}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo gift refund: '.$e->getMessage());}
 query("INSERT IGNORE INTO gift_deliveries(card,updated) SELECT id,? FROM gift_cards WHERE status='active'",[nowms()]);
 query("INSERT IGNORE INTO gift_buyer_deliveries(card,updated) SELECT id,? FROM gift_cards WHERE status='active' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.buyer_email'))<>''",[nowms()]);
 $mail=giftDeliverPending();if(PHP_SAPI==='cli')echo 'Gift email: sent='.$mail['sent'].' failed='.$mail['failed'].' queued='.$mail['queued'].(!empty($mail['error'])?' error='.$mail['error']:'').PHP_EOL;
}

function giftMailStatus(string $table,string $id):?array {
 if(!in_array($table,['gift_deliveries','gift_buyer_deliveries'],true))throw new RuntimeException('invalid');
 $m=query("SELECT status,attempts,updated,last_error FROM $table WHERE card=?",[$id])->fetch();if(!$m)return null;
 if($m['status']==='pending'&&(int)$m['attempts']>=5)$m['status']='failed';return $m;
}
