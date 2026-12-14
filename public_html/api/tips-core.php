<?php
function tipsReady():bool {static $ready=null;if($ready!==null)return $ready;try{query('SELECT id FROM booking_tips LIMIT 1');return $ready=true;}catch(Throwable $e){return $ready=false;}}
// This switch only affects creating a new attempt, never receipts or existing money movements.
function newTipsEnabled233():bool {
 return !function_exists('rules210')||(rules210('reviews')['tips_enabled']??true)===true;
}
function tipErrors():array {return ['tipNotEnabled','tipUnavailable','tipInvalid','tipLocked','tipChanged','tipReview','tipPaymentFailed','forbidden','invalid','providerUnavailable','embeddedKeyMissing','reconciliationRequired'];}
function tipAmount(array $input,int $base):int {
 if(($input['confirmed']??false)!==true||!is_int($input['expectedBase']??null)||$input['expectedBase']!==$base)throw new RuntimeException('tipChanged');
 if(($input['kind']??'')==='percent'){$percent=$input['value']??null;if(!is_int($percent)||$percent<1||$percent>100)throw new RuntimeException('tipInvalid');$amount=(int)round($base*$percent/100);}
 elseif(($input['kind']??'')==='amount'&&is_int($input['value']??null))$amount=$input['value'];else throw new RuntimeException('tipInvalid');
 $limits=function_exists('rules210')?rules210('reviews'):[];
 $minimum=100*(int)($limits['tip_min']??1);
 $maximum=100*(int)($limits['tip_max']??200);
 if($amount<$minimum||$amount>$maximum)throw new RuntimeException('tipInvalid');return $amount;
}
function tipEligible(array $b,array $p,array $f,string $customer):bool {
 $d=json_decode($b['data']??'{}',true)?:[];
 $cash=($d['payment_policy']??'')==='cash'&&($d['payment']??'')==='cash_paid'&&($p['method']??'')==='cash';
 return $b['customer']===$customer&&!empty($b['provider'])&&$b['provider']!==$customer&&$b['status']==='completed'&&empty($d['completion_hold'])&&($p['status']??'')==='paid'&&(int)($p['amount']??0)>0&&($cash||!empty($f['paid']))&&empty($f['refunded'])&&empty($f['disputed'])&&empty($f['risk_hold']);
}
function tipPayment(array $b):array {
 $p=query('SELECT * FROM payments WHERE booking=?',[$b['id']])->fetch();if($p)return $p;
 $d=json_decode($b['data'],true)?:[];
 if(($d['payment_policy']??'')==='cash'&&($d['payment']??'')==='cash_paid'){
  $cash=query('SELECT amount,provider,status FROM cash_ledger WHERE booking=?',[$b['id']])->fetch();
  if($cash&&$cash['provider']===$b['provider']&&$cash['status']!=='review'&&(int)$cash['amount']===(int)round(($d['estimate']??0)*100))return ['method'=>'cash','status'=>'paid','amount'=>(int)$cash['amount']];
 }
 return [];
}
function tipBooking(string $id,array $u):array {
 $b=query('SELECT * FROM bookings WHERE id=?',[$id])->fetch();if(!$b||$b['customer']!==$u['id'])throw new RuntimeException('forbidden');return $b;
}
function tipPublic(array $t):array {
 $d=json_decode($t['data'],true)?:[];
 return ['id'=>$t['id'],'booking'=>$t['booking'],'amount'=>(int)$t['amount'],'base'=>(int)$t['base_amount'],'status'=>$t['status'],'payoutStatus'=>$t['payout_status'],'created'=>(int)$t['created'],'method'=>$d['method_label']??'','refunded'=>(int)($d['refunded']??0),'receipt'=>$d['receipt']??''];
}
function tipSavedCard(array $p,string $stripeCustomer):?array {
 if(empty($p['intent_id']))return null;
 $pi=stripeApi('v1/payment_intents/'.$p['intent_id'],['expand'=>['payment_method']],'GET');$pm=$pi['payment_method']??[];
 // Only a card explicitly saved for redisplay, belonging to this exact customer.
 if(!is_array($pm)||($pi['customer']??'')!==$stripeCustomer||($pm['customer']??'')!==$stripeCustomer||($pm['type']??'')!=='card'||($pm['allow_redisplay']??'')!=='always'||!empty($pm['card']['wallet']))return null;
 return ['id'=>$pm['id'],'label'=>strtoupper($pm['card']['brand']??'CARD').' ···· '.($pm['card']['last4']??'')];
}
function tipCreatePayload(array $t,array $u,string $customer,?array $card,string $lang):array {
 global $cfg;$metadata=['kind'=>'tip','tip_id'=>$t['id'],'tip_attempt'=>(string)$t['attempt']];
 if($card)return ['amount'=>(int)$t['amount'],'currency'=>'chf','customer'=>$customer,'payment_method'=>$card['id'],'description'=>'FavoraGo · Tip / Trinkgeld','receipt_email'=>$u['email'],'metadata'=>$metadata,'automatic_payment_methods'=>['enabled'=>'true','allow_redirects'=>'never']];
 return ['mode'=>'payment','integration_identifier'=>'favorago_tips_pqnsrvaz',...embeddedMethodPolicy(),'customer'=>$customer,'metadata'=>$metadata,'payment_intent_data'=>['metadata'=>$metadata,'receipt_email'=>$u['email']],'line_items'=>[['price_data'=>['currency'=>'chf','unit_amount'=>(int)$t['amount'],'product_data'=>['name'=>'FavoraGo · Tip / Trinkgeld']],'quantity'=>1]],'locale'=>$lang,'ui_mode'=>'embedded_page','redirect_on_completion'=>'if_required','return_url'=>rtrim($cfg['origin'],'/').'/#bookings?tip_return='.$t['booking']];
}
function startTip(array $u,array $input):array {
 global $db,$cfg;if(!tipsReady()||empty($cfg['payments_enabled'])||empty($cfg['stripe_secret'])||empty($cfg['stripe_webhook_secret']))throw new RuntimeException('tipUnavailable');stripePublishableKey();
 $booking=clean($input['booking']??'',32);$b=tipBooking($booking,$u);$p=tipPayment($b);
 if(!tipEligible($b,$p,financial($booking),$u['id'])||bookingHasOpenIssue($booking))throw new RuntimeException('tipLocked');
 $amount=tipAmount($input,(int)$p['amount']);
 $existing=query('SELECT * FROM booking_tips WHERE booking=?',[$booking])->fetch();
 if($existing&&$existing['status']!=='canceled'){if((int)$existing['amount']!==$amount)throw new RuntimeException('tipLocked');return resumeTip($existing,$u);}
 if(!newTipsEnabled233())throw new RuntimeException('tipNotEnabled');
 $customer=stripeCustomer($u);
 $card=empty($input['anotherMethod'])?tipSavedCard($p,$customer):null;$lang=in_array($input['lang']??'',['de','es','en','fr','it'],true)?$input['lang']:'de';
 $db->beginTransaction();$b=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$booking])->fetch();$p=tipPayment($b);
 if(!tipEligible($b,$p,financial($booking),$u['id'])||bookingHasOpenIssue($booking)||(int)$p['amount']!==$input['expectedBase'])throw new RuntimeException('tipChanged');
 $old=query('SELECT * FROM booking_tips WHERE booking=? FOR UPDATE',[$booking])->fetch();
 if($old&&$old['status']!=='canceled'){if((int)$old['amount']!==$amount)throw new RuntimeException('tipLocked');$db->commit();return resumeTip($old,$u);}
 $t=['id'=>$old['id']??uid(),'booking'=>$booking,'customer'=>$u['id'],'provider'=>$b['provider'],'amount'=>$amount,'base_amount'=>(int)$p['amount'],'attempt'=>$old?(int)$old['attempt']+1:1,'mode'=>$card?'card':'checkout'];
 $data=['payload'=>tipCreatePayload($t,$u,$customer,$card,$lang),'method_label'=>$card['label']??'','consent'=>['at'=>nowms(),'amount'=>$amount,'kind'=>$input['kind'],'value'=>$input['value'],'version'=>1],'started'=>nowms()];
 if($old)query("UPDATE booking_tips SET amount=?,base_amount=?,status='creating',attempt=?,mode=?,intent_id=NULL,session_id=NULL,data=?,updated=? WHERE id=?",[$amount,$t['base_amount'],$t['attempt'],$t['mode'],json_encode($data),nowms(),$t['id']]);
 else query("INSERT INTO booking_tips(id,booking,customer,provider,amount,base_amount,attempt,mode,data,created,updated) VALUES(?,?,?,?,?,?,?,?,?,?,?)",[$t['id'],$booking,$u['id'],$b['provider'],$amount,$t['base_amount'],1,$t['mode'],json_encode($data),nowms(),nowms()]);
 $db->commit();return resumeTip(query('SELECT * FROM booking_tips WHERE id=?',[$t['id']])->fetch(),$u);
}
function ensureTipCreated(array $t):array {
 if($t['status']!=='creating')return $t;$d=json_decode($t['data'],true);
 if((int)$d['started']<nowms()-23*3600000)throw new RuntimeException('reconciliationRequired');
 $path=$t['mode']==='card'?'v1/payment_intents':'v1/checkout/sessions';
 $s=stripeApi($path,$d['payload'],'POST','tip-create-'.$t['id'].'-'.$t['attempt']);
 $field=$t['mode']==='card'?'intent_id':'session_id';
 query("UPDATE booking_tips SET $field=?,status='awaiting',updated=? WHERE id=? AND attempt=? AND status='creating'",[$s['id'],nowms(),$t['id'],$t['attempt']]);
 return query('SELECT * FROM booking_tips WHERE id=?',[$t['id']])->fetch();
}
function tipMatches(array $t,array $pi):bool {
 $m=$pi['metadata']??[];$d=json_decode($t['data'],true);
 return ($m['kind']??'')==='tip'&&($m['tip_id']??'')===$t['id']&&(int)($m['tip_attempt']??0)===(int)$t['attempt']&&($pi['currency']??'')==='chf'&&(int)($pi['amount']??-1)===(int)$t['amount']&&($pi['customer']??'')===($d['payload']['customer']??null);
}
function tipStripeStatus(array $t,array $pi):string {
 if(!tipMatches($t,$pi))throw new RuntimeException('tipReview');$ch=$pi['latest_charge']??[];
 if(!empty(json_decode($t['data'],true)['risk_hold']))return 'review';
 if(!empty($ch['disputed']))return 'disputed';if((int)($ch['amount_refunded']??0)>0)return 'refunded';
 if(($pi['status']??'')==='succeeded'){
  if((int)($pi['amount_received']??-1)!==(int)$t['amount']||empty($ch['paid'])||empty($ch['captured']))throw new RuntimeException('tipReview');return 'paid';
 }
 return match($pi['status']??''){'processing'=>'processing','canceled'=>'canceled','requires_payment_method'=>'failed',default=>'awaiting'};
}
function syncTip(string $id):array {
 global $db;$t=query('SELECT * FROM booking_tips WHERE id=?',[$id])->fetch();if(!$t)throw new RuntimeException('invalid');$t=ensureTipCreated($t);
 $status=$t['status'];$pi=null;$intent=$t['intent_id'];
 if($t['session_id']){
  $s=stripeApi('v1/checkout/sessions/'.$t['session_id'],[],'GET');$m=$s['metadata']??[];
  if(($m['tip_id']??'')!==$t['id']||(int)($m['tip_attempt']??0)!==(int)$t['attempt']||($s['currency']??'')!=='chf'||(int)($s['amount_total']??-1)!==(int)$t['amount'])throw new RuntimeException('tipReview');
  $intent=is_array($s['payment_intent']??null)?$s['payment_intent']['id']:($s['payment_intent']??null);
  if(($s['status']??'')==='expired')$status='canceled';elseif(($s['status']??'')==='complete')$status='processing';
 }
 if($intent){$pi=stripeApi('v1/payment_intents/'.$intent,['expand'=>['latest_charge']],'GET');$status=tipStripeStatus($t,$pi);}
 $db->beginTransaction();$fresh=query('SELECT * FROM booking_tips WHERE id=? FOR UPDATE',[$id])->fetch();
 if((int)$fresh['attempt']!==(int)$t['attempt']){$db->commit();return $fresh;}
 // Webhooks may be delivered out of order; never regress confirmed money to unpaid.
 if(in_array($fresh['status'],['paid','refunded','disputed'],true)&&!in_array($status,['paid','refunded','disputed','review'],true)){$db->commit();return $fresh;}
 if($fresh['status']==='canceled'&&$status!=='canceled'){$db->commit();return $fresh;}
 if(in_array($fresh['status'],['refunded','disputed'],true)&&$status==='paid'){$db->commit();return $fresh;}
 $d=json_decode($fresh['data'],true);if($pi){$d['refunded']=(int)($pi['latest_charge']['amount_refunded']??0);$d['receipt']=$pi['latest_charge']['receipt_url']??'';}
 if(!empty($d['risk_hold']))$status='review';
 $payout=$fresh['payout_status'];if(in_array($status,['refunded','disputed','review'],true))$payout='review';
 query('UPDATE booking_tips SET status=?,intent_id=?,data=?,payout_status=?,updated=? WHERE id=?',[$status,$intent,json_encode($d),$payout,nowms(),$id]);
 if($status==='paid'&&empty($d['notified'])){
  foreach([$fresh['customer'],$fresh['provider']] as $owner)query('INSERT INTO notifications(id,owner,booking,kind,created) VALUES(?,?,?,?,?)',[uid(),$owner,$fresh['booking'],'tipReceived',nowms()]);
  $d['notified']=true;query('UPDATE booking_tips SET data=? WHERE id=?',[json_encode($d),$id]);
 }
 $db->commit();return query('SELECT * FROM booking_tips WHERE id=?',[$id])->fetch();
}
function resumeTip(array $t,array $u):array {
 if($t['customer']!==$u['id'])throw new RuntimeException('forbidden');$t=syncTip($t['id']);$result=['tip'=>tipPublic($t)];
 if(in_array($t['status'],['paid','processing','refunded','disputed','canceled','review'],true))return $result;
 if($t['mode']==='card'){$pi=stripeApi('v1/payment_intents/'.$t['intent_id'],[],'GET');$d=json_decode($t['data'],true);return $result+['mode'=>'card','clientSecret'=>$pi['client_secret'],'paymentMethod'=>$d['payload']['payment_method'],'publishableKey'=>stripePublishableKey()];}
 return $result+['mode'=>'checkout']+embeddedCheckoutResult(stripeApi('v1/checkout/sessions/'.$t['session_id'],[],'GET'));
}
function cancelTip(array $u,string $booking):void {
 tipBooking($booking,$u);$t=query('SELECT * FROM booking_tips WHERE booking=?',[$booking])->fetch();if(!$t)return;$t=syncTip($t['id']);
 if($t['status']==='canceled')return;if(!in_array($t['status'],['awaiting','failed'],true))throw new RuntimeException('tipLocked');
 // Cancel or expire at Stripe before allowing a different amount or payment method.
 if($t['session_id']){$s=stripeApi('v1/checkout/sessions/'.$t['session_id'],[],'GET');if(($s['status']??'')!=='open')throw new RuntimeException('tipLocked');stripeApi('v1/checkout/sessions/'.$t['session_id'].'/expire',[],'POST','tip-expire-'.$t['id'].'-'.$t['attempt']);}
 elseif($t['intent_id'])stripeApi('v1/payment_intents/'.$t['intent_id'].'/cancel',[],'POST','tip-cancel-'.$t['id'].'-'.$t['attempt']);
 $fresh=syncTip($t['id']);if($fresh['status']!=='canceled')throw new RuntimeException('tipLocked');
}
function tipWebhook(string $type,array $o):bool {
 $isTip=($o['metadata']['kind']??'')==='tip';if(!tipsReady()){if($isTip)throw new RuntimeException('tipUnavailable');return false;}
 $id=$isTip?($o['metadata']['tip_id']??''):'';
 if(!$id){$intent=str_starts_with($type,'payment_intent.')?($o['id']??''):($o['payment_intent']??'');if(!$intent&&!empty($o['charge'])){$ch=stripeApi('v1/charges/'.$o['charge'],[],'GET');$intent=$ch['payment_intent']??'';}$id=$intent?query('SELECT id FROM booking_tips WHERE intent_id=?',[$intent])->fetchColumn():'';}
 if(!$id)return false;$t=query('SELECT * FROM booking_tips WHERE id=?',[$id])->fetch();if(!$t)throw new RuntimeException('tipReview');
 if($isTip&&(int)($o['metadata']['tip_attempt']??0)!==(int)$t['attempt'])return true;
 if(str_starts_with($type,'radar.early_fraud_warning.'))query("UPDATE booking_tips SET data=JSON_SET(data,'$.risk_hold',true),payout_status='review',status='review' WHERE id=?",[$id]);
 syncTip($id);return true;
}
function tipWorker():void {
 if(!tipsReady())return;
 foreach(query("SELECT id FROM booking_tips WHERE status<>'canceled' ORDER BY updated LIMIT 30")->fetchAll() as $r){try{syncTip($r['id']);}catch(Throwable $e){global $db;if($db->inTransaction())$db->rollBack();query('UPDATE booking_tips SET updated=? WHERE id=?',[nowms(),$r['id']]);error_log('FavoraGo tip recovery: retry required');}}
}
function settleTip(array $u,array $input):void {
 global $db;if(!allowStaff($u,'finance'))throw new RuntimeException('forbidden');if(($input['confirmed']??false)!==true)throw new RuntimeException('invalid');
 $id=clean($input['id']??'',32);$t=syncTip($id);$reference=clean($input['reference']??'',150);
 if(strlen($reference)<3||!is_int($input['amount']??null)||(int)$t['amount']!==$input['amount'])throw new RuntimeException('tipChanged');
 $db->beginTransaction();$t=query('SELECT * FROM booking_tips WHERE id=? FOR UPDATE',[$id])->fetch();
 if($t['status']!=='paid'||$t['payout_status']!=='pending')throw new RuntimeException('tipLocked');
 query("UPDATE booking_tips SET payout_status='paid',payout_reference=?,payout_actor=?,payout_at=?,updated=? WHERE id=?",[$reference,$u['id'],nowms(),nowms(),$id]);featureAudit($u['id'],'tipPayoutRecorded',$id,['amount'=>(int)$t['amount'],'reference'=>$reference]);$db->commit();
}
