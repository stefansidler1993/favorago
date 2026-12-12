<?php
// Read-only Stripe lookups; settlement uses the existing locked reconciliation path.
function recoverPendingBookingPayment(array $payment):bool {
 $booking=$payment['booking'];
 if(!in_array($payment['status'],['pending','creating'],true)||in_array($payment['method']??'',['package','gift'],true))return false;
 $intent=$payment['intent_id']??null;
 if(!$intent){
  if(empty($payment['session_id']))return false;
  $session=stripeApi('v1/checkout/sessions/'.rawurlencode($payment['session_id']),[],'GET');
  if(($session['payment_status']??'')!=='paid')return false;
  $intent=checkoutRecoveryIntent($session,$payment,$booking);
 }
 $pi=stripeApi('v1/payment_intents/'.rawurlencode($intent),['expand'=>['latest_charge']],'GET');
 if(($pi['status']??'')!=='succeeded')return false;
 $charge=$pi['latest_charge']??null;
 if(!is_array($charge)||empty($charge['paid']))throw new RuntimeException('paymentReview');
 $verified=$payment;$verified['intent_id']=$intent;
 validateRecoveredIntent($pi,$charge,$verified,$booking);
 $result=syncBookingPayment($booking);
 return !empty($result['paid']);
}
function recoverPendingPaymentsBatch(string $cursor):array {
 global $db;
 if(!preg_match('/^[a-f0-9]{0,32}$/',$cursor))$cursor='';
 $rows=query("SELECT p.* FROM payments p INNER JOIN bookings b ON b.id=p.booking WHERE p.status IN ('pending','creating') AND p.method NOT IN ('package','gift') AND (NULLIF(p.intent_id,'') IS NOT NULL OR NULLIF(p.session_id,'') IS NOT NULL) AND p.id>? ORDER BY p.id LIMIT 20",[$cursor])->fetchAll();
 $result=['cursor'=>'','checked'=>0,'recovered'=>0,'failed'=>0];
 foreach($rows as $row){
  $result['cursor']=$row['id'];$result['checked']++;
  try{if(recoverPendingBookingPayment($row))$result['recovered']++;}
  catch(Throwable $e){if($db->inTransaction())$db->rollBack();$result['failed']++;error_log('FavoraGo pending payment [booking='.$row['booking'].']: '.$e->getMessage());}
 }
 // Advance even past failures/open sessions so older records cannot block the queue.
 if(count($rows)<20)$result['cursor']='';
 return $result;
}
