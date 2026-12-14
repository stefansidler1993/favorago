<?php
require_once __DIR__.'/service-requirements-core.php';
require_once __DIR__.'/pricing210.php';
require_once __DIR__.'/supply-settlement.php';
require_once __DIR__ . '/provider-schedule.php';
require_once __DIR__.'/recurring-carryover.php';
require_once __DIR__.'/coupons-core.php';
require_once __DIR__.'/discount-campaigns.php';
require_once __DIR__.'/subscription-retention.php';
require_once __DIR__.'/subscription-pause210.php';
require_once __DIR__.'/cancellation-rules.php';
require_once __DIR__.'/subscription-scope.php';
require_once __DIR__.'/recurring-booking.php';
require_once __DIR__.'/automatic-monthly.php';
// Only the assigned provider and authorized staff need collection/return details.
// Project a copy for the customer, leaving the contract used for future visits intact.
function customerPackagePlan(array $plan):array {
 if(isset($plan['source_details']['service_requirements'])){
  $plan['source_details']['service_requirements']=publicSupplyRequirements($plan['source_details']['service_requirements']);
 }
 return $plan;
}
function packageCatalogue(bool $all=false):array {
 if(!workflowsReady())return [];
 return array_map(function($row)use($all){
  $p=unpackRow($row);
  if(!$all)$p['details']=customerPackagePlan($p['details']);
  $offer=packageDiscountOffer($p['details']);
  $p['details']['subscription_discount']=$offer;
  $p['details']['first_amount']=(int)$p['details']['monthly_amount']-subscriptionDiscountAmount((int)$p['details']['monthly_amount'],$offer);
  return $p;
 },query('SELECT * FROM recurring_packages'.($all?'':' WHERE active=1').' ORDER BY created DESC')->fetchAll());
}
function fixedPackagePrice(array $p):bool {return !empty($p['active'])&&($p['currency']??'')==='chf'&&($p['type']??'')==='recurring'&&($p['recurring']['interval']??'')==='month'&&(int)($p['recurring']['interval_count']??0)===1&&($p['recurring']['usage_type']??'licensed')==='licensed'&&($p['billing_scheme']??'per_unit')==='per_unit'&&empty($p['transform_quantity'])&&is_int($p['unit_amount']??null)&&$p['unit_amount']>=100&&$p['unit_amount']<=1000000&&($p['tax_behavior']??'')==='inclusive';}
function packageSave(array $u,array $b):void {
 global $db,$cfg;requireWorkflows();if(!allowStaff($u,'services'))out(['error'=>'forbidden'],403);
 if(!empty($b['id'])){$changed=query('UPDATE recurring_packages SET active=?,version=version+1,updated=? WHERE id=? AND version=?',[(int)!empty($b['active']),nowms(),clean($b['id'],32),(int)($b['version']??-1)]);if($changed->rowCount()!==1)throw new RuntimeException('conflict');featureAudit($u['id'],'packageAvailability',$b['id'],['active'=>!empty($b['active'])]);out(['ok'=>true]);}
 $d=$b['details']??[];$service=clean($d['service']??'',40);$visits=filter_var($d['visits']??null,FILTER_VALIDATE_INT);$hours=filter_var($d['hours']??null,FILTER_VALIDATE_INT);$price=clean($d['price_id']??'',100);$names=[];
 if(!isset($cfg['rates'][$service])||!supportsRecurringService($service)||$visits<1||$visits>4||$hours<1||$hours>8||!preg_match('/^price_[a-zA-Z0-9]+$/',$price))throw new RuntimeException('invalid');
 foreach(['de','en','fr','it','es'] as $l){$names[$l]=clean($d['names'][$l]??'',100);if(!$names[$l])throw new RuntimeException('translationsRequired');}
 $p=stripeApi('v1/prices/'.$price,[],'GET');if(!fixedPackagePrice($p))throw new RuntimeException('packagePriceInvalid');
 $source=recurringOfferSource($d['source_booking']??'', $service, $visits);
 $requirements=$source['source_details']['service_requirements']??[];
 if(($requirements['supply_policy']??'')==='owner-v1'){
  $requirements=supplyResolveQuote($requirements,$d['supply_quote']??[]);
  $source['source_details']['service_requirements']=$requirements;
 }
 // A quoted Stripe price covers the entire month, including all agreed supplies and pickup fees.
 if($source&&!packageCoversSupplies($requirements,$visits,$p['unit_amount']))throw new RuntimeException('packagePriceInvalid');
 $id=uid();$data=['names'=>$names,'service'=>$service,'visits'=>$visits,'hours'=>$hours,'price_id'=>$price,'monthly_amount'=>$p['unit_amount'],'currency'=>'chf','frequency'=>($visits===2?'fortnightly':($visits===1?'monthly':'weekly'))]+$source;query('INSERT INTO recurring_packages VALUES(?,?,?,0,?,?)',[$id,json_encode($data),(int)!empty($b['active']),nowms(),nowms()]);featureAudit($u['id'],'packageCreated',$id,$data);if(!empty($data['owner']))notice($data['owner'],$data['source_booking'],'recurringTitle');out(['ok'=>true]);
}
function recurringAccount(string $id):array {
 if(!workflowsReady())return ['plans'=>[],'enrollments'=>[],'cycles'=>[]];
 $enrollments=array_map('unpackRow',query('SELECT * FROM recurring_enrollments WHERE owner=? ORDER BY created DESC',[$id])->fetchAll());
 foreach($enrollments as &$enrollment){
  $snap=$enrollment['details'];
  if(isset($snap['plan']))$enrollment['details']['plan']=customerPackagePlan($snap['plan']);
  $enrollment['details']['retention_offer']=retentionOffer($enrollment,$snap,time());
  $enrollment['details']['pause210']=pausedStatus210($enrollment,$snap,time());
  $at=(int)($snap['next_billing_at']??0);
  if(!empty($enrollment['details']['pause210']['paused']))$at=$enrollment['details']['next_billing_at']=(int)$snap['resume_billing_at'];
  if($at>0){
   $discount=(int)(invoiceDiscountProposal($snap,['id'=>'preview','billing_reason'=>'subscription_cycle','created'=>$at])['discount_cents']??0);
   $enrollment['details']['next_charge_preview']=['amount'=>(int)$snap['plan']['monthly_amount']-$discount,'discount'=>$discount];
  }
 }
 unset($enrollment);
 $cycles=array_map('unpackRow',query('SELECT c.* FROM recurring_cycles c JOIN recurring_enrollments e ON e.id=c.enrollment WHERE e.owner=? ORDER BY c.period_start DESC,c.created DESC',[$id])->fetchAll());
 // Restrict both the cycle and each visit to this customer. Do not expose raw booking data.
 $rows=query("SELECT c.invoice,b.id,b.date,b.status,b.service,b.provider,b.offered,u.name provider_name,JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.payment')) payment FROM recurring_cycles c JOIN recurring_enrollments e ON e.id=c.enrollment JOIN bookings b ON JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.recurring_invoice'))=c.invoice LEFT JOIN users u ON u.id=b.provider WHERE e.owner=? AND b.customer=? ORDER BY b.start_at,b.id",[$id,$id])->fetchAll();
 $visits=[];foreach($rows as $row){$visits[$row['invoice']][]=['id'=>$row['id'],'date'=>$row['date'],'status'=>$row['status'],'service'=>$row['service'],'provider_name'=>$row['provider']?$row['provider_name']:null,'assignment'=>$row['provider']?'confirmed':($row['offered']?'offered':'pending'),'payment'=>$row['payment']];}
 foreach($cycles as &$cycle)$cycle['visits']=$visits[$cycle['invoice']]??[];unset($cycle);
 return ['plans'=>array_values(array_filter(packageCatalogue(),fn($p)=>empty($p['details']['owner'])||$p['details']['owner']===$id)),'enrollments'=>$enrollments,'cycles'=>$cycles];
}
// A package created from a booking already includes its agreed charges.
// Direct catalogue subscriptions add each selected fee once per visit.
function directPackagePickup(array $plan):bool {
 return empty($plan['source_booking'])&&($plan['service']??null)==='carwash'
  &&($plan['source_details']['service_requirements']['answers']['transport']??null)==='pickup';
}
function packageSupplyTerms(array $plan,array $request):array {
 $requirements=$plan['source_details']['service_requirements']??[];
 $supplies=empty($plan['source_booking'])?supplyFeeCents($requirements):0;
 if(($supplies>0||array_key_exists('expectedSupplyCents',$request))&&($request['expectedSupplyCents']??null)!==$supplies)throw new RuntimeException('conflict');
 $pickup=directPackagePickup($plan);
 $transfer=$pickup?washPickupFeeCents($requirements):0;
 if(($pickup||array_key_exists('expected_pickup_cents',$request))&&($request['expected_pickup_cents']??null)!==$transfer)throw new RuntimeException('conflict');
 $fee=$supplies+$transfer;
 $total=(int)$plan['monthly_amount']+$fee*(int)$plan['visits'];
 if($total<100||$total>1000000||!packageCoversSupplies($requirements,(int)$plan['visits'],$total))throw new RuntimeException('packagePriceInvalid');
 if(($pickup||array_key_exists('expectedAmount',$request))&&($request['expectedAmount']??null)!==$total)throw new RuntimeException('conflict');
 if($fee>0){
  $plan['base_monthly_amount']=(int)$plan['monthly_amount'];
  $plan['base_price_id']=$plan['price_id'];
  $plan['monthly_amount']=$total;
 }
 return $plan;
}
// A fresh checkout must not use a rate or mode just changed by an administrator.
// Existing enrollments and booking-derived prices keep their original snapshot.
function lockDirectPickupTerms(array $plan):void {
 if(!directPackagePickup($plan))return;
 $raw=query('SELECT data FROM service_catalog WHERE id=? AND active=1 LOCK IN SHARE MODE',['carwash'])->fetchColumn();
 if($raw===false)throw new RuntimeException('conflict');
 $settings=washSettings(json_decode($raw,true,512,JSON_THROW_ON_ERROR));
 $requirements=$plan['source_details']['service_requirements'];
 requireWashChoice($requirements['answers'],$settings);
 if($settings['pickup_fee_cents']!==washPickupFeeCents($requirements))throw new RuntimeException('conflict');
}
function packageSupplyPrice(string $packageId,array $plan,array $basePrice):string {
 // The existing webhook verifies exactly one recurring price against the enrollment.
 $product=$basePrice['product']??null;
 if(!is_string($product)||$product==='')throw new RuntimeException('packagePriceInvalid');
 $params=['currency'=>'chf','unit_amount'=>$plan['monthly_amount'],'recurring'=>['interval'=>'month'],
  'tax_behavior'=>'inclusive','product'=>$product,'metadata'=>['favorago_package'=>$packageId,'base_price'=>$plan['base_price_id']]];
 $key='package-supplies-'.hash('sha256',json_encode($params,JSON_THROW_ON_ERROR));
 $price=stripeApi('v1/prices',$params,'POST',$key);
 if(!fixedPackagePrice($price)||$price['unit_amount']!==$plan['monthly_amount']||($price['product']??null)!==$product||empty($price['id']))throw new RuntimeException('packagePriceInvalid');
 return $price['id'];
}
function requireSamePackageCheckout(array $saved,array $plan,array $request):void {
 $old=$saved['plan']??[];$gross=(int)$plan['monthly_amount'];
 if(($old['monthly_amount']??null)!==$gross)throw new RuntimeException('conflict');
 // Ignore timestamps when checking a retry. A different selection at the same total still needs a new agreement.
 if(($old['source_details']['cancellation_policy']['version']??null)!==($plan['source_details']['cancellation_policy']['version']??null))throw new RuntimeException('conflict');
 $prior=$old['source_details']['service_requirements']??[];$next=$plan['source_details']['service_requirements']??[];
 if(washPickupFeeCents($prior)!==washPickupFeeCents($next))throw new RuntimeException('conflict');
 $left=$prior['answers']??[];$right=$next['answers']??[];
 ksort($left);ksort($right);
 if(json_encode($left,JSON_THROW_ON_ERROR)!==json_encode($right,JSON_THROW_ON_ERROR)||supplyCharges($prior)['items']!==supplyCharges($next)['items'])throw new RuntimeException('conflict');
 if(empty($saved['promotion'])||($saved['promotion']['kind']??'')==='subscription'){
  if(($request['expectedFirstAmount']??null)!==$gross-(int)($saved['promotion']['discount_cents']??0))throw new RuntimeException('conflict');
 }
}
function packageSubscribe(array $u,array $b):void {
 global $db,$cfg;stripePublishableKey();requireWorkflows();financeEnabled('billing_enabled');financeEnabled('payments_enabled');verifiedPhone($u['id']);
 $plan=query('SELECT * FROM recurring_packages WHERE id=? AND active=1',[clean($b['plan']??'',32)])->fetch();if(!$plan)throw new RuntimeException('invalid');$p=json_decode($plan['data'],true);if(!empty($p['owner'])&&$p['owner']!==$u['id'])throw new RuntimeException('forbidden');if(($b['consent']??false)!==true)throw new RuntimeException('invalid');if(in_array($p['service'],$cfg['disabled_services']??[],true))throw new RuntimeException('invalid');
 $commission=$p['source_details']['commission_percent']??priceCommission210($p['service'],$cfg['commission_percent']??null);
 if($commission===null||$commission<0||$commission>=100)throw new RuntimeException('commissionMissing');
 requireBookingFrequency($p['service'],$p['frequency']??'');
 $p['source_details']['service_requirements']=recurringServiceRequirements($p,$b['service_answers']??null,$u['id'],nowms());
 $p=packageSupplyTerms($p,$b);
 // A direct plan has no earlier booking consent. V209 direct plans keep their legacy treatment.
 if(empty($p['source_booking'])){
  $terms=policy210Terms($p['service']);
  if(!policy210Matches($b,$terms))throw new RuntimeException('conflict');
  if($terms['version']!==FG_CANCEL_VERSION){
   $language=in_array($b['policy_lang']??'', ['de','es','it','fr','en'],true)?$b['policy_lang']:'de';
   $p['source_details']['cancellation_policy']=cancellationPolicy($u['id'],nowms(),$language,$p['service']);
  }
 }
 $profile=query('SELECT data FROM profiles WHERE id=?',[$u['id']])->fetchColumn();$profile=$profile?json_decode($profile,true):[];if(!empty($p['source_booking'])){$source=recurringSource($p['source_booking'],$u['id']);$sd=json_decode($source['data'],true);if((int)$source['version']!==($p['source_version']??-1))throw new RuntimeException('conflict');$profile=array_merge($profile,['area'=>$source['postcode'],'address'=>$sd['address'],'city'=>$sd['city']??'']);}if(!preg_match('/^\d{4}$/',$profile['area']??'')||empty($profile['address']))throw new RuntimeException('profileFirst');
 $first=strtotime($b['firstDate']??'');if(!$first||$first<time()+3600||$first>time()+7*86400)throw new RuntimeException('packageDateInvalid');
 validateMonthlySchedule(['first_date'=>$b['firstDate'],'plan'=>$p],time());
 if(function_exists('routeCheck210')&&routeCheck210($p['service'],$profile['area'],$first,$first+$p['hours']*3600,$p['hours'],$p['source_booking']??''))throw new RuntimeException('packageDateInvalid');
 $preferred=clean($b['provider']??'',32);if($preferred&&function_exists('routing210')&&!(routing210('partners',$p['service'])['allow_preferred']??true))throw new RuntimeException('ineligible');if($preferred&&!query("SELECT id FROM bookings WHERE customer=? AND provider=? AND status='completed' LIMIT 1",[$u['id'],$preferred])->fetch())throw new RuntimeException('ineligible');
 $price=stripeApi('v1/prices/'.$p['price_id'],[],'GET');if(!fixedPackagePrice($price)||(int)$price['unit_amount']!==(int)($p['base_monthly_amount']??$p['monthly_amount']))throw new RuntimeException('packagePriceInvalid');
 $customer=stripeCustomer($u);$db->beginTransaction();query('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']])->fetch();query('SELECT id FROM profiles WHERE id=? FOR UPDATE',[$u['id']]);$open=blockingPackageEnrollment($u['id'],$plan['id'],$p,$first);
 if($open){$db->commit();$snap=json_decode($open['data'],true);if($open['status']==='checkout'&&$open['package']===$plan['id']){requireSamePackageCheckout($snap,$p,$b);resumePackageCheckout($open,$u);}throw new RuntimeException('packageAlreadyActive');}
 lockDirectPickupTerms($p);
 if(!empty($p['source_booking'])){$lockedSource=recurringSource($p['source_booking'],$u['id'],true);if((int)$lockedSource['version']!==($p['source_version']??-1))throw new RuntimeException('conflict');}
 $id=uid();$data=['subscription_rule'=>packageDiscountOffer($p),'consent'=>['version'=>'monthly-v1','accepted_at'=>nowms(),'monthly_amount'=>$p['monthly_amount'],'visits'=>$p['visits'],'hours'=>$p['hours']],'routing'=>$p['source_details']['routing']??(function_exists('snapshot210')?snapshot210($p['service']):[]),'auto_confirm_hours'=>$p['source_details']['routing']['confirm_hours']??(function_exists('routing210')?(routing210('booking',$p['service'])['confirm_hours']??24):24),'plan'=>$p,'address'=>$profile['address'],'postcode'=>$profile['area'],'city'=>$profile['city']??'','phone'=>security($u['id'])['phone'],'preferred_provider'=>$preferred,'first_date'=>gmdate('c',$first),'commission_percent'=>(float)$commission,'language'=>$profile['language']??'de'];$data['checkout_customer']=$customer;$data['checkout_params']=['mode'=>'subscription','integration_identifier'=>'favorago_packages_qmvxpnra',...embeddedMethodPolicy(),'client_reference_id'=>$id,'customer'=>$customer,'line_items'=>[['price'=>$p['price_id'],'quantity'=>1]],'subscription_data'=>['metadata'=>['favorago_enrollment'=>$id]],'ui_mode'=>'embedded_page','redirect_on_completion'=>'if_required','return_url'=>$cfg['origin'].'/#wallet'];
 $promo=$p['source_details']['promotion']??null;
 if(!$promo&&!empty($b['coupon'])&&subscriptionDiscountAmount((int)$p['monthly_amount'],packageDiscountOffer($p))>0)throw new RuntimeException('couponLocked');
 if(!$promo&&!empty($b['coupon']))$promo=reserveWelcomeCoupon((string)$b['coupon'],$u['id'],$p['source_booking']??$id,(int)$p['monthly_amount'],$p['source_booking']??'');
 if(!$promo)$promo=subscriptionPromotion((int)$p['monthly_amount'],packageDiscountOffer($p));
 if((!$promo||($promo['kind']??'')==='subscription')&&(!is_int($b['expectedFirstAmount']??null)||$b['expectedFirstAmount']!==(int)$p['monthly_amount']-(int)($promo['discount_cents']??0)))throw new RuntimeException('conflict');
 if($promo){
  if((int)$promo['original_cents']!==(int)$p['monthly_amount'])throw new RuntimeException('conflict');
  if(($promo['kind']??'')!=='subscription')bindWelcomeEnrollment($promo,$u['id'],$p['source_booking']??$id,$id);
  $data['promotion']=$promo;$data['consent']['first_amount']=(int)$p['monthly_amount']-(int)$promo['discount_cents'];
  $data['checkout_params']['discounts']=[['coupon'=>'fg_welcome_'.$id]];
 }
 if(isset($p['base_price_id'])){
  $adjusted=packageSupplyPrice($plan['id'],$p,$price);
  $data['plan']['price_id']=$adjusted;
  $data['checkout_params']['line_items'][0]['price']=$adjusted;
 }
 query("INSERT INTO recurring_enrollments(id,owner,package,data,status,created,updated) VALUES(?,?,?,?,'checkout',?,?)",[$id,$u['id'],$plan['id'],json_encode($data),nowms(),nowms()]);$db->commit();
 resumePackageCheckout(['id'=>$id,'data'=>json_encode($data),'created'=>nowms(),'session_id'=>null],$u);
}

function resumePackageCheckout(array $e,array $u):void {
 global $cfg;$d=json_decode($e['data'],true);
 if(!empty($e['session_id'])){
  $s=stripeApi('v1/checkout/sessions/'.$e['session_id'],[],'GET');
  // Retired transfer offers cannot reopen Checkout. Still reconcile sessions
  // already completed or expired, without creating or changing any payment.
  if($s['status']==='open'){
   requireCurrentWashPlan($d['plan']??[]);
   validateMonthlySchedule($d,time());
   out(embeddedCheckoutResult($s));
  }
  if($s['status']==='expired'){
   query("UPDATE recurring_enrollments SET status='expired',updated=? WHERE id=?",[nowms(),$e['id']]);
   throw new RuntimeException('packageCheckoutExpired');
  }
  reconcilePackageEnrollment($e);
  out(['pending'=>true]);
 }
 requireCurrentWashPlan($d['plan']??[]);
 if((int)$e['created']<nowms()-23*3600000)throw new RuntimeException('reconciliationRequired');
 validateMonthlySchedule($d,time());
 $params=$d['checkout_params']??null;if(!$params)throw new RuntimeException('reconciliationRequired');
 if(!empty($d['promotion']))stripeApi('v1/coupons',welcomeCouponParams($d['promotion'],$e['id']),'POST','welcome-coupon-'.$e['id']);
 $s=stripeApi('v1/checkout/sessions',$params,'POST','package-'.$e['id']);$d['checkout_url']=$s['url']??null;query('UPDATE recurring_enrollments SET session_id=?,data=?,updated=? WHERE id=?',[$s['id'],json_encode($d),nowms(),$e['id']]);out(embeddedCheckoutResult($s));
}
function findEnrollment(string $subscription):?array {
 $e=query('SELECT * FROM recurring_enrollments WHERE subscription=?',[$subscription])->fetch();if($e)return $e;
 $s=stripeApi('v1/subscriptions/'.$subscription,[],'GET');$id=$s['metadata']['favorago_enrollment']??'';$e=query('SELECT * FROM recurring_enrollments WHERE id=?',[$id])->fetch();if(!$e)return null;
 $customer=query('SELECT stripe_id FROM billing_customers WHERE id=?',[$e['owner']])->fetchColumn();if($customer!==$s['customer'])throw new RuntimeException('Subscription owner mismatch');if($e['subscription']&&$e['subscription']!==$subscription)throw new RuntimeException('Subscription mismatch');
 query('UPDATE recurring_enrollments SET subscription=?,status=?,updated=? WHERE id=?',[$subscription,$s['status'],nowms(),$e['id']]);$e['subscription']=$subscription;return $e;
}
function packageDates(array $snap,int $start,int $end,int $now):array {return recurringPackageDates($snap,$start,$end,$now);}
function splitPackageAmount(int $amount,int $count):array {$out=[];for($i=0;$i<$count;$i++)$out[]=intdiv($amount,$count)+($i<$amount%$count?1:0);return $out;}
function generatePackageBookings(array $e,array $invoice,array $payment,array $line,array $dates,bool $reschedule=false,bool $automaticCarry=false):void {
 global $db;
 $snap=json_decode($e['data'],true);$p=$snap['plan'];$visits=(int)$p['visits'];
 $amount=(int)$invoice['amount_paid'];$promoDiscount=couponInvoiceDiscount($snap,$invoice);
 if(washPlanNeedsReview($p))throw new RuntimeException('packageInvoiceReview');
 $requirements=$p['source_details']['service_requirements']??[];
 // Freeze any newly mandatory service or task restriction on these visits only.
 // A later catalogue edit must not lift it while a visit awaits assignment.
 if(motorRequired($p['service'],$p['source_details']??[]))$requirements['motor_required']=true;
 if(($requirements['supply_policy']??'')==='owner-v1'||washPickupFeeCents($requirements)>0){
  $gross=(int)$p['monthly_amount'];
  if($amount+$promoDiscount!==$gross||!packageCoversSupplies($requirements,$visits,$gross))throw new RuntimeException('packageInvoiceReview');
 }
 // Split the paid and gross amounts independently. The difference on each
 // visit restores the exact funded discount, even for uneven monthly totals.
 $parts=splitPackageAmount($amount,$visits);
 $originalParts=$promoDiscount>0?splitPackageAmount((int)$p['monthly_amount'],$visits):$parts;
 $db->beginTransaction();query('SELECT id FROM recurring_enrollments WHERE id=? FOR UPDATE',[$e['id']]);$existing=query('SELECT * FROM recurring_cycles WHERE invoice=? FOR UPDATE',[$invoice['id']])->fetch();if($existing){$ed=json_decode($existing['data'],true);if(!$reschedule||$existing['status']!=='needs_review'||($ed['issue']??'')!=='packageScheduleReview'){$db->commit();return;}if(!empty($ed['booking_ids'])){$db->commit();return;}query('DELETE FROM recurring_cycles WHERE invoice=?',[$invoice['id']]);}
 if($automaticCarry){
  query('SELECT id FROM users WHERE id=? FOR UPDATE',[$e['owner']])->fetch();
  $occupied=query("SELECT start_at,end_at FROM bookings WHERE customer=? AND end_at>? AND status NOT IN ('cancelled','quote_pending','quote_sent','subscription_pending','recurring_active') ORDER BY start_at",[$e['owner'],time()])->fetchAll();
  $dates=carriedVisitDates($snap,(int)$line['period']['start'],time(),$occupied);
 }
 $cycleData=['invoice_url'=>$invoice['hosted_invoice_url']??null,'invoice_pdf'=>$invoice['invoice_pdf']??null,'booking_ids'=>[],'carried_booking_ids'=>[]];
 $intent=$payment['payment']['payment_intent'];
 if($dates&&isset($snap['routing'])&&function_exists('routeCheck210'))foreach($dates as $time)if(routeCheck210($p['service'],$snap['postcode'],$time,$time+$p['hours']*3600,$p['hours'],'',false)){$dates=[];break;}
 if(!$dates){$cycleData['issue']='packageScheduleReview';query('INSERT INTO recurring_cycles VALUES(?,?,?,?,?,?,?,?,?)',[$invoice['id'],$e['id'],$intent,$line['period']['start'],$line['period']['end'],$amount,'needs_review',json_encode($cycleData),nowms()]);notice($e['owner'],'','packageScheduleReview');$db->commit();return;}
 foreach($dates as $i=>$start){$id=substr(hash('sha256','package:'.$invoice['id'].':'.$i),0,32);$date=gmdate('c',$start);$end=$start+$p['hours']*3600;
  $d=['service_requirements'=>$requirements,'cancellation_policy'=>$p['source_details']['cancellation_policy']??null,'completion_photo_consent'=>$p['source_details']['completion_photo_consent']??['accepted'=>false],'access'=>$p['source_details']['access']??null,'home_context'=>$p['source_details']['home_context']??null,'routing'=>$snap['routing']??[],'auto_confirm_hours'=>(int)($snap['auto_confirm_hours']??0),'recurring_carried'=>($end>(int)$line['period']['end']),'recurring_period_start'=>(int)$line['period']['start'],'recurring_period_end'=>(int)$line['period']['end'],'recurring_visit_number'=>$i+1,'recurring_visit_count'=>(int)$p['visits'],'recurring_invoice'=>$invoice['id'],'recurring_enrollment'=>$e['id'],'preferred_provider'=>$snap['preferred_provider'],'commission_percent'=>$snap['commission_percent'],'address'=>$snap['address'],'city'=>$snap['city'],'task_selection'=>$p['source_details']['task_selection']??[],'extra_description'=>$p['source_details']['extra_description']??'','text'=>$p['source_details']['text']??($p['names'][$snap['language']]??$p['names']['en']),'phone'=>$snap['phone'],'hours'=>$p['hours'],'photos'=>$p['source_details']['photos']??[],'estimate'=>$parts[$i]/100,'payment'=>'paid','review'=>null,'extra'=>null];
  if(!empty($p['automatic'])&&!empty($p['source_details']['pricing210']))$d['pricing210']=$p['source_details']['pricing210'];
  if($promoDiscount>0)$d['promotion']=['code'=>(invoiceDiscountProposal($snap,$invoice)['code']??'SUBSCRIPTION_DISCOUNT'),'discount_cents'=>$originalParts[$i]-$parts[$i],'original_cents'=>$originalParts[$i],'funded_by'=>'favorago','monthly'=>false];
  $offer=null;$pool=query('SELECT * FROM profiles WHERE id<>? ORDER BY updated',[$e['owner']])->fetchAll();
  if(function_exists('orderProfiles210'))$pool=orderProfiles210($pool,['service'=>$p['service'],'postcode'=>$snap['postcode'],'customer'=>$e['owner']]);
  $candidate=['date'=>$date,'start_at'=>$start,'end_at'=>$end,'service'=>$p['service'],'postcode'=>$snap['postcode'],'details'=>$d,'data'=>json_encode($d)];
  foreach($pool as $profile){
   if(!empty($snap['preferred_provider'])&&$profile['id']!==$snap['preferred_provider'])continue;
   // A non-locking read can see a previous licence revision under REPEATABLE READ.
   $profile=query('SELECT * FROM profiles WHERE id=? FOR UPDATE',[$profile['id']])->fetch();
   if(!$profile||!eligible($profile,$candidate))continue;
   if(providerScheduleConflicts($profile['id'],(int)$start,(int)$end+(function_exists('travelBuffer210')?travelBuffer210():PROVIDER_TRAVEL_SECONDS)))continue;
   $offer=$profile['id'];break;
  }
  query('INSERT INTO bookings(id,customer,offered,expires,service,postcode,date,start_at,end_at,status,data,created,request_key) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$id,$e['owner'],$offer,$offer?nowms()+(function_exists('offerTime210')?offerTime210($p['service']):900000):null,$p['service'],$snap['postcode'],$date,$start,$end,$offer?'offered':'pending',json_encode($d),nowms(),'recurring-'.$id]);
  query("INSERT INTO payments(id,booking,intent_id,amount,status,created,method,language) VALUES(?,?,?,?,'paid',?,'package',?)",[uid(),$id,$intent,$parts[$i],nowms(),$snap['language']]);saveFinancial($id,['invoice_id'=>$invoice['id'],'invoice_url'=>$invoice['hosted_invoice_url']??null,'invoice_pdf'=>$invoice['invoice_pdf']??null,'paid'=>true,'gross'=>$parts[$i],'refunded'=>0,'disputed'=>false,'package_charge_amount'=>$amount]);$cycleData['booking_ids'][]=$id;if($end>(int)$line['period']['end'])$cycleData['carried_booking_ids'][]=$id;notice($e['owner'],$id,$offer?'offered':'pending');if($offer)notice($offer,$id,'offered');
 }
 if(!empty($p['source_booking']))query("UPDATE bookings SET data=JSON_REMOVE(data,'$.submission_draft'),status='recurring_active',version=version+1 WHERE id=? AND customer=? AND status IN ('quote_pending','subscription_pending')",[$p['source_booking'],$e['owner']]);
 query('INSERT INTO recurring_cycles VALUES(?,?,?,?,?,?,?,?,?)',[$invoice['id'],$e['id'],$intent,$line['period']['start'],$line['period']['end'],$amount,'fulfilled',json_encode($cycleData),nowms()]);$db->commit();
}
function recurringWebhook(string $type,array $o):void {
 global $db;
 if(!workflowsReady())return;
 if(str_starts_with($type,'checkout.session.')&&($o['mode']??'')==='subscription'){
  $id=$o['client_reference_id']??'';$e=query('SELECT * FROM recurring_enrollments WHERE id=?',[$id])->fetch();if(!$e)return;$customer=query('SELECT stripe_id FROM billing_customers WHERE id=?',[$e['owner']])->fetchColumn();if(($o['customer']??'')!==$customer)throw new RuntimeException('Checkout owner mismatch');
  if($type==='checkout.session.expired')query("UPDATE recurring_enrollments SET status='expired',updated=? WHERE id=? AND status='checkout'",[nowms(),$id]);elseif(!empty($o['subscription'])){findEnrollment($o['subscription']);reconcilePackageEnrollment($e);}return;
 }
 if(str_starts_with($type,'customer.subscription.')){$requestedAt=nowms();$s=stripeApi('v1/subscriptions/'.$o['id'],[],'GET');$e=findEnrollment($s['id']);if($e){$db->beginTransaction();$e=query('SELECT * FROM recurring_enrollments WHERE id=? FOR UPDATE',[$e['id']])->fetch();$ed=json_decode($e['data'],true);$ed['cancel_at_period_end']=!empty($s['cancel_at_period_end']);
  $ed=syncPause210($ed,$s,$requestedAt);
  $ed['next_billing_at']=$s['items']['data'][0]['current_period_end']??$s['current_period_end']??null;query('UPDATE recurring_enrollments SET status=?,data=?,updated=? WHERE id=?',[$s['status'],json_encode($ed),nowms(),$e['id']]);$db->commit();}return;}
 if($type==='invoice.created'){prepareSubscriptionInvoiceDiscount($o['id']);return;}
 if(in_array($type,['invoice.voided','invoice.marked_uncollectible'],true)){releaseInvoiceDiscount($o['id']);return;}
 if(!in_array($type,['invoice.paid','invoice.payment_failed'],true))return;
 $inv=stripeApi('v1/invoices/'.$o['id'],[],'GET');$sub=$inv['parent']['subscription_details']['subscription']??null;if(!$sub)return;$e=findEnrollment($sub);if(!$e)return;$snap=json_decode($e['data'],true);$plan=$snap['plan'];
 if($type==='invoice.payment_failed'&&$inv['status']!=='paid'){query("UPDATE recurring_enrollments SET status='past_due',updated=? WHERE id=?",[nowms(),$e['id']]);notice($e['owner'],'','packagePaymentFailed');return;}
 if($inv['status']!=='paid')return;
 $previous=query('SELECT * FROM recurring_cycles WHERE invoice=?',[$inv['id']])->fetch();
 $previousData=$previous?json_decode($previous['data'],true):[];
 $scheduleRecovery=$previous&&$previous['status']==='needs_review'&&($previousData['issue']??'')==='packageScheduleReview'&&empty($previousData['booking_ids']);
 if($previous&&!$scheduleRecovery)return;

 $line=$inv['lines']['data'][0]??[];$price=$line['pricing']['price_details']['price']??$line['price']['id']??'';
 $payments=stripeApi('v1/invoice_payments',['invoice'=>$inv['id'],'status'=>'paid','limit'=>100],'GET');$paid=$payments['data']??[];
 $expectedDiscount=couponInvoiceDiscount($snap,$inv);$expectedPaid=(int)$plan['monthly_amount']-$expectedDiscount;$actualDiscount=array_sum(array_column($inv['total_discount_amounts']??[],'amount'));
 $requirements=$plan['source_details']['service_requirements']??[];
 $washReview=washPlanNeedsReview($plan);
 $supplyReview=!$washReview&&(($requirements['supply_policy']??'')==='owner-v1'||isset($requirements['pickup_fee_cents']))&&!packageCoversSupplies($requirements,(int)$plan['visits'],(int)$plan['monthly_amount']);
 // Never turn a retired vehicle transfer into a new visit, even for a paid legacy cycle.
 if($washReview||$supplyReview||!in_array($inv['billing_reason'],['subscription_create','subscription_cycle'],true)||$inv['currency']!=='chf'||(int)$inv['amount_paid']!==$expectedPaid||(int)$inv['total']!==$expectedPaid||(int)$actualDiscount!==$expectedDiscount||count($inv['lines']['data'])!==1||!empty($inv['lines']['has_more'])||$price!==$plan['price_id']||($line['quantity']??1)!==1||empty($line['period']['end'])||count($paid)!==1||!empty($payments['has_more'])||($paid[0]['payment']['type']??'')!=='payment_intent'||(int)$paid[0]['amount_paid']!==(int)$inv['amount_paid']){
  query('INSERT IGNORE INTO recurring_cycles VALUES(?,?,NULL,?,?,?,?,?,?)',[$inv['id'],$e['id'],$line['period']['start']??$inv['period_start'],$line['period']['end']??$inv['period_end'],$inv['amount_paid'],'needs_review',json_encode(['issue'=>'packageInvoiceReview','invoice_pdf'=>$inv['invoice_pdf']??null,'invoice_url'=>$inv['hosted_invoice_url']??null]),nowms()]);notice($e['owner'],'','packageInvoiceReview');return;
 }
 $pi=stripeApi('v1/payment_intents/'.$paid[0]['payment']['payment_intent'],['expand'=>['latest_charge']],'GET');$charge=$pi['latest_charge']??[];if(intentRiskHeld($paid[0]['payment']['payment_intent'])||$pi['status']!=='succeeded'||!is_array($charge)||!empty($charge['disputed'])||($charge['amount_refunded']??0)>0){query('INSERT IGNORE INTO recurring_cycles VALUES(?,?,?,?,?,?,?,?,?)',[$inv['id'],$e['id'],$paid[0]['payment']['payment_intent'],$line['period']['start'],$line['period']['end'],$inv['amount_paid'],'needs_review',json_encode(['issue'=>'packageInvoiceReview','invoice_pdf'=>$inv['invoice_pdf']??null]),nowms()]);notice($e['owner'],'','packageInvoiceReview');return;}
 $dates=packageDates($snap,(int)$line['period']['start'],(int)$line['period']['end'],time());generatePackageBookings($e,$inv,$paid[0],$line,$dates,(bool)$scheduleRecovery,true);
}
function schedulePaidCycle(array $u,array $b):void {
 requireWorkflows();$invoice=clean($b['invoice']??'',100);$c=query("SELECT c.*,e.owner,e.data enrollment_data FROM recurring_cycles c JOIN recurring_enrollments e ON e.id=c.enrollment WHERE c.invoice=? AND e.owner=?",[$invoice,$u['id']])->fetch();$cd=$c?json_decode($c['data'],true):[];
 if(!$c||$c['status']!=='needs_review'||($cd['issue']??'')!=='packageScheduleReview')throw new RuntimeException('conflict');$first=strtotime($b['firstDate']??'');if(!$first||$first<time()+3600||$first>time()+30*86400)throw new RuntimeException('packageDateInvalid');
 $inv=stripeApi('v1/invoices/'.$invoice,[],'GET');if($inv['status']!=='paid'||(int)$inv['amount_paid']!==(int)$c['amount'])throw new RuntimeException('packageInvoiceReview');$pi=stripeApi('v1/payment_intents/'.$c['intent_id'],['expand'=>['latest_charge']],'GET');$charge=$pi['latest_charge']??[];if(intentRiskHeld($c['intent_id'])||$pi['status']!=='succeeded'||!is_array($charge)||!empty($charge['disputed'])||($charge['amount_refunded']??0)>0)throw new RuntimeException('packageInvoiceReview');
 $snap=json_decode($c['enrollment_data'],true);$firstDate=(new DateTimeImmutable('@'.$first))->setTimezone(new DateTimeZone('Europe/Zurich'));$dates=[];for($i=0;$i<$snap['plan']['visits'];$i++)$dates[]=$firstDate->modify('+'.($i*(($snap['plan']['frequency']??'weekly')==='fortnightly'?14:7)).' days')->getTimestamp();
 $e=['id'=>$c['enrollment'],'owner'=>$u['id'],'data'=>$c['enrollment_data']];generatePackageBookings($e,$inv,['payment'=>['payment_intent'=>$c['intent_id']]],['period'=>['start'=>$c['period_start'],'end'=>$c['period_end']]],$dates,true);featureAudit($u['id'],'packageRescheduled',$invoice,['first_date'=>gmdate('c',$first)]);out(['ok'=>true]);
}
