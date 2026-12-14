<?php
// One-time campaigns only. The booking transaction locks the customer before calling reserveMarketing210().
function marketingReady210(): bool {
 static $ready;
 if(isset($ready))return $ready;
 try{
  query('SELECT campaign FROM fg_marketing_budget LIMIT 1');
  query('SELECT booking FROM fg_marketing_claims LIMIT 1');
  query('SELECT customer FROM fg_marketing_profiles LIMIT 1');
  return $ready=true;
 }catch(Throwable $e){return $ready=false;}
}
function marketingDay210(): string {
 return (new DateTimeImmutable('now',new DateTimeZone('Europe/Zurich')))->format('Y-m-d');
}
function marketingActive210(array $row,string $date): bool {
 return !empty($row['enabled'])&&(empty($row['starts_on'])||$row['starts_on']<=$date)&&(empty($row['ends_on'])||$date<=$row['ends_on']);
}
function activeBanners210(): array {
 $date=marketingDay210();
 return array_values(array_filter(rules210('marketing')['banners']??[],static fn($row)=>marketingActive210($row,$date)));
}
function marketingBirthday210(string $owner,string $value): void {
 if(!marketingReady210())throw new RuntimeException('conflict');
 if($value===''){
  query('DELETE FROM fg_marketing_profiles WHERE customer=?',[$owner]);
  return;
 }
 if(!preg_match('/^(\d{2})-(\d{2})$/D',$value,$parts)||!checkdate((int)$parts[1],(int)$parts[2],2000))throw new RuntimeException('invalid');
 $enabled=false;
 foreach(rules210('marketing')['campaigns']??[] as $row)if($row['trigger']==='birthday'&&!empty($row['enabled']))$enabled=true;
 if(!$enabled)throw new RuntimeException('conflict');
 query('INSERT INTO fg_marketing_profiles(customer,birthday_md) VALUES(?,?) ON DUPLICATE KEY UPDATE birthday_md=VALUES(birthday_md)',[$owner,$value]);
}
function marketingEligibility210(array $row,array $customer,string $date): ?string {
 if(!marketingActive210($row,$date))return null;
 $count=$customer['count'];$threshold=(int)$row['threshold'];
 $event=match($row['trigger']){
  'welcome'=>$count===0?'first':null,
  'invited'=>$count===0&&$customer['invited']?'first':null,
  'birthday'=>$customer['birthday']===substr($date,5)?'year-'.substr($date,0,4):null,
  'visits'=>$count>=$threshold?'milestone-'.intdiv($count,$threshold):null,
  'inactive'=>$count>0&&$customer['days']>=$threshold?'last-'.$customer['last']:null,
  'zone'=>trim($row['postcodes'])!==''?'location':null,
  'points'=>$customer['points']>=$threshold?'redeem':null,
  default=>null
 };
 if($event===null)return null;
 // Welcome and invitation offers share one redemption even if a second campaign is added.
 if($event==='first'&&!empty($customer['usedFirst']))return null;
 if($event!=='redeem'&&isset($customer['used'][strtoupper(trim($row['code']))][$event]))return null;
 return $event;
}
function marketingContext210(string $owner,bool $lock=false): array {
 $cfg=rules210('marketing');
 $campaigns=array_values(array_filter($cfg['campaigns']??[],fn($c)=>!empty($c['enabled'])));
 $rate=(int)($cfg['points_per_visit']??0);$out=['offers'=>[],'points'=>0,'pointsPerVisit'=>0,'birthday'=>'','birthdayEnabled'=>false];
 if(!marketingReady210())return $out;
 $birthday=query('SELECT birthday_md FROM fg_marketing_profiles WHERE customer=?',[$owner])->fetchColumn()?:'';
 $out['birthday']=$birthday;
 if(!$rate&&!$campaigns)return $out;
 $out['pointsPerVisit']=$rate;
 $day=marketingDay210();$tz=new DateTimeZone('Europe/Zurich');
 // Eligible history excludes disputed, refunded and flagged services.
 $history=query("SELECT COUNT(*) total, MAX(COALESCE(CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.confirmed_at')),'null') AS UNSIGNED), b.end_at*1000)) latest
  FROM bookings b JOIN payments p ON p.booking=b.id LEFT JOIN financial_records f ON f.booking=b.id
  WHERE b.customer=? AND b.status='completed' AND p.status='paid' AND p.amount>0 AND
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(f.data,'$.disputed')),'false') NOT IN ('true','1') AND
  COALESCE(JSON_UNQUOTE(JSON_EXTRACT(f.data,'$.risk_hold')),'false') NOT IN ('true','1') AND
  COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(f.data,'$.refunded')) AS UNSIGNED),0)=0",[$owner])->fetch();
 $latest=(int)($history['latest']??0);
 $lastDate=(new DateTimeImmutable('@'.intdiv($latest,1000)))->setTimezone($tz)->setTime(0,0);
 $profile=['last'=>$latest,'days'=>(int)$lastDate->diff(new DateTimeImmutable($day,$tz))->format('%r%a'),'count'=>(int)$history['total'],'birthday'=>$birthday,'invited'=>false,'used'=>[]];
 if(in_array('invited',array_column($campaigns,'trigger'),true)&&referralsReady()){
  $profile['invited']=(bool)query("SELECT id FROM referral_rewards WHERE referred=? AND status='pending' LIMIT 1",[$owner])->fetchColumn();
 }
 $spent=0;
 foreach(query("SELECT c.*, b.status booking_status, p.status payment_status, JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.promotion.kind')) kind,
  COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.cancellation.fee_cents')) AS UNSIGNED),0) fee
  FROM fg_marketing_claims c JOIN bookings b ON b.id=CAST(c.booking AS BINARY) LEFT JOIN payments p ON p.booking=b.id WHERE c.customer=?",[$owner])->fetchAll() as $claim){
  // A replaced offer can still be restored until payment succeeds. Release only terminal records.
  if(($claim['booking_status']==='cancelled'&&!(int)$claim['fee']&&in_array($claim['payment_status'],[null,'failed','expired','cancelled','canceled'],true))||
      ($claim['payment_status']==='paid'&&$claim['kind']==='referral')){
   if($lock&&query('DELETE FROM fg_marketing_claims WHERE booking=? AND customer=?',[$claim['booking'],$owner])->rowCount()===1){
    query('UPDATE fg_marketing_budget SET reserved_cents=reserved_cents-? WHERE campaign=?',[$claim['discount_cents'],$claim['campaign']]);
   }
   continue;
  }
  $profile['used'][$claim['campaign']][$claim['event_key']]=true;
  if($claim['event_key']==='first')$profile['usedFirst']=true;
  $spent+=(int)$claim['points_used'];
 }
 $profile['points']=$out['points']=max(0,$rate*$profile['count']-$spent);
 $reserved=[];
 if($campaigns){
  $codes=array_map(fn($v)=>strtoupper(trim($v['code'])),$campaigns);
  $placeholders=implode(',',array_fill(0,count($codes),'?'));
  foreach(query("SELECT campaign,reserved_cents FROM fg_marketing_budget WHERE campaign IN ($placeholders)",$codes)->fetchAll() as $row)$reserved[$row['campaign']]=(int)$row['reserved_cents'];
 }
 foreach($campaigns as $campaign){
  if($campaign['trigger']==='birthday')$out['birthdayEnabled']=true;
  $event=marketingEligibility210($campaign,$profile,$day);if(!$event)continue;
  $code=strtoupper(trim($campaign['code']));
  $budget=(int)$campaign['budget_chf']*100;
  $remaining=$budget-($reserved[$code]??0);
  if($remaining<=0)continue;
  $postcodes=trim($campaign['postcodes']);
  $item=['code'=>$code,'percent'=>(int)$campaign['percent'],'trigger'=>$campaign['trigger'],'points'=>$campaign['trigger']==='points'?(int)$campaign['threshold']:0,'postcodes'=>$postcodes===''?[]:array_map('trim',explode(',',$postcodes)),'ceiling'=>min(1000000,$remaining)];
  if($lock)$item+=['event'=>$event,'budget'=>$budget];
  $out['offers'][]=$item;
 }
 return $out;
}
function marketingBest210(array $offers,string $postcode,int $gross,int $current,bool $spendPoints): ?array {
 $winner=null;
 foreach($offers as $offer){
  if(($offer['points']&&!$spendPoints)||($offer['postcodes']&&!in_array($postcode,$offer['postcodes'],true)))continue;
  $discount=subscriptionDiscountAmount($gross,['enabled'=>true,'percent'=>$offer['percent']]);
  if($discount<=$current||$discount>$offer['ceiling'])continue;
  $current=$discount;$winner=$offer+['saving'=>$discount];
 }
 return $winner;
}
function reserveMarketing210(array $details,array $input,string $owner,string $id): array {
 $preview=$input['campaign_preview']??null;
 // Old clients have not consented to an automatic points redemption.
 if(!$preview||!is_array($preview)||!empty($details['recurring_requested'])||!empty($details['price_review_required']))return $details;
 global $db;
 if(!$db->inTransaction())throw new RuntimeException('conflict');
 $offers=marketingContext210($owner,true)['offers'];
 $gross=(int)($details['promotion']['original_cents']??round((float)$details['estimate']*100));
 $winner=marketingBest210($offers,$input['postcode'],$gross,(int)($details['promotion']['discount_cents']??0),($input['spend_points']??false)===true);
 if(!$winner||($preview['code']??'')!==$winner['code']||($preview['saving']??null)!==$winner['saving']||($preview['points']??null)!==$winner['points'])throw new RuntimeException('conflict');
 $code=$winner['code'];$saving=$winner['saving'];
 // Atomic conditional increment prevents two customers consuming the same last CHF.
 query('INSERT IGNORE INTO fg_marketing_budget(campaign,reserved_cents) VALUES(?,0)',[$code]);
 if(query('UPDATE fg_marketing_budget SET reserved_cents=reserved_cents+? WHERE campaign=? AND reserved_cents+?<=?',[$saving,$code,$saving,$winner['budget']])->rowCount()!==1)throw new RuntimeException('conflict');
 query('INSERT INTO fg_marketing_claims(booking,customer,campaign,event_key,points_used,discount_cents,created) VALUES(?,?,?,?,?,?,?)',[$id,$owner,$code,$winner['event'],$winner['points'],$saving,nowms()]);
 $details['oneoff_discount']=subscriptionDiscountDefinition(['enabled'=>true,'percent'=>$winner['percent']]);
 $details['promotion']=['kind'=>'oneoff','code'=>'ONEOFF_'.$winner['percent'],'percent'=>$winner['percent'],'discount_cents'=>$saving,'original_cents'=>$gross,'funded_by'=>'favorago','monthly'=>false,'points_used'=>$winner['points']];
 $details['estimate']=($gross-$saving)/100;
 return $details;
}

/** Reclaim budgets on cancelled, uncharged requests and paid services that used a referral instead. */
function marketingReleaseWorker210(): void {
 global $db;
 if(!marketingReady210())return;
 $rows=query("SELECT c.booking,c.customer FROM fg_marketing_claims c JOIN bookings b ON b.id=CAST(c.booking AS BINARY) LEFT JOIN payments p ON p.booking=b.id
 WHERE (b.status='cancelled' AND COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.cancellation.fee_cents')) AS UNSIGNED),0)=0 AND (p.status IS NULL OR p.status IN ('failed','expired','cancelled','canceled'))) OR
 (p.status='paid' AND JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.promotion.kind'))='referral') LIMIT 100")->fetchAll();
 foreach($rows as $row){
  $db->beginTransaction();
  query('SELECT id FROM users WHERE id=? FOR UPDATE',[$row['customer']])->fetch();
  $booking=query('SELECT status,data FROM bookings WHERE id=? FOR UPDATE',[$row['booking']])->fetch();
  $payment=query('SELECT status FROM payments WHERE booking=? FOR UPDATE',[$row['booking']])->fetchColumn();
  $claim=query('SELECT * FROM fg_marketing_claims WHERE booking=? FOR UPDATE',[$row['booking']])->fetch();
  $details=$booking?json_decode($booking['data'],true):[];
  if($claim&&$booking&&(
    ($booking['status']==='cancelled'&&empty($details['cancellation']['fee_cents'])&&in_array($payment,[false,'failed','expired','cancelled','canceled'],true))||
    ($payment==='paid'&&($details['promotion']['kind']??'')==='referral')
  )){
   query('DELETE FROM fg_marketing_claims WHERE booking=?',[$claim['booking']]);
   query('UPDATE fg_marketing_budget SET reserved_cents=reserved_cents-? WHERE campaign=?',[$claim['discount_cents'],$claim['campaign']]);
  }
  $db->commit();
 }
}

/** Owner dashboard only. The report never includes customer identifiers or birthday data. */
function marketingBudgetReport210():array {
 $report=['ready'=>marketingReady210(),'rows'=>[]];
 $campaigns=rules210('marketing')['campaigns']??[];
 if(!$report['ready']||!$campaigns)return $report;
 $codes=array_map(fn($c)=>strtoupper(trim($c['code'])),$campaigns);
 $marks=implode(',',array_fill(0,count($codes),'?'));
 $reserved=[];
 foreach(query("SELECT campaign,reserved_cents FROM fg_marketing_budget WHERE campaign IN ($marks)",$codes)->fetchAll() as $r)$reserved[$r['campaign']]=(int)$r['reserved_cents'];
 foreach($campaigns as $i=>$row){
  $code=$codes[$i];$limit=(int)$row['budget_chf'];$amount=($reserved[$code]??0)/100;
  $report['rows'][]=['code'=>$code,'limit'=>$limit,'reserved'=>$amount,'remaining'=>max(0,$limit-$amount)];
 }
 return $report;
}
