<?php
require_once __DIR__.'/monthly-period.php';
function recurringSource(string $id,string $owner='',bool $lock=false):array {
 $r=query('SELECT * FROM bookings WHERE id=?'.($lock?' FOR UPDATE':''),[$id])->fetch();$d=$r?json_decode($r['data'],true):[];
 if(!$r||($owner&&$r['customer']!==$owner)||$r['service']!=='cleaning'||!in_array($r['status'],['quote_pending','subscription_pending'],true)||empty($d['recurring_requested'])||!in_array($d['cleaning_frequency']??'', ['weekly','fortnightly','monthly'],true)||query('SELECT id FROM payments WHERE booking=?',[$id])->fetch())throw new RuntimeException('conflict');
 return $r;
}
function recurringOfferSource(mixed $id,string $service,int $visits):array {
 if(!$id)return [];if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/',$id))throw new RuntimeException('invalid');
 $r=recurringSource($id);$d=json_decode($r['data'],true);$expected=['weekly'=>4,'fortnightly'=>2,'monthly'=>1][$d['cleaning_frequency']];
 if($service!=='cleaning'||$visits!==$expected)throw new RuntimeException('invalid');
 return ['owner'=>$r['customer'],'source_booking'=>$id,'source_version'=>(int)$r['version'],'source_details'=>$d,'frequency'=>$d['cleaning_frequency']];
}
function recurringPackageDates(array $snap,int $start,int $end,int $now):array {
 $tz=new DateTimeZone('Europe/Zurich');$original=(new DateTimeImmutable($snap['first_date']))->setTimezone($tz);$min=max($start,$now+3600,$original->getTimestamp());$frequency=$snap['plan']['frequency']??'weekly';
 $first=(new DateTimeImmutable('@'.$min))->setTimezone($tz)->setTime((int)$original->format('H'),(int)$original->format('i'));
 if($frequency==='monthly'){
  $day=min((int)$original->format('j'),(int)$first->format('t'));$first=$first->setDate((int)$first->format('Y'),(int)$first->format('n'),$day);
  if($first->getTimestamp()<$min){$next=$first->modify('first day of next month');$first=$next->setDate((int)$next->format('Y'),(int)$next->format('n'),min((int)$original->format('j'),(int)$next->format('t')));}
 }else{while($first->format('w')!==$original->format('w')||$first->getTimestamp()<$min)$first=$first->modify('+1 day');}
 $dates=[];$gap=$frequency==='fortnightly'?14:7;
 for($i=0;$i<(int)$snap['plan']['visits'];$i++){$n=$first->modify('+'.($i*$gap).' days');if($n->getTimestamp()+$snap['plan']['hours']*3600>$end)return [];$dates[]=$n->getTimestamp();}return $dates;
}
function packageCancelRenewal(array $u,array $b):void {
 global $db;requireWorkflows();$e=query('SELECT * FROM recurring_enrollments WHERE id=? AND owner=?',[clean($b['id']??'',32),$u['id']])->fetch();
 if(!$e||empty($e['subscription']))throw new RuntimeException('invalid');
 $s=stripeApi('v1/subscriptions/'.$e['subscription'],['cancel_at_period_end'=>'true'],'POST','cancel-renewal-'.$e['id']);
 $db->beginTransaction();$fresh=query('SELECT data FROM recurring_enrollments WHERE id=? FOR UPDATE',[$e['id']])->fetchColumn();$d=json_decode($fresh,true);$d['cancel_at_period_end']=!empty($s['cancel_at_period_end']);query('UPDATE recurring_enrollments SET status=?,data=?,updated=? WHERE id=?',[$s['status'],json_encode($d),nowms(),$e['id']]);$db->commit();out(['ok'=>true]);
}
function packageResumeEnrollment(array $u,array $b):void {
 requireWorkflows();$e=query('SELECT * FROM recurring_enrollments WHERE id=? AND owner=?',[clean($b['id']??'',32),$u['id']])->fetch();if(!$e||$e['status']!=='checkout')throw new RuntimeException('invalid');resumePackageCheckout($e,$u);
}

// Reconcile saved IDs only. This function never creates a Checkout Session or charges a card.
function reconcilePackageEnrollment(array $e):void {
 if(!$e['subscription']&&$e['session_id']){
  $session=stripeApi('v1/checkout/sessions/'.$e['session_id'],[],'GET');
  $customer=query('SELECT stripe_id FROM billing_customers WHERE id=?',[$e['owner']])->fetchColumn();
  if(($session['customer']??'')!==$customer||($session['client_reference_id']??'')!==$e['id'])throw new RuntimeException('conflict');
  if(($session['status']??'')==='expired'){query("UPDATE recurring_enrollments SET status='expired',updated=? WHERE id=? AND status='checkout'",[nowms(),$e['id']]);return;}
  if(($session['status']??'')==='complete'){
   query("UPDATE recurring_enrollments SET data=JSON_SET(data,'$.checkout_complete',true) WHERE id=?",[$e['id']]);
  }
  if(!empty($session['subscription'])){$linked=findEnrollment($session['subscription']);if(!$linked||$linked['id']!==$e['id'])throw new RuntimeException('conflict');$e['subscription']=$session['subscription'];}
 }
 if($e['subscription']){
  recurringWebhook('customer.subscription.updated',['id'=>$e['subscription']]);
  $invoices=stripeApi('v1/invoices',['subscription'=>$e['subscription'],'status'=>'paid','limit'=>10],'GET');
  foreach($invoices['data']??[] as $inv)recurringWebhook('invoice.paid',['id'=>$inv['id']]);
 }
 query('UPDATE recurring_enrollments SET updated=? WHERE id=?',[nowms(),$e['id']]);
}
function syncMyPackages(array $u):void {
 global $db;requireWorkflows();$failed=false;
 foreach(query("SELECT * FROM recurring_enrollments WHERE owner=? AND status NOT IN ('expired','incomplete_expired','canceled') ORDER BY created DESC LIMIT 5",[$u['id']])->fetchAll() as $e){
  try{reconcilePackageEnrollment($e);}catch(Throwable $error){if($db->inTransaction())$db->rollBack();$failed=true;error_log('FavoraGo subscription sync deferred');}
 }
 out(['ok'=>true,'syncPending'=>$failed,'recurring'=>recurringAccount($u['id'])]);
}
function reconcileRecurringPackages():void {
 if(!workflowsReady())return;
 recoverPaidScheduleCycles();
 foreach(query("SELECT * FROM recurring_enrollments WHERE status IN ('checkout','active','trialing','past_due','unpaid','incomplete') AND updated<? ORDER BY updated LIMIT 5",[nowms()-300000])->fetchAll() as $e){
  try{reconcilePackageEnrollment($e);}catch(Throwable $error){global $db;if($db->inTransaction())$db->rollBack();error_log('FavoraGo recurring reconciliation failed');}
 }
}

function recurringSourceLocked(string $id):bool {
 return (bool)query("SELECT id FROM recurring_enrollments WHERE JSON_UNQUOTE(JSON_EXTRACT(data,'$.plan.source_booking'))=? AND status NOT IN ('expired','incomplete_expired','canceled') LIMIT 1 FOR UPDATE",[$id])->fetch();
}
