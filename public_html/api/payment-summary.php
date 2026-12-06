<?php
// Store only customer-facing fields; never persist raw payment_method_details or billing_details.
function stripeReceiptLink(mixed $value):?string {
 if(!is_string($value))return null;$url=parse_url($value);$host=strtolower($url['host']??'');
 return ($url['scheme']??'')==='https'&&empty($url['user'])&&empty($url['pass'])&&($host==='stripe.com'||str_ends_with($host,'.stripe.com'))?$value:null;
}
function chargePaymentSummary(array $charge):array {
 $details=$charge['payment_method_details']??[];$type=$details['type']??'';
 $result=['version'=>1,'method'=>in_array($type,['card','card_present','twint'],true)?$type:'other','brand'=>null,'last4'=>null,
  'amount'=>(int)($charge['amount']??0),'currency'=>preg_match('/^[a-z]{3}$/',$charge['currency']??'')?$charge['currency']:'chf',
  'created'=>isset($charge['created'])?(int)$charge['created']:null,'receipt_url'=>stripeReceiptLink($charge['receipt_url']??null),'refunded'=>(int)($charge['amount_refunded']??0),'refunds'=>[],'more_refunds'=>!empty($charge['refunds']['has_more'])];
 if(in_array($type,['card','card_present'],true)){
  $card=$details[$type]??[];
  if(in_array($card['brand']??'',['visa','mastercard','amex','diners','discover','jcb','unionpay','eftpos_au'],true))$result['brand']=$card['brand'];
  if(is_string($card['last4']??null)&&preg_match('/^[0-9]{4}$/',$card['last4']))$result['last4']=$card['last4'];
 }
 // TWINT does not have a documented payer-phone field. Billing/profile phone is not proof of the number used.
 foreach(array_slice($charge['refunds']['data']??[],0,10) as $refund){
  if(!in_array($refund['status']??'', ['pending','requires_action','succeeded','failed','canceled'],true))continue;
  $result['refunds'][]=['id'=>$refund['id']??'','amount'=>(int)($refund['amount']??0),'created'=>isset($refund['created'])?(int)$refund['created']:null,'status'=>$refund['status']];
 }
 return $result;
}
