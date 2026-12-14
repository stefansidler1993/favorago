<?php
declare(strict_types=1);

// Only on the collaborator's explicit request. A CH issuer is a candidate for manual
// review, not evidence by itself that the document holder is a Swiss citizen.
function resolveSwissIdentity230(string $owner):array {
 global $cfg;
 try {
  if(empty($cfg['identity_enabled'])||empty($cfg['stripe_secret']))throw new RuntimeException();
  $id=query("SELECT stripe_id FROM identity_checks WHERE id=? AND status='verified'",[$owner])->fetchColumn();
  if(!is_string($id)||!preg_match('/^vs_[A-Za-z0-9_]{4,240}$/D',$id))throw new RuntimeException();
  // Request only the basic report. Do not request image, document number or
  // restricted PII expansions. The reviewer checks the original in Stripe.
  $session=stripeApi('v1/identity/verification_sessions/'.$id,['expand'=>['last_verification_report']],'GET');
  $report=$session['last_verification_report']??null;
  if(($session['id']??null)!==$id||($session['object']??null)!=='identity.verification_session'
    ||($session['metadata']['user_id']??null)!==$owner||($session['livemode']??null)!==true
    ||($session['status']??null)!=='verified'||($session['type']??null)!=='document'
    ||isset($session['redaction'])||!is_array($report)
    ||($report['object']??null)!=='identity.verification_report'
    ||($report['verification_session']??null)!==$id||($report['livemode']??null)!==true
    ||($report['type']??null)!=='document'||isset($report['redaction']))throw new RuntimeException();
  $document=$report['document']??null;
  if(!is_array($document)||($document['status']??null)!=='verified'
     ||($document['issuing_country']??null)!=='CH'||isset($document['error']))throw new RuntimeException();
  $type=match($document['type']??''){
    'id_card'=>'id','passport'=>'passport',default=>throw new RuntimeException()
  };
  // Expiration can be redacted. The administrator must enter the date from
  // the document before approving. Reject any visible invalid or expired date.
  $date=$document['expiration_date']??null;
  $until=null;
  if(is_array($date)&&!isset($date['day'])&&!isset($date['month'])&&!isset($date['year']))$date=null;
  if($date!==null){
   if(!is_array($date)||!is_int($date['year']??null)||!is_int($date['month']??null)||!is_int($date['day']??null)
      ||$date['year']>9999||!checkdate($date['month'],$date['day'],$date['year']))throw new RuntimeException();
   $until=sprintf('%04d-%02d-%02d',$date['year'],$date['month'],$date['day']);
   $today=(new DateTimeImmutable('@'.intdiv(nowms(),1000)))->setTimezone(new DateTimeZone('Europe/Zurich'))->format('Y-m-d');
   if($until<$today)throw new RuntimeException();
  }
  return ['proofType'=>$type,'reference'=>$id,'validUntil'=>$until];
 }catch(Throwable $e){
  // Intentionally give the same user-facing fallback for every failed lookup.
  throw new RuntimeException('identityUnavailable');
 }
}
