<?php
declare(strict_types=1);

// Only the submitting provider and a different owner administrator have access.
// Never place certificate data in profiles, the shared file store or the public checklist.
// Public operation names and SQL identifiers are selected exclusively from these lists.
const RECORD_ACTIONS_227 = [
 'recordSubmit'=>'submit','recordDownload'=>'download','recordReview'=>'review','recordRemove'=>'remove'
];
const PERMIT_ACTIONS_229 = [
 'permitSubmit'=>'submit','permitDownload'=>'download','permitReview'=>'review','permitRemove'=>'remove',
 'permitReuse'=>'reuse'
];
const AHV_ACTIONS_231 = [
 'ahvSubmit'=>'submit','ahvDownload'=>'download','ahvReview'=>'review','ahvRemove'=>'remove'
];

// Preserve the two legacy boolean selectors. Use a strict match to keep AHV separate from both.
function providerDocumentTable229(bool|string $kind):string {
 return match($kind){
  false=>'fg_provider_certificates',
  true=>'fg_provider_work_permits',
  'ahv'=>'fg_provider_ahv_proofs',
  default=>throw new RuntimeException('invalid')
 };
}

function providerDocumentReady229(bool|string $kind,bool $storageOnly=false):bool {
 static $ready=[];
 $table=providerDocumentTable229($kind);
 $key=$table.($storageOnly?':base':'');
 if(isset($ready[$key]))return $ready[$key];
 $fields=$kind===true&&!$storageOnly?'provider,'.permitFields230():'provider';
 try{query("SELECT $fields FROM $table LIMIT 0");return $ready[$key]=true;}
 catch(PDOException $e){
  if(in_array($e->getCode(),['42S02','42S22'],true)||($e->getCode()==='HY000'&&preg_match('/no such (table|column):/i',$e->getMessage())))
   return $ready[$key]=false;
  throw $e;
 }
}

function recordReady227():bool {return providerDocumentReady229(false);}
function permitReady229():bool {return providerDocumentReady229(true);}
function ahvReady231():bool {return providerDocumentReady229('ahv');}

// Timed uploads keep their declared end date even when the account-wide policy changes.
// Disabling a request never prevents access to previously stored personal data.
function documentRules233(?string $service=null):array {
 return function_exists('rules210')?rules210('documents',$service):[];
}
function documentMonths233(string $family,array $rules,array $input):int {
 $months=max(1,min(12,(int)($rules[$family.'_months']??12)));
 // Never extend retention beyond the notice the uploader actually saw.
 if(isset($input['retention']) && (string)$months!==$input['retention'])throw new RuntimeException('conflict');
 return $months;
}
// No migration: a retained original has an upload reference, an explicit
// retention notice and a NULL deadline. Previously purged files and reused
// identity verifications never have this combination.
const DOCUMENT_KEEP_234='v234-keep';
function uploadMonths234(string $family,array $rules,array $input):?int {
 if(($rules[$family.'_keep']??false)!==true)return documentMonths233($family,$rules,$input);
 // A legacy form (or an outdated tab) must not give permission by omission.
 if(($input['retention']??null)!=='keep')throw new RuntimeException('conflict');
 return null;
}
function lockDocumentRules234():void {
 // Publication and uploads agree on the order rules -> document. An in-flight
 // upload cannot insert an unscheduled file after the switch was turned off.
 $version=$GLOBALS['fg210']['version']??null;
 if($version===null)return; // A pre-V210 installation can only use timed storage.
 $live=query('SELECT version FROM fg_rules WHERE id=1 FOR UPDATE')->fetchColumn();
 if($live===false||(int)$live!==$version)throw new RuntimeException('conflict');
}
function keptOriginal234(?array $row):bool {
 return $row&&$row['expires_at']===null&&!empty($row['upload_id'])&&($row['consent_version']??null)===DOCUMENT_KEEP_234;
}
function keptOriginalSQL234(string $prefix=''):string {
 return "({$prefix}expires_at IS NULL AND {$prefix}upload_id IS NOT NULL AND COALESCE({$prefix}consent_version,'')='".DOCUMENT_KEEP_234."')";
}
function documentFile233(array $file,array $rules):string {
 $limit=max(1,min(5,(int)($rules['file_limit_mb']??5)))*1048576;
 if(($file['size']??0)>$limit)throw new RuntimeException('fileError');
 $bytes=recordUpload227($file);
 if(strlen($bytes)>$limit)throw new RuntimeException('fileError');
 return $bytes;
}
function recordExpiration227(int $uploaded,int $months=12):int {
 $local=(new DateTimeImmutable('@'.intdiv($uploaded,1000)))->setTimezone(new DateTimeZone('Europe/Zurich'));
 $target=$local->modify('first day of this month')->modify('+'.$months.' months');
 $due=$target->setDate((int)$target->format('Y'),(int)$target->format('m'),min((int)$local->format('j'),(int)$target->format('t')));
 return $due->getTimestamp()*1000+$uploaded%1000;
}

function recordState227(?array $row,int $now,bool $available=true):array {
 $retained=keptOriginal234($row);
 $present=$retained||($row&&$row['expires_at']!==null&&(int)$row['expires_at']>$now);
 $reviewed=$row&&$row['status']==='reviewed';
 $keep=$present||$reviewed;
 return [
  'status'=>!$available?'unavailable':($keep?$row['status']:'missing'),
  'revision'=>$keep?$row['revision']:'',
  'hasFile'=>$present,
  'uploadedAt'=>$present?(int)$row['uploaded_at']:null,
  'expiresAt'=>$present&&!$retained?(int)$row['expires_at']:null,
  'reviewedAt'=>$keep&&$row['reviewed_at']!==null?(int)$row['reviewed_at']:null,
  'reason'=>$present&&$row['status']==='resubmit'?$row['reason']:''
 ]+($retained?['keep'=>true]:[]);
}

// Derive expiry using calendar dates in Zurich, including DST transitions.
// A document remains valid until the end of its printed expiration date.
function permitWindow230(int $now):array {
 $day=(new DateTimeImmutable('@'.intdiv($now,1000)))->setTimezone(new DateTimeZone('Europe/Zurich'));
 $days=max(0,min(180,(int)(documentRules233()['permit_days']??30)));
 return [$day->format('Y-m-d'),$day->modify('+'.$days.' days')->format('Y-m-d')];
}

function permitFields230():string {
 return 'situation,proof_type,source,valid_until,identity_reference';
}

function permitClassification230(mixed $situation,mixed $proofType):void {
 $allowed=['swiss'=>['id','passport'],'c'=>['c'],'permit'=>['b','l','g','other'],'other'=>['exemption']];
 if(!is_string($situation)||!in_array($proofType,$allowed[$situation]??[],true))throw new RuntimeException('invalid');
}

function permitDate230(mixed $value,int $now,bool $allowIndefinite=false):?string {
 if($allowIndefinite&&$value===null)return null;
 if(!is_string($value)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m)
    ||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||$value<permitWindow230($now)[0])
  throw new RuntimeException('invalid');
 return $value;
}

function permitState229(?array $row,int $now,bool $available=true,bool $admin=false):array {
 $state=recordState227(null,$now,$available)+['situation'=>'','proofType'=>'','source'=>'','validUntil'=>null];
 if(!$available||!$row)return $state;
 $status=$row['status'];
 $retained=keptOriginal234($row)&&($row['source']??'upload')==='upload';
 $within=$retained||($row['expires_at']!==null&&(int)$row['expires_at']>$now);
 // Support V229 records without trusting past declarations or assigning a validity period to them.
 $legacyDeclaration=$status==='declared'||($status==='resubmit'&&$row['reason']==='proof'&&$row['expires_at']===null);
 if(!$within&&!$legacyDeclaration&&!in_array($status,['verified','reviewed'],true))return $state;
 $source=$row['source']??($legacyDeclaration?'':'upload');
 $until=$row['valid_until']??null;
 if($status==='verified'&&$until!==null){
  [$today,$soon]=permitWindow230($now);
  if($until<$today)$status='expired';
  elseif($until<=$soon)$status='expiring';
 }
 $state['status']=$status;
 $state['revision']=$row['revision'];
 $state['hasFile']=$within&&$source==='upload';
 $state['uploadedAt']=$within&&$row['uploaded_at']!==null?(int)$row['uploaded_at']:null;
 $state['expiresAt']=$state['hasFile']&&!$retained?(int)$row['expires_at']:null;
 if($retained)$state['keep']=true;
 $state['reviewedAt']=$row['reviewed_at']!==null?(int)$row['reviewed_at']:null;
 $state['reason']=in_array($status,['resubmit','rejected'],true)?$row['reason']:'';
 $state['situation']=$row['situation']??'';
 $state['proofType']=$row['proof_type']??'';
 $state['source']=$source;
 $state['validUntil']=$until;
 if($admin&&$status==='pending'&&$source==='identity')$state['identityReference']=$row['identity_reference'];
 return $state;
}

// The remote read must not hold MySQL row locks. Recheck the exact account, verification and
// revision inside the transaction, before replacing any existing file or acknowledging a review.
function permitIdentity230(string $owner,array $input):array {
 if(($input['confirmed']??null)!==true||array_diff(array_keys($input),['op','revision','confirmed','retention']))
  throw new RuntimeException('invalid');
 $profile=query('SELECT data FROM profiles WHERE id=?',[$owner])->fetchColumn();
 if(!$profile||empty(json_decode($profile,true)['provider']))throw new RuntimeException('forbidden');
 if(($input['revision']??null)!==permitMetadata229($owner)['revision'])throw new RuntimeException('conflict');
 if(!function_exists('resolveSwissIdentity230'))require_once __DIR__.'/swiss-identity230.php';
 $proof=resolveSwissIdentity230($owner);
 if(!in_array($proof['proofType']??null,['id','passport'],true)||!is_string($proof['reference']??null)
    ||!preg_match('/^vs_[a-zA-Z0-9_]{1,252}$/D',$proof['reference']))throw new RuntimeException('identityUnavailable');
 return $proof;
}

function permitLockIdentity230(string $owner,?string $reference):void {
 $identity=query('SELECT stripe_id,status FROM identity_checks WHERE id=? FOR UPDATE',[$owner])->fetch();
 if(!$identity||$identity['status']!=='verified'||$identity['stripe_id']!==$reference||!$reference)
  throw new RuntimeException('identityUnavailable');
}

function permitReview230(string $owner,string $actor,array $input,array $old,array $view,int $now):void {
 $identity=$view['source']==='identity';
 if($view['status']!=='pending'||(!$identity&&!$view['hasFile']))throw new RuntimeException('conflict');
 if(($input['confirmed']??null)!==true||(!$identity&&($_SESSION['permit_download229'][$owner]??null)!==$actor.':'.$view['revision']))
  throw new RuntimeException('forbidden');
 $status=$input['status']??'';
 $reason=$input['reason']??'';
 $situation=$view['situation'];
 $type=$view['proofType'];
 $until=null;
 if($situation!==''&&(($input['situation']??$situation)!==$situation||($input['proofType']??$type)!==$type))
  throw new RuntimeException('invalid');
 if($status==='verified'){
  if($reason!=='')throw new RuntimeException('invalid');
  // A V229 uploaded file can be classified on review without requesting a duplicate.
  if($situation===''){
   $situation=$input['situation']??null;
   $type=$input['proofType']??null;
  }
  permitClassification230($situation,$type);
  $until=permitDate230($input['validUntil']??null,$now,$situation==='other');
  if($identity){
   if($situation!=='swiss'||($view['validUntil']!==null&&$view['validUntil']!==$until))throw new RuntimeException('invalid');
   permitLockIdentity230($owner,$old['identity_reference']);
  }
 }elseif($status==='rejected'){
  if(!in_array($reason,['unreadable','incomplete','different','outdated','proof'],true))throw new RuntimeException('invalid');
 }else throw new RuntimeException('invalid');
 query('UPDATE fg_provider_work_permits SET revision=?,status=?,reason=?,reviewed_at=?,reviewer=?,situation=?,proof_type=?,valid_until=?,identity_reference=NULL WHERE provider=?',
    [uid(),$status,$reason,$now,$actor,$situation?:null,$type?:null,$until,$owner]);
}

function providerDocumentMetadata229(string $owner,bool|string $kind):array {
 $permit=$kind===true;
 $table=providerDocumentTable229($kind);
 $ready=providerDocumentReady229($kind);
 $fields='status,revision,reason,uploaded_at,expires_at,reviewed_at,upload_id,consent_version';
 if($permit)$fields.=',situation,proof_type,source,valid_until';
 $row=$ready?query("SELECT $fields FROM $table WHERE provider=?",[$owner])->fetch():null;
 return $permit?permitState229($row?:null,nowms(),$ready):recordState227($row?:null,nowms(),$ready);
}

function recordMetadata227(string $owner):array {return providerDocumentMetadata229($owner,false);}
function permitMetadata229(string $owner):array {return providerDocumentMetadata229($owner,true);}
function ahvMetadata231(string $owner):array {return providerDocumentMetadata229($owner,'ahv');}

function ahvForget231(string $provider):void {
 if(ahvReady231())query('DELETE FROM fg_provider_ahv_proofs WHERE provider=?',[$provider]);
}

function recordForget227(string $provider):void {
 if(recordReady227())query('DELETE FROM fg_provider_certificates WHERE provider=?',[$provider]);
}

function permitForget229(string $provider):void {
 // Withdrawal on account closure must work even during an upgrade from V229.
 if(providerDocumentReady229(true,true))query('DELETE FROM fg_provider_work_permits WHERE provider=?',[$provider]);
}

function providerDocumentPurge229(int $now,bool|string $kind):void {
 if(!providerDocumentReady229($kind,true))return;
 $table=providerDocumentTable229($kind);
 $retain=$kind===true?"('reviewed','verified')":"('reviewed')";
 query("DELETE FROM $table WHERE expires_at IS NOT NULL AND expires_at<=? AND status NOT IN $retain",[$now]);
 query("UPDATE $table SET payload=NULL,upload_id=NULL,uploaded_at=NULL,expires_at=NULL,consent_version=NULL,reviewer=NULL,reason='' WHERE expires_at IS NOT NULL AND expires_at<=? AND status IN $retain",[$now]);
}

function recordPurge227(int $now):void {providerDocumentPurge229($now,false);}
function permitPurge229(int $now):void {providerDocumentPurge229($now,true);}
function ahvPurge231(int $now):void {providerDocumentPurge229($now,'ahv');}

function ahvOperation231(array $user,array $input,array $files):array {
 return providerDocumentOperation229($user,$input,$files,'ahv');
}

function recordOperation227(array $user,array $input,array $files):array {
 return providerDocumentOperation229($user,$input,$files,false);
}

function permitOperation229(array $user,array $input,array $files):array {
 return providerDocumentOperation229($user,$input,$files,true);
}

// Lock in the same order as account deletion and provider deactivation.
// Read payload only for download. No file names, content or findings in audit data.
function providerDocumentOperation229(array $user,array $input,array $files,bool|string $kind):array {
 global $db,$configPath;
 $op=$input['op']??'';
 $permit=$kind===true;
 [$actions,$field,$sessionKey,$keyFile,$consent]=match($kind){
  false=>[RECORD_ACTIONS_227,'recordCheck','certificate_download227','record-certificate.key','v227'],
  true=>[PERMIT_ACTIONS_229,'workPermit','permit_download229','work-permit.key','v230'],
  'ahv'=>[AHV_ACTIONS_231,'ahvProof','ahv_download231','ahv-proof.key','v231'],
  default=>throw new RuntimeException('invalid')
 };
 if(!is_string($op)||!isset($actions[$op]))throw new RuntimeException('invalid');
 $action=$actions[$op];
 $table=providerDocumentTable229($kind);
 $actor=$user['id'];
 $admin=array_key_exists('owner',$input);
 $owner=$admin?$input['owner']:$actor;
 if(!is_string($owner)||!preg_match('/^[a-f0-9]{32}$/D',$owner))throw new RuntimeException('invalid');
 if($admin&&($actor===$owner||!ownerAdmin($user)||!in_array($action,['review','download'],true)))throw new RuntimeException('forbidden');
 if(!$admin&&$action==='review')throw new RuntimeException('forbidden');
 if(!providerDocumentReady229($kind))throw new RuntimeException('unavailable');
 if($action!=='submit'&&$files)throw new RuntimeException('invalid');
 $family=$permit?'permit':($kind==='ahv'?'ahv':'record');
 $rules=documentRules233();
 if(in_array($action,['submit','reuse'],true)){
  if(($rules[$family.'_enabled']??true)!==true||($action==='reuse'&&($rules['permit_reuse']??true)!==true))
   throw new RuntimeException('conflict');
  $months=$action==='reuse'?documentMonths233($family,$rules,$input):uploadMonths234($family,$rules,$input);
 }
 $identity=$action==='reuse'?permitIdentity230($owner,$input):null;
 $db->beginTransaction();
 try{
  $profile=query('SELECT data FROM profiles WHERE id=? FOR UPDATE',[$owner])->fetchColumn();
  if(!$profile||empty(json_decode($profile,true)['provider']))throw new RuntimeException('forbidden');
  if($action==='submit'||$action==='reuse')lockDocumentRules234();
  $fields='revision,upload_id,status,reason,uploaded_at,expires_at,reviewed_at,consent_version';
  if($permit)$fields.=','.permitFields230();
  if($action==='download')$fields.=',payload';
  $old=query("SELECT $fields FROM $table WHERE provider=? FOR UPDATE",[$owner])->fetch()?:null;
  $now=nowms();
  $view=$permit?permitState229($old,$now):recordState227($old,$now);
  if(($input['revision']??null)!==$view['revision'])throw new RuntimeException('conflict');
  if(!in_array($action,['submit','reuse'],true)&&$view['status']==='missing')throw new RuntimeException('conflict');
  $result=[];
  switch($action){
   case 'reuse':
    permitLockIdentity230($owner,$identity['reference']);
    $until=$identity['validUntil']??null;
    if($until!==null)permitDate230($until,$now);
    if($old)permitForget229($owner);
    query("INSERT INTO fg_provider_work_permits(provider,revision,status,consent_version,uploaded_at,expires_at,situation,proof_type,source,valid_until,identity_reference)
      VALUES(?,?,'pending','v230',?,?,'swiss',?,'identity',?,?)",
      [$owner,uid(),$now,recordExpiration227($now,$months),$identity['proofType'],$until,$identity['reference']]);
    break;
   case 'submit':
    if(($input['consent']??null)!=='1')throw new RuntimeException('invalid');
    if($permit)permitClassification230($input['situation']??null,$input['proofType']??null);
    if(count($files)!==1||!isset($files['file'])||!is_array($files['file']))throw new RuntimeException('fileError');
    $bytes=documentFile233($files['file'],$rules);
    $keyPath=dirname($configPath).'/'.$keyFile;
    if(!is_file($keyPath)&&query("SELECT provider FROM $table WHERE payload IS NOT NULL LIMIT 1")->fetchColumn()!==false)
     throw new RuntimeException('unavailable');
    $upload=uid();
    $cipher=recordEncrypt227($bytes,$owner,$upload,$kind);
    unset($bytes);
    // Each replacement resets the review and replaces the only stored copy atomically.
    if($old)query("DELETE FROM $table WHERE provider=?",[$owner]);
    $deadline=$months===null?null:recordExpiration227($now,$months);
    $args=[$owner,uid(),$upload,$months===null?DOCUMENT_KEEP_234:$consent,$now,$deadline,$cipher];
    $columns=$values='';
    if($permit){
     $columns=',situation,proof_type,source';
     $values=",?,?,'upload'";
     array_push($args,$input['situation'],$input['proofType']);
    }
    query("INSERT INTO $table(provider,revision,upload_id,status,consent_version,uploaded_at,expires_at,payload$columns)
      VALUES(?,?,?,'pending',?,?,?,?$values)",$args);
    break;
   case 'download':
    if(!$view['hasFile']||empty($old['payload']))throw new RuntimeException('conflict');
    $bytes=recordDecrypt227($old['payload'],$owner,$old['upload_id'],$kind);
    $result=['bytes'=>$bytes,'mime'=>recordMime227($bytes)];
    break;
   case 'review':
    if($permit){
     permitReview230($owner,$actor,$input,$old,$view,$now);
     break;
    }
    if(!$view['hasFile']||$view['status']!=='pending')throw new RuntimeException('conflict');
    if(($input['confirmed']??null)!==true||($_SESSION[$sessionKey][$owner]??null)!==$actor.':'.$view['revision'])
     throw new RuntimeException('forbidden');
    $status=$input['status']??'';
    $reason=$input['reason']??'';
    if(!in_array($status,['reviewed','resubmit'],true))throw new RuntimeException('invalid');
    if($status==='resubmit'&&!in_array($reason,['unreadable','incomplete','different','outdated'],true))throw new RuntimeException('invalid');
    query("UPDATE $table SET revision=?,status=?,reason=?,reviewed_at=?,reviewer=? WHERE provider=?",
       [uid(),$status,$status==='resubmit'?$reason:'',$now,$actor,$owner]);
    break;
   case 'remove':
    query("DELETE FROM $table WHERE provider=?",[$owner]);
    break;
  }
  featureAudit($actor,$op,$owner);
  if(!$result)$result=['ok'=>true,$field=>providerDocumentMetadata229($owner,$kind)];
  $db->commit();
  if($admin&&$action==='download'&&$view['status']==='pending'){
   $_SESSION[$sessionKey][$owner]=$actor.':'.$view['revision'];
   $_SESSION[$sessionKey]=array_slice($_SESSION[$sessionKey],-32,null,true);
  }else unset($_SESSION[$sessionKey][$owner]);
  return $result;
 }catch(Throwable $e){
  if($db->inTransaction())$db->rollBack();
  throw $e;
 }
}

function recordReply227(array $result):never {
 if(!isset($result['bytes']))out($result);
 $extension=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'][$result['mime']];
 header('Cache-Control: private, no-store, max-age=0');
 header('X-Content-Type-Options: nosniff');
 header("Content-Security-Policy: default-src 'none'; sandbox");
 header('Content-Disposition: attachment; filename="FavoraGo-document.'.$extension.'"');
 header('Content-Type: '.$result['mime']);
 header('Content-Length: '.strlen($result['bytes']));
 echo $result['bytes'];exit;
}
