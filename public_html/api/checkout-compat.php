<?php
// A deterministic migration only after Stripe rejects the ORIGINAL frozen request.
final class CheckoutManagedPaymentsRejected extends RuntimeException {}
function isCheckoutManagedPaymentsRejection(string $url,int $status,array $body):bool {
 $error=$body['error']??[];
 return $status===400&&parse_url($url,PHP_URL_HOST)==='api.stripe.com'
  &&parse_url($url,PHP_URL_PATH)==='/v1/checkout/sessions'
  &&($error['type']??'')==='invalid_request_error'
  &&str_contains($error['message']??'', 'wallet_options[link][display]')
  &&str_contains($error['message']??'', 'Managed Payments');
}
function recoverLegacyCheckoutParams(array $params,string $key,callable $send):array {
 // Never change an already-frozen payload on the first attempt. A cached success
 // recovers the original session; timeout, 500 and idempotency errors stop here.
 try{return $send($params,$key);}catch(CheckoutManagedPaymentsRejected $e){
  if(!str_starts_with($key,'checkout-v3-')||array_key_exists('managed_payments',$params))throw $e;
  $params['managed_payments']=['enabled'=>'false'];
  // Same corrected parameters and same replacement key on every retry.
  return $send($params,$key.'-standard-v1');
 }
}
