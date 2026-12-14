<?php
// A collaborator may read only their own tip, never customer payment credentials or receipts.
function tipProviderView(array $tip):array {
 return array_intersect_key(tipPublic($tip),array_flip(['id','booking','amount','status','payoutStatus','created','refunded']));
}
function tipBookingDetail(string $id,array $u,string $view='customer'):array {
 global $cfg;
 if(!in_array($view,['customer','provider'],true))throw new RuntimeException('invalid');
 $b=query('SELECT * FROM bookings WHERE id=?',[$id])->fetch();
 if(!$b||($b[$view]??null)!==$u['id'])throw new RuntimeException('forbidden');
 if(!tipsReady())return ['ready'=>false,'reason'=>'tipUnavailable'];
 $tip=query('SELECT * FROM booking_tips WHERE booking=?',[$id])->fetch();
 if($view==='provider')return ['ready'=>true,'readOnly'=>true,'tip'=>$tip&&$tip['provider']===$u['id']?tipProviderView($tip):null];
 if(!newTipsEnabled233()){
  return ['ready'=>true,'eligible'=>false,'tipsEnabled'=>false,'reason'=>'tipNotEnabled',
   'base'=>(int)($tip['base_amount']??0),'tip'=>$tip?tipPublic($tip):null];
 }
 $p=tipPayment($b);$f=financial($id);$d=json_decode($b['data']??'{}',true)?:[];
 $reason='';
 if(empty($cfg['payments_enabled'])||empty($cfg['stripe_secret'])||empty($cfg['stripe_webhook_secret']))$reason='tipNotEnabled';
 elseif($b['status']!=='completed')$reason='tipServiceNotCompleted';
 elseif(empty($b['provider'])||$b['provider']===$u['id'])$reason='tipPartnerUnavailable';
 elseif(!tipEligible($b,$p,$f,$u['id'])){
  if(!empty($d['completion_hold'])||!empty($f['refunded'])||!empty($f['disputed'])||!empty($f['risk_hold']))$reason='tipServiceUnderReview';
  elseif(($p['status']??'')!=='paid'||(int)($p['amount']??0)<=0)$reason='tipServicePaymentPending';
  else $reason='tipServicePaymentVerification';
 }elseif(bookingHasOpenIssue($id))$reason='tipServiceUnderReview';
 return ['ready'=>true,'eligible'=>$reason==='','reason'=>$reason,'base'=>(int)($p['amount']??0),'tip'=>$tip?tipPublic($tip):null];
}
