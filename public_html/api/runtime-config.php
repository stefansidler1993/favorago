<?php
// Match browser trim() at the edges only. Keep one intact SID or reject the input.
function trimTwilioSid(string $value):?string {
 $space='\p{Z}\x09-\x0D\x{FEFF}';
 return preg_match("/\A[$space]*+([^$space]*+)[$space]*+\z/u",$value,$parts) ? $parts[1] : null;
}
// Only these operational options may override the private installation configuration.
function runtimeFields():array {
 $fields=[];
 foreach(['payments'=>['payments_enabled','twint_enabled','invoicing_enabled','tax_enabled','identity_enabled','billing_enabled','terminal_enabled'],'partners'=>['require_provider_approval','connect_enabled','connect_responsibilities_accepted'],'referrals'=>['referrals_enabled']] as $group=>$keys)foreach($keys as $key)$fields[$key]=['group'=>$group,'type'=>'bool','default'=>in_array($key,['require_provider_approval','referrals_enabled'],true)];
 foreach(['payments'=>['stripe_publishable_key','stripe_api_version'],'sms'=>['twilio_sid','twilio_verify_service'],'email'=>['smtp_host','smtp_user','smtp_from'],'push'=>['vapid_subject','vapid_public_key']] as $group=>$keys)foreach($keys as $key)$fields[$key]=['group'=>$group,'type'=>'text','default'=>$key==='stripe_api_version'?'2026-11-18.endive':''];
 foreach(['payments'=>['stripe_secret','stripe_webhook_secret','stripe_connect_webhook_secret'],'sms'=>['twilio_token'],'email'=>['smtp_password'],'push'=>['vapid_private_key']] as $group=>$keys)foreach($keys as $key)$fields[$key]=['group'=>$group,'type'=>'secret','default'=>''];
 $fields['sms_daily_limit']=['group'=>'sms','type'=>'int','min'=>1,'max'=>100000,'default'=>100];
 $fields['smtp_port']=['group'=>'email','type'=>'int','min'=>1,'max'=>65535,'default'=>587];
 $fields['document_company']=['group'=>'business','type'=>'company','default'=>[]];
 $fields['insurance_policy']=['group'=>'business','type'=>'policy','default'=>[]];
 $fields['billing_plans']=['group'=>'payments','type'=>'plans','default'=>[]];
 $fields['terminal_readers']=['group'=>'payments','type'=>'readers','default'=>[]];
 return $fields;
}
function runtimePath(string $configPath):string {
 $file=realpath($configPath);if(!$file)throw new RuntimeException('runtimeStorageError');
 $public=realpath(dirname(__DIR__));if($public&&str_starts_with($file,$public.DIRECTORY_SEPARATOR))throw new RuntimeException('runtimePrivatePath');
 return $file.'.admin.json';
}
function runtimeRead(string $configPath):array {
 $path=runtimePath($configPath);$base=hash_file('sha256',realpath($configPath));
 if(!file_exists($path)&&!is_link($path))return ['values'=>[],'version'=>hash('sha256',$base.':absent'),'invalid'=>false];
 $raw=is_link($path)?false:@file_get_contents($path);$version=hash('sha256',$base.':'.($raw===false?'unreadable':$raw));
 try{$d=$raw!==false?json_decode($raw,true,32,JSON_THROW_ON_ERROR):null;
  if(!is_array($d)||($d['format']??0)!==1||!is_array($d['values']??null))throw new RuntimeException('runtimeReadError');
  if(array_diff(array_keys($d['values']),array_keys(runtimeFields())))throw new RuntimeException('runtimeReadError');
  foreach($d['values'] as $key=>$value){
   $checked=runtimeValidate($key,$value);
   if(in_array($key,['twilio_sid','twilio_verify_service','document_company','insurance_policy'],true))$d['values'][$key]=$checked;
  }
  return ['values'=>$d['values'],'version'=>$version,'invalid'=>false];
 }catch(Throwable $e){return ['values'=>[],'version'=>$version,'invalid'=>true];}
}
function runtimeApply(array $base,string $configPath):array {
 try{$saved=runtimeRead($configPath);}catch(RuntimeException $e){if($e->getMessage()!=='runtimePrivatePath')throw $e;return $base;}
 $result=array_replace($base,$saved['values']);
 if($saved['invalid']){
  // Keep account access available for repair, but never silently re-enable money operations.
  foreach(['payments_enabled','connect_enabled','billing_enabled','terminal_enabled','referrals_enabled'] as $key)$result[$key]=false;
  // Do not republish the installation policy after a damaged override.
  $result['insurance_policy']=['active'=>false];
  $result['_runtime_config_error']=true;error_log('FavoraGo operational settings are unreadable; payment operations paused');
 }
 return $result;
}
// The issuer and public insurance settings are separate, atomic overrides.
// Neither the private config nor arbitrary fields in installation files are echoed.
function runtimeBusiness233(string $key,array $cfg,string $configPath):array {
 $company=$key==='document_company';
 $data=$cfg[$key]??null;
 if($data===null){
  $file=$company?dirname($configPath).'/document-company.json':__DIR__.'/insurance-policy.json';
  if($company&&!is_file($file))$file=dirname(__DIR__,2).'/favorago-private/document-company.json';
  $data=is_file($file)?json_decode((string)@file_get_contents($file),true):[];
 }
 if(!is_array($data))$data=[];
 $text=static fn(string $k):string=>is_string($data[$k]??null)?$data[$k]:'';
 if($company)return [
  'name'=>$text('name'),'address'=>$text('address'),'website'=>$text('website'),
  'vat_registered'=>is_bool($data['vat_registered']??null)?$data['vat_registered']:null,'vat_id'=>$text('vat_id')
 ];
 $policy=['active'=>($data['active']??false)===true,'insurer'=>$text('insurer')];
 foreach(['per_claim_chf','annual_limit_chf','deductible_chf'] as $field){
  $v=$data[$field]??null;
  if(!is_numeric($v)||!is_finite((float)$v)||$v<0){$policy['active']=false;$v=0;}
  $policy[$field]=(float)$v;
 }
 return $policy;
}
function runtimeBusinessText233(mixed $value,int $limit,bool $required=true,bool $multiline=false):string {
 if(!is_string($value)||!preg_match('//u',$value))throw new RuntimeException('runtimeInvalid');
 if($multiline)$value=str_replace(["\r\n","\r"],"\n",$value);
 if(preg_match($multiline?'/[\x00-\x09\x0b-\x1f\x7f<>]/':'/[\x00-\x1f\x7f<>]/',$value))throw new RuntimeException('runtimeInvalid');
 $value=preg_replace('/^\s+|\s+$/u','',$value);
 if(($required&&($value===''||$value==='0'))||mb_strlen($value,'UTF-8')>$limit)throw new RuntimeException('runtimeInvalid');
 return $value;
}
function runtimeBusinessCheck233(string $key,mixed $v):array {
 if(!is_array($v))throw new RuntimeException('runtimeInvalid');
 if($key==='document_company'){
  if(array_diff(array_keys($v),['name','address','website','vat_registered','vat_id'])||
      !is_bool($v['vat_registered']??null))throw new RuntimeException('runtimeInvalid');
  $name=runtimeBusinessText233($v['name']??null,140);
  $address=runtimeBusinessText233($v['address']??null,400,true,true);
  $web=runtimeBusinessText233($v['website']??'',160,false);
  if($web!==''&&(!preg_match('~^(?:https?://)?([a-z0-9.-]+\.[a-z]{2,63})/?$~iD',$web,$m)||
     !filter_var($m[1],FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)))throw new RuntimeException('runtimeInvalid');
  $vat=runtimeBusinessText233($v['vat_id']??'',50,$v['vat_registered']);
  return ['name'=>$name,'address'=>$address,'website'=>$web,'vat_registered'=>$v['vat_registered'],'vat_id'=>$v['vat_registered']?$vat:''];
 }
 $amounts=['per_claim_chf','annual_limit_chf','deductible_chf'];
 if(array_diff(array_keys($v),['active','insurer',...$amounts])||!is_bool($v['active']??null))throw new RuntimeException('runtimeInvalid');
 $out=['active'=>$v['active'],'insurer'=>runtimeBusinessText233($v['insurer']??'',80,$v['active'])];
 foreach($amounts as $k){
  $n=array_key_exists($k,$v)?$v[$k]:($v['active']?null:0);
  if((!is_int($n)&&!is_float($n))||!is_finite($n)||$n<0||$n>1000000000000||round($n,2)!=(float)$n)
   throw new RuntimeException('runtimeInvalid');
  $out[$k]=$n;
 }
 if($v['active']&&($out['per_claim_chf']<=0||$out['annual_limit_chf']<$out['per_claim_chf']||
    $out['deductible_chf']>$out['per_claim_chf']))throw new RuntimeException('runtimeInvalid');
 return $out;
}
function runtimeValidate(string $key,mixed $value):mixed {
 $field=runtimeFields()[$key]??null;if(!$field)throw new RuntimeException('runtimeInvalid');
 if($field['group']==='business')return runtimeBusinessCheck233($key,$value);
 if($field['type']==='bool'){if(!is_bool($value))throw new RuntimeException('runtimeInvalid');return $value;}
 if($field['type']==='int'){if(!is_int($value)||$value<$field['min']||$value>$field['max'])throw new RuntimeException('runtimeInvalid');return $value;}
 if($field['type']==='plans'){
  if(!is_array($value)||!array_is_list($value)||count($value)>50)throw new RuntimeException('runtimeInvalid');$ids=[];$out=[];
  foreach($value as $row){if(!is_array($row)||array_diff(array_keys($row),['id','name','price_id']))throw new RuntimeException('runtimeInvalid');$id=$row['id']??null;$name=$row['name']??null;$price=$row['price_id']??null;
   if(!is_string($id)||!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$id)||isset($ids[$id])||!is_string($name)||trim($name)===''||strlen($name)>300||!is_string($price)||!preg_match('/^price_[a-zA-Z0-9]{1,200}$/D',$price))throw new RuntimeException('runtimeInvalid');
   $ids[$id]=true;$out[]=['id'=>$id,'name'=>trim($name),'price_id'=>$price];
  }return $out;
 }
 if($field['type']==='readers'){
  if(!is_array($value)||!array_is_list($value)||count($value)>100)throw new RuntimeException('runtimeInvalid');foreach($value as $id)if(!is_string($id)||!preg_match('/^tmr_[a-zA-Z0-9]{1,200}$/D',$id))throw new RuntimeException('runtimeInvalid');return array_values(array_unique($value));
 }
 if(($key==='twilio_sid'||$key==='twilio_verify_service')&&is_string($value))$value=trimTwilioSid($value);
 if(!is_string($value)||strlen($value)>4096||preg_match('/[\x00-\x1f\x7f]/',$value))throw new RuntimeException('runtimeInvalid');
 if($field['type']!=='secret')$value=trim($value);if($value==='')return '';
 $patterns=['stripe_publishable_key'=>'/^pk_(test|live)_[a-zA-Z0-9]+$/D','stripe_secret'=>'/^(sk|rk)_(test|live)_[a-zA-Z0-9]+$/D','stripe_webhook_secret'=>'/^whsec_[a-zA-Z0-9]+$/D','stripe_connect_webhook_secret'=>'/^whsec_[a-zA-Z0-9]+$/D','stripe_api_version'=>'/^20[0-9]{2}-[0-9]{2}-[0-9]{2}\.[a-z][a-z0-9-]*$/D','twilio_sid'=>'/^AC[a-fA-F0-9]{32}$/D','twilio_verify_service'=>'/^VA[a-fA-F0-9]{32}$/D','smtp_host'=>'/^[a-zA-Z0-9][a-zA-Z0-9.:-]{0,252}$/D','vapid_public_key'=>'/^[a-zA-Z0-9_-]{30,300}$/D','vapid_private_key'=>'/^[a-zA-Z0-9_-]{30,300}$/D'];
 if(isset($patterns[$key])&&!preg_match($patterns[$key],$value))throw new RuntimeException('runtimeInvalid');
 if($key==='smtp_from'&&!filter_var($value,FILTER_VALIDATE_EMAIL))throw new RuntimeException('runtimeInvalid');
 if($key==='vapid_subject'&&!((str_starts_with($value,'mailto:')&&filter_var(substr($value,7),FILTER_VALIDATE_EMAIL))||(str_starts_with($value,'https://')&&filter_var($value,FILTER_VALIDATE_URL))))throw new RuntimeException('runtimeInvalid');
 return $value;
}
function runtimePublic(array $cfg,string $configPath):array {
 $saved=runtimeRead($configPath);$fields=[];$installation=null;
 foreach(runtimeFields() as $key=>$field){$row=['key'=>$key]+$field;$value=$cfg[$key]??$field['default'];unset($row['default']);
  if($field['group']==='business'){
   $value=runtimeBusiness233($key,$cfg,$configPath);
   if(array_key_exists($key,$saved['values'])){
    $installation??=require realpath($configPath);
    $row['installationValue']=runtimeBusiness233($key,$installation,$configPath);
   }
  }
  if($field['type']==='secret')$row['configured']=is_string($value)&&$value!=='';else $row['value']=$value;$row['overridden']=array_key_exists($key,$saved['values']);$fields[]=$row;
 }
 return ['fields'=>$fields,'version'=>$saved['version'],'warning'=>$saved['invalid']?'runtimeReadError':'','installation'=>['origin'=>$cfg['origin']??'','database'=>!empty($cfg['db_name']),'administrators'=>!empty($cfg['admin_user_ids']),'bankEncryption'=>!empty($cfg['bank_details_key']),'giftEncryption'=>!empty($cfg['gift_cards_key'])]];
}
function runtimeChanges(array $previous,array $base,array $input):array {
 $fields=runtimeFields();$values=$input['values']??[];$secrets=$input['secrets']??[];$reset=$input['reset']??[];
 if(!is_array($values)||!is_array($secrets)||!is_array($reset)||!array_is_list($reset))throw new RuntimeException('runtimeInvalid');
 $result=$previous;$touched=[];
 foreach($reset as $key){if(!is_string($key)||!isset($fields[$key])||array_key_exists($key,$values)||array_key_exists($key,$secrets))throw new RuntimeException('runtimeInvalid');unset($result[$key]);$touched[]=$key;}
 foreach($values as $key=>$value){if(!isset($fields[$key])||$fields[$key]['type']==='secret')throw new RuntimeException('runtimeInvalid');$result[$key]=runtimeValidate($key,$value);$touched[]=$key;}
 foreach($secrets as $key=>$change){if(!isset($fields[$key])||$fields[$key]['type']!=='secret'||!is_array($change))throw new RuntimeException('runtimeInvalid');
  if(($change['action']??'')==='replace'){$value=runtimeValidate($key,$change['value']??null);if($value==='')throw new RuntimeException('runtimeInvalid');$result[$key]=$value;}
  elseif(($change['action']??'')==='clear')$result[$key]='';else throw new RuntimeException('runtimeInvalid');$touched[]=$key;
 }
 $effective=array_replace($base,$result);
 // Validate an edited Stripe pair together; legacy unrelated settings can still be repaired.
 if(array_intersect($touched,['stripe_secret','stripe_publishable_key','payments_enabled'])){
  preg_match('/^(?:sk|rk)_(test|live)_/',$effective['stripe_secret']??'',$secret);preg_match('/^pk_(test|live)_/',$effective['stripe_publishable_key']??'',$public);
  if(isset($secret[1],$public[1])&&$secret[1]!==$public[1])throw new RuntimeException('runtimeStripeMismatch');
 }
 return ['values'=>$result,'keys'=>array_values(array_unique($touched))];
}
function runtimeSave(string $configPath,array $input):array {
 $path=runtimePath($configPath);$lockPath=$path.'.lock';if(is_link($path)||is_link($lockPath))throw new RuntimeException('runtimeStorageError');
 $lock=@fopen($lockPath,'c');if(!$lock)throw new RuntimeException('runtimeStorageError');@chmod($lockPath,0600);
 $tmp=null;
 try{if(!flock($lock,LOCK_EX))throw new RuntimeException('runtimeStorageError');$old=runtimeRead($configPath);
  if(!is_string($input['version']??null)||!hash_equals($old['version'],$input['version']))throw new RuntimeException('runtimeConflict');
  $base=require realpath($configPath);$previous=$old['values'];
  if($old['invalid']){
   foreach(['payments_enabled','connect_enabled','billing_enabled','terminal_enabled','referrals_enabled'] as $key)$previous[$key]=false;
   $previous['insurance_policy']=['active'=>false];
  }
  $change=runtimeChanges($previous,$base,$input);if(!$change['keys'])return ['keys'=>[],'config'=>runtimeApply($base,$configPath)];
  if(function_exists('rules210')&&!empty(rules210('general')['test_mode'])&&!testKey210(array_replace($base,$change['values'])))throw new RuntimeException('runtimeStripeMismatch');
  $raw=json_encode(['format'=>1,'values'=>$change['values']],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
  $tmp=tempnam(dirname($path),'.fg-settings-');if(!$tmp||dirname($tmp)!==dirname($path)||!chmod($tmp,0600))throw new RuntimeException('runtimeStorageError');
  if(file_put_contents($tmp,$raw,LOCK_EX)!==strlen($raw))throw new RuntimeException('runtimeStorageError');
  if(!rename($tmp,$path))throw new RuntimeException('runtimeStorageError');$tmp=null;
  return ['keys'=>$change['keys'],'config'=>runtimeApply($base,$configPath)];
 }finally{if($tmp&&is_file($tmp))unlink($tmp);flock($lock,LOCK_UN);fclose($lock);}
}
