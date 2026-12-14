<?php
require __DIR__.'/bootstrap.php';
require_once __DIR__.'/finance-core.php';
require_once __DIR__.'/tips-core.php';
require_once __DIR__.'/tips-errors.php';
require_once __DIR__.'/tips-detail.php';
require_once __DIR__.'/tips-documents.php';
startSession();$u=user();if(!$u)out(['error'=>'signIn'],401);
try{
 if($_SERVER['REQUEST_METHOD']==='GET'){
  if(($_GET['document']??'')==='receipt'){$lang=tipDocumentLanguage($_GET['lang']??'de');$doc=tipReceiptDocument(clean($_GET['booking']??'',32),$u,$lang);header('Cache-Control: private, no-store');out(['html'=>tipReceiptPreview($doc,$lang)]);}
  if(!empty($_GET['booking']))out(tipBookingDetail(clean($_GET['booking'],32),$u,clean($_GET['view']??'customer',20)));
  if(!tipsReady())out(['ready'=>false]);
  $admin=($_GET['mode']??'')==='admin';if($admin&&!allowStaff($u,'finance'))throw new RuntimeException('forbidden');
  $page=max(1,min(100000,(int)($_GET['page']??1)));$offset=($page-1)*50;$where=$admin?'1=1':'t.provider=?';$args=$admin?[]:[$u['id']];
  $rows=query("SELECT t.*,u.name provider_name,b.service,b.date FROM booking_tips t JOIN bookings b ON b.id=CAST(t.booking AS BINARY) JOIN users u ON u.id=CAST(t.provider AS BINARY) WHERE $where ORDER BY t.created DESC LIMIT 50 OFFSET $offset",$args)->fetchAll();
  $totals=query("SELECT COALESCE(SUM(CASE WHEN t.status='paid' AND t.payout_status='pending' THEN t.amount ELSE 0 END),0) pending,COALESCE(SUM(CASE WHEN t.status='paid' AND t.payout_status='paid' THEN t.amount ELSE 0 END),0) paid,COUNT(*) total FROM booking_tips t WHERE $where",$args)->fetch();
  out(['ready'=>true,'rows'=>array_map(function($t)use($admin){$public=tipPublic($t);unset($public['receipt'],$public['method']);return $public+['provider'=>$t['provider_name'],'service'=>$t['service'],'date'=>$t['date'],'reference'=>$admin?($t['payout_reference']??''):''];},$rows),'totals'=>array_map('intval',$totals),'page'=>$page]);
 }
 if($_SERVER['REQUEST_METHOD']!=='POST')out(['error'=>'invalid'],405);
 mutationGuard();if(!tipsReady())throw new RuntimeException('tipUnavailable');$body=json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);throttle('tips:'.$u['id'],40,300);
 if(($body['op']??'')==='receipt'){$lang=tipDocumentLanguage($body['lang']??'de');outputDocument(tipReceiptDocument(clean($body['booking']??'',32),$u,$lang),$lang);}
 if(($body['op']??'')==='start')out(startTip($u,$body));
 if(($body['op']??'')==='settle'){settleTip($u,$body);out(['ok'=>true]);}
 $booking=clean($body['booking']??'',32);tipBooking($booking,$u);
 if(($body['op']??'')==='cancel'){cancelTip($u,$booking);out(['ok'=>true]);}
 $t=query('SELECT * FROM booking_tips WHERE booking=?',[$booking])->fetch();if(!$t)throw new RuntimeException('invalid');
 if(($body['op']??'')==='status')out(['tip'=>tipPublic(syncTip($t['id']))]);
 if(($body['op']??'')==='resume'&&($body['confirmed']??false)===true)out(resumeTip($t,$u));
 throw new RuntimeException('invalid');
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();$documentRequest=($_GET['document']??'')==='receipt'||($body['op']??'')==='receipt';$failure=$documentRequest&&in_array($e->getMessage(),['documentUnavailable','documentPaymentPending','documentSetupRequired'],true)?['status'=>409,'body'=>['error'=>$e->getMessage()]]:tipFailure($e,$_SERVER['REQUEST_METHOD']==='GET');logTipFailure($e,$failure);out($failure['body'],$failure['status']);}
