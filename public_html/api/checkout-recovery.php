<?php
// Only recover the intent belonging to the persisted Checkout session and booking.
function checkoutRecoveryIntent(array $session,array $payment,string $booking):string {
 $intent=$session['payment_intent']??null;
 if(is_array($intent))$intent=$intent['id']??null;
 if(($session['id']??'')!==($payment['session_id']??'')||($session['mode']??'')!=='payment'
  ||($session['currency']??'')!=='chf'||(int)($session['amount_total']??-1)!==(int)$payment['amount']
  ||($session['client_reference_id']??'')!==$booking
  ||($session['metadata']['booking_id']??'')!==$booking
  ||($session['metadata']['payment_id']??'')!==$payment['id']
  ||!is_string($intent)||!preg_match('/^pi_[a-zA-Z0-9]+$/',$intent))throw new RuntimeException('paymentReview');
 return $intent;
}
function validateRecoveredIntent(array $intent,array $charge,array $payment,string $booking):void {
 if(($intent['id']??'')!==$payment['intent_id']||($intent['currency']??'')!=='chf'
  ||(int)($intent['amount']??-1)!==(int)$payment['amount']||($intent['metadata']['booking_id']??'')!==$booking
  ||($charge['payment_intent']??'')!==$payment['intent_id']||($charge['currency']??'')!=='chf'
  ||(int)($charge['amount']??-1)!==(int)$payment['amount'])throw new RuntimeException('paymentReview');
}
