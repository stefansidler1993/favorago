<?php
// Client secrets are short-lived and returned only through authenticated, no-store endpoints.
function stripePublishableKey():string {
 global $cfg;$key=$cfg['stripe_publishable_key']??'';
 if(!preg_match('/^pk_(test|live)_[A-Za-z0-9]+$/',$key,$match))throw new RuntimeException('embeddedKeyMissing');
 if(preg_match('/^(?:sk|rk)_(test|live)_/',$cfg['stripe_secret']??'',$secret)&&$secret[1]!==$match[1])throw new RuntimeException('embeddedKeyMissing');
 return $key;
}
function embeddedCheckoutResult(array $session):array {
 $intent=is_array($session['payment_intent']??null)?$session['payment_intent']:[];
 if(($session['payment_status']??'')==='paid'||($session['status']??'')==='complete'||in_array($intent['status']??'',['processing','requires_capture','succeeded'],true))return ['pending'=>true];
 if(($session['status']??'')!=='open'||($session['payment_status']??'')!=='unpaid')throw new RuntimeException('paymentReview');
 // Never start a second payment to replace a still-open legacy hosted session.
 if(!in_array($session['ui_mode']??'',['embedded_page','embedded'],true)||empty($session['client_secret']))throw new RuntimeException('legacyCheckoutPending');
 return ['clientSecret'=>$session['client_secret'],'publishableKey'=>stripePublishableKey()];
}
function embeddedAccountParams(string $account):array {
 // No payments, transfers or payout creation permissions in this browser session.
 return ['account'=>$account,'components'=>[
  'account_onboarding'=>['enabled'=>'true','features'=>['external_account_collection'=>'true']],
  'account_management'=>['enabled'=>'true','features'=>['external_account_collection'=>'true']],
  'notification_banner'=>['enabled'=>'true','features'=>['external_account_collection'=>'true']]
 ]];
}
function embeddedMethodPolicy():array {
 global $cfg;
 // Wallet controls keep the other Dashboard-managed payment methods available.
 $policy=['managed_payments'=>['enabled'=>'false'],'wallet_options'=>['link'=>['display'=>'never']]];
 if(empty($cfg['twint_enabled']))$policy['excluded_payment_method_types']=['twint'];
 return $policy;
}
