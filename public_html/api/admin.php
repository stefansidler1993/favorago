<?php
require __DIR__.'/bootstrap.php';
require_once __DIR__.'/review-moderation.php';
require_once __DIR__.'/finance-core.php';
require_once __DIR__.'/coupons-core.php';
require_once __DIR__.'/discount-campaigns.php';
require_once __DIR__.'/quote-pricing.php';
require_once __DIR__.'/cancellation-policy.php';
startSession();$u=user();
if(!$u)out(['error'=>'signIn'],401);
if(!isAdmin($u))out(['error'=>'forbidden'],403);
function audit(string $action,string $target,array $data=[]):void{global $u;query('INSERT INTO admin_audit VALUES(?,?,?,?,?,?)',[uid(),$u['id'],$action,$target,json_encode($data),nowms()]);}
function failAdmin(string $key,int $code=400):never{global $db;if($db->inTransaction())$db->rollBack();out(['error'=>$key],$code);}
function adminSetting():array{$r=query('SELECT * FROM admin_settings WHERE id=1')->fetch();return ['data'=>json_decode($r['data'],true),'version'=>(int)$r['version']];}
function safeReason(array $b):string{$r=clean($b['reason']??'',1000);if(!$r)failAdmin('reasonRequired');return $r;}
try{
 if(!adminTablesReady())out(['error'=>'migrationRequired'],503);
 if($_SERVER['REQUEST_METHOD']==='GET'){
  $section=clean($_GET['section']??'overview',30);$area=$section==='booking'?'bookings':$section;if(!allowStaff($u,$area)&&!($section==='booking'&&allowStaff($u,'finance')))failAdmin('forbidden',403);$page=max(1,(int)($_GET['page']??1));$limit=25;$offset=($page-1)*$limit;$term=clean($_GET['q']??'',100);$filter=clean($_GET['filter']??'',40);
  if($section==='discounts'){$s=adminSetting();out(['rows'=>discountCampaignList(),'discountSettings'=>['subscription_discount'=>subscriptionDiscountSettings(),'oneoff_discount'=>oneOffDiscountSettings()],'version'=>$s['version']]);}
  if($section==='coupons'){out(['rows'=>couponAdminList()]);}
  if($section==='overview'){
   $counts=[];foreach(['users','bookings','tickets'] as $table)$counts[$table]=(int)query("SELECT COUNT(*) FROM $table")->fetchColumn();
   $counts['bookings']=(int)query("SELECT COUNT(*) FROM bookings WHERE COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.submission_draft')),'false')<>'true'")->fetchColumn();
   $counts['pending']=(int)query("SELECT COUNT(*) FROM bookings WHERE COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.submission_draft')),'false')<>'true' AND status IN ('pending','offered','quote_pending','quote_sent','subscription_pending')")->fetchColumn();
   $counts['pendingWithdrawals']=pendingWithdrawalProviders();
   $counts['providers']=(int)query("SELECT COUNT(*) FROM profiles WHERE JSON_EXTRACT(data,'$.provider')=true")->fetchColumn();
   $counts['approval']=(int)query("SELECT COUNT(*) FROM profiles WHERE JSON_EXTRACT(data,'$.provider')=true AND approved=0")->fetchColumn();
   $counts['openTickets']=(int)query("SELECT COUNT(*) FROM tickets WHERE JSON_UNQUOTE(JSON_EXTRACT(data,'$.status'))='open'")->fetchColumn();
   $counts['paid']=(int)query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid'")->fetchColumn();
   $counts['settled']=(int)query('SELECT COALESCE(SUM(amount),0) FROM manual_settlements')->fetchColumn();
   out(['counts'=>$counts,'statuses'=>query("SELECT status,COUNT(*) AS total FROM bookings WHERE COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.submission_draft')),'false')<>'true' GROUP BY status")->fetchAll(),'activity'=>query('SELECT a.*,u.name actor_name FROM admin_audit a JOIN users u ON u.id=a.actor ORDER BY a.created DESC LIMIT 12')->fetchAll()]);
  }
  if($section==='settings'){
   $s=adminSetting();$s['data']['rates']=$cfg['rates'];$s['data']['rates_approved']=$cfg['rates_approved'];$s['data']['disabled_services']=$cfg['disabled_services']??[];$s['data']['commission_percent']=$cfg['commission_percent']??null;$s['data']['cash_enabled']=!empty($cfg['cash_enabled']);$s['data']['subscription_discount']=subscriptionDiscountSettings();$s['data']['oneoff_discount']=oneOffDiscountSettings();
   out($s+['health'=>['payments'=>(bool)($cfg['payments_enabled']&&$cfg['rates_approved']&&!empty($cfg['stripe_secret'])&&!empty($cfg['stripe_webhook_secret'])),'twint'=>(bool)$cfg['twint_enabled'],'test'=>str_contains($cfg['stripe_secret']??'','_test_'),'stripeKey'=>!empty($cfg['stripe_secret']),'webhook'=>!empty($cfg['stripe_webhook_secret']),'php'=>PHP_VERSION,'connect'=>!empty($cfg['connect_enabled'])&& !empty($cfg['connect_responsibilities_accepted'])]]);
  }
  if($section==='booking'){
   $b=query('SELECT b.*,c.name customer_name,c.email customer_email,p.name provider_name FROM bookings b JOIN users c ON c.id=b.customer LEFT JOIN users p ON p.id=b.provider WHERE b.id=?',[clean($_GET['id']??'',32)])->fetch();if(!$b)failAdmin('notFound',404);$b=unpackRow($b);$b['dispatchReady']=bookingDispatchAllowed($b);
   $providers=[];foreach(query("SELECT p.*,u.name FROM profiles p JOIN users u ON u.id=p.id ORDER BY u.name")->fetchAll() as $p){if($p['id']===$b['customer']||!eligible($p,$b)||isBlocked($p['id']))continue;$conflict=providerScheduleConflicts($p['id'],(int)$b['start_at'],(int)$b['end_at']+PROVIDER_TRAVEL_SECONDS,$b['id']);if(!$conflict)$providers[]=['id'=>$p['id'],'name'=>$p['name']];}
   if(hasCancellationPolicy($b['details']))$b['cancellationPreview']=cancellationQuote($b,query('SELECT * FROM payments WHERE booking=?',[$b['id']])->fetch()?:null,financial($b['id']),time());
   out(['refundSummary'=>['refunded'=>(int)(financial($b['id'])['refunded']??0),'pending'=>(int)query("SELECT COALESCE(SUM(amount),0) FROM money_operations WHERE booking=? AND kind='refund' AND status IN ('pending','requires_action')",[$b['id']])->fetchColumn()],'stripeTest'=>str_contains($cfg['stripe_secret']??'','_test_'),'booking'=>$b,'quote_rate'=>(float)($cfg['rates'][$b['service']]??0),'providers'=>$providers,'messages'=>query('SELECT m.*,u.name FROM messages m JOIN users u ON u.id=m.author WHERE booking=? ORDER BY created',[$b['id']])->fetchAll(),'payment'=>query('SELECT id,amount,status,method,intent_id,session_id FROM payments WHERE booking=?',[$b['id']])->fetch()?:null,'settlement'=>query('SELECT * FROM manual_settlements WHERE booking=?',[$b['id']])->fetch()?:null]);
  }
  $args=[];$where='1=1';$from='';$select='';$order='';
  if(in_array($section,['users','providers'],true)){
   $from='users u LEFT JOIN profiles p ON p.id=u.id LEFT JOIN user_controls c ON c.id=u.id';$select='u.id,u.name,u.email,u.created,p.data,p.approved,COALESCE(c.blocked,0) blocked,c.reason';$order='u.created DESC';
   if($section==='providers')$where="JSON_EXTRACT(p.data,'$.provider')=true";
   if($term){$where.=' AND (u.name LIKE ? OR u.email LIKE ?)';$args=["%$term%","%$term%"];}if($filter==='blocked')$where.=' AND c.blocked=1';if($filter==='unapproved')$where.=' AND p.approved=0';
  }elseif($section==='bookings'){
   $from='bookings b JOIN users u ON u.id=b.customer LEFT JOIN users p ON p.id=b.provider';$select='b.*,u.name customer_name,p.name provider_name';$order='b.created DESC';$where="COALESCE(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.submission_draft')),'false')<>'true'";
   if($term){$where.=' AND (b.id LIKE ? OR u.name LIKE ? OR b.postcode LIKE ?)';$args=["%$term%","%$term%","%$term%"];}if($filter){$where.=' AND b.status=?';$args[]=$filter;}
   }elseif($section==='reviews'){
   $from='bookings b JOIN users u ON u.id=b.customer LEFT JOIN users p ON p.id=b.provider';$select='b.id,b.service,b.version,b.data,u.name customer_name,p.name provider_name';$order="CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.review.created')),0) AS UNSIGNED) DESC,b.id DESC";
   $where="JSON_EXTRACT(b.data,'$.review.rating') IS NOT NULL";
   if($term){$where.=" AND (u.name LIKE ? OR b.id LIKE ? OR JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.review.text')) LIKE ?)";$args=["%$term%","%$term%","%$term%"] ;}
   if(in_array($filter,['pending','approved','rejected'],true)){$where.=" AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.review.moderation.status')),'pending')=?";$args[]=$filter;}
  }elseif($section==='tickets'){
   $where="COALESCE(JSON_UNQUOTE(JSON_EXTRACT(t.data,'$.kind')),'')<>'damage'";$from='tickets t JOIN users u ON u.id=t.owner';$select='t.*,u.name,u.email';$order='t.created DESC';if($term){$where.=' AND (u.name LIKE ? OR t.data LIKE ?)';$args=["%$term%","%$term%"];}if($filter){$where.=" AND JSON_UNQUOTE(JSON_EXTRACT(t.data,'$.status'))=?";$args[]=$filter;}
  }elseif($section==='payments'){
   $from='payments p JOIN bookings b ON b.id=p.booking JOIN users u ON u.id=b.customer LEFT JOIN manual_settlements s ON s.booking=b.id';$select='p.id,p.booking,p.amount,p.status,p.method,p.created,p.intent_id,b.provider,b.service,u.name,b.data,s.amount settled_amount,s.reference';$order='p.created DESC';if($term){$where.=' AND (u.name LIKE ? OR p.booking LIKE ?)';$args=["%$term%","%$term%"];}if($filter){$where.=' AND p.status=?';$args[]=$filter;}
  }elseif($section==='audit'){
   $from='admin_audit a JOIN users u ON u.id=a.actor';$select='a.*,u.name actor_name';$order='a.created DESC';if($term){$where.=' AND (a.action LIKE ? OR a.target LIKE ? OR u.name LIKE ?)';$args=["%$term%","%$term%","%$term%"] ;}
  }else failAdmin('invalid');
  $total=(int)query("SELECT COUNT(*) FROM $from WHERE $where",$args)->fetchColumn();$rows=query("SELECT $select FROM $from WHERE $where ORDER BY $order LIMIT $limit OFFSET $offset",$args)->fetchAll();foreach($rows as &$r)if(isset($r['data'])){$r['details']=json_decode($r['data'],true);unset($r['data']);if($section==='providers')$r['verification']=providerChecklist($r['id']);}
  unset($r);
  if(in_array($section,['users','providers'],true)){foreach($rows as &$r){$role=staffRole(['id'=>$r['id']]);$r['account_types']=[];if($role)$r['account_types'][]=$role==='owner'?'administrator':'accountStaff';if(!empty($r['details']['provider']))$r['account_types'][]='provider';elseif(!$role)$r['account_types'][]='customer';}unset($r);}
  $extra=[];if($section==='reviews'){$counts=['pending'=>0,'approved'=>0,'rejected'=>0,'all'=>0];foreach(query("SELECT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.moderation.status')),'pending') state,COUNT(*) total FROM bookings WHERE JSON_EXTRACT(data,'$.review.rating') IS NOT NULL GROUP BY state")->fetchAll() as $count){$state=$count['state'];if(isset($counts[$state]))$counts[$state]+=(int)$count['total'];$counts['all']+=(int)$count['total'];}$extra['reviewCounts']=$counts;}
  out(['rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>(int)ceil($total/$limit)]+$extra);
 }
 if($_SERVER['REQUEST_METHOD']!=='POST')failAdmin('invalid',405);mutationGuard();$b=json_decode(file_get_contents('php://input'),true,64,JSON_THROW_ON_ERROR);$op=$b['op']??'';$area=match($op){'reviewModerate'=>'reviews','ticket'=>'tickets','approve'=>'providers','block'=>'users','assign','release','cancel','rescheduleAdmin','quote','confirmCompletion'=>'bookings','cancelWaive'=>'finance','settlement'=>'payments',default=>'settings'};if(!allowStaff($u,$area))failAdmin('forbidden',403);$id=clean($b['id']??'',32);
 if($op==='reviewModerate'){
  $state=clean($b['state']??'',20);$reason=clean($b['reason']??'',1000);
  $db->beginTransaction();$row=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$id])->fetch();
  if(!$row)failAdmin('notFound',404);
  if(!isset($b['version'])||(int)$b['version']!==(int)$row['version'])failAdmin('conflict',409);
  $data=moderateReviewData(json_decode($row['data'],true),$state,$reason,$u['id'],nowms());
  query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($data),$id]);
  audit('reviewModerate',$id,['state'=>$state,'reason'=>$reason]);$db->commit();out(['ok'=>true]);
 }
 if($op==='discountCampaign'){if(staffRole($u)!=='owner')failAdmin('forbidden',403);saveDiscountCampaign($b);out(['ok'=>true]);}
 if(in_array($op,['couponCreate','couponToggle'],true)){if(staffRole($u)!=='owner')failAdmin('forbidden',403);couponAdminMutation($b,$u['id']);out(['ok'=>true]);}
 if($op==='discountSettings'){
  if(staffRole($u)!=='owner')failAdmin('forbidden',403);
  $d=$b['data']??[];$discount=subscriptionDiscountDefinition($d['subscription_discount']??[]);$oneoff=subscriptionDiscountDefinition(array_replace($d['oneoff_discount']??[],['mode'=>'once']));
  $db->beginTransaction();$s=query('SELECT * FROM admin_settings WHERE id=1 FOR UPDATE')->fetch();if((int)$s['version']!==($b['version']??-1))failAdmin('conflict',409);
  $before=json_decode($s['data'],true);$data=array_replace($before,['subscription_discount'=>$discount,'oneoff_discount'=>$oneoff]);
  query('UPDATE admin_settings SET data=?,version=version+1 WHERE id=1',[json_encode($data)]);audit('discountSettings','1',['before'=>array_intersect_key($before,['subscription_discount'=>true,'oneoff_discount'=>true]),'after'=>['subscription_discount'=>$discount,'oneoff_discount'=>$oneoff]]);$db->commit();out(['ok'=>true]);
 }
 if($op==='settings'){
  $d=$b['data']??[];$rates=$d['rates']??[];if(array_diff(array_keys($cfg['rates']),array_keys($rates))||array_diff(array_keys($rates),array_keys($cfg['rates'])))failAdmin('invalid');foreach($rates as $k=>$r){if(!is_numeric($r)||!is_finite((float)$r)||$r<0||$r>10000||($k!=='custom'&&$r==0))failAdmin('invalid');$rates[$k]=round((float)$r,2);} $rates['custom']=0;
  $commission=$d['commission_percent']??null;if($commission!==null&&$commission!==''&&(!is_numeric($commission)||!is_finite((float)$commission)||$commission<0||$commission>100))failAdmin('invalid');
  $discount=subscriptionDiscountDefinition($d['subscription_discount']??subscriptionDiscountSettings());
  $oneoff=subscriptionDiscountDefinition($d['oneoff_discount']??oneOffDiscountSettings());
  $data=['oneoff_discount'=>$oneoff,'subscription_discount'=>$discount,'cash_enabled'=>!empty($d['cash_enabled']),'rates'=>$rates,'rates_approved'=>!empty($d['rates_approved']),'disabled_services'=>array_values(array_intersect(array_keys($rates),$d['disabled_services']??[])),'commission_percent'=>($commission===null||$commission==='')?null:round((float)$commission,2)];
  $db->beginTransaction();$s=query('SELECT * FROM admin_settings WHERE id=1 FOR UPDATE')->fetch();if((int)$s['version']!==($b['version']??-1))failAdmin('conflict',409);$data=array_replace(json_decode($s['data'],true),$data);query('UPDATE admin_settings SET data=?,version=version+1 WHERE id=1',[json_encode($data)]);if(featuresReady())foreach($rates as $key=>$rate){$row=query('SELECT data FROM service_catalog WHERE id=? FOR UPDATE',[$key])->fetchColumn();if($row){$sd=json_decode($row,true);$sd['rate']=$rate;query('UPDATE service_catalog SET data=?,active=?,version=version+1,updated=? WHERE id=?',[json_encode($sd),in_array($key,$data['disabled_services'],true)?0:1,nowms(),$key]);}}audit('settings','1',['before'=>json_decode($s['data'],true),'after'=>$data]);$db->commit();out(['ok'=>true]);
 }
 if(in_array($op,['block','approve'],true)){
  $reason=safeReason($b);$db->beginTransaction();$target=query('SELECT id FROM users WHERE id=? FOR UPDATE',[$id])->fetch();if(!$target)failAdmin('notFound',404);
  if($op==='block'){if(isAdmin($target))failAdmin('protectedAdmin',409);query('INSERT INTO user_controls VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE blocked=VALUES(blocked),reason=VALUES(reason),updated=VALUES(updated)',[$id,(int)!empty($b['value']),$reason,nowms()]);}
  else{if(!query("SELECT id FROM profiles WHERE id=? AND JSON_EXTRACT(data,'$.provider')=true",[$id])->fetch())failAdmin('invalid');if(!empty($b['value'])){$checks=providerChecklist($id);foreach(['phone','email','photo','identity'] as $key)if(!$checks[$key])failAdmin('verificationIncomplete',409);}query('UPDATE profiles SET approved=? WHERE id=?',[(int)!empty($b['value']),$id]);}
  audit($op,$id,['value'=>!empty($b['value']),'reason'=>$reason]);$db->commit();out(['ok'=>true]);
 }
 if($op==='ticket'){
  $db->beginTransaction();$r=query('SELECT * FROM tickets WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r)failAdmin('notFound',404);$d=json_decode($r['data'],true);if(($d['kind']??'')==='damage')failAdmin('invalid');$reply=clean($b['reply']??'',4000);$status=$b['status']??'';if(!in_array($status,['open','resolved'],true))failAdmin('invalid');if($reply)$d['replies'][]=['text'=>$reply,'created'=>nowms(),'author'=>$u['name']];$d['status']=$status;query('UPDATE tickets SET data=? WHERE id=?',[json_encode($d),$id]);notice($r['owner'],'','supportReply');audit('ticket',$id,['status'=>$status,'reply'=>$reply]);$db->commit();out(['ok'=>true]);
 }
 $reason=safeReason($b);
 // Refresh only this booking before cancellation, without accepting concurrent booking edits.
 if($op==='cancel'){
  $before=query('SELECT * FROM bookings WHERE id=?',[$id])->fetch();if(!$before)failAdmin('notFound',404);
  if((int)$before['version']!==($b['version']??-1))failAdmin('conflict',409);
  $beforeDetails=json_decode($before['data'],true);if(!empty($beforeDetails['recurring_requested'])&&recurringSourceLocked($id))failAdmin('recurringOfferRequired',409);
  if(!in_array($before['status'],hasCancellationPolicy($beforeDetails)?cancellationStates():['pending','offered','confirmed','quote_pending','quote_sent','subscription_pending'],true))failAdmin('conflict',409);
  if(!empty($beforeDetails['recurring_invoice'])&&!hasCancellationPolicy($beforeDetails))failAdmin('packageRefundReview',409);
  $payment=query('SELECT * FROM payments WHERE booking=?',[$id])->fetch();
  if($payment&&!hasCancellationPolicy($beforeDetails)){
   $synced=syncBookingPayment($id,(int)$b['version']);
   if(!isset($synced['_booking_version']))failAdmin('paymentReview',409);
   $b['version']=$synced['_booking_version'];
  }
 }
 $db->beginTransaction();
 // Match the provider-before-booking lock order used by public accept operations.
 if($op==='assign'){$provider=clean($b['provider']??'',32);$p=query('SELECT * FROM profiles WHERE id=? FOR UPDATE',[$provider])->fetch();if(!$p||isBlocked($provider))failAdmin('ineligible',409);}
 $r=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r)failAdmin('notFound',404);if((int)$r['version']!==($b['version']??-1))failAdmin('conflict',409);$d=json_decode($r['data'],true);
 if($op==='assign'){
  if(!bookingDispatchAllowed($r))failAdmin('prepaymentRequired',409);
  if(!empty(financial($id)['risk_hold']))failAdmin('paymentReview',409);if(!in_array($r['status'],['pending','offered','confirmed'],true)||$r['start_at']<=time()||$r['customer']===$provider||!eligible($p,$r))failAdmin('ineligible',409);
  if(providerScheduleConflicts($provider,(int)$r['start_at'],(int)$r['end_at']+PROVIDER_TRAVEL_SECONDS,$id))failAdmin('conflict',409);
  query("UPDATE bookings SET provider=NULL,offered=?,expires=?,status='offered',version=version+1 WHERE id=?",[$provider,nowms()+900000,$id]);notice($provider,$id,'offered');if($r['provider'])notice($r['provider'],$id,'pending');notice($r['customer'],$id,'offered');
 }elseif($op==='confirmCompletion'){
  if($r['status']!=='completion'||bookingHasOpenIssue($id)||!bookingFundsReady($r)||($d['extra']['status']??'')==='pending')failAdmin('paymentReview',409);$d['completion_hold']=false;$d['confirmed_by_admin']=$u['id'];$d['confirmed_at']=nowms();query("UPDATE bookings SET status='completed',data=?,version=version+1 WHERE id=?",[json_encode($d),$id]);notice($r['customer'],$id,'completed');if($r['provider'])notice($r['provider'],$id,'completed');
 }elseif($op==='release'){
  if(!in_array($r['status'],['offered','confirmed'],true))failAdmin('conflict',409);query("UPDATE bookings SET data=JSON_REMOVE(data,'$.substitute_consent'),provider=NULL,offered=NULL,expires=NULL,status='pending',version=version+1 WHERE id=?",[$id]);notice($r['customer'],$id,'pending');if($r['provider'])notice($r['provider'],$id,'pending');
 }elseif($op==='cancelWaive'){
  if(!hasCancellationPolicy($d)||empty($d['cancellation'])||$r['status']!=='cancelled')failAdmin('conflict',409);
  $d['cancellation']['fee_cents']=0;$d['cancellation']['waived']=true;$d['cancellation']['reason']=$reason;$d['cancellation']['waived_by']=$u['id'];$d['cancellation']['waived_at']=nowms();
  query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$id]);notice($r['customer'],$id,'cancelled');
 }elseif($op==='cancel'){
  if(!empty($d['recurring_requested'])&&recurringSourceLocked($id))failAdmin('recurringOfferRequired',409);
  $payment=query('SELECT * FROM payments WHERE booking=? FOR UPDATE',[$id])->fetch()?:null;
  if(hasCancellationPolicy($d)){
   if(!in_array($r['status'],cancellationStates(),true))failAdmin('conflict',409);
   $quote=cancellationQuote($r,$payment,financial($id),time());
   if(($b['expectedFee']??-1)!==$quote['fee_cents'])failAdmin('cancelChanged',409);
   $waive=($b['waive']??false)===true;if($waive&&!allowStaff($u,'finance'))failAdmin('forbidden',403);
   $d=recordCancellation($r,$quote,$u['id'],$reason,nowms(),$waive);
  }else{
   if(!in_array($r['status'],['pending','offered','confirmed','quote_pending','quote_sent','subscription_pending'],true)||!cancellationPaymentCleared($payment,financial($id),$d))failAdmin('paymentReview',409);
  }
  query("UPDATE bookings SET status='cancelled',data=?,offered=NULL,expires=NULL,version=version+1 WHERE id=?",[json_encode($d),$id]);notice($r['customer'],$id,'cancelled');if($r['provider'])notice($r['provider'],$id,'cancelled');if($r['offered']&&$r['offered']!==$r['provider'])notice($r['offered'],$id,'cancelled');
 }elseif($op==='rescheduleAdmin'){if(!empty($d['recurring_requested'])&&recurringSourceLocked($id))failAdmin('recurringOfferRequired',409);
  $date=clean($b['date']??'',32);$start=strtotime($date);if(!in_array($r['status'],['pending','offered','confirmed'],true)||!$start||$start<=time())failAdmin('invalid');if(query('SELECT id FROM payments WHERE booking=?',[$id])->fetch())failAdmin('paymentReview',409);
  query("UPDATE bookings SET data=JSON_REMOVE(data,'$.substitute_consent','$.time_window'),date=?,start_at=?,end_at=?,provider=NULL,offered=NULL,expires=NULL,status='pending',version=version+1 WHERE id=?",[$date,$start,$start+(int)$d['hours']*3600,$id]);notice($r['customer'],$id,'pending');if($r['provider'])notice($r['provider'],$id,'pending');
 }elseif($op==='quote'){
  if(!empty($d['recurring_requested']))failAdmin('recurringOfferRequired',409);
  if(!in_array($r['status'],['quote_pending','quote_sent'],true))failAdmin('invalid');
  try{$pricing=quotePricing($b['quote_rate']??null,$b['hours']??null);}catch(RuntimeException $e){failAdmin('invalid');}
  $end=(int)$r['end_at']+($pricing['hours']-(int)$d['hours'])*3600;$d['hours']=$pricing['hours'];$d['duration_pending']=false;
  $d['quote']=$pricing+['text'=>$reason,'created'=>nowms()];
  query("UPDATE bookings SET end_at=?,data=?,status='quote_sent',version=version+1 WHERE id=?",[$end,json_encode($d),$id]);notice($r['customer'],$id,'quote_sent');
 }elseif($op==='settlement'){
  if(bankWithdrawalFor($id))failAdmin('conflict',409);
  if(!empty($d['completion_hold'])||bookingHasOpenIssue($id))failAdmin('paymentReview',409);$payment=query("SELECT * FROM payments WHERE booking=? AND status='paid' FOR UPDATE",[$id])->fetch();if(workflowsReady()&&query("SELECT booking FROM withdrawal_requests WHERE booking=? AND status IN ('requested','approved','processing','transferred')",[$id])->fetch())failAdmin('conflict',409);if(featuresReady()&&((financial($id)['transfer_id']??null)||query("SELECT id FROM money_operations WHERE booking=? AND kind IN ('transfer','refund')",[$id])->fetch()))failAdmin('conflict',409);if(!$payment||!$r['provider']||$r['status']!=='completed')failAdmin('paymentReview',409);$percent=$d['commission_percent']??null;if($percent===null)failAdmin('commissionMissing',409);$amount=(int)round((float)(providerNet($d)??0)*100);$ref=clean($b['reference']??'',150);if(!$ref||$amount<=0)failAdmin('invalid');if(query('SELECT id FROM manual_settlements WHERE booking=? OR reference=?',[$id,$ref])->fetch())failAdmin('conflict',409);
  query('INSERT INTO manual_settlements VALUES(?,?,?,?,?,?,?)',[uid(),$id,$r['provider'],$amount,$ref,nowms(),$u['id']]);$b['recorded_amount']=$amount;
 }else failAdmin('invalid');
 audit($op,$id,['reason'=>$reason,'provider'=>$b['provider']??null,'amount'=>$b['amount']??$b['recorded_amount']??null,'reference'=>$b['reference']??null]);$db->commit();out(['ok'=>true]);
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo admin: '.$e->getMessage());$key=$e->getMessage();out(['error'=>in_array($key,['frequencyOptionsRequired','forbidden','conflict','paymentUnavailable','paymentReview','couponInvalid','couponExists','couponMigration','invalid','reasonRequired'],true)?$key:'serverError'],in_array($key,['conflict','paymentReview'],true)?409:($key==='forbidden'?403:(in_array($key,['frequencyOptionsRequired','invalid','reasonRequired'],true)?400:500)));}
