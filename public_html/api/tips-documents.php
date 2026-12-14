<?php
require_once __DIR__.'/documents-core.php';

function tipDocumentLanguage(mixed $lang):string {return in_array($lang,['de','en','es','fr','it'],true)?$lang:'de';}
function tipReceiptDocument(string $booking,array $user,string $lang):array {global $cfg;
 $b=tipBooking($booking,$user);
 if(!tipsReady())throw new RuntimeException('documentUnavailable');
 $tip=query('SELECT * FROM booking_tips WHERE booking=?',[$booking])->fetch();
 if(!$tip)throw new RuntimeException('documentUnavailable');
 if($tip['customer']!==$user['id'])throw new RuntimeException('forbidden');
 if(!in_array($tip['status'],['paid','refunded','disputed'],true))throw new RuntimeException('documentPaymentPending');
 $data=json_decode($tip['data'],true)?:[];$amount=(int)$tip['amount'];$refund=(int)($data['refunded']??0);
 if($amount<=0||$refund<0||$refund>$amount||($tip['status']==='refunded'&&$refund!==$amount))throw new RuntimeException('documentUnavailable');
 // A tip receipt describes the tip only, never the price or hours of the service.
 // Keep the recipient of the original tip if a booking was subsequently reassigned.
 $b['provider']=$tip['provider'];$context=documentBookingContext($b,$lang,documentCompany());
 $context=array_intersect_key($context,array_flip(['company','customer','booking','appointment','service','provider_name']));
 $status=$tip['status'];if($status!=='disputed'&&$refund>0)$status=$refund===$amount?'refunded':'partially_refunded';
 return $context+['kind'=>'receipt','tip'=>true,'number'=>'FG-TIP-'.$tip['id'],'issued'=>time(),'currency'=>'chf','total'=>$amount,'paid'=>$amount,'refunded'=>$refund,'remaining'=>0,'status'=>$status,'test'=>isset($data['livemode'])?!$data['livemode']:str_contains($cfg['stripe_secret']??'','_test_'),'lines'=>[['description'=>documentLabels($lang)['docTipDescription'].' · '.$context['service'],'quantity'=>1,'amount'=>$amount]]];
}
function tipReceiptPreview(array $doc,string $lang):string {
 // Preview and PDF use one escaped server-side template. Screen-only rules let
 // the same document fit a narrow service dialog without shrinking its text.
 $html=documentHtml($doc,$lang);
 $screen='@media screen{html{background:#fff}body{margin:0;padding:24px;font-family:Arial,sans-serif;font-size:12px;overflow-wrap:anywhere}h2{font-size:11px}.field span,.field b,.field-ref b{font-size:11px}.footer{position:static!important;margin-top:24px}.page{display:none}.note{white-space:pre-line}.num{white-space:nowrap}.items th{white-space:nowrap;overflow-wrap:normal}.items .qty{width:auto;white-space:nowrap}}@media screen and (max-width:560px){body{padding:16px}h1{font-size:22px}.top,.top tbody,.top tr,.top td,.parties,.parties tbody,.parties tr,.parties td,.detail-grid,.detail-grid>tbody,.detail-grid>tbody>tr,.detail-grid>tbody>tr>td,.bottom-grid,.bottom-grid>tbody,.bottom-grid>tbody>tr,.bottom-grid>tbody>tr>td{display:block;box-sizing:border-box;width:100%!important}.top td:first-child{border:0;padding-bottom:8px}.top .right{text-align:left}.parties td+td{border-top:1px solid #dce6ed}.detail-grid>tbody>tr>td+td{padding:12px 0 0;border:0}.bottom-grid>tbody>tr{display:flex;flex-direction:column-reverse}.bottom-grid>tbody>tr>td{padding:12px 0}.items th,.items td{padding:10px 4px}.items th{font-size:10px}.logo{width:135px}.number{overflow-wrap:anywhere}}';
 $html=str_replace('</style>',$screen.'</style>',$html);
 return str_replace('<head>','<head><meta name="viewport" content="width=device-width, initial-scale=1"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data:; base-uri \'none\'; form-action \'none\'">',$html);
}
