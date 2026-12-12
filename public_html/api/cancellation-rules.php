<?php
const FG_CANCEL_VERSION='24h-100-v1';
function cancellationPolicy(string $customer,int $at,string $language):array {
 $copy=json_decode(file_get_contents(__DIR__.'/cancellation-copy.json'),true);
 return ['text'=>$copy[$language]??$copy['en'],'version'=>FG_CANCEL_VERSION,'accepted'=>true,'customer'=>$customer,'accepted_at'=>$at,'language'=>$language,'free_hours'=>24,'late_percent'=>100];
}
function hasCancellationPolicy(array $d):bool {return ($d['cancellation_policy']['version']??'')===FG_CANCEL_VERSION&&($d['cancellation_policy']['accepted']??false)===true;}
function cancellationStates():array {return ['pending','offered','confirmed','onway','quote_pending','quote_sent','subscription_pending'];}
function cancellationQuote(array $row,?array $payment,array $finance,int $now):array {
 $d=$row['details']??json_decode($row['data'],true);$saved=$d['cancellation']??null;
 $total=max(0,(int)($payment['amount']??round((float)($d['estimate']??0)*100)));
 $cutoff=(int)$row['start_at']-86400;
 $applies=hasCancellationPolicy($d);
 // Unaccepted quotes and unassigned requests carry no cancellation charge.
 $chargeable=!empty($row['provider'])&&in_array($row['status'],['confirmed','onway','cancelled'],true);
 $fee=$saved?(int)$saved['fee_cents']:($applies&&$chargeable&&$now>$cutoff?$total:0);
 if($saved){$total=(int)$saved['total_cents'];$cutoff=(int)$saved['cutoff'];}
 $paid=in_array($payment['status']??'', ['paid','partially_refunded','refunded'],true)||!empty($finance['paid'])||(empty($payment)&&($d['payment']??'')==='cash_paid');
 $paidAmount=$paid?(int)($payment['amount']??$total):0;
 $refunded=min($paidAmount,max(0,(int)($finance['refunded']??0)));
 $review=!empty($finance['disputed'])||!empty($finance['risk_hold'])||in_array($payment['status']??'', ['creating','pending','processing','disputed'],true);
 return ['version'=>(int)($row['version']??0),'policy'=>$applies,'cutoff'=>$cutoff,'total_cents'=>$total,'fee_cents'=>$fee,'paid_cents'=>$paidAmount,'refunded_cents'=>$refunded,'refund_due_cents'=>max(0,$paidAmount-$refunded-$fee),'due_cents'=>max(0,$fee-($paidAmount-$refunded)),'can_pay'=>!$payment&&!$review&&empty($d['recurring_invoice'])&&$fee>$paidAmount-$refunded,'payment_review'=>$review,'package'=>!empty($d['recurring_invoice']),'recorded'=>(bool)$saved,'waived'=>!empty($saved['waived']),'reason'=>$saved['reason']??'','requested_at'=>$saved['requested_at']??null];
}
function recordCancellation(array $row,array $quote,string $actor,string $reason,int $at,bool $waive=false):array {
 $d=json_decode($row['data'],true);
 $d['cancellation']=['policy_version'=>FG_CANCEL_VERSION,'requested_at'=>$at,'cutoff'=>$quote['cutoff'],'total_cents'=>$quote['total_cents'],'fee_cents'=>$waive?0:$quote['fee_cents'],'actor'=>$actor,'reason'=>$reason,'waived'=>$waive];
 return $d;
}
