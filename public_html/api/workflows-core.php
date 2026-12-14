<?php
require_once __DIR__.'/completion-policy.php';
require_once __DIR__.'/earnings-history.php';
require_once __DIR__.'/cash-offsets.php';
require_once __DIR__.'/bank-withdrawals.php';
require_once __DIR__.'/manual-bank.php';
function workflowsReady():bool {static $ready=null;if($ready!==null)return $ready;try{query('SELECT booking FROM withdrawal_requests LIMIT 1');query('SELECT id FROM recurring_packages LIMIT 1');query('SELECT invoice FROM recurring_cycles LIMIT 1');query('SELECT id FROM recurring_enrollments LIMIT 1');query('SELECT intent_id FROM payment_risk_flags LIMIT 1');return $ready=true;}catch(Throwable $e){return $ready=false;}}
function requireWorkflows():void {if(!workflowsReady())throw new RuntimeException('workflowsMigration');}
function earningsRows(string $id):array {return query("SELECT b.*,p.status pay_status,p.amount paid_amount,p.intent_id,f.data finance,s.amount settled_amount FROM bookings b LEFT JOIN payments p ON p.booking=b.id LEFT JOIN financial_records f ON f.booking=b.id LEFT JOIN manual_settlements s ON s.booking=b.id WHERE b.provider=? AND b.status='completed' ORDER BY b.created",[$id])->fetchAll();}
function earningsBucket(array $row,?array $request):array {
 $d=json_decode($row['data'],true);$f=json_decode($row['finance']??'{}',true)?:[];$amount=providerNet($d);$net=$amount===null?0:(int)round($amount*100);
 if(!empty($f['cash_offset_only']))return ['cashOffset',max(0,(int)($f['cash_offset_amount']??0)-(int)($f['cash_offset_restored']??0))];
 if(isset($row['settled_amount']))return ['manualPaid',(int)$row['settled_amount']];
 if(!empty($f['transfer_id']))return ['transferred',max(0,(int)($f['transfer_amount']??$net)-(int)($f['transfer_reversed']??0))];
 if(($d['payment']??'')==='cash_paid')return ['cashReceived',$net];
 if(!empty($d['completion_hold'])||$amount===null||!empty($f['risk_hold'])||!empty($f['disputed'])||($f['refunded']??0)>0||in_array($row['pay_status']??'', ['refunded','partially_refunded','disputed'],true))return ['held',$net];
 if(($row['pay_status']??'')!=='paid'||empty($row['intent_id']))return ['awaitingCustomer',$net];
 if($request&&in_array($request['status'],['requested','approved','processing'],true))return ['requested',(int)$request['amount']];
 return ['available',$net];
}
function earningsOverview(string $id):array {
 $requests=workflowsReady()?query('SELECT * FROM withdrawal_requests WHERE provider=? ORDER BY created DESC',[$id])->fetchAll():[];$by=[];foreach($requests as $r)$by[$r['booking']]=$r;
 $totals=array_fill_keys(['awaitingCustomer','available','requested','transferred','manualPaid','cashReceived','held','cashDebt','cashOffset'],0);
 $history=[];foreach(earningsRows($id) as $row){[$key,$amount]=earningsBucket($row,$by[$row['id']]??null);$totals[$key]+=$amount;if($key!=='cashOffset'){$of=json_decode($row['finance']??'{}',true)?:[];$totals['cashOffset']+=max(0,(int)($of['cash_offset_amount']??0)-(int)($of['cash_offset_restored']??0));}$serviceNet=providerNet(json_decode($row['data'],true)?:[]);$history[]=earningsHistoryEntry($row,$key,$amount,$serviceNet===null?null:(int)round($serviceNet*100));}
 $totals['cashDebt']=(int)query("SELECT COALESCE(SUM(commission),0) FROM cash_ledger WHERE provider=? AND status<>'paid'",[$id])->fetchColumn();
 $a=connectedAccount($id);$account=$a?json_decode($a['data'],true):[];$payouts=[];foreach($account['payouts']??[] as $key=>$p)$payouts[]=['id'=>$key]+$p;
 return ['cashOffsetPreview'=>cashOffsetPreview($id,(int)$totals['available']),'bankWithdrawals'=>bankWithdrawalsReady()?bankWithdrawalHistory($id):[],'history'=>$history,'totals'=>$totals,'requests'=>$requests,'payouts'=>$payouts,'ready'=>workflowsReady()];
}
function requestWithdrawals(array $u):void {
 global $db;requireWorkflows();verifiedPhone($u['id']);if(!providerApproved($u['id']))throw new RuntimeException('ineligible');
 $checks=providerChecklist($u['id']);foreach(['phone','email','photo','identity','approval'] as $check)if(empty($checks[$check]))throw new RuntimeException('verificationIncomplete');
 if(empty($checks['bank'])&&!providerBank($u['id']))throw new RuntimeException('manualBankMissing');
 throttle('withdraw:'.$u['id'],3,300);
 $db->beginTransaction();query('SELECT id FROM profiles WHERE id=? FOR UPDATE',[$u['id']]);$count=0;
 foreach(earningsRows($u['id']) as $row){
  // Serialize against payments, refunds and administrator decisions.
  query('SELECT id FROM bookings WHERE id=? FOR UPDATE',[$row['id']]);$fresh=query("SELECT b.*,p.status pay_status,p.amount paid_amount,p.intent_id,f.data finance,s.amount settled_amount FROM bookings b LEFT JOIN payments p ON p.booking=b.id LEFT JOIN financial_records f ON f.booking=b.id LEFT JOIN manual_settlements s ON s.booking=b.id WHERE b.id=? FOR UPDATE",[$row['id']])->fetch();
  $req=query('SELECT * FROM withdrawal_requests WHERE booking=? FOR UPDATE',[$row['id']])->fetch()?:null;[$bucket,$amount]=earningsBucket($fresh,$req);
  if(bankWithdrawalFor($row['id'])||$bucket!=='available'||$amount<=0)continue;
  query("INSERT INTO withdrawal_requests(booking,provider,amount,status,created,updated) VALUES(?,?,?,'requested',?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount),status='requested',reason='',actor=NULL,version=version+1,updated=VALUES(updated)",[$row['id'],$u['id'],$amount,nowms(),nowms()]);$count++;
 }
 if(!$count){$db->rollBack();throw new RuntimeException('noEligibleEarnings');}
 featureAudit($u['id'],'withdrawalRequested',$u['id'],['bookings'=>$count]);notice($u['id'],'','withdrawalRequested');$db->commit();out(['ok'=>true]);
}
function rejectWithdrawalGroup(array $u,array $input,bool $reactivate=false):void {
 global $db;requireWorkflows();if(!allowStaff($u,'finance'))out(['error'=>'forbidden'],403);
 $provider=clean($input['provider']??'',32);$reason=clean($input['reason']??'',1000);$items=$input['items']??[];
 if(!$provider||!$reason||($input['confirmed']??false)!==true||!is_array($items)||!count($items)||count($items)>1000)throw new RuntimeException('invalid');
 $seen=[];foreach($items as $item){if(!is_array($item)||!is_string($item['booking']??null)||!preg_match('/^[a-f0-9]{32}$/',$item['booking'])||!is_int($item['version']??null)||isset($seen[$item['booking']]))throw new RuntimeException('invalid');$seen[$item['booking']]=true;}
 usort($items,fn($a,$b)=>strcmp($a['booking'],$b['booking']));
 $db->beginTransaction();
 try{
  query('SELECT id FROM profiles WHERE id=? FOR UPDATE',[$provider]);
  foreach($items as $item){
   $id=$item['booking'];query('SELECT id FROM bookings WHERE id=? FOR UPDATE',[$id]);
   $r=query('SELECT * FROM withdrawal_requests WHERE booking=? FOR UPDATE',[$id])->fetch();
   if(!$r||$r['provider']!==$provider||(int)$r['version']!==$item['version']||!in_array($r['status'],$reactivate?['rejected']:['requested','blocked'],true)||bankWithdrawalFor($id))throw new RuntimeException('conflict');
   if(query("SELECT id FROM money_operations WHERE booking=? AND kind='transfer'",[$id])->fetch()||query('SELECT id FROM manual_settlements WHERE booking=?',[$id])->fetch())throw new RuntimeException('reconciliationRequired');
  }
  foreach($items as $item){$id=$item['booking'];query("UPDATE withdrawal_requests SET status=?,reason=?,actor=?,version=version+1,updated=? WHERE booking=?",[$reactivate?'requested':'rejected',$reason,$u['id'],nowms(),$id]);featureAudit($u['id'],'withdrawalDecision',$id,['decision'=>$reactivate?'reactivate':'reject','reason'=>$reason,'group_provider'=>$provider]);notice($provider,$id,$reactivate?'withdrawalReactivated':'withdrawalRejected');}
  $db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 out(['ok'=>true]);
}
function decideWithdrawal(array $u,array $b):void {
 global $db;requireWorkflows();if(!allowStaff($u,'finance'))out(['error'=>'forbidden'],403);$id=clean($b['id']??'',32);$decision=$b['decision']??'';$reason=clean($b['reason']??'',1000);
 if(!in_array($decision,['approve','reject','retry'],true)||!$reason)throw new RuntimeException('invalid');
 if(bankWithdrawalFor($id))throw new RuntimeException('conflict');
 $db->beginTransaction();query('SELECT id FROM bookings WHERE id=? FOR UPDATE',[$id]);if(bankWithdrawalFor($id))throw new RuntimeException('conflict');$r=query('SELECT * FROM withdrawal_requests WHERE booking=? FOR UPDATE',[$id])->fetch();
 if(!$r||(int)$r['version']!==($b['version']??-1)||!in_array($r['status'],['requested','blocked','rejected'],true))throw new RuntimeException('conflict');
 // A rejection cannot cancel an operation already submitted to Stripe.
 if($decision==='reject'&&query("SELECT id FROM money_operations WHERE booking=? AND kind='transfer'",[$id])->fetch())throw new RuntimeException('reconciliationRequired');
 $status=$decision==='reject'?'rejected':'approved';query('UPDATE withdrawal_requests SET status=?,reason=?,actor=?,version=version+1,updated=? WHERE booking=?',[$status,$reason,$u['id'],nowms(),$id]);featureAudit($u['id'],'withdrawalDecision',$id,['decision'=>$decision,'reason'=>$reason,'amount'=>$r['amount']]);notice($r['provider'],$id,$status==='rejected'?'withdrawalRejected':'withdrawalApproved');$db->commit();
 if($status==='approved')processApprovedWithdrawal($id);
 out(['ok'=>true]);
}
function processApprovedWithdrawal(string $id):void {
 if(bankWithdrawalFor($id))return;
 try{transferBooking($id);$f=financial($id);if(!empty($f['transfer_id'])||!empty($f['cash_offset_only']))query("UPDATE withdrawal_requests SET status='transferred',version=version+1,updated=? WHERE booking=?",[nowms(),$id]);else query("UPDATE withdrawal_requests SET status='blocked',reason='withdrawalNotReady',version=version+1,updated=? WHERE booking=? AND status IN ('approved','processing')",[nowms(),$id]);}
 catch(Throwable $e){global $db;if($db->inTransaction())$db->rollBack();error_log('FavoraGo withdrawal: '.$e->getMessage());query("UPDATE withdrawal_requests SET status='blocked',reason='withdrawalRetryReview',version=version+1,updated=? WHERE booking=? AND status IN ('approved','processing')",[nowms(),$id]);}
}

function intentRiskHeld(string $intent):bool {return workflowsReady()&&(bool)query('SELECT intent_id FROM payment_risk_flags WHERE intent_id=?',[$intent])->fetchColumn();}

// New individual bookings and monthly visits require confirmed funds before work.
function requiresPrepayment(array $d):bool {return ($d['payment_policy']??'')==='prepaid'||!empty($d['recurring_invoice']);}
function bookingFundsReady(array $row):bool {
 $d=$row['details']??json_decode($row['data'],true);
 if(($d['payment_policy']??'')==='cash')return cashBookingAuthorized($row,$d)&&!bookingPaymentLocked($row['id'])&&(in_array($row['status'],['onway','active','completion','completed'],true)||cashEligible($row['provider'],$row['customer']));
 if(!requiresPrepayment($d))return true; // Preserve existing contracts, including agreed cash bookings.
 $p=query('SELECT * FROM payments WHERE booking=?',[$row['id']])->fetch();$f=financial($row['id']);
 if(($p['method']??'')==='gift'){return $p['status']==='paid'&&(int)$p['amount']===(int)round(($d['estimate']??0)*100)&&($d['payment']??'')==='paid'&&!empty($f['paid'])&&empty($f['risk_hold'])&&empty($f['refunded'])&&empty($f['disputed']);}
 return $p&&$p['status']==='paid'&&!empty($p['intent_id'])&&(int)$p['amount']===(int)round(($d['estimate']??0)*100)&&($d['payment']??'')==='paid'&&empty($f['risk_hold'])&&empty($f['disputed'])&&empty($f['refunded'])&&!intentRiskHeld($p['intent_id']);
}
function bookingPaymentLocked(string $id):bool {return (bool)query('SELECT id FROM payments WHERE booking=?',[$id])->fetchColumn();}

function bookingHasOpenIssue(string $id):bool {return (bool)query("SELECT id FROM tickets WHERE JSON_UNQUOTE(JSON_EXTRACT(data,'$.booking'))=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.status'))='open' LIMIT 1",[$id])->fetchColumn();}
function autoConfirmCompleted(int $now):int {
 global $db;$count=0;
 $rows=query("SELECT id FROM bookings WHERE status='completion' AND COALESCE(NULLIF(CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.completed_reported_at')) AS UNSIGNED),0)+(CASE WHEN CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.routing.confirm_hours')) AS SIGNED) BETWEEN 1 AND 168 THEN CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.routing.confirm_hours')) AS SIGNED) ELSE 24 END)*3600000,CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.auto_confirm_at')) AS UNSIGNED))<=? AND COALESCE(JSON_EXTRACT(data,'$.completion_hold'),false)<>true AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.extra.status')),'')<>'pending' AND NOT EXISTS (SELECT 1 FROM tickets t WHERE JSON_UNQUOTE(JSON_EXTRACT(t.data,'$.booking'))=bookings.id AND JSON_UNQUOTE(JSON_EXTRACT(t.data,'$.status'))='open') ORDER BY created LIMIT 100",[$now])->fetchAll();
 foreach($rows as $entry){try{$db->beginTransaction();$row=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$entry['id']])->fetch();$d=json_decode($row['data'],true);
 if(!completionCanAutoConfirm($row,$now,bookingHasOpenIssue($row['id']),bookingFundsReady($row))){$db->commit();continue;}
 $d['auto_confirm_at']=completionDeadline($d);$d['confirmed_at']=$now;$d['confirmation_method']='automatic_'.confirmationHours210($d).'h';query("UPDATE bookings SET status='completed',data=?,version=version+1 WHERE id=?",[json_encode($d),$row['id']]);featureAudit('system','autoConfirmCompletion',$row['id'],['reported_at'=>$d['completed_reported_at']??null,'deadline'=>$d['auto_confirm_at']]);notice($row['customer'],$row['id'],'completed');if($row['provider'])notice($row['provider'],$row['id'],'completed');$db->commit();$count++;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo automatic completion: '.$e->getMessage());}}
 return $count;
}
