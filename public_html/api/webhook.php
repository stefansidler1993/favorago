<?php
require __DIR__.'/bootstrap.php';
require_once __DIR__.'/finance-core.php';
require_once __DIR__.'/tips-core.php';
if($_SERVER['REQUEST_METHOD']!=='POST')out(['error'=>'invalid'],405);
$payload=file_get_contents('php://input');$ts=0;$signatures=[];
foreach(explode(',',$_SERVER['HTTP_STRIPE_SIGNATURE']??'') as $part){$v=explode('=',$part,2);if(count($v)!==2)continue;if($v[0]==='t')$ts=(int)$v[1];if($v[0]==='v1')$signatures[]=$v[1];}
$valid=false;foreach(array_filter([$cfg['stripe_webhook_secret']??'', $cfg['stripe_connect_webhook_secret']??'']) as $secret){$expected=hash_hmac('sha256',$ts.'.'.$payload,$secret);foreach($signatures as $signature)if(hash_equals($expected,$signature))$valid=true;}
if(!$valid||abs(time()-$ts)>300)out(['error'=>'signature'],400);
try {
 requireFeatures();$event=json_decode($payload,true,64,JSON_THROW_ON_ERROR);$type=$event['type']??'';$o=$event['data']['object']??[];$eventId=$event['id']??'';if(!$eventId)out(['error'=>'invalid'],400);
 if(query('SELECT id FROM stripe_events WHERE id=?',[$eventId])->fetch())out(['received'=>true]);
 if(tipWebhook($type,$o)){query('INSERT IGNORE INTO stripe_events VALUES(?,?)',[$eventId,nowms()]);out(['received'=>true]);}
 if(giftWebhook($type,$o)){query('INSERT IGNORE INTO stripe_events VALUES(?,?)',[$eventId,nowms()]);out(['received'=>true]);}
 recurringWebhook($type,$o);
 // Retrieve current external state for mutable objects to tolerate out-of-order events.
 if(str_starts_with($type,'v2.core.account')||$type==='account.updated'){
  $account=$o['id']??$event['related_object']['id']??null;$a=$account?query('SELECT id FROM provider_accounts WHERE stripe_id=?',[$account])->fetch():null;if($a)refreshConnect($a['id']);
 }elseif(str_starts_with($type,'payout.')){
  $a=query('SELECT * FROM provider_accounts WHERE stripe_id=?',[$event['account']??''])->fetch();if($a){$s=stripeApi('v1/payouts/'.$o['id'],[],'GET',null,$a['stripe_id']);$d=json_decode($a['data'],true);recordBankPayout($s,$a['stripe_id']);$d['payouts'][$s['id']]=['amount'=>$s['amount'],'currency'=>$s['currency'],'status'=>$s['status'],'arrival_date'=>$s['arrival_date']];query('UPDATE provider_accounts SET data=?,updated=? WHERE id=?',[json_encode($d),nowms(),$a['id']]);}
 }elseif(str_starts_with($type,'identity.verification_session.')){
  $v=query('SELECT id FROM identity_checks WHERE stripe_id=?',[$o['id']])->fetch();if($v){$s=stripeApi('v1/identity/verification_sessions/'.$o['id'],[],'GET');query('UPDATE identity_checks SET status=?,updated=? WHERE id=?',[$s['status'],nowms(),$v['id']]);}
 }elseif(str_starts_with($type,'customer.subscription.')){
  $s=stripeApi('v1/subscriptions/'.$o['id'],[],'GET');$u=query('SELECT id FROM billing_customers WHERE stripe_id=?',[$s['customer']])->fetch();if($u)query('INSERT INTO billing_subscriptions VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),data=VALUES(data),updated=VALUES(updated)',[$s['id'],$u['id'],$s['status'],json_encode(['cancel_at_period_end'=>$s['cancel_at_period_end'],'items'=>array_map(fn($i)=>['price'=>$i['price']['id'],'quantity'=>$i['quantity']],$s['items']['data'])]),nowms()]);
 }elseif(str_starts_with($type,'checkout.session.')){
  if(($o['mode']??'')==='subscription'){query('INSERT IGNORE INTO stripe_events VALUES(?,?)',[$eventId,nowms()]);out(['received'=>true]);}
  $cash=$o['metadata']['cash_booking']??null;
  if($cash){$db->beginTransaction();$c=query('SELECT * FROM cash_ledger WHERE booking=? FOR UPDATE',[$cash])->fetch();if($c&&$c['session_id']===$o['id']){if(($o['payment_status']??'')==='paid'&&$o['currency']==='chf'&&(int)$o['amount_total']===(int)$c['commission'])query("UPDATE cash_ledger SET status='paid',intent_id=? WHERE booking=? AND status<>'review'",[$o['payment_intent']??null,$cash]);elseif(in_array($type,['checkout.session.expired','checkout.session.async_payment_failed'],true)&&$c['status']!=='paid')query('UPDATE cash_ledger SET session_id=NULL,session_url=NULL,attempt=attempt+1 WHERE booking=?',[$cash]);}$db->commit();}
  else {
   $booking=$o['metadata']['booking_id']??'';$db->beginTransaction();$b=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$booking])->fetch();$p=query('SELECT * FROM payments WHERE session_id=? FOR UPDATE',[$o['id']])->fetch();
   if(!$p||!$b||$p['booking']!==$booking||($o['currency']??'')!=='chf'||(int)$o['amount_total']!==(int)$p['amount'])throw new RuntimeException('Payment mismatch');$d=json_decode($b['data'],true);
   if(in_array($type,['checkout.session.completed','checkout.session.async_payment_succeeded'],true)&&($o['payment_status']??'')==='paid'){
    query("UPDATE payments SET status='paid',intent_id=? WHERE id=?",[$o['payment_intent'],$p['id']]);$d['payment']='paid';query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$booking]);if($p['status']!=='paid')notice($b['customer'],$booking,'paid');$f=financial($booking);$f['invoice_id']=$o['invoice']??null;$f['tax_amount']=$o['total_details']['amount_tax']??0;saveFinancial($booking,$f);
   }elseif(in_array($type,['checkout.session.expired','checkout.session.async_payment_failed'],true)&&!in_array($p['status'],['paid','refunded','partially_refunded','disputed'],true)){query('DELETE FROM payments WHERE id=?',[$p['id']]);}
   $db->commit();if(($o['payment_status']??'')==='paid'){syncBookingPayment($booking);if(!empty($o['invoice'])){$inv=stripeApi('v1/invoices/'.$o['invoice'],[],'GET');$f=financial($booking);$f['invoice_url']=$inv['hosted_invoice_url'];$f['invoice_pdf']=$inv['invoice_pdf'];saveFinancial($booking,$f);}}
  }
 }elseif(str_starts_with($type,'radar.early_fraud_warning.')||str_starts_with($type,'charge.')||str_starts_with($type,'refund.')||str_starts_with($type,'payment_intent.')) {
  $intent=$o['payment_intent']??(str_starts_with($type,'payment_intent.')?$o['id']:null);if(!$intent&&!empty($o['charge'])){$c=stripeApi('v1/charges/'.$o['charge'],[],'GET');$intent=$c['payment_intent']??null;}$linked=$intent?query('SELECT booking FROM payments WHERE intent_id=?',[$intent])->fetchAll():[];
  if($intent&&str_starts_with($type,'radar.early_fraud_warning.')&&workflowsReady())query('INSERT INTO payment_risk_flags VALUES(?,?,?) ON DUPLICATE KEY UPDATE data=VALUES(data),updated=VALUES(updated)',[$intent,json_encode(['event'=>$eventId,'type'=>$type]),nowms()]);
  if($intent){$cashRow=query('SELECT booking FROM cash_ledger WHERE intent_id=?',[$intent])->fetch();if($cashRow){$pi=stripeApi('v1/payment_intents/'.$intent,['expand'=>['latest_charge']],'GET');$charge=$pi['latest_charge']??[];if(is_array($charge)&&(!empty($charge['disputed'])||($charge['amount_refunded']??0)>0))query("UPDATE cash_ledger SET status='review' WHERE booking=?",[$cashRow['booking']]);}}
  foreach($linked as $p){if(str_starts_with($type,'radar.early_fraud_warning.')){ $db->beginTransaction();query('SELECT id FROM bookings WHERE id=? FOR UPDATE',[$p['booking']]);$risk=financial($p['booking']);$risk['risk_hold']=true;saveFinancial($p['booking'],$risk);$db->commit();}syncBookingPayment($p['booking']);reconcileReversal($p['booking']);if(str_starts_with($type,'refund.'))query('UPDATE money_operations SET status=? WHERE external_id=?',[$o['status']??'pending',$o['id']]);}
 }
 query('INSERT IGNORE INTO stripe_events VALUES(?,?)',[$eventId,nowms()]);out(['received'=>true]);
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo webhook: processing failed');out(['error'=>'processing'],500);}
