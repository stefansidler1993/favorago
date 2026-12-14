<?php
// Pause future monthly collection. The current paid cycle and existing bookings never change.
function pauseOptions210(array $e,array $snap,int $now):int {
 if(empty($e['subscription'])||($e['status']??'')!=='active'||!empty($snap['cancel_at_period_end'])||($snap['resume_billing_at']??0)>$now)return 0;
 if((int)($snap['next_billing_at']??0)<=$now+86400)return 0;
 return max(0,min(3,(int)(subscriptionPolicy210($snap)['pause_months']??0)));
}
function pauseDate210(int $from,int $months,int $day):int {
 if($months<1||$months>3||$day<1||$day>31||$from<=0)throw new RuntimeException('pauseUnavailable210');
 $dt=(new DateTimeImmutable('@'.$from))->setTimezone(new DateTimeZone('UTC'));
 $next=$dt->modify('first day of this month')->modify("+$months months");
 return $next->setDate((int)$next->format('Y'),(int)$next->format('m'),min($day,(int)$next->format('t')))->getTimestamp();
}
function pausedStatus210(array $e,array $snap,int $now):array {
 if(empty($e['subscription'])||($e['status']??'')!=='active'||!empty($snap['cancel_at_period_end']))return [];
 if(($snap['resume_billing_at']??0)>$now)return ['paused'=>true,'from'=>$snap['pause_from']??0,'resume'=>$snap['resume_billing_at']];
 $count=pauseOptions210($e,$snap,$now);
 return $count?['max'=>$count]:[];
}
function verifiedPause210(array $e,array $snap,int $months):array {
 $now=time();
 if($months<1||$months>pauseOptions210($e,$snap,$now))throw new RuntimeException('pauseUnavailable210');
 $sub=$e['subscription'];$s=stripeApi('v1/subscriptions/'.rawurlencode($sub),[],'GET');
 $customer=query('SELECT stripe_id FROM billing_customers WHERE id=?',[$e['owner']])->fetchColumn();
 if(!$customer||($s['customer']??null)!==$customer||($s['id']??'')!==$sub)throw new RuntimeException('invalid');
 $items=$s['items']['data']??[];$item=$items[0]??[];$price=$item['price']??[];$amount=(int)($snap['plan']['monthly_amount']??0);
 $from=(int)($item['current_period_end']??$s['current_period_end']??0);
 if(($s['status']??'')!=='active'||($s['collection_method']??'')!=='charge_automatically'||!empty($s['cancel_at_period_end'])||!empty($s['cancel_at'])||!empty($s['pending_update'])||!empty($s['schedule'])||!empty($s['pause_collection'])||!empty($s['discount'])||!empty($s['discounts'])||!empty($item['discounts'])||!empty($s['items']['has_more'])||count($items)!==1||($item['quantity']??1)!==1||empty($price['id'])||$price['id']!==($snap['plan']['price_id']??'')||($price['currency']??'')!=='chf'||$amount<100||($price['unit_amount']??0)!==$amount||($price['recurring']['interval']??'')!=='month'||($price['recurring']['interval_count']??1)!==1||$from<=$now+86400||$from>(int)($now+33*86400))throw new RuntimeException('pauseUnavailable210');
 if(!query("SELECT invoice FROM recurring_cycles WHERE enrollment=? AND status='fulfilled' LIMIT 1",[$e['id']])->fetchColumn())throw new RuntimeException('pauseUnavailable210');
 foreach(['open','draft'] as $state){
  $inv=stripeApi('v1/invoices',['subscription'=>$sub,'status'=>$state,'limit'=>1],'GET');
  if(!isset($inv['data'])||$inv['data']!==[])throw new RuntimeException('pauseUnavailable210');
 }
 $anchor=(int)($s['billing_cycle_anchor']??0);
 if(!$anchor)throw new RuntimeException('pauseUnavailable210');
 $day=(int)($s['billing_cycle_anchor_config']['day_of_month']??gmdate('j',$anchor));
 if(min((int)gmdate('t',$from),$day)!==(int)gmdate('j',$from))throw new RuntimeException('pauseUnavailable210');
 $resume=pauseDate210($from,$months,$day);
 // Restore collection one day before the NEXT charge, never on a skipped invoice boundary.
 return ['from'=>$from,'resume'=>$resume,'until'=>$resume-86400,'months'=>$months,'amount'=>$amount];
}
function subscriptionPause210(array $u,array $body,bool $confirm):array {
 global $db;requireWorkflows();financeEnabled('billing_enabled');
 $id=clean($body['id']??'',32);$months=$body['months']??null;
 if(!is_int($months)||$months<1||$months>3||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new RuntimeException('invalid');
 return retentionLocked($id,function()use($u,$body,$confirm,$id,$months,$db){
  $e=query('SELECT * FROM recurring_enrollments WHERE id=? AND owner=?',[$id,$u['id']])->fetch();
  if(!$e)throw new RuntimeException('invalid');
  $snap=json_decode($e['data'],true);
  if($confirm&&!empty($snap['pause_until'])&&$snap['pause_until']>time()&&($body['from']??null)===($snap['pause_from']??0)&&($body['resume']??null)===($snap['resume_billing_at']??0))return ['ok'=>true,'alreadyPaused'=>true];
  $p=verifiedPause210($e,$snap,$months);
  if(!$confirm)return ['ok'=>true,'pause'=>$p];
  if(($body['accepted']??false)!==true||($body['from']??null)!==$p['from']||($body['resume']??null)!==$p['resume']||($body['amount']??null)!==$p['amount'])throw new RuntimeException('conflict');
  $params=['pause_collection'=>['behavior'=>'void','resumes_at'=>$p['until']],
           'metadata'=>['fg_pause_from'=>(string)$p['from'],'fg_pause_until'=>(string)$p['until'],'fg_pause_cycles'=>(string)$months]];
  $result=stripeApi('v1/subscriptions/'.rawurlencode($e['subscription']),$params,'POST','pause-'.$id.'-'.$p['from'].'-'.$months);
  if(($result['id']??null)!==$e['subscription']||($result['pause_collection']['behavior']??'')!=='void'||($result['pause_collection']['resumes_at']??null)!==$p['until'])throw new RuntimeException('reconciliationRequired');
  $db->beginTransaction();
  $current=query('SELECT * FROM recurring_enrollments WHERE id=? AND owner=? FOR UPDATE',[$id,$u['id']])->fetch();
  if(!$current||$current['subscription']!==$e['subscription'])throw new RuntimeException('reconciliationRequired');
  $fresh=json_decode($current['data'],true);
  $fresh['pause_from']=$p['from'];$fresh['pause_until']=$p['until'];$fresh['resume_billing_at']=$p['resume'];$fresh['pause_consent']=$p+['accepted_at'=>nowms()];
  query('UPDATE recurring_enrollments SET data=?,updated=? WHERE id=?',[json_encode($fresh),nowms(),$id]);
  featureAudit($u['id'],'subscriptionPause',$id,$p);$db->commit();
  return ['ok'=>true];
 });
}

// Mirror a successful Stripe update even if the confirmation response timed out.
function syncPause210(array $snap,array $sub,int $requestedAt):array {
 $meta=$sub['metadata']??[];$pause=$sub['pause_collection']??[];
 $until=(int)($meta['fg_pause_until']??0);$from=(int)($meta['fg_pause_from']??0);
 if(($pause['behavior']??'')==='void'&&$until===(int)($pause['resumes_at']??0)&&$until>time()&&$from>0&&$until>$from){
  $snap['pause_from']=$from;$snap['pause_until']=$until;$snap['resume_billing_at']=$until+86400;
 }elseif(empty($pause)&&($snap['pause_until']??0)>time()&&$requestedAt>(int)($snap['pause_consent']['accepted_at']??0)){
  unset($snap['pause_until'],$snap['pause_from'],$snap['resume_billing_at']);
 }
 return $snap;
}
