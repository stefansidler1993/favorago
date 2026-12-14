<?php
const FG_CANCEL_VERSION='24h-100-v1';
function policy210Terms(?string $service):array {
 $cfg=function_exists('rules210')?rules210('policy',$service):[];
 $h=(int)($cfg['free_hours']??24);$p=(int)($cfg['late_percent']??100);$n=(int)($cfg['max_changes']??0);
 return ['version'=>($h===24&&$p===100&&!$n)?FG_CANCEL_VERSION:"cancel-$h-$p-$n-v2",'free_hours'=>$h,'late_percent'=>$p,'max_changes'=>$n];
}
function policy210Matches(array $input,array $terms):bool {
 return ($input['policy_version']??FG_CANCEL_VERSION)===$terms['version'];
}
function cancellationPolicy(string $customer,int $at,string $language,?string $service=null):array {
 $copy=json_decode(file_get_contents(__DIR__.'/cancellation-copy.json'),true);$terms=policy210Terms($service);
 $text=strtr($copy[$language]??$copy['en'],['24'=>(string)$terms['free_hours'],'100'=>(string)$terms['late_percent']]);
 if($terms['free_hours']===1)$text=strtr($text,['1 horas'=>'1 hora','1 hours'=>'1 hour','1 Stunden'=>'1 Stunde','1 heures'=>'1 heure','1 ore'=>'1 ora']);
 if($terms['max_changes']>0){
  $prefix=['es'=>'Límite de cambios de fecha','en'=>'Date change limit','de'=>'Maximale Anzahl Terminänderungen','fr'=>'Nombre maximal de changements de date','it'=>'Numero massimo di modifiche della data'];
  $text.=' '.($prefix[$language]??$prefix['en']).' · '.$terms['max_changes'].'.';
 }
 return $terms+['text'=>$text,'accepted'=>true,'customer'=>$customer,'accepted_at'=>$at,'language'=>$language];
}
function hasCancellationPolicy(array $d):bool {
 $v=$d['cancellation_policy']??[];
 if(($v['accepted']??false)!==true)return false;
 if(($v['version']??'')===FG_CANCEL_VERSION)return true;
 return isset($v['free_hours'],$v['late_percent'],$v['max_changes'])&&($v['version']??'')===('cancel-'.$v['free_hours'].'-'.$v['late_percent'].'-'.$v['max_changes'].'-v2');
}
function policy210ChangeAvailable(array $d):bool {
 $limit=(int)($d['cancellation_policy']['max_changes']??0);
 return $limit===0||($d['customer_date_changes']??0)<$limit;
}
function policy210QuoteExpiry(string $service,int $created,int $start):?int {
 $hours=(int)(function_exists('rules210')?(rules210('policy',$service)['quote_hours']??0):0);
 return $hours?min($start*1000,$created+$hours*3600000):null;
}
function policy210LateCharge(array $d):int {
 $charge=(int)($d['cancellation']['fee_cents']??0);
 $total=(int)round(($d['estimate']??0)*100);
 $expected=(int)round($total*($d['cancellation_policy']['late_percent']??100)/100);
 return $charge>0&&empty($d['cancellation']['waived'])&&$charge===$expected&&$charge<=$total?$charge:0;
}
function cancellationStates():array {return ['pending','offered','confirmed','onway','quote_pending','quote_sent','subscription_pending'];}
function cancellationQuote(array $row,?array $payment,array $finance,int $now):array {
 $d=$row['details']??json_decode($row['data'],true);$saved=$d['cancellation']??null;
 $total=max(0,(int)($payment['amount']??round((float)($d['estimate']??0)*100)));
 $terms=$d['cancellation_policy']??[];
 $cutoff=(int)$row['start_at']-(int)($terms['free_hours']??24)*3600;
 $late=(int)round($total*(int)($terms['late_percent']??100)/100);
 $applies=hasCancellationPolicy($d);
 // Unaccepted quotes and unassigned requests carry no cancellation charge.
 $chargeable=!empty($row['provider'])&&in_array($row['status'],['confirmed','onway','cancelled'],true);
 $fee=$saved?(int)$saved['fee_cents']:($applies&&$chargeable&&$now>$cutoff?$late:0);
 if($saved){$total=(int)$saved['total_cents'];$cutoff=(int)$saved['cutoff'];}
 $paid=in_array($payment['status']??'', ['paid','partially_refunded','refunded'],true)||!empty($finance['paid'])||(empty($payment)&&($d['payment']??'')==='cash_paid');
 $paidAmount=$paid?(int)($payment['amount']??$total):0;
 $refunded=min($paidAmount,max(0,(int)($finance['refunded']??0)));
 $review=!empty($finance['disputed'])||!empty($finance['risk_hold'])||in_array($payment['status']??'', ['creating','pending','processing','disputed'],true);
 return ['version'=>(int)($row['version']??0),'policy'=>$applies,'cutoff'=>$cutoff,'total_cents'=>$total,'fee_cents'=>$fee,'paid_cents'=>$paidAmount,'refunded_cents'=>$refunded,'refund_due_cents'=>max(0,$paidAmount-$refunded-$fee),'due_cents'=>max(0,$fee-($paidAmount-$refunded)),'can_pay'=>!$payment&&!$review&&empty($d['recurring_invoice'])&&$fee>$paidAmount-$refunded,'payment_review'=>$review,'package'=>!empty($d['recurring_invoice']),'recorded'=>(bool)$saved,'waived'=>!empty($saved['waived']),'reason'=>$saved['reason']??'','requested_at'=>$saved['requested_at']??null];
}
function recordCancellation(array $row,array $quote,string $actor,string $reason,int $at,bool $waive=false):array {
 $d=json_decode($row['data'],true);
 $d['cancellation']=['policy_version'=>$d['cancellation_policy']['version']??FG_CANCEL_VERSION,'requested_at'=>$at,'cutoff'=>$quote['cutoff'],'total_cents'=>$quote['total_cents'],'fee_cents'=>$waive?0:$quote['fee_cents'],'actor'=>$actor,'reason'=>$reason,'waived'=>$waive];
 return $d;
}
