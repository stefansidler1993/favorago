<?php
// Private payment preparations are not submitted requests.
function isSubmissionDraft(array $row):bool {
 $d=$row['details']??json_decode($row['data']??'{}',true);
 return ($d['submission_draft']??false)===true&&empty($d['cancellation']['requested_at'])&&!in_array(strtolower(trim((string)($row['status']??''))), ['cancelled','canceled','recurring_active'],true);
}
function paymentDispatchPolicy(array $row):bool {
 $d=$row['details']??json_decode($row['data']??'{}',true);
 return ($d['dispatch_after_payment']??false)===true;
}
function bookingDispatchAllowed(array $row):bool {
 if(!paymentDispatchPolicy($row))return true; // Do not rewrite existing contracts.
 $d=$row['details']??json_decode($row['data']??'{}',true);
 return !empty($d['dispatch_paid_at'])&&bookingFundsReady($row);
}
function paidDispatchCandidate(array $row):bool {
 $d=$row['details']??json_decode($row['data']??'{}',true);
 return paymentDispatchPolicy($row)&&empty($d['dispatch_paid_at'])&&empty($d['recurring_requested'])
  &&empty($row['provider'])&&$row['status']==='pending'&&(int)$row['start_at']>time()
  &&($d['estimate']??0)>0&&bookingFundsReady($row)&&!empty(financial($row['id'])['dispatch_payment_verified']);
}
function dispatchPaidBooking(string $id):void {
 global $db;
 if($db->inTransaction())throw new RuntimeException('dispatchTransaction');
 $initial=query('SELECT * FROM bookings WHERE id=?',[$id])->fetch();
 if(!$initial||!paidDispatchCandidate($initial))return;
 $candidates=query('SELECT * FROM profiles WHERE id<>? ORDER BY updated,id',[$initial['customer']])->fetchAll();
 // Lock provider before booking, matching acceptance and schedule operations.
 if(function_exists('orderProfiles210'))$candidates=orderProfiles210($candidates,$initial);
 foreach($candidates as $candidate){
  if(!eligible($candidate,$initial))continue;
  try{
   $db->beginTransaction();$profile=query('SELECT * FROM profiles WHERE id=? FOR UPDATE',[$candidate['id']])->fetch();
   $row=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$id])->fetch();
   if(!$row||!paidDispatchCandidate($row)){$db->commit();return;}
   if(!$profile||!eligible($profile,$row)||providerScheduleConflicts($profile['id'],(int)$row['start_at'],(int)$row['end_at']+(function_exists('travelBuffer210')?travelBuffer210():PROVIDER_TRAVEL_SECONDS),$id)){$db->commit();continue;}
   $d=json_decode($row['data'],true);$d['dispatch_paid_at']=nowms();unset($d['submission_draft']);
   query("UPDATE bookings SET data=?,status='offered',offered=?,expires=?,version=version+1 WHERE id=?",[json_encode($d),$profile['id'],nowms()+(function_exists('offerTime210')?offerTime210($row['service']??''):900000),$id]);
   notice($profile['id'],$id,'offered');notice($row['customer'],$id,'offered');$db->commit();return;
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 // No compatible provider: publish only the paid request, preserving preferred-provider rules.
 try{
  $db->beginTransaction();$row=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$id])->fetch();
  if($row&&paidDispatchCandidate($row)){$d=json_decode($row['data'],true);$d['dispatch_paid_at']=nowms();unset($d['submission_draft']);query('UPDATE bookings SET data=?,offered=NULL,expires=NULL,version=version+1 WHERE id=?',[json_encode($d),$id]);notice($row['customer'],$id,'pending');}
  $db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function recoverPaidDispatches():void {
 $rows=query("SELECT b.id FROM bookings b JOIN payments p ON p.booking=b.id WHERE b.status='pending' AND b.provider IS NULL AND b.start_at>? AND p.status='paid' AND JSON_EXTRACT(b.data,'$.dispatch_after_payment')=true AND JSON_EXTRACT(b.data,'$.dispatch_paid_at') IS NULL ORDER BY b.created LIMIT 50",[time()])->fetchAll();
 foreach($rows as $row){try{syncBookingPayment($row['id']);}catch(Throwable $e){error_log('FavoraGo paid dispatch: retry pending');}}
}
