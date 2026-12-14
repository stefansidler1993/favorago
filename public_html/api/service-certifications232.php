<?php
declare(strict_types=1);

require_once __DIR__.'/provider-record227.php';

// Private service-specific evidence is independent from the public provider profile.
// Only the document owner and an owner administrator may access the active originals.
const CERT_KINDS_232=['specialty','safety','other'];
const CERT_ACTIONS_232=['certSubmit'=>'submit','certDownload'=>'download','certReview'=>'review','certRemove'=>'remove'];
const CERT_META_232='provider,service,kind,revision,status,reason,uploaded_at,expires_at,reviewed_at,upload_id,consent_version';

function certReady232(bool $storageOnly=false):bool {
 static $ready=[];
 $key=(int)$storageOnly;
 if(isset($ready[$key]))return $ready[$key];
 $fields=$storageOnly?'provider':CERT_META_232.',reviewer,payload';
 try{
  query("SELECT $fields FROM fg_service_certifications LIMIT 0");
  return $ready[$key]=true;
 }catch(PDOException $e){
  if(in_array($e->getCode(),['42S02','42S22'],true)||($e->getCode()==='HY000'&&preg_match('/no such (table|column):/i',$e->getMessage())))
   return $ready[$key]=false;
  throw $e;
 }
}

function certServiceKey232(mixed $service):bool {
 return is_string($service)&&preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D',$service)===1;
}

function certSelected232(array $profile,string $service):bool {
 global $cfg;
 return !empty($profile['provider'])&&is_array($profile['services']??null)
   &&in_array($service,$profile['services'],true)&&array_key_exists($service,$cfg['rates']??[]);
}

// When displaying an admin page, fetch all metadata for that page in one query.
// A deselected document remains manageable by its owner, hidden from reviewers.
function certLists232(array $owners,int $now,?array $profiles=null):array {
 $available=certReady232();
 $result=array_fill_keys($owners,['available'=>$available,'items'=>[]]);
 if(!$available||!$owners)return $result;
 $marks=implode(',',array_fill(0,count($owners),'?'));
 $rows=query('SELECT '.CERT_META_232." FROM fg_service_certifications WHERE provider IN ($marks) ORDER BY provider, service, kind",$owners);
 while($row=$rows->fetch()){
  $owner=$row['provider'];
  if(!isset($result[$owner])||!certServiceKey232($row['service'])||!in_array($row['kind'],CERT_KINDS_232,true))continue;
  if($profiles!==null&&!certSelected232($profiles[$owner]??[],$row['service']))continue;
  $state=recordState227($row,$now);
  if($state['status']!=='missing')$result[$owner]['items'][]=['service'=>$row['service'],'kind'=>$row['kind']]+$state;
 }
 return $result;
}

function certMetadata232(string $owner,?array $profile=null):array {
 return certLists232([$owner],nowms(),$profile===null?null:[$owner=>$profile])[$owner];
}

// Match the first certification before counting and pagination, so a provider with
// multiple matching files appears once. Match only services still offered.
function certFilter232(string $filter,int $now):array {
 global $cfg;
 $state=match($filter){
  'certPending'=>'pending','certReviewed'=>'reviewed','certResubmit'=>'resubmit',
  default=>throw new RuntimeException('invalid')
 };
 $services=array_values(array_filter(array_keys($cfg['rates']??[]),'certServiceKey232'));
 if(!$services)return ['1=0',[]];
 $marks=implode(',',array_fill(0,count($services),'?'));
 $args=[...$services,$state];
 $expiry='';
 if($state!=='reviewed'){
  $expiry=' AND (cert.expires_at>? OR '.keptOriginalSQL234('cert.').')';
  $args[]=$now;
 }
 return ["(SELECT 1 FROM fg_service_certifications cert
    WHERE cert.provider=CAST(u.id AS BINARY) AND cert.service IN ($marks)
    AND JSON_CONTAINS(p.data,JSON_QUOTE(cert.service),'$.services')=1
    AND cert.status=?$expiry LIMIT 1)=1",$args];
}

function certForget232(string $provider):void {
 if(certReady232(true))query('DELETE FROM fg_service_certifications WHERE provider=?',[$provider]);
}

function certPurge232(int $now):void {
 if(!certReady232())return;
 query("DELETE FROM fg_service_certifications WHERE expires_at IS NOT NULL AND expires_at<=? AND status<>'reviewed'",[$now]);
 query("UPDATE fg_service_certifications SET payload=NULL,upload_id=NULL,uploaded_at=NULL,expires_at=NULL,
   consent_version=NULL,reviewer=NULL,reason='' WHERE expires_at IS NOT NULL AND expires_at<=? AND status='reviewed'",[$now]);
}

function certOperation232(array $user,array $input,array $files):array {
 global $db,$configPath;
 $op=$input['op']??null;
 $service=$input['service']??null;
 $kind=$input['kind']??null;
 if(!is_string($op)||!isset(CERT_ACTIONS_232[$op])||!certServiceKey232($service)||!in_array($kind,CERT_KINDS_232,true))
  throw new RuntimeException('invalid');
 $action=CERT_ACTIONS_232[$op];
 $actor=$user['id'];
 $admin=array_key_exists('owner',$input);
 $owner=$admin?$input['owner']:$actor;
 if(!is_string($owner)||!preg_match('/^[a-f0-9]{32}$/D',$owner))throw new RuntimeException('invalid');
 if($admin&&($actor===$owner||!ownerAdmin($user)||!in_array($action,['download','review'],true)))throw new RuntimeException('forbidden');
 if(!$admin&&$action==='review')throw new RuntimeException('forbidden');
 if($action!=='submit'&&$files)throw new RuntimeException('invalid');
 if(!certReady232())throw new RuntimeException('unavailable');
 $slot=[$owner,$service,$kind];
 $receipt=implode(':',$slot);
 $where='provider=? AND service=? AND kind=?';
 $db->beginTransaction();
 try{
  // Lock the profile first, just like deactivation and account closure.
  $raw=query('SELECT data FROM profiles WHERE id=? FOR UPDATE',[$owner])->fetchColumn();
  $profile=$raw?json_decode($raw,true):null;
  if(empty($profile['provider'])||(($admin||$action==='submit')&&!certSelected232($profile,$service)))
   throw new RuntimeException('forbidden');
  if($action==='submit')lockDocumentRules234();
  $fields=CERT_META_232.($action==='download'?',payload':'');
  $old=query("SELECT $fields FROM fg_service_certifications WHERE $where FOR UPDATE",$slot)->fetch()?:null;
  $now=nowms();
  $view=recordState227($old,$now);
  if(($input['revision']??null)!==$view['revision']||($action!=='submit'&&$view['status']==='missing'))
   throw new RuntimeException('conflict');
  $result=[];
  switch($action){
   case 'submit':
    if(($input['consent']??null)!=='1')throw new RuntimeException('invalid');
    if(count($files)!==1||!is_array($files['file']??null))throw new RuntimeException('fileError');
    $rules=documentRules233($service);
    if(($rules['cert_enabled']??true)!==true||($rules['cert_'.$kind]??true)!==true)throw new RuntimeException('conflict');
    $months=uploadMonths234('cert',$rules,$input);
    $deadline=$months===null?null:recordExpiration227($now,$months);
    $bytes=documentFile233($files['file'],$rules);
    // Do not create a new key if an existing encrypted original still needs the old one.
    if(!is_file(dirname($configPath).'/service-certifications.key')
       &&query('SELECT provider FROM fg_service_certifications WHERE payload IS NOT NULL LIMIT 1')->fetchColumn()!==false)
     throw new RuntimeException('unavailable');
    $upload=uid();
    $cipher=recordEncrypt227($bytes,$owner,$upload,'cert',$service,$kind);
    unset($bytes);
    if($old)query("DELETE FROM fg_service_certifications WHERE $where",$slot);
    query("INSERT INTO fg_service_certifications(provider,service,kind,revision,upload_id,status,consent_version,uploaded_at,expires_at,payload)
      VALUES(?,?,?,?,?,'pending',?,?,?,?)",[...$slot,uid(),$upload,$months===null?DOCUMENT_KEEP_234:'v232',$now,$deadline,$cipher]);
    break;
   case 'download':
    if(!$view['hasFile']||empty($old['payload']))throw new RuntimeException('conflict');
    $bytes=recordDecrypt227($old['payload'],$owner,$old['upload_id'],'cert',$service,$kind);
    $result=['bytes'=>$bytes,'mime'=>recordMime227($bytes)];
    break;
   case 'review':
    if(!$view['hasFile']||$view['status']!=='pending')throw new RuntimeException('conflict');
    if(($input['confirmed']??null)!==true||($_SESSION['cert_download232'][$receipt]??null)!==$actor.':'.$view['revision'])
     throw new RuntimeException('forbidden');
    $status=$input['status']??'';
    $reason=$input['reason']??'';
    if(!in_array($status,['reviewed','resubmit'],true)||($status==='reviewed'&&$reason!=='')
       ||($status==='resubmit'&&!in_array($reason,['unreadable','incomplete','different','outdated'],true)))
     throw new RuntimeException('invalid');
    query("UPDATE fg_service_certifications SET revision=?,status=?,reason=?,reviewed_at=?,reviewer=? WHERE $where",
      [uid(),$status,$reason,$now,$actor,...$slot]);
    break;
   case 'remove':
    query("DELETE FROM fg_service_certifications WHERE $where",$slot);
    break;
  }
  featureAudit($actor,$op,$owner);
  if(!$result)$result=['ok'=>true,'serviceProofs'=>certMetadata232($owner,$admin?$profile:null)];
  $db->commit();
  if($admin&&$action==='download'&&$view['status']==='pending'){
   $_SESSION['cert_download232'][$receipt]=$actor.':'.$view['revision'];
   $_SESSION['cert_download232']=array_slice($_SESSION['cert_download232'],-64,null,true);
  }else unset($_SESSION['cert_download232'][$receipt]);
  return $result;
 }catch(Throwable $e){
  if($db->inTransaction())$db->rollBack();
  throw $e;
 }
}
