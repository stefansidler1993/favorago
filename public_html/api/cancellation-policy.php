<?php
require_once __DIR__.'/cancellation-rules.php';
// A refund releases cancellation only; it never unlocks repricing or a new checkout.
function cancellationPaymentCleared(?array $payment,array $finance,array $details):bool {
 if(!empty($details['recurring_invoice'])||!empty($finance['disputed'])||!empty($finance['risk_hold']))return false;
 if(!$payment)return !in_array($details['payment']??'', ['paid','cash_pending','cash_paid','pending','processing'],true);
 return $payment['status']==='refunded'&&(int)$payment['amount']>0&&(int)($finance['refunded']??0)>=(int)$payment['amount'];
}
