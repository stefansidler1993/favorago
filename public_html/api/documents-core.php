<?php
require_once __DIR__.'/money-chf.php';
require_once __DIR__.'/wash-policy.php';
// Server-side documents. Amounts never come from request parameters or the Angular view.
function documentLabels(string $lang):array {static $all=null;$all??=json_decode(file_get_contents(__DIR__.'/document-i18n.json'),true,512,JSON_THROW_ON_ERROR);return $all[$lang]??$all['de'];}
function documentEscape(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function documentMoney(int $cents,string $currency='chf',string $lang='de'):string {
 if(strtoupper($currency)==='CHF')return formatSwissFrancs($cents/100,true,$lang);
 return strtoupper($currency).' '.number_format($cents/100,2,'.',"'");
}
function documentDate(?int $seconds):string {return $seconds?(new DateTimeImmutable('@'.$seconds))->setTimezone(new DateTimeZone('Europe/Zurich'))->format('d.m.Y H:i'):'';}
function documentCanRead(array $booking,array $user,bool $staff):bool{return ($booking['customer']??'')===$user['id']||$staff;}
function documentConfirmed(?array $payment,array $details,array $finance):bool {
 if(($details['payment']??'')==='cash_paid')return true;
 return $payment&&in_array($payment['status']??'',['paid','partially_refunded','refunded','disputed'],true)&&(!empty($finance['paid'])||isset($finance['payment_summary'])||$payment['status']==='paid');
}
function documentCompany():array {global $cfg,$configPath;
 $path=dirname($configPath).'/document-company.json';$default=dirname(__DIR__,2).'/favorago-private/document-company.json';
 $company=$cfg['document_company']??json_decode(file_get_contents(is_file($path)?$path:$default),true);
 if(!is_array($company)||empty($company['name'])||empty($company['address']))throw new RuntimeException('documentSetupRequired');return $company;
}
function documentService(array $b,string $lang):string {
 $catalog=query('SELECT data FROM service_catalog WHERE id=?',[$b['service']])->fetchColumn();$catalog=$catalog?json_decode($catalog,true):[];$t=mailCopy($lang);
 return $catalog['names'][$lang]??$catalog['names']['de']??$t['service_'.$b['service']]??$t['service'];
}
function documentBookingContext(array $b,string $lang,array $company):array {
 $d=json_decode($b['data'],true);$cancelFee=$b['status']==='cancelled'&&($d['cancellation']['fee_cents']??0)>0;$cancelLabels=['es'=>'Cargo por cancelación','en'=>'Cancellation charge','de'=>'Stornierungsgebühr','fr'=>'Frais d’annulation','it'=>'Costo di cancellazione'];$snapshot=mailBookingSnapshot($b,$b['customer'],$lang);$customer=query('SELECT name FROM users WHERE id=?',[$b['customer']])->fetch();$provider=!empty($b['provider'])?query('SELECT name FROM users WHERE id=?',[$b['provider']])->fetchColumn():null;
 return ['company'=>$company,'customer'=>['name'=>$customer['name']??'','address'=>trim(($d['address']??'')."\n".($b['postcode']??'').' '.($d['city']??''))],'booking'=>$b['id'],'appointment'=>$snapshot['date']??'','service'=>($cancelFee?($cancelLabels[$lang]??$cancelLabels['en']).' · ':'').documentService($b,$lang),'quantity'=>$cancelFee?1:($d['hours']??1),'duration'=>!empty($d['duration_pending'])?null:($d['hours']??null),'booked_at'=>isset($b['created'])?(int)($b['created']/1000):null,'provider_name'=>$provider?:null,'service_scope'=>$d['text']??'','tasks'=>$d['task_selection']??[],'service_address'=>(in_array($d['service_requirements']['answers']['transport']??'',['arranged','pickup'],true)?($d['wash_location']['address']??''):trim(($d['address']??'')."\n".($b['postcode']??'').' '.($d['city']??'')))];
}
function documentMethod(array $summary,array $t):string {
 if(($summary['method']??'')==='gift')return 'FavoraGo Gutschein'.(!empty($summary['card_amount'])?' + Card / TWINT':'');if(($summary['method']??'')==='cash')return $t['docCash'];if(($summary['method']??'')==='twint')return 'TWINT';
 $brands=['visa'=>'Visa','mastercard'=>'Mastercard','amex'=>'American Express','diners'=>'Diners Club','discover'=>'Discover','jcb'=>'JCB','unionpay'=>'UnionPay'];
 if(in_array($summary['method']??'',['card','card_present'],true))return ($brands[$summary['brand']??'']??'Card').(preg_match('/^\d{4}$/',$summary['last4']??'')?' ···· '.$summary['last4']:'');
 return $t['docOther'];
}
// This itemizes a paid total, never adds to it. A cancellation charge and a
// payment for a full subscription cycle are not payments for a single wash.
function documentServiceLines(array $booking,array $details,array $context,int $gross,bool $package=false):array {
 $line=['description'=>$context['service'],'quantity'=>$package?1:$context['quantity'],'amount'=>$gross];
 if($package||($booking['service']??null)!=='carwash'||($booking['status']??null)==='cancelled')return [$line];
 $pickup=washPickupFeeCents($details['service_requirements']??[]);
 if($pickup<=0||$pickup>$gross)return [$line];
 $line['amount']-=$pickup;
 return [$line,['kind'=>'washPickup','description'=>documentLabels('en')['docWashPickup'],'quantity'=>1,'amount'=>$pickup]];
}
function receiptDocument(array $b,?array $payment,array $finance,array $context,bool $test):array {
 $d=json_decode($b['data'],true);if(!documentConfirmed($payment,$d,$finance))throw new RuntimeException('documentPaymentPending');
 $cash=($d['payment']??'')==='cash_paid';$summary=$finance['payment_summary']??[];$package=($payment['method']??'')==='package';
 if($cash){$amount=(int)round(($d['estimate']??0)*100);$summary=['method'=>'cash'];$status='paid';$paidAt=null;}
 else{$amount=(int)($summary['amount']??$finance['gross']??$payment['amount']);$status=$payment['status'];$paidAt=$summary['created']??null;}
 if($package&&!isset($summary['amount'])&&!isset($finance['package_charge_amount']))throw new RuntimeException('documentUnavailable');
 if($package)$amount=(int)($summary['amount']??$finance['package_charge_amount']);
 $refund=$cash?0:(int)($summary['refunded']??$finance['refunded']??0);if($refund<0||$refund>$amount)throw new RuntimeException('documentTaxReview');
 if($status!=='disputed'&&$refund>0)$status=$refund===$amount?'refunded':'partially_refunded';
 $currency=$summary['currency']??'chf';if(!preg_match('/^[a-z]{3}$/',$currency))throw new RuntimeException('documentUnavailable');
 if(!$package&&!empty($d['promotion']))$context+=['subtotal'=>$amount+(int)$d['promotion']['discount_cents'],'discount'=>(int)$d['promotion']['discount_cents']];
 return $context+['kind'=>'receipt','number'=>'FG-PAY-'.($cash?$b['id']:($package?($payment['intent_id']??$payment['id']):$payment['id'])),'issued'=>time(),'payment_date'=>$paidAt,'currency'=>$currency,'total'=>$amount,'paid'=>$amount,'refunded'=>$refund,'remaining'=>0,'status'=>$status,'method'=>$summary,'package'=>$package,'allocated'=>$package?(int)$payment['amount']:null,'test'=>$test,'lines'=>documentServiceLines($b,$d,$context,$context['subtotal']??$amount,$package)];
}
function originalInvoiceDocument(array $invoice,array $context,array $lines):array {
 if(empty($invoice['number'])||!in_array($invoice['status']??'',['paid','open','void','uncollectible'],true))throw new RuntimeException('documentInvoicePending');
 if(($invoice['issuer']['type']??'self')!=='self')throw new RuntimeException('documentTaxReview');
 if(!preg_match('/^[a-z]{3}$/',$invoice['currency']??''))throw new RuntimeException('documentTaxReview');foreach(['total','subtotal','amount_paid','amount_remaining'] as $field)if(!isset($invoice[$field])||!is_int($invoice[$field]))throw new RuntimeException('documentTaxReview');
 $address=$invoice['customer_address']??[];$customer=['name'=>$invoice['customer_name']??$context['customer']['name'],'address'=>$address?trim(implode("\n",array_filter([$address['line1']??'',$address['line2']??'',trim(($address['postal_code']??'').' '.($address['city']??'')),$address['country']??'']))):$context['customer']['address']];
 $items=[];foreach($lines as $line){if(!isset($line['amount'])||!is_int($line['amount']))throw new RuntimeException('documentTaxReview');if(($line['currency']??$invoice['currency'])!==$invoice['currency'])throw new RuntimeException('documentTaxReview');$items[]=['description'=>(string)($line['description']??$context['service']),'quantity'=>$line['quantity']??1,'amount'=>(int)$line['amount']];}
 if(!$items)throw new RuntimeException('documentInvoicePending');
 $company=$context['company'];$taxIds=[];foreach($invoice['account_tax_ids']??[] as $tax){if(is_array($tax)&&!empty($tax['value']))$taxIds[]=$tax['value'];}
 // Preserve the original issuer name and tax IDs; the platform address is configured by its owner.
 if(!empty($invoice['account_name']))$company['name']=$invoice['account_name'];$company['vat_id']=implode(' · ',$taxIds);
 if(!empty($context['package'])){$context['booking']=$invoice['id'];$context['appointment']=documentDate($invoice['period_start']??null).' - '.documentDate($invoice['period_end']??null);}
 return array_replace($context,['company'=>$company,'customer'=>$customer,'kind'=>'invoice','number'=>$invoice['number'],'issued'=>$invoice['effective_at']??$invoice['status_transitions']['finalized_at']??$invoice['created'],'currency'=>$invoice['currency'],'total'=>(int)$invoice['total'],'subtotal'=>(int)$invoice['subtotal'],'tax'=>array_sum(array_column($invoice['total_taxes']??$invoice['total_tax_amounts']??[],'amount')),'discount'=>array_sum(array_column($invoice['total_discount_amounts']??[],'amount')),'paid'=>(int)$invoice['amount_paid'],'remaining'=>(int)$invoice['amount_remaining'],'credits'=>(int)($invoice['post_payment_credit_notes_amount']??0)+(int)($invoice['pre_payment_credit_notes_amount']??0),'status'=>$invoice['status'],'test'=>empty($invoice['livemode']),'original'=>true,'due_at'=>$invoice['due_date']??null,'period_start'=>$invoice['period_start']??null,'period_end'=>$invoice['period_end']??null,'lines'=>$items]);
}
function documentInvoiceId(array $b,?array $payment,array $finance):?string {
 $d=json_decode($b['data'],true);$invoice=$finance['invoice_id']??$d['recurring_invoice']??null;
 if(!$invoice&&!empty($payment['session_id'])){
  $session=stripeApi('v1/checkout/sessions/'.rawurlencode($payment['session_id']),[],'GET');
  if(($session['client_reference_id']??'')!==$b['id'])throw new RuntimeException('documentUnavailable');
  $invoice=$session['invoice']??null;if(!$invoice&&!empty($session['invoice_creation']['enabled']))throw new RuntimeException('documentInvoicePending');
 }
 if($invoice&&!preg_match('/^in_[A-Za-z0-9]+$/',$invoice))throw new RuntimeException('documentUnavailable');return $invoice;
}
function loadOriginalDocument(string $id,array $context,string $owner):array {
 $invoice=stripeApi('v1/invoices/'.rawurlencode($id),['expand'=>['account_tax_ids']],'GET');
 $customer=query('SELECT stripe_id FROM billing_customers WHERE id=?',[$owner])->fetchColumn();
 if(!$customer||($invoice['customer']??'')!==$customer||($invoice['id']??'')!==$id)throw new RuntimeException('documentUnavailable');
 $lines=[];$after=null;do{$args=['limit'=>100];if($after)$args['starting_after']=$after;$page=stripeApi('v1/invoices/'.rawurlencode($id).'/lines',$args,'GET');$batch=$page['data']??[];$lines=array_merge($lines,$batch);$after=$batch?end($batch)['id']:null;if(count($lines)>1000||(!empty($page['has_more'])&&!$after))throw new RuntimeException('documentUnavailable');}while(!empty($page['has_more']));
 return originalInvoiceDocument($invoice,$context,$lines);
}
function localInvoiceDocument(array $b,?array $payment,array $finance,array $context,bool $test):array {
 $d=json_decode($b['data'],true);if(!documentConfirmed($payment,$d,$finance))throw new RuntimeException('documentPaymentPending');
 if(($payment['method']??'')==='package')throw new RuntimeException('documentInvoicePending');
 if(($context['company']['vat_registered']??null)!==false||(int)($finance['tax_amount']??0)!==0)throw new RuntimeException('documentTaxReview');
 $cash=($d['payment']??'')==='cash_paid';$amount=$cash?(int)round(($d['estimate']??0)*100):(int)$payment['amount'];
 return $context+['kind'=>'invoice','number'=>'FG-RE-'.($payment['id']??$b['id']),'issued'=>time(),'currency'=>'chf','total'=>$amount,'subtotal'=>$amount+(int)($d['promotion']['discount_cents']??0),'discount'=>(int)($d['promotion']['discount_cents']??0),'tax'=>0,'no_vat'=>true,'status'=>'paid','paid'=>$amount,'remaining'=>0,'test'=>$test,'lines'=>documentServiceLines($b,$d,$context,$amount+(int)($d['promotion']['discount_cents']??0))];
}
function documentPaymentDetails(array $doc,?array $payment,array $finance,array $context=[]):array {
 $doc+=array_intersect_key($context,array_flip(['duration','booked_at','provider_name','service_scope']));
 $summary=$finance['payment_summary']??[];
 if($payment)$doc['payment_reference']='FG-'.strtoupper(substr($payment['id'],0,12));
 if($summary){$doc['method']=$summary;$doc['payment_date']=$summary['created']??null;$doc['refund_entries']=$summary['refunds']??[];$doc['more_refunds']=!empty($summary['more_refunds']);}
 $doc['refunded']=(int)($summary['refunded']??$finance['refunded']??$doc['refunded']??0);
 return $doc;
}
function documentTaskDetails(array $task,array $t,string $lang):string {
 $facts=[];
 if(!empty($task['quantity_unknown']))$facts[]=$t['docSizeUnknown'];
 elseif(isset($task['quantity']))$facts[]=$t['docQuantity'].': '.$task['quantity'].' '.($task['quantity_label']??(['m2'=>'m²','room'=>$t['docRooms'],'each'=>''][$task['unit']??'each']??''));
 $size=$task['size_hint']??'';if(isset($t['docSize_'.$size]))$facts[]=$t['docSize'].': '.$t['docSize_'.$size];
 if(!empty($task['exact_area']))$facts[]=$task['exact_area'].' m²';
 foreach(['rooms'=>'docRooms','bathrooms'=>'docBathrooms','kitchens'=>'docKitchens'] as $key=>$label)if(isset($task['property_counts'][$key]))$facts[]=$t[$key==='rooms'&&($task['id']??'')==='clean_office'?'docWorkspaces':$label].': '.$task['property_counts'][$key];
 if(!empty($task['property_levels']))$facts[]=$t['docLevels'].': '.$task['property_levels'];
 return implode(' · ',$facts);
}
function documentHtml(array $doc,string $lang):string {
 $t=documentLabels($lang);$e=fn($v)=>documentEscape($v);$money=fn($v)=>documentMoney((int)$v,$doc['currency'],$lang);
 $title=$t[!empty($doc['tip'])?'docTipReceipt':($doc['kind']==='invoice'?'docInvoice':'docReceipt')];$company=$doc['company'];$test=!empty($doc['test']);
 $rows='';foreach($doc['lines'] as $line){$description=!empty($doc['package'])&&$doc['kind']==='receipt'?$t['docPackage']:(($line['kind']??'')==='washPickup'?$t['docWashPickup']:$line['description']);$rows.='<tr><td>'.$e($description).'</td><td class="qty">'.$e($line['quantity']).'</td><td class="num">'.$e($money($line['amount'])).'</td></tr>';}
 $summary='';$fields=$doc['kind']==='receipt'?['subtotal'=>'docSubtotal','discount'=>'docDiscount','total'=>'docPaid','refunded'=>'docRefunded']:['subtotal'=>'docSubtotal','discount'=>'docDiscount','tax'=>'docTax','total'=>'docTotal','paid'=>'docPaid','credits'=>'docCredits','refunded'=>'docRefunded','remaining'=>'docRemaining'];
 foreach($fields as $key=>$label){if(!isset($doc[$key])||(in_array($key,['tax','discount','credits','refunded'],true)&&$doc[$key]===0))continue;$summary.='<tr'.($key==='total'?' class="grand"':'').'><td>'.$e($t[$label]).'</td><td class="num">'.$e($money($doc[$key])).'</td></tr>';}
 if($doc['kind']==='receipt'&&!empty($doc['refunded']))$summary.='<tr><td>'.$e($t['docRetained']).'</td><td class="num">'.$e($money($doc['paid']-$doc['refunded'])).'</td></tr>';
 $bookingFields=[[$t['docReference'],$doc['booking']]];
 if(!empty($doc['appointment']))$bookingFields[]=[$t[!empty($doc['package'])&&$doc['kind']==='invoice'?'docPeriod':'docDate'],$doc['appointment']];
 if(empty($doc['package'])||$doc['kind']==='receipt'){
  if(!empty($doc['duration']))$bookingFields[]=[$t['docDuration'],(string)$doc['duration'].' '.$t['docHours']];
  if(!empty($doc['provider_name']))$bookingFields[]=[$t['docProvider'],$doc['provider_name']];
  if(!empty($doc['booked_at']))$bookingFields[]=[$t['docBooked'],documentDate($doc['booked_at'])];
 }
 if($doc['kind']==='receipt'&&!empty($doc['service_address']))$bookingFields[]=[$t['docServiceAddress'],$doc['service_address']];
 $paymentFields=[];
 if(!empty($doc['payment_reference']))$paymentFields[]=[$t['docPaymentRef'],$doc['payment_reference']];
 if(!empty($doc['payment_date']))$paymentFields[]=[$t['docPaymentDate'],documentDate($doc['payment_date'])];
 if(isset($doc['method']))$paymentFields[]=[$t['docMethod'],documentMethod($doc['method'],$t)];
 if(!empty($doc['due_at'])&&($doc['remaining']??0)>0)$paymentFields[]=[$t['docDue'],documentDate($doc['due_at'])];
 if(isset($doc['allocated']))$paymentFields[]=[$t['docAllocated'],$money($doc['allocated'])];
 $renderFields=function(array $fields)use($e,$t){$html='<table class="field-pairs">';foreach(array_chunk($fields,2) as $pair){$html.='<tr>';foreach($pair as [$label,$value])$html.='<td><div class="field'.($label===$t['docReference']?' field-ref':'').'"><span>'.$e($label).'</span><br><b>'.$e($value).'</b></div></td>';if(count($pair)===1)$html.='<td></td>';$html.='</tr>';}return $html.'</table>';};
 $meta='<table class="detail-grid"><tr><td><h2>'.$e($t['docBookingDetails']).'</h2>'.$renderFields($bookingFields).'</td>'.($paymentFields?'<td><h2>'.$e($t['docPaymentDetails']).'</h2>'.$renderFields($paymentFields).'</td>':'').'</tr></table>';
 $scope='';
 if($doc['kind']==='receipt'&&!empty($doc['tasks'])){
  $scope='<div class="scope"><h2>'.$e($t['docTasks']).'</h2><p class="muted">'.$e($t[!empty($doc['package'])?'docTasksVisit':'docTasksHelp']).'</p>';
  foreach($doc['tasks'] as $index=>$task){
   $name=$task['names'][$lang]??$task['names']['en']??$task['names']['de']??$t['docTask'];
   $scope.='<div class="task-row"><b>'.($index+1).'. '.$e($name).'</b><p>'.$e(documentTaskDetails($task,$t,$lang)).'</p></div>';
  }
  $scope.='</div>';
 }elseif(empty($doc['package'])&&!empty($doc['service_scope'])){
  $scope='<div class="scope"><h2>'.$e($t['docServiceScope']).'</h2>';
  foreach(explode("\n",$doc['service_scope']) as $paragraph)$scope.='<p>'.nl2br($e($paragraph)).'</p>';$scope.='</div>';
 }
 $refundRows='';foreach($doc['refund_entries']??[] as $refund){
  $status=['succeeded'=>'docRefundSucceeded','failed'=>'docRefundFailed','canceled'=>'docRefundCanceled','pending'=>'docRefundPending','requires_action'=>'docRefundPending'][$refund['status']??'']??null;
  if(!$status)continue;
  $refundRows.='<tr><td>'.$e(documentDate($refund['created']??null)).'</td><td>'.$e($t[$status]).'</td><td class="num">'.$e($money($refund['amount'])).'</td></tr>';
 }
 $refundHistory=$refundRows?'<section class="refund-section"><h2>'.$e($t['docRefundHistory']).'</h2><table class="refunds"><thead><tr><th>'.$e($t['docRefundDate']).'</th><th>'.$e($t['docStatus']).'</th><th class="num">'.$e($t['docAmount']).'</th></tr></thead><tbody>'.$refundRows.'</tbody></table>'.(!empty($doc['more_refunds'])?'<p class="muted">'.$e($t['docRefundMore']).'</p>':'').'</section>':'';
 $notes=$doc['kind']==='receipt'?$t['docReceiptNote']."\n".$t['docPaymentNotCompletion']."\n".$t['docTimezone']:(!empty($doc['original'])?$t['docOriginalNote']:'');
 if(!empty($doc['tip']))$notes=$t['docTipReceiptNote']."\n".$t['docTimezone'];
 if(!empty($doc['no_vat']))$notes.="\n".$t['docNoVat'];
 if(!empty($doc['package']))$notes.="\n".$t['docPackageNote'];
 if(!empty($doc['refunded'])||!empty($doc['credits']))$notes.="\n".$t['docRefundNote'];
 // Ignore old website values with credentials, tokens or non-web schemes.
 $issuerDomain=is_string($company['website']??null)?trim($company['website']):'';
 if(strlen($issuerDomain)>160||!preg_match('~^(?:https?://)?([a-z0-9.-]+\.[a-z]{2,63})/?$~iD',$issuerDomain))$issuerDomain='';
 $logo=__DIR__.'/../favorago-logo-horizontal.png';$image=is_file($logo)?'<img class="logo" src="data:image/png;base64,'.base64_encode(file_get_contents($logo)).'">':'<b>FavoraGo</b>';
 return '<!doctype html><html lang="'.$e($lang).'"><head><meta charset="utf-8"><style>@page{margin:40px 40px 64px}body{font-family:"DejaVu Sans",sans-serif;font-size:10px;line-height:1.45;color:#20384b}h1{font-size:25px;color:#074f98;margin:4px 0 8px}h2{font-size:9px;text-transform:uppercase;letter-spacing:1px;color:#64798c;margin:0 0 8px}.logo{width:155px;height:auto}table{width:100%;border-collapse:collapse}td,th{vertical-align:top}.top td{padding-bottom:14px;border-bottom:3px solid #43ad45}.right{text-align:right}.muted{color:#60768a}.badge{color:#157147;font-size:11px;font-weight:bold}.parties{margin:16px 0}.parties td{width:50%;padding:12px;background:#f1f6fa}.meta{margin:16px 0;color:#496277;font-size:9px;word-wrap:break-word}.detail-grid{table-layout:fixed}.detail-grid td{width:50%;padding:0 14px 0 0}.detail-grid td+td{padding-left:18px;border-left:1px solid #dce6ed}.detail-grid .field-pairs{table-layout:fixed}.detail-grid .field-pairs td{padding:0 8px 0 0;width:50%;border:0;word-wrap:break-word}.field{margin:0 0 10px}.field span{color:#61778a;font-size:8px}.field b{font-weight:normal;color:#20384b;font-size:9px}.field-ref b{font-size:8px}.scope{margin:15px 0}.scope h2{page-break-after:avoid}.scope>.muted{page-break-after:avoid}.task-row{padding:9px 12px;background:#f4f8fb;border-left:3px solid #3aab75;margin-bottom:6px;page-break-inside:avoid}.task-row b{font-size:10px;color:#114d73}.task-row p{font-size:9px;color:#4a6578;margin:4px 0 0}.scope p{margin:5px 0;word-wrap:break-word}.refund-section{margin-top:14px;page-break-inside:avoid}.refunds th,.refunds td{padding:7px 10px;border-bottom:1px solid #dce6ed;font-size:9px;text-align:left}.refunds th{background:#eff5fa}.refunds .num{text-align:right}.support{margin-top:18px;padding-top:12px;border-top:1px solid #dae6ee;font-size:9px;page-break-inside:avoid}.support a{color:#075bb5;text-decoration:none}.page-num:before{content:counter(page)}.footer .page{float:right}.items th{padding:12px;background:#084e96;color:white;text-align:left}.items td{padding:10px 12px;border-bottom:1px solid #dce6ed;word-wrap:break-word}.items .qty{width:50px;text-align:center}.num{text-align:right;white-space:nowrap}.items .num{width:120px}.bottom-grid{margin:16px 0;page-break-inside:avoid;table-layout:fixed}.bottom-notes{width:43%;padding-right:18px}.bottom-totals{width:57%}.summary{width:100%;margin:0;page-break-inside:avoid}.bottom-notes .note{margin:0;font-size:8px;line-height:1.5;padding:10px}.bottom-notes .support{font-size:8px;line-height:1.5;margin-top:12px;padding-top:9px}.summary td{padding:5px 12px;border-bottom:1px solid #e1e9ef}.grand{background:#edf7f0;color:#075990;font-size:14px;font-weight:bold}.note{padding:12px;background:#f4f8fb;border-left:3px solid #1296ce;margin-top:16px;white-space:pre-line}.test{background:#fff2cc;color:#705200;padding:8px;text-align:center;font-weight:bold}.footer{position:fixed;bottom:-35px;left:0;right:0;border-top:1px solid #dae6ee;padding-top:10px;color:#657a8a;font-size:9px}.number{font-size:9px;word-wrap:break-word;margin:6px 0}.top h1{margin:4px 0 6px}</style></head><body>'.($test?'<div class="test">'.$e($t['docTest']).'</div>':'').'<table class="top"><tr><td>'.$image.'</td><td class="right"><h1>'.$e($title).'</h1><span class="badge">'.$e($t['docStatus_'.$doc['status']]??$t['docStatus_open']).'</span><p class="number">'.$e($t['docNumber']).'<br><b>'.$e($doc['number']).'</b></p><span class="muted">'.$e($t['docIssued']).' · '.$e(documentDate($doc['issued'])).'</span></td></tr></table><table class="parties"><tr><td><h2>'.$e($t['docIssuer']).'</h2><b>'.$e($company['name']).'</b><br>'.nl2br($e($company['address'])).(!empty($company['vat_id'])?'<br>'.$e($company['vat_id']):'').($issuerDomain!==''?'<br>'.$e($issuerDomain):'').'</td><td><h2>'.$e($t['docCustomer']).'</h2><b>'.$e($doc['customer']['name']).'</b><br>'.nl2br($e($doc['customer']['address'])).'</td></tr></table><div class="meta">'.$meta.'</div>'.($doc['kind']==='receipt'?'':$scope).'<table class="items"><thead><tr><th>'.$e($t['docDescription']).'</th><th class="qty">'.$e($t[$doc['kind']==='receipt'&&empty($doc['package'])&&empty($doc['tip'])?'docHours':'docQuantity']).'</th><th class="num">'.$e($t['docAmount']).'</th></tr></thead><tbody>'.$rows.'</tbody></table><table class="bottom-grid"><tr><td class="bottom-notes"><div class="note">'.$e(trim($notes)).'</div><div class="support"><b>'.$e($t['docSupport']).'</b><br>'.$e($t['docSupportHelp']).'<br><a href="https://favorago.ch/#help">favorago.ch/#help</a></div></td><td class="bottom-totals"><table class="summary">'.$summary.'</table></td></tr></table>'.($doc['kind']==='receipt'?$scope:'').$refundHistory.'<p class="muted">'.$e($t['docThanks']).'</p><div class="footer">FavoraGo · favorago.ch <span class="page">'.$e($t['docPage']).' <span class="page-num"></span></span></div></body></html>';
}
function outputDocument(array $doc,string $lang):never {
 $engine=dirname(__DIR__,2).'/favorago-private/pdf-engine/dompdf/autoload.inc.php';if(!is_file($engine)||!extension_loaded('dom')||!extension_loaded('mbstring')||!extension_loaded('gd')||!extension_loaded('ctype')||!extension_loaded('iconv'))throw new RuntimeException('documentSetupRequired');require_once $engine;
 $options=new Dompdf\Options();$options->set('isRemoteEnabled',false);$options->set('isPhpEnabled',false);$options->set('isJavascriptEnabled',false);$options->set('chroot',dirname($engine));$pdf=new Dompdf\Dompdf($options);$pdf->setPaper('A4');$pdf->loadHtml(documentHtml($doc,$lang),'UTF-8');$pdf->render();
 $name='FavoraGo_'.(!empty($doc['tip'])?'TipReceipt':($doc['kind']==='invoice'?'Invoice':'PaymentReceipt')).'_'.preg_replace('/[^A-Za-z0-9_-]/','_',$doc['number']).'.pdf';
 header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');header('Content-Disposition: attachment; filename="'.$name.'"');echo $pdf->output();exit;
}
function handleDocumentRequest(array $user,array $request):never {global $cfg,$db;
 $kind=clean($request['kind']??'',16);$lang=clean($request['lang']??'de',2);if(!in_array($lang,['de','en','es','fr','it'],true))$lang='de';if(!in_array($kind,['receipt','invoice'],true))out(['error'=>'invalid'],400);
 throttle('documents:'.$user['id'],40,300);$id=clean($request['booking']??'',32);$cycle=clean($request['cycle']??'',100);$staff=allowStaff($user,'finance')||allowStaff($user,'bookings');$company=documentCompany();
 if($cycle){if($kind!=='invoice'||!preg_match('/^in_[A-Za-z0-9]+$/',$cycle))out(['error'=>'invalid'],400);$row=query('SELECT c.*,e.owner FROM recurring_cycles c JOIN recurring_enrollments e ON e.id=c.enrollment WHERE c.invoice=?',[$cycle])->fetch();if(!$row||($row['owner']!==$user['id']&&!$staff))out(['error'=>'forbidden'],403);$customer=query('SELECT name FROM users WHERE id=?',[$row['owner']])->fetch();$context=['company'=>$company,'customer'=>['name'=>$customer['name']??'','address'=>''],'booking'=>$cycle,'appointment'=>'','service'=>documentLabels($lang)['docPackage'],'package'=>true];outputDocument(loadOriginalDocument($cycle,$context,$row['owner']),$lang);}
 if(!preg_match('/^[a-f0-9]{32}$/',$id))out(['error'=>'invalid'],400);$b=query('SELECT * FROM bookings WHERE id=?',[$id])->fetch();if(!$b||!documentCanRead($b,$user,$staff))out(['error'=>'forbidden'],403);
 $payment=query('SELECT * FROM payments WHERE booking=?',[$id])->fetch()?:null;$f=financial($id);$context=documentBookingContext($b,$lang,$company);$test=str_contains($cfg['stripe_secret']??'','_test_');
 if($kind==='receipt')outputDocument(documentPaymentDetails(receiptDocument($b,$payment,$f,$context,$test),$payment,$f),$lang);
 if(!empty($f['local_invoice_document'])){$saved=$f['local_invoice_document'];$saved['refunded']=(int)($f['refunded']??0);outputDocument(documentPaymentDetails($saved,$payment,$f,$context),$lang);}
 $invoiceId=documentInvoiceId($b,$payment,$f);
 if($invoiceId){$context['package']=($payment['method']??'')==='package';$original=loadOriginalDocument($invoiceId,$context,$b['customer']);$original['refunded']=(int)($f['refunded']??0);outputDocument(documentPaymentDetails($original,$payment,$f),$lang);}
 // A package must retain one original invoice for its full cycle. Never invoice each visit again.
 // For legacy non-invoiced payments and cash, persist one immutable invoice snapshot.
 if(!in_array($payment['method']??'',['cash','gift'],true)&&json_decode($b['data'],true)['payment']!=='cash_paid'&&!empty($cfg['invoicing_enabled'])&&empty($payment['session_id']))throw new RuntimeException('documentInvoicePending');
 $doc=localInvoiceDocument($b,$payment,$f,$context,$test);
 $db->beginTransaction();$locked=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$id])->fetch();$currentPayment=query('SELECT * FROM payments WHERE booking=?',[$id])->fetch()?:null;$current=financial($id);
 if(empty($current['local_invoice_document'])){$doc=localInvoiceDocument($locked,$currentPayment,$current,$context,$test);$current['local_invoice_document']=$doc;saveFinancial($id,$current);}else $doc=$current['local_invoice_document'];
 $db->commit();$doc['refunded']=(int)($current['refunded']??0);outputDocument(documentPaymentDetails($doc,$currentPayment,$current),$lang);
}
