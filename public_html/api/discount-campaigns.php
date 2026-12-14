<?php
require_once __DIR__.'/subscription-discount.php';
// Each invoice receives a frozen allocation; retries reuse its coupon and amount.
function invoiceDiscountProposal(array $snap,array $invoice):?array {
 $id=$invoice['id']??'';
 if(isset($snap['invoice_discounts'][$id]))return ($snap['invoice_discounts'][$id]['state']??'')==='void'?null:$snap['invoice_discounts'][$id];
 if(($invoice['billing_reason']??'')==='subscription_create')return $snap['promotion']??null;
 if(($invoice['billing_reason']??'')!=='subscription_cycle')return null;
 // Voided invoices during a planned pause never consume a discount.
 $created=(int)($invoice['created']??0);
 if(isset($snap['pause_from'],$snap['pause_until'])&&$created>=$snap['pause_from']&&$created<$snap['pause_until'])return null;
 $rule=$snap['discount_campaign']??($snap['subscription_rule']??null);if(!$rule||empty($rule['enabled']))return null;
 $campaign=$rule['id']??'default';$at=(int)($invoice['created']??0);if(!$at||$at<(int)($rule['created']??0))return null;
 $count=$campaign==='default'&&!empty($snap['promotion'])&&in_array($snap['promotion']['kind']??'',['subscription','referral'],true)?1:0;
 foreach($snap['invoice_discounts']??[] as $entry)if(($entry['campaign']??'')===$campaign&&($entry['state']??'')!=='void')$count++;
 $limit=($rule['mode']??'once')==='once'?1:(($rule['mode']??'')==='cycles'?(int)$rule['cycles']:PHP_INT_MAX);
 if($count>=$limit)return null;
 $gross=(int)$snap['plan']['monthly_amount'];$discount=subscriptionDiscountAmount($gross,$rule,$at);if(!$discount)return null;
 return ['kind'=>'subscription','campaign'=>$campaign,'code'=>'SUBSCRIPTION_DISCOUNT','percent'=>$rule['percent'],'discount_cents'=>$discount,'original_cents'=>$gross,'monthly'=>true,'funded_by'=>'favorago','coupon'=>'fg_invoice_'.substr(hash('sha256',$id),0,32),'state'=>'reserved'];
}
function prepareSubscriptionInvoiceDiscount(string $invoiceId):void {
 global $db;
 $inv=stripeApi('v1/invoices/'.rawurlencode($invoiceId),[],'GET');
 if(($inv['status']??'')!=='draft'||($inv['billing_reason']??'')!=='subscription_cycle')return;
 $sub=$inv['parent']['subscription_details']['subscription']??$inv['subscription']??null;if(!$sub)return;$e=findEnrollment(is_array($sub)?$sub['id']:$sub);if(!$e)return;
 $db->beginTransaction();$row=query('SELECT * FROM recurring_enrollments WHERE id=? FOR UPDATE',[$e['id']])->fetch();$snap=json_decode($row['data'],true);
 $promo=invoiceDiscountProposal($snap,$inv);if(($promo['state']??'')==='applied'){$db->commit();return;}if(!$promo){$db->commit();return;}
 $line=$inv['lines']['data'][0]??[];$price=$line['pricing']['price_details']['price']??$line['price']['id']??'';
 if(($inv['currency']??'')!=='chf'||count($inv['lines']['data']??[])!==1||!empty($inv['lines']['has_more'])||$price!==$snap['plan']['price_id']||(int)($line['quantity']??1)!==1||(int)($inv['subtotal']??0)!==$promo['original_cents'])throw new RuntimeException('packageInvoiceReview');
 // Do not overwrite an unrelated discount on a draft invoice.
 if(!empty($inv['discounts'])&&!isset($snap['invoice_discounts'][$invoiceId]))throw new RuntimeException('packageInvoiceReview');
 $snap['invoice_discounts'][$invoiceId]=$promo;query('UPDATE recurring_enrollments SET data=?,updated=? WHERE id=?',[json_encode($snap),nowms(),$e['id']]);$db->commit();
 $params=welcomeCouponParams($promo,$invoiceId);$params['id']=$promo['coupon'];
 try{stripeApi('v1/coupons',$params,'POST','discount-coupon-'.$invoiceId);}catch(Throwable $err){$existing=stripeApi('v1/coupons/'.rawurlencode($promo['coupon']),[],'GET');if((int)($existing['amount_off']??0)!==(int)$promo['discount_cents']||($existing['currency']??'')!=='chf'||($existing['duration']??'')!=='once')throw $err;}
 stripeApi('v1/invoices/'.rawurlencode($invoiceId),['discounts'=>[['coupon'=>$promo['coupon']]]],'POST','discount-invoice-'.$invoiceId);
 $db->beginTransaction();$fresh=query('SELECT data FROM recurring_enrollments WHERE id=? FOR UPDATE',[$e['id']])->fetchColumn();$latest=json_decode($fresh,true);if(($latest['invoice_discounts'][$invoiceId]['state']??'')==='reserved'){$latest['invoice_discounts'][$invoiceId]['state']='applied';query('UPDATE recurring_enrollments SET data=?,updated=? WHERE id=?',[json_encode($latest),nowms(),$e['id']]);}$db->commit();
}
function releaseInvoiceDiscount(string $invoiceId):void {
 global $db;$inv=stripeApi('v1/invoices/'.rawurlencode($invoiceId),[],'GET');if(!in_array($inv['status']??'',['void','uncollectible'],true))return;
 $sub=$inv['parent']['subscription_details']['subscription']??$inv['subscription']??null;if(!$sub)return;$e=findEnrollment(is_array($sub)?$sub['id']:$sub);if(!$e)return;
 $db->beginTransaction();$r=query('SELECT * FROM recurring_enrollments WHERE id=? FOR UPDATE',[$e['id']])->fetch();$d=json_decode($r['data'],true);if(isset($d['invoice_discounts'][$invoiceId])){$d['invoice_discounts'][$invoiceId]['state']='void';query('UPDATE recurring_enrollments SET data=?,updated=? WHERE id=?',[json_encode($d),nowms(),$e['id']]);}$db->commit();
}
function processSubscriptionDiscountDrafts():void {
 global $cfg,$db;if(!workflowsReady()||empty($cfg['billing_enabled'])||empty($cfg['stripe_secret']))return;
 $after=null;for($page=0;$page<5;$page++){$args=['status'=>'draft','limit'=>100];if($after)$args['starting_after']=$after;$list=stripeApi('v1/invoices',$args,'GET');foreach($list['data']??[] as $invoice){try{prepareSubscriptionInvoiceDiscount($invoice['id']);}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo subscription discount '.$invoice['id'].': '.$e->getMessage());}$after=$invoice['id'];}if(empty($list['has_more']))break;}
}
function discountCampaignList():array {
 if(!workflowsReady())throw new RuntimeException('migrationRequired');
 return array_map(function($r){$d=json_decode($r['data'],true);return ['id'=>$r['id'],'name'=>$r['name'],'email'=>$r['email'],'status'=>$r['status'],'amount'=>$d['plan']['monthly_amount'],'campaign'=>$d['discount_campaign']??null,'allocations'=>array_values($d['invoice_discounts']??[])];},query("SELECT e.*,u.name,u.email FROM recurring_enrollments e JOIN users u ON u.id=e.owner WHERE e.status IN ('active','past_due') ORDER BY e.created DESC")->fetchAll());
}
function saveDiscountCampaign(array $body):void {
 global $db;$ids=$body['ids']??[];if(!is_array($ids)||!$ids||count($ids)>1000)throw new RuntimeException('invalid');$ids=array_values(array_unique($ids));foreach($ids as $id)if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/',$id))throw new RuntimeException('invalid');
 $rule=subscriptionDiscountDefinition($body['rule']??[]);$request=$body['request_id']??'';if(!is_string($request)||!preg_match('/^[a-f0-9-]{36}$/',$request))throw new RuntimeException('invalid');
 $rule+=['id'=>$request,'created'=>time()];sort($ids);$db->beginTransaction();
 foreach($ids as $id){$r=query('SELECT * FROM recurring_enrollments WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r||!in_array($r['status'],['active','past_due'],true))throw new RuntimeException('conflict');$d=json_decode($r['data'],true);if(($d['discount_campaign']['id']??'')===$request){$existing=$d['discount_campaign'];unset($existing['id'],$existing['created']);$incoming=$rule;unset($incoming['id'],$incoming['created']);if($existing!=$incoming)throw new RuntimeException('conflict');continue;}
 if(function_exists('retentionRemaining')&&retentionRemaining($d)>0)throw new RuntimeException('conflict');
 $before=$d['discount_campaign']??null;$d['discount_campaign']=$rule;query('UPDATE recurring_enrollments SET data=?,updated=? WHERE id=?',[json_encode($d),nowms(),$id]);audit('discountCampaign',$id,['before'=>$before,'after'=>$rule]);}
 $db->commit();
}
