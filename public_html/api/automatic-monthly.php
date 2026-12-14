<?php
require_once __DIR__.'/monthly-period.php';
require_once __DIR__.'/recurring-services.php';
require_once __DIR__.'/subscription-discount.php';
require_once __DIR__.'/service-supplies-core.php';
require_once __DIR__.'/wash-policy.php';
// A source price includes supplies and both legs of each pickup. FavoraGo funds any
// promotion, so validate the original contract, not the discounted invoice.
function packageCoversSupplies(array $requirements,int $visits,int $gross):bool {
 $charges=supplyCharges($requirements);
 if(($requirements['supply_policy']??'')==='owner-v1'&&$charges['quote'])return false;
 return $visits>0&&$gross>=($charges['total_cents']+washPickupFeeCents($requirements))*$visits;
}
// A monthly package is priced from the server-side booking snapshot, never browser prices.
function automaticMonthlyTerms(array $row):array {
 $d=json_decode($row['data'],true);$visits=['weekly'=>4,'fortnightly'=>2,'monthly'=>1][$d['cleaning_frequency']??'']??0;
 if(!supportsRecurringService($row['service'])||empty($d['recurring_requested'])||!$visits||!empty($d['duration_pending'])||!empty($d['price_review_required']))throw new RuntimeException('recurringOfferRequired');
 $perVisit=$d['estimate']??null;$hours=$d['hours']??null;
 if(!is_numeric($perVisit)||!is_finite((float)$perVisit)||$perVisit<=0||!is_numeric($hours)||$hours<1||$hours>8||floor((float)$hours)!=(float)$hours)throw new RuntimeException('recurringOfferRequired');
 $amount=(int)round((float)$perVisit*100)*$visits;
 // The estimate already includes the transfer. Check the agreed fees without adding them again.
 if($amount<100||$amount>1000000||!packageCoversSupplies($d['service_requirements']??[],$visits,$amount))throw new RuntimeException('packagePriceInvalid');
 return ['visits'=>$visits,'hours'=>(int)$hours,'monthly_amount'=>$amount,'frequency'=>$d['cleaning_frequency']];
}
function automaticMonthlySubscribe(array $u,array $b):void {
 global $db,$cfg;requireWorkflows();financeEnabled('billing_enabled');financeEnabled('payments_enabled');stripePublishableKey();verifiedPhone($u['id']);
 if(empty($cfg['rates_approved'])||empty($cfg['stripe_webhook_secret']))throw new RuntimeException('paymentUnavailable');
 if(($b['consent']??false)!==true)throw new RuntimeException('invalid');
 $source=recurringSource(clean($b['booking']??'',32),$u['id']);$sd=json_decode($source['data'],true);$terms=automaticMonthlyTerms($source);
 requireBookingFrequency($source['service'],$terms['frequency']);
 $offer=$sd['subscription_discount']??[];$discount=!empty($sd['promotion'])?(int)$sd['promotion']['discount_cents']:subscriptionDiscountAmount($terms['monthly_amount'],$offer);
 if(!is_int($b['expectedFirstAmount']??null)||$b['expectedFirstAmount']!==$terms['monthly_amount']-$discount)throw new RuntimeException('conflict');
 if(!is_int($b['expectedAmount']??null)||$b['expectedAmount']!==$terms['monthly_amount'])throw new RuntimeException('conflict');
 $first=strtotime($source['date']);if(!$first||$first<time()+3600||$first>time()+7*86400)throw new RuntimeException('packageDateInvalid');
 // Validate that every visit fits the first monthly billing cycle before requesting payment.
 validateMonthlySchedule(['first_date'=>$source['date'],'plan'=>$terms],time());
 // Deterministic package ID makes concurrent attempts/retries reuse a single offer and Price.
 $id=substr(hash('sha256','auto-monthly-v1:'.$source['id'].':'.$source['version'].':'.$terms['monthly_amount']),0,32);
 $labels=recurringPackageNames($source['service']);
 $data=$terms+['names'=>$labels,'service'=>$source['service'],'currency'=>'chf','owner'=>$u['id'],'source_booking'=>$source['id'],'source_version'=>(int)$source['version'],'source_details'=>$sd,'automatic'=>true];
 query('INSERT IGNORE INTO recurring_packages VALUES(?,?,0,0,?,?)',[$id,json_encode($data),nowms(),nowms()]);
 $saved=query('SELECT * FROM recurring_packages WHERE id=?',[$id])->fetch();$stored=json_decode($saved['data'],true);
 if(empty($stored['price_id'])){
  $price=stripeApi('v1/prices',['currency'=>'chf','unit_amount'=>$terms['monthly_amount'],'recurring'=>['interval'=>'month'],'tax_behavior'=>'inclusive','product_data'=>['name'=>'FavoraGo · '.$labels['en'].' · '.$terms['visits'].' visits / month'],'metadata'=>['favorago_package'=>$id]],'POST','auto-monthly-price-'.$id);
  if(!fixedPackagePrice($price))throw new RuntimeException('packagePriceInvalid');
  $stored['price_id']=$price['id'];query('UPDATE recurring_packages SET data=?,active=1,updated=? WHERE id=?',[json_encode($stored),nowms(),$id]);
 }
 packageSubscribe($u,['plan'=>$id,'consent'=>true,'firstDate'=>$source['date'],'provider'=>$sd['preferred_provider']??'','expectedFirstAmount'=>$b['expectedFirstAmount']]);
}
