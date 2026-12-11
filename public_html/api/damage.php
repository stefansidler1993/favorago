<?php
require __DIR__.'/bootstrap.php';require_once __DIR__.'/damage-core.php';
startSession();$u=user();if(!$u)out(['error'=>'signIn'],401);
function damageFail(string $key,int $code=400):never{global $db;if($db->inTransaction())$db->rollBack();out(['error'=>$key],$code);}
try{
 if($_SERVER['REQUEST_METHOD']==='GET'){
  $admin=($_GET['admin']??'')==='1';if($admin&&!allowStaff($u,'tickets'))damageFail('forbidden',403);
  $page=max(1,min(10000,(int)($_GET['page']??1)));$offset=($page-1)*25;
  $where="JSON_UNQUOTE(JSON_EXTRACT(t.data,'$.kind'))='damage'";$args=[];
  if(!$admin){$where.=' AND t.owner=?';$args[]=$u['id'];}
  $total=(int)query("SELECT COUNT(*) FROM tickets t WHERE $where",$args)->fetchColumn();
  $rows=array_map('unpackRow',query("SELECT t.*,u.name FROM tickets t JOIN users u ON u.id=t.owner WHERE $where ORDER BY t.created DESC LIMIT 25 OFFSET $offset",$args)->fetchAll());
  $bookings=$admin?[]:query('SELECT id,service,date FROM bookings WHERE customer=? OR provider=? ORDER BY created DESC',[$u['id'],$u['id']])->fetchAll();
  out(['rows'=>$rows,'bookings'=>$bookings,'total'=>$total,'page'=>$page]);
 }
 if($_SERVER['REQUEST_METHOD']!=='POST')damageFail('invalid',405);mutationGuard();
 $b=json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);if(!is_array($b))damageFail('damageInvalid');
 if(($b['op']??'')==='create'){
  $fields=damageFields($b,(new DateTimeImmutable('now',new DateTimeZone('Europe/Zurich')))->format('Y-m-d'));
  $id=$b['requestKey']??'';if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))damageFail('damageInvalid');
  $booking=clean($b['booking']??'',32);$fingerprint=hash('sha256',json_encode([$booking,$fields]));throttle('damage:'.$u['id'],10,3600);$db->beginTransaction();
  query('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']])->fetch();
  $previous=query('SELECT owner,data FROM tickets WHERE id=?',[$id])->fetch();
  if($previous){$prior=json_decode($previous['data'],true);if($previous['owner']!==$u['id']||($prior['kind']??'')!=='damage'||($prior['request_fingerprint']??'')!==$fingerprint)damageFail('conflict',409);$db->commit();out(['ok'=>true,'id'=>$id]);}
  $row=query('SELECT * FROM bookings WHERE id=? FOR UPDATE',[$booking])->fetch();if(!$row||!damageBookingAllowed($u,$row))damageFail('forbidden',403);
  foreach($fields['photos'] as $photo){$file=query('SELECT owner,mime FROM files WHERE id=?',[$photo])->fetch();if(!$file||$file['owner']!==$u['id']||!in_array($file['mime'],['image/jpeg','image/png','image/webp'],true))damageFail('forbidden',403);}
  $fields+=['request_fingerprint'=>$fingerprint,'kind'=>'damage','booking'=>$booking,'service'=>$row['service'],'status'=>'open','stage'=>'received','revision'=>1,'replies'=>[]];
  query('INSERT INTO tickets VALUES(?,?,?,?)',[$id,$u['id'],json_encode($fields),nowms()]);
  // Follow the existing incident policy; never automatically release a hold on closure.
  if(in_array($row['status'],['active','completion'],true)){$d=json_decode($row['data'],true);$d['completion_hold']=true;query('UPDATE bookings SET data=?,version=version+1 WHERE id=?',[json_encode($d),$booking]);}
  $db->commit();out(['ok'=>true,'id'=>$id]);
 }
 if(($b['op']??'')==='reply'){
  $text=clean($b['reply']??'',4000);if(!$text)damageFail('damageInvalid');$db->beginTransaction();$id=clean($b['id']??'',32);
  $row=query('SELECT * FROM tickets WHERE id=? FOR UPDATE',[$id])->fetch();if(!$row||$row['owner']!==$u['id'])damageFail('forbidden',403);
  $d=json_decode($row['data'],true);if(($d['kind']??'')!=='damage')damageFail('forbidden',403);if($d['status']==='resolved'||($d['revision']??1)!==($b['revision']??0))damageFail('conflict',409);
  $d['replies'][]=['text'=>$text,'created'=>nowms(),'author'=>$u['name']];$d['revision']=($d['revision']??1)+1;
  query('UPDATE tickets SET data=? WHERE id=?',[json_encode($d),$id]);$db->commit();out(['ok'=>true]);
 }
 if(($b['op']??'')==='update'){
  if(!allowStaff($u,'tickets'))damageFail('forbidden',403);
  $stage=$b['stage']??'';if(!in_array($stage,['received','review','info','submitted','resolved'],true))damageFail('damageInvalid');
  $reply=clean($b['reply']??'',4000);$reference=clean($b['reference']??'',100);if(!$reply||($stage==='submitted'&&!$reference))damageFail('damageInvalid');
  $db->beginTransaction();$id=clean($b['id']??'',32);$row=query('SELECT * FROM tickets WHERE id=? FOR UPDATE',[$id])->fetch();if(!$row)damageFail('notFound',404);
  $d=json_decode($row['data'],true);if(($d['kind']??'')!=='damage')damageFail('forbidden',403);if(($d['revision']??1)!==($b['revision']??0))damageFail('conflict',409);
  $d['stage']=$stage;$d['status']=$stage==='resolved'?'resolved':'open';$d['insurer_reference']=$reference;$d['revision']=($d['revision']??1)+1;
  $d['replies'][]=['text'=>$reply,'created'=>nowms(),'author'=>$u['name'],'stage'=>$stage];
  query('UPDATE tickets SET data=? WHERE id=?',[json_encode($d),$id]);featureAudit($u['id'],'damageUpdate',$id,['stage'=>$stage]);notice($row['owner'],'','supportReply');$db->commit();out(['ok'=>true]);
 }
 damageFail('invalid');
}catch(InvalidArgumentException $e){damageFail('damageInvalid');}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo damage report: '.$e->getMessage());out(['error'=>'serverError'],500);}
