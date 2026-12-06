<?php
// One bank payout per approved group; individual transfers retain refund attribution.
function bankWithdrawalsReady():bool {
 static $ready=null;if($ready!==null)return $ready;
 try{query('SELECT id FROM bank_withdrawals LIMIT 1');query('SELECT booking FROM bank_withdrawal_items LIMIT 1');return $ready=true;}catch(Throwable $e){return $ready=false;}
}
function bankWithdrawalFor(string $booking):?string {
 return bankWithdrawalsReady()?(query('SELECT withdrawal FROM bank_withdrawal_items WHERE booking=?',[$booking])->fetchColumn()?:null):null;
}
function bankWithdrawalBusy(string $booking):bool {
 $id=bankWithdrawalFor($booking);return $id&&(query('SELECT status FROM bank_withdrawals WHERE id=?',[$id])->fetchColumn()!=='paid');
}
function bankWithdrawalCandidates():array {
 if(!workflowsReady())return [];
 $sql="SELECT w.*,u.name,b.service,EXISTS(SELECT 1 FROM money_operations m WHERE m.booking=w.booking AND m.kind='transfer') legacyTransfer FROM withdrawal_requests w JOIN users u ON u.id=w.provider JOIN bookings b ON b.id=w.booking";
 if(bankWithdrawalsReady())$sql.=' LEFT JOIN bank_withdrawal_items i ON i.booking=w.booking WHERE i.booking IS NULL';
 return query($sql.' ORDER BY w.created DESC')->fetchAll();
}
function bankWithdrawalHistory(?string $provider=null):array {
 $rows=query('SELECT w.id,w.provider,w.account,w.amount,w.status,w.reason,w.payout_id,w.arrival_date,w.created,u.name FROM bank_withdrawals w JOIN users u ON u.id=w.provider'.($provider?' WHERE w.provider=?':'').' ORDER BY w.created DESC LIMIT 200',$provider?[$provider]:[])->fetchAll();
 foreach($rows as &$row){$row['cash_offset']=cashOffsetsReady()?(int)query('SELECT COALESCE(SUM(s.offset_amount),0) FROM cash_offset_settlements s JOIN bank_withdrawal_items i ON i.booking=s.booking WHERE i.withdrawal=?',[$row['id']])->fetchColumn():0;$row['gross_amount']=(int)$row['amount']+$row['cash_offset'];$row['items']=query('SELECT i.booking,i.amount,b.service FROM bank_withdrawal_items i JOIN bookings b ON b.id=i.booking WHERE i.withdrawal=? ORDER BY i.booking',[$row['id']])->fetchAll();}
 return $rows;
}
function approveBankWithdrawal(array $u,array $input):void {
 global $db;
 if(!allowStaff($u,'finance'))out(['error'=>'forbidden'],403);
 if(!bankWithdrawalsReady())throw new RuntimeException('bankWithdrawalsMigration');
 $manual=($input['method']??'')==='manual';if($manual){if(!manualBankReady())throw new RuntimeException('manualBankMigration');if(!cashOffsetsReady())throw new RuntimeException('cashOffsetsMigration');bankCipherKey();}else{financeEnabled('connect_enabled');financeEnabled('connect_responsibilities_accepted');}
 $provider=clean($input['provider']??'',32);$items=$input['items']??[];
 if(!is_array($items)||!count($items)||count($items)>1000)throw new RuntimeException('invalid');
 $ids=array_column($items,'booking');if(count(array_unique($ids))!==count($items))throw new RuntimeException('invalid');
 usort($items,fn($a,$b)=>strcmp($a['booking'],$b['booking']));
 $account=$manual?['stripe_id'=>'manual']:connectedAccount($provider);if(!$account||empty($account['stripe_id'])||!providerApproved($provider))throw new RuntimeException('ineligible');
 $db->beginTransaction();query('SELECT id FROM profiles WHERE id=? FOR UPDATE',[$provider]);
 $bank=null;if($manual){$bank=query('SELECT details FROM provider_bank_details WHERE provider=? FOR UPDATE',[$provider])->fetch();if(!$bank)throw new RuntimeException('manualBankMissing');openBank($bank['details']);}
 // Serialize approvals for this provider, including double-clicks from another administrator.
 if(query("SELECT id FROM bank_withdrawals WHERE provider=? AND status<>'paid' AND NOT(account='manual' AND status='canceled')",[$provider])->fetch())throw new RuntimeException('bankWithdrawalActive');
 $total=0;$batch=uid();
 foreach($items as $item){
  $id=clean($item['booking']??'',32);$b=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$id])->fetch();
  $w=query('SELECT * FROM withdrawal_requests WHERE booking=? FOR UPDATE',[$id])->fetch();
  if(!$w||!$b||$w['provider']!==$provider||$b['provider']!==$provider||$b['status']!=='completed'||(int)$w['version']!==($item['version']??-1)||!in_array($w['status'],['requested','blocked','rejected'],true)||bankWithdrawalFor($id))throw new RuntimeException('conflict');
  if($manual&&query('SELECT booking FROM cash_offset_settlements WHERE booking=?',[$id])->fetch())throw new RuntimeException('reconciliationRequired');
  // Historical transfers cannot be regrouped: they may already have reached the bank.
  if(query("SELECT id FROM money_operations WHERE booking=? AND kind IN ('transfer','refund')",[$id])->fetch()||query('SELECT id FROM manual_settlements WHERE booking=?',[$id])->fetch()||!empty(financial($id)['transfer_id']))throw new RuntimeException('reconciliationRequired');
  $d=json_decode($b['data'],true);$p=query('SELECT * FROM payments WHERE booking=?',[$id])->fetch();
  $net=(int)round((float)(providerNet($d)??0)*100);
  if(!$p||$p['status']!=='paid'||!bookingFundsReady($b)||!empty($d['completion_hold'])||bookingHasOpenIssue($id)||$net<=0||$net!==(int)$w['amount'])throw new RuntimeException('conflict');
  $total+=$net;
  query('INSERT INTO bank_withdrawal_items(booking,withdrawal,amount) VALUES(?,?,?)',[$id,$batch,$net]);
  query("UPDATE withdrawal_requests SET status='approved',reason='',actor=?,version=version+1,updated=? WHERE booking=?",[$u['id'],nowms(),$id]);
 }
 query("INSERT INTO bank_withdrawals(id,provider,account,amount,actor,created,updated) VALUES(?,?,?,?,?,?,?)",[$batch,$provider,$account['stripe_id'],$total,$u['id'],nowms(),nowms()]);
 if($manual){query("UPDATE bank_withdrawals SET status='manual_ready',payload=? WHERE id=?",[json_encode(['manual_bank'=>$bank['details']]),$batch]);foreach($items as $item){$w=query('SELECT amount FROM withdrawal_requests WHERE booking=?',[$item['booking']])->fetch();reserveCashOffset($item['booking'],$provider,(int)$w['amount'],$batch);}}
 featureAudit($u['id'],'bankWithdrawalApproved',$batch,['provider'=>$provider,'amount'=>$total,'bookings'=>$ids,'manualPayoutSchedule'=>!$manual,'method'=>$manual?'manual':'stripe']);
 $db->commit();if(!$manual)processBankWithdrawal($batch);
}
function recordBankPayout(array $p,string $account):void {
 if(!bankWithdrawalsReady())return;
 $id=$p['metadata']['withdrawal_id']??'';
 $b=query('SELECT * FROM bank_withdrawals WHERE id=? AND account=?',[$id,$account])->fetch();
 if(!$b||(int)$p['amount']!==(int)$b['amount']||($p['currency']??'')!=='chf'||($p['destination']??'')!==(json_decode($b['payload']??'{}',true)['destination']??null)||(!empty($b['payout_id'])&&$b['payout_id']!==$p['id']))return;
 if(in_array($b['status'],['paid','failed','canceled'],true)&&in_array($p['status']??'',['pending','in_transit'],true))return;
 if(!in_array($p['status']??'',['pending','in_transit','paid','failed','canceled'],true))return;
 query("UPDATE bank_withdrawals SET payout_id=?,status=?,arrival_date=?,reason=?,updated=? WHERE id=? AND (status NOT IN ('paid','failed','canceled') OR (status='paid' AND ? IN ('paid','failed','canceled')))",[$p['id'],$p['status'],$p['arrival_date']??null,in_array($p['status'],['failed','canceled'],true)?'bankWithdrawalFailed':'',nowms(),$id,$p['status']]);
}
function batchFundsSafe(string $id):bool {
 $b=query('SELECT * FROM bookings WHERE id=?',[$id])->fetch();if(!$b)return false;
 $d=json_decode($b['data'],true);$f=financial($id);$p=query('SELECT * FROM payments WHERE booking=?',[$id])->fetch();
 return $b['status']==='completed'&&empty($d['completion_hold'])&&!bookingHasOpenIssue($id)&&$p&&$p['status']==='paid'&&!empty($f['paid'])&&empty($f['refunded'])&&empty($f['disputed'])&&empty($f['risk_hold'])&&!intentRiskHeld($p['intent_id']??'')&&!query("SELECT id FROM money_operations WHERE booking=? AND kind='refund'",[$id])->fetch();
}
function processBankWithdrawal(string $id):void {
 global $db;
 if(!bankWithdrawalsReady())return;
 $batch=query('SELECT * FROM bank_withdrawals WHERE id=?',[$id])->fetch();if(!$batch||$batch['account']==='manual')return;
 $lock='fg-bank-'.$batch['provider'];if((int)query('SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()!==1)return;
 try{
  $batch=query('SELECT * FROM bank_withdrawals WHERE id=?',[$id])->fetch();
  if(in_array($batch['status'],['paid','failed','canceled'],true))return;
  financeEnabled('connect_enabled');financeEnabled('connect_responsibilities_accepted');
  if($batch['payout_id']){recordBankPayout(stripeApi('v1/payouts/'.$batch['payout_id'],[],'GET',null,$batch['account']),$batch['account']);return;}
  // A persisted request with an unknown outcome must only replay its exact payload.
  if($batch['submitted']){
   if((int)$batch['submitted']<nowms()-23*3600000)throw new RuntimeException('reconciliationRequired');
   $p=stripeApi('v1/payouts',json_decode($batch['payload'],true),'POST','bank-withdrawal-'.$id,$batch['account']);
   recordBankPayout($p,$batch['account']);return;
  }
  if(!providerApproved($batch['provider']))throw new RuntimeException('ineligible');
  $current=connectedAccount($batch['provider']);if(($current['stripe_id']??'')!==$batch['account'])throw new RuntimeException('reconciliationRequired');
  $ready=refreshConnect($batch['provider']);if(empty($ready['ready'])||empty($ready['payoutsEnabled']))throw new RuntimeException('bankWithdrawalNotReady');
  // Use Balance Settings for Accounts v2. Approval explicitly enables manual payouts.
  $settings=stripeApi('v1/balance_settings',[],'GET',null,$batch['account']);
  if(($settings['payments']['payouts']['schedule']['interval']??'')!=='manual'){
   stripeApi('v1/balance_settings',['payments'=>['payouts'=>['schedule'=>['interval'=>'manual']]]],'POST',null,$batch['account']);
   $settings=stripeApi('v1/balance_settings',[],'GET',null,$batch['account']);
   if(($settings['payments']['payouts']['schedule']['interval']??'')!=='manual')throw new RuntimeException('bankWithdrawalNotReady');
  }
  $banks=stripeApi('v1/accounts/'.$batch['account'].'/external_accounts',['object'=>'bank_account','limit'=>100],'GET');$destination=null;
  foreach($banks['data']??[] as $bank)if(($bank['currency']??'')==='chf'&&!empty($bank['default_for_currency'])&&!in_array($bank['status']??'',['errored','verification_failed'],true))$destination=$bank['id'];
  if(!$destination)throw new RuntimeException('bankWithdrawalNotReady');
  $items=query('SELECT * FROM bank_withdrawal_items WHERE withdrawal=? ORDER BY booking',[$id])->fetchAll();
  if(!$items||array_sum(array_column($items,'amount'))!==(int)$batch['amount'])throw new RuntimeException('reconciliationRequired');
  foreach($items as $item){
   $booking=$item['booking'];syncBookingPayment($booking);
   if(!batchFundsSafe($booking))throw new RuntimeException('bankWithdrawalReview');
   $f=financial($booking);
   if(empty($f['transfer_id'])&&empty($f['cash_offset_only']))transferBooking($booking,$id);
   $item=query('SELECT * FROM bank_withdrawal_items WHERE booking=?',[$booking])->fetch();$f=financial($booking);if((empty($f['cash_offset_only'])&&(empty($f['transfer_id'])||(int)$f['transfer_amount']!==(int)$item['amount']))||(!empty($f['cash_offset_only'])&&(int)$item['amount']!==0)||!empty($f['transfer_reversed'])||!empty($f['cash_offset_restored']))throw new RuntimeException('bankWithdrawalReview');
  }
  foreach($items as $item)query("UPDATE withdrawal_requests SET status='transferred',updated=? WHERE booking=?",[nowms(),$item['booking']]);
  $batch=query('SELECT * FROM bank_withdrawals WHERE id=?',[$id])->fetch();
  if((int)$batch['amount']===0){query("UPDATE bank_withdrawals SET status='paid',reason='cashOffsetOnly',updated=? WHERE id=?",[nowms(),$id]);return;}
  $balance=stripeApi('v1/balance',[],'GET',null,$batch['account']);$available=0;$card=0;
  foreach($balance['available']??[] as $v)if(($v['currency']??'')==='chf'){$available+=(int)$v['amount'];$card+=(int)($v['source_types']['card']??0);}
  if(min($available,$card)<(int)$batch['amount']){query("UPDATE bank_withdrawals SET status='waiting',reason='bankWithdrawalWaiting',updated=? WHERE id=?",[nowms(),$id]);return;}
  $payload=['amount'=>(int)$batch['amount'],'currency'=>'chf','method'=>'standard','source_type'=>'card','destination'=>$destination,'metadata'=>['withdrawal_id'=>$id]];
  $db->beginTransaction();
  foreach($items as $item){query('SELECT id FROM bookings WHERE id=? FOR UPDATE',[$item['booking']]);if(!batchFundsSafe($item['booking']))throw new RuntimeException('bankWithdrawalReview');}
  query("UPDATE bank_withdrawals SET status='processing',reason='',payload=?,submitted=?,updated=? WHERE id=?",[json_encode($payload),nowms(),nowms(),$id]);$db->commit();
  $p=stripeApi('v1/payouts',$payload,'POST','bank-withdrawal-'.$id,$batch['account']);recordBankPayout($p,$batch['account']);
 }catch(Throwable $e){
  if($db->inTransaction())$db->rollBack();error_log('FavoraGo bank withdrawal '.$id.': '.$e->getMessage());
  $reason=in_array($e->getMessage(),['reconciliationRequired','bankWithdrawalNotReady','bankWithdrawalReview','ineligible','cashOffsetReview','cashOffsetsMigration'],true)?$e->getMessage():'bankWithdrawalRetry';
  query("UPDATE bank_withdrawals SET status='review',reason=?,updated=? WHERE id=? AND payout_id IS NULL",[$reason,nowms(),$id]);
 }finally{query('SELECT RELEASE_LOCK(?)',[$lock]);}
}

function pendingWithdrawalProviders():int {
 if(!workflowsReady())return 0;
 if(!bankWithdrawalsReady())return (int)query("SELECT COUNT(DISTINCT provider) FROM withdrawal_requests WHERE status IN ('requested','approved','processing','blocked')")->fetchColumn();
 return (int)query("SELECT COUNT(DISTINCT provider) FROM (SELECT w.provider FROM withdrawal_requests w LEFT JOIN bank_withdrawal_items i ON i.booking=w.booking WHERE i.booking IS NULL AND w.status IN ('requested','approved','processing','blocked') UNION SELECT provider FROM bank_withdrawals WHERE status<>'paid' AND NOT(account='manual' AND status='canceled')) AS pending_providers")->fetchColumn();
}
