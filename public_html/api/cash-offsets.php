<?php
// All amounts are integer CHF cents. A settlement is immutable once reserved.
function cashOffsetsReady():bool {
 static $ready=null;if($ready!==null)return $ready;
 try{query('SELECT booking FROM cash_offset_settlements LIMIT 1');query('SELECT earning_booking FROM cash_offset_items LIMIT 1');return $ready=true;}catch(Throwable $e){return $ready=false;}
}
function cashOffsetSplit(int $gross,array $debts):array {
 if($gross<0)throw new RuntimeException('invalid');$remaining=$gross;$items=[];
 foreach($debts as $d){$owed=max(0,(int)$d['commission']);$take=min($remaining,$owed);if($take){$items[]=['booking'=>$d['booking'],'amount'=>$take];$remaining-=$take;}if(!$remaining)break;}
 return ['gross'=>$gross,'offset_amount'=>$gross-$remaining,'net'=>$remaining,'items'=>$items];
}
function cashOffsetPreview(string $provider,int $gross):array {
 $debt=(int)query("SELECT COALESCE(SUM(commission),0) FROM cash_ledger WHERE provider=? AND status<>'paid'",[$provider])->fetchColumn();
 $blocked=(bool)query("SELECT booking FROM cash_ledger WHERE provider=? AND status<>'paid' AND (status='review' OR session_id IS NOT NULL) LIMIT 1",[$provider])->fetch();
 return ['gross'=>max(0,$gross),'debt'=>$debt,'deduction'=>min(max(0,$gross),max(0,$debt)),'net'=>max(0,$gross-$debt),'blocked'=>$blocked,'ready'=>cashOffsetsReady()];
}
// Caller owns an active transaction and the earnings booking lock. Debt rows
// are locked in deterministic order so two workers cannot use the same debt.
function reserveCashOffset(string $booking,string $provider,int $gross,?string $batch):array {
 global $db;if(!$db->inTransaction())throw new RuntimeException('conflict');
 if(!cashOffsetsReady())throw new RuntimeException('cashOffsetsMigration');
 $existing=query('SELECT * FROM cash_offset_settlements WHERE booking=? FOR UPDATE',[$booking])->fetch();
 if($existing){if($existing['provider']!==$provider||(int)$existing['gross']!==$gross||(int)$existing['restored']>0)throw new RuntimeException('reconciliationRequired');return $existing;}
 // Previously submitted transfers retain their original payload/idempotency key.
 if(query("SELECT id FROM money_operations WHERE booking=? AND kind='transfer'",[$booking])->fetch())return ['gross'=>$gross,'offset_amount'=>0,'net'=>$gross];
 $debts=query("SELECT * FROM cash_ledger WHERE provider=? AND status<>'paid' ORDER BY booking FOR UPDATE",[$provider])->fetchAll();
 foreach($debts as $d)if($d['status']==='review'||!empty($d['session_id']))throw new RuntimeException('cashOffsetReview');
 $plan=cashOffsetSplit($gross,$debts);
 query('INSERT INTO cash_offset_settlements(booking,provider,gross,offset_amount,net,created) VALUES(?,?,?,?,?,?)',[$booking,$provider,$gross,$plan['offset_amount'],$plan['net'],nowms()]);
 foreach($plan['items'] as $i){
  query('INSERT INTO cash_offset_items(earning_booking,cash_booking,amount) VALUES(?,?,?)',[$booking,$i['booking'],$i['amount']]);
  query("UPDATE cash_ledger SET status=IF(commission=?,'paid','due'),commission=commission-? WHERE booking=?",[$i['amount'],$i['amount'],$i['booking']]);
 }
 if($batch&&$plan['offset_amount']){
  query('UPDATE bank_withdrawal_items SET amount=? WHERE booking=? AND withdrawal=?',[$plan['net'],$booking,$batch]);
  query('UPDATE bank_withdrawals SET amount=amount-?,updated=? WHERE id=?',[$plan['offset_amount'],nowms(),$batch]);
 }
 $f=financial($booking);$f['cash_offset_amount']=$plan['offset_amount'];$f['cash_offset_restored']=0;$f['cash_offset_only']=$plan['net']===0;saveFinancial($booking,$f);
 if($plan['offset_amount'])featureAudit('system','cashDebtOffset',$booking,['provider'=>$provider,'gross'=>$gross,'offset'=>$plan['offset_amount'],'net'=>$plan['net'],'items'=>$plan['items']]);
 return $plan;
}
// Reopen the matching portion of cash debt if the earning used to settle it
// is refunded or disputed. This is separate from reversing a Stripe transfer.
function reconcileCashOffset(string $booking):void {
 global $db;if(!cashOffsetsReady())return;
 $db->beginTransaction();query('SELECT id FROM bookings WHERE id=? FOR UPDATE',[$booking]);
 $s=query('SELECT * FROM cash_offset_settlements WHERE booking=? FOR UPDATE',[$booking])->fetch();
 if(!$s||!(int)$s['offset_amount']){$db->commit();return;}
 $f=financial($booking);$ratio=(!empty($f['disputed'])||!empty($f['risk_hold']))?1:min(1,max(0,(int)($f['refunded']??0))/max(1,(int)($f['gross']??0)));
 $desired=(int)round((int)$s['offset_amount']*$ratio);$delta=$desired-(int)$s['restored'];
 if($delta<=0){$db->commit();return;}
 $left=$delta;$items=query('SELECT * FROM cash_offset_items WHERE earning_booking=? ORDER BY cash_booking FOR UPDATE',[$booking])->fetchAll();
 foreach($items as $i){$take=min($left,(int)$i['amount']-(int)$i['restored']);if(!$take)continue;
  $c=query('SELECT * FROM cash_ledger WHERE booking=? FOR UPDATE',[$i['cash_booking']])->fetch();if(!$c)throw new RuntimeException('reconciliationRequired');
  // An existing online commission checkout must be reconciled, not silently resized.
  $status=(!empty($c['session_id'])||$c['status']==='review')?'review':'due';
  query('UPDATE cash_ledger SET commission=commission+?,status=? WHERE booking=?',[$take,$status,$i['cash_booking']]);
  query('UPDATE cash_offset_items SET restored=restored+? WHERE earning_booking=? AND cash_booking=?',[$take,$booking,$i['cash_booking']]);$left-=$take;if(!$left)break;
 }
 if($left)throw new RuntimeException('reconciliationRequired');
 query('UPDATE cash_offset_settlements SET restored=? WHERE booking=?',[$desired,$booking]);$f['cash_offset_restored']=$desired;saveFinancial($booking,$f);
 featureAudit('system','cashDebtOffsetRestored',$booking,['amount'=>$delta]);$db->commit();
}
