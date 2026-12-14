<?php
// A single, customer-accepted offer per enrollment. Existing invoice allocation handles billing.
function retentionReason(array $body):array {
 $reason=$body['reason']??'not_provided';
 if(!is_string($reason)||!in_array($reason,['price','schedule','quality','provider','no_need','other','not_provided'],true))throw new RuntimeException('invalid');
 $note=$body['note']??'';if(!is_string($note)||mb_strlen($note)>500)throw new RuntimeException('invalid');
 return ['reason'=>$reason,'note'=>trim($note)];
}
function retentionRemaining(array $snap):int {
 if(empty($snap['retention']['accepted_at']))return 0;
 $id=$snap['retention']['campaign'];$count=0;
 foreach($snap['invoice_discounts']??[] as $entry)if(($entry['campaign']??'')===$id&&($entry['state']??'')!=='void')$count++;
 return max(0,(int)($snap['retention']['cycles']??3)-$count);
}
// An enabled flag remains in historical snapshots after a finite discount ends.
// Preserve future/ongoing entitlements, but do not treat exhausted ones as active.
function retentionDiscountPending(array $snap,array $rule,string $campaign,int $now):bool {
 if(empty($rule['enabled']))return false;
 $mode=$rule['mode']??'once';
 if($mode==='window'){
  try{if(empty($rule['ends_at']))return true;return (new DateTimeImmutable($rule['ends_at']))->getTimestamp()>$now;}catch(Throwable $e){return true;}
 }
 if($mode==='forever')return true;
 $count=$campaign==='default'&&($snap['promotion']['kind']??'')==='subscription'?1:0;
 foreach($snap['invoice_discounts']??[] as $entry)if(($entry['campaign']??'')===$campaign&&($entry['state']??'')!=='void')$count++;
 $limit=$mode==='once'?1:($mode==='cycles'?(int)($rule['cycles']??0):PHP_INT_MAX);
 return $limit<1||$count<$limit;
}
function subscriptionPolicy210(array $snap):array {
 return function_exists('rules210')?rules210('policy',$snap['plan']['service']??null):[];
}
function retentionOffer(array $e,array $snap,int $now):array {
 $config=subscriptionPolicy210($snap);
 $percent=(int)($snap['retention']['percent']??$config['retention_percent']??15);
 $cycles=(int)($snap['retention']['cycles']??$config['retention_cycles']??3);
 $terms='retention-'.$percent.'x'.$cycles.'-v1';
 $gross=(int)($snap['plan']['monthly_amount']??0);$next=(int)($snap['next_billing_at']??0);$reason='';
 if(!empty($snap['retention']['accepted_at']))$reason='retentionAlreadyUsed';
 elseif(($e['status']??'')!=='active'||empty($e['subscription'])||!empty($snap['cancel_at_period_end']))$reason='retentionInactive';
 elseif(!($config['retention_enabled']??true)||($snap['pause_until']??0)>$now)$reason='retentionUnavailable';
 elseif($next<=$now+3600)$reason='retentionBillingSoon';
 elseif($gross<200)$reason='retentionUnavailable';
 else{
  $campaign=$snap['discount_campaign']??[];
  if(retentionDiscountPending($snap,$campaign,(string)($campaign['id']??'unknown-campaign'),$now)||retentionDiscountPending($snap,$snap['subscription_rule']??[],'default',$now))$reason='retentionExistingDiscount';
 }
 $discount=(int)round($gross*$percent/100);
 if(!$reason&&($discount<=0||$gross-$discount<100))$reason='retentionUnavailable';
 return ['eligible'=>$reason==='','reason'=>$reason,'percent'=>$percent,'cycles'=>$cycles,'terms'=>$terms,'original'=>$gross,'amount'=>max(0,$gross-$discount),'discount'=>$discount,'remaining'=>retentionRemaining($snap),'accepted'=>!empty($snap['retention']['accepted_at'])];
}
// Read Stripe at the decision point; a missing/stale webhook must not hide an offer.
// This preview does not change a subscription, create a coupon, or charge anything.
function verifiedRetentionOffer(array $e,array $snap):array {
 if(empty($e['subscription']))return retentionOffer($e,$snap,time());
 $s=stripeApi('v1/subscriptions/'.rawurlencode($e['subscription']),[],'GET');
 $customer=query('SELECT stripe_id FROM billing_customers WHERE id=?',[$e['owner']])->fetchColumn();
 if(!$customer||($s['customer']??null)!==$customer)throw new RuntimeException('invalid');
 $items=$s['items']['data']??[];$price=$items[0]['price']??[];
 $end=(int)($items[0]['current_period_end']??$s['current_period_end']??0);
 $e['status']=$s['status']??'';$snap['next_billing_at']=$end;
 $snap['cancel_at_period_end']=!empty($s['cancel_at_period_end'])||!empty($s['cancel_at']);
 $offer=retentionOffer($e,$snap,time());$offer['next_billing_at']=$end;
 if(!$offer['eligible'])return $offer;
 $reason='';
 if(!empty($s['discounts'])||!empty($s['discount'])||!empty($items[0]['discounts']))$reason='retentionExistingDiscount';
 elseif(!empty($s['schedule'])||!empty($s['pause_collection'])||!empty($s['pending_update'])||count($items)!==1||!empty($s['items']['has_more'])||($items[0]['quantity']??1)!==1||!is_array($price)||($price['id']??'')!==($snap['plan']['price_id']??'')||($price['currency']??'')!=='chf'||(int)($price['unit_amount']??0)!==(int)$snap['plan']['monthly_amount']||($price['recurring']['interval']??'')!=='month'||($price['recurring']['interval_count']??1)!==1)$reason='retentionUnavailable';
 if(!$reason){
  foreach(['draft','open'] as $status){$invoices=stripeApi('v1/invoices',['subscription'=>$e['subscription'],'status'=>$status,'limit'=>1],'GET');if(!empty($invoices['data'])){$reason='retentionPendingInvoice';break;}}
 }
 if(!$reason&&!query("SELECT invoice FROM recurring_cycles WHERE enrollment=? AND status='fulfilled' LIMIT 1",[$e['id']])->fetchColumn())$reason='retentionFirstPayment';
 $offer['eligible']=$reason==='';$offer['reason']=$reason;return $offer;
}
function previewSubscriptionRetention(array $u,array $body):array {
 requireWorkflows();financeEnabled('billing_enabled');$id=clean($body['id']??'',32);
 $e=query('SELECT * FROM recurring_enrollments WHERE id=? AND owner=?',[$id,$u['id']])->fetch();
 if(!$e)throw new RuntimeException('invalid');
 return ['ok'=>true,'offer'=>verifiedRetentionOffer($e,json_decode($e['data'],true))];
}
function retentionLocked(string $id,callable $action):array {
 global $db;$lock='fg-retention-'.$id;
 if((int)query('SELECT GET_LOCK(?,5)',[$lock])->fetchColumn()!==1)throw new RuntimeException('conflict');
 try{return $action();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{query('SELECT RELEASE_LOCK(?)',[$lock]);}
}
function acceptSubscriptionRetention(array $u,array $body):array {
 global $db;requireWorkflows();financeEnabled('billing_enabled');$id=clean($body['id']??'',32);$reason=retentionReason($body);
 return retentionLocked($id,function()use($u,$id,$reason,$db,$body){
  $db->beginTransaction();
  $e=query('SELECT * FROM recurring_enrollments WHERE id=? AND owner=? FOR UPDATE',[$id,$u['id']])->fetch();
  if(!$e)throw new RuntimeException('invalid');$snap=json_decode($e['data'],true);
  if(!empty($snap['retention']['accepted_at'])){$db->commit();return ['ok'=>true,'alreadyAccepted'=>true];}
  $offer=verifiedRetentionOffer($e,$snap);
  if(!$offer['eligible'])throw new RuntimeException('retentionUnavailable');
  if(($body['terms']??'')!==$offer['terms']||!is_int($body['expectedAmount']??null)||$body['expectedAmount']!==$offer['amount'])throw new RuntimeException('conflict');
  $end=$offer['next_billing_at'];
  $campaign='retention_'.$id;$now=time();
  $snap['discount_campaign']=['id'=>$campaign,'created'=>$now,'enabled'=>true,'percent'=>$offer['percent'],'mode'=>'cycles','cycles'=>$offer['cycles'],'duration'=>'once','funded_by'=>'favorago','starts_at'=>'','ends_at'=>''];
  $snap['retention']=['accepted_at'=>$now,'campaign'=>$campaign,'percent'=>$offer['percent'],'cycles'=>$offer['cycles'],'terms_version'=>$offer['terms'],...$reason];
  $snap['next_billing_at']=$end;
  query('UPDATE recurring_enrollments SET data=?,updated=? WHERE id=?',[json_encode($snap),nowms(),$id]);
  featureAudit($u['id'],'subscriptionRetention',$id,['percent'=>$offer['percent'],'cycles'=>$offer['cycles'],...$reason]);
  $db->commit();return ['ok'=>true];
 });
}
function cancelSubscriptionRenewal(array $u,array $body):array {
 global $db;requireWorkflows();$id=clean($body['id']??'',32);$reason=retentionReason($body);
 return retentionLocked($id,function()use($u,$id,$reason,$db){
  $e=query('SELECT * FROM recurring_enrollments WHERE id=? AND owner=?',[$id,$u['id']])->fetch();
  if(!$e||empty($e['subscription']))throw new RuntimeException('invalid');
  $s=stripeApi('v1/subscriptions/'.$e['subscription'],['cancel_at_period_end'=>'true'],'POST','cancel-renewal-'.$e['id']);
  $db->beginTransaction();$fresh=query('SELECT data FROM recurring_enrollments WHERE id=? FOR UPDATE',[$id])->fetchColumn();$snap=json_decode($fresh,true);
  $snap['cancel_at_period_end']=!empty($s['cancel_at_period_end']);
  if(!$snap['cancel_at_period_end']&&($s['status']??'')!=='canceled')throw new RuntimeException('conflict');
  $snap['cancellation_feedback']=['at'=>time(),...$reason];
  query('UPDATE recurring_enrollments SET status=?,data=?,updated=? WHERE id=?',[$s['status'],json_encode($snap),nowms(),$id]);
  featureAudit($u['id'],'subscriptionCancel',$id,$reason);$db->commit();return ['ok'=>true];
 });
}
