<?php
declare(strict_types=1);
require_once __DIR__.'/rules210.php';
require_once __DIR__.'/runtime-config.php';

// Only a re-encoded raster can be persisted. No SVG, arbitrary links or executable files.
function raster210(string $value):string {
 if($value==='')return '';
 if(preg_match('~^/api/rules-admin\?image=([0-9a-f]{64})$~D',$value,$m)){
  if(query('SELECT digest FROM fg_rules_images WHERE digest=?',[$m[1]])->fetchColumn())return $value;
 }
 if(strlen($value)>860000||!preg_match('~^data:(image/(?:jpeg|png|webp));base64,~D',$value,$m))throw new InvalidArgumentException('image');
 $raw=base64_decode(substr($value,strlen($m[0])),true);
 if(!$raw||strlen($raw)>640000)throw new InvalidArgumentException('image');
 $size=@getimagesizefromstring($raw);
 if(!$size||$size['mime']!==$m[1]||$size[0]>2200||$size[1]>2200)throw new InvalidArgumentException('image');
 $digest=hash('sha256',$raw);
 query('INSERT IGNORE INTO fg_rules_images (digest,mime,content,created) VALUES (?,?,?,?)',[$digest,$m[1],$raw,nowms()]);
 return '/api/rules-admin?image='.$digest;
}
function checkField210(array $spec,mixed $raw,array $ctx):mixed {
 $default=$spec['default'];
 $max=$spec['max']??2000;
 switch($spec['type']){
 case 'bool':if(is_bool($raw))return $raw;break;
 case 'number':
  if((!is_float($raw)&&!is_int($raw))||!is_finite((float)$raw)||$raw<($spec['min']??0)||$raw>$max)break;
  $step=$spec['step']??1;$n=($raw-($spec['min']??0))/$step;
  if(abs(round($n)-$n)<1e-6)return (int)$raw==$raw?(int)$raw:(float)$raw;
  break;
 case 'select':if(is_string($raw)&&array_key_exists($raw,$spec['options']))return $raw;break;
 case 'text':case 'textarea':
  if(is_string($raw)&&mb_strlen($raw)<=$max&&!str_contains($raw,"\0"))return trim($raw);
  break;
 case 'localized':
  if(!is_array($raw)||array_diff(array_keys($raw),FG210_LANGS))break;
  $out=[];
  foreach(FG210_LANGS as $l)if(isset($raw[$l])){
   $v=checkField210(['type'=>'textarea','default'=>'','max'=>$max],$raw[$l],$ctx);
   if($v!=='')$out[$l]=$v;
  }
  return $out;
 case 'time':
  if(is_string($raw)&&($raw===''||preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$raw)))return $raw;
  break;
 case 'date':
  if(is_string($raw)&&($raw===''||(preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D',$raw,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]))))return $raw;
  break;
 case 'image':if(is_string($raw))return raster210($raw);break;
 case 'rows':
  if(!is_array($raw)||!array_is_list($raw)||count($raw)>($spec['max']??100))break;
  $out=[];
  foreach($raw as $r){
   if(!is_array($r)||array_diff_key($r,$spec['columns']))throw new InvalidArgumentException('rows');
   $row=[];
   foreach($spec['columns'] as $name=>$col)$row[$name]=checkField210($col,array_key_exists($name,$r)?$r[$name]:$col['default'],$ctx);
   $out[]=$row;
  }
  return $out;
 case 'tasks':
  if(!is_array($raw)||!array_is_list($raw)||count($raw)>300)break;
  foreach($raw as $t)if(!is_string($t)||!in_array($t,$ctx['tasks'],true))throw new InvalidArgumentException('task');
  if(count($raw)===count(array_unique($raw)))return $raw;
  break;
 case 'staff':case 'task':case 'service':
  $list=$ctx[$spec['type']==='staff'?'staff':$spec['type'].'s']??[];
  if(is_string($raw)&&(($raw===''&&!empty($spec['optional']))||in_array($raw,$list,true)))return $raw;
  break;
 }
 throw new InvalidArgumentException('invalid');
}
function normalizeGroup210(string $group,array $edit, array $catalogue,array $staff):array {
 $spec=schema210($group);
 $catalogue=array_column($catalogue,null,'id');
 $ctx=['staff'=>array_column($staff,'id'),'services'=>array_keys($catalogue),'tasks'=>[]];
 if(array_diff_key($edit,['global'=>1,'services'=>1])||!is_array($edit['global']??[])||!is_array($edit['services']??[]))throw new InvalidArgumentException('area');
 $serviceValues=$edit['services']??[];
 if(array_diff_key($serviceValues,$catalogue))throw new InvalidArgumentException('service');
 $defaults=array_column210($spec);$clean=['global'=>[],'services'=>[]];
 $path=__DIR__."/rules210/$group.php";if(is_file($path))require_once $path;
 $validator='validate210_'.$group;
 foreach([''=>($edit['global']??[])]+$serviceValues as $id=>$items){
  if(!is_array($items)||array_diff_key($items,$spec))throw new InvalidArgumentException('area');
  $ctx['tasks']=array_column($catalogue[$id]['details']['task_plan']['tasks']??[],'id');
  $part=[];
  foreach($items as $k=>$raw){
   if(($id!==''&&empty($spec[$k]['service']))||($group==='catalog'&&$id===''))throw new InvalidArgumentException($k);
   if($group==='communications'&&$k==='sms_sid'&&is_string($raw))$raw=trimTwilioSid($raw);
   try{$part[$k]=checkField210($spec[$k],$raw,$ctx);}catch(InvalidArgumentException $e){throw new InvalidArgumentException($k);}
  }
  if($id==='')$clean['global']=array_filter($part,fn($v,$k)=>$v!==$defaults[$k],ARRAY_FILTER_USE_BOTH);
  elseif($part)$clean['services'][$id]=$part;
  if(function_exists($validator)&&($group!=='catalog'||$id!==''))$validator(array_replace($defaults,$clean['global'],$part));
 }
 return $clean;
}
function encode210(array $data):string {
 return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
}
function diff210(array $before,array $after):array {
 $list=[];
 $a=[''=>($before['global']??[])]+($before['services']??[]);$b=[''=>($after['global']??[])]+($after['services']??[]);
 foreach(array_keys($a+$b) as $id){
  foreach(array_keys(($a[$id]??[])+($b[$id]??[])) as $k)if(($a[$id][$k]??null)!=($b[$id][$k]??null)||isset($a[$id][$k])!==isset($b[$id][$k]))$list[]=($id!==''?$id.'.':'').$k;
 }
 return $list;
}
function saveArea210(array $body,array $user,array $staff):void{
 global $db;
 $group=$body['area']??'';
 if(!is_string($group)||!in_array($group,FG210_AREAS,true))throw new InvalidArgumentException('area');
 $db->beginTransaction();
 $old=read210(true);if(!$old)throw new RuntimeException('migrationRequired');
 $ver=$old['version'];
 if(($body['version']??null)!==$ver)throw new RuntimeException('conflict');
 $config=$old['config'];$before=$config[$group]??['global'=>[],'services'=>[]];$restore=null;
 if(($body['action']??'')==='restore'){
  $restore=$body['history']??null;
  if(!is_int($restore))throw new InvalidArgumentException('history');
  $last=query('SELECT previous_config FROM fg_rules_history WHERE area=? AND version=?',[$group,$restore])->fetchColumn();
  if(!$last)throw new InvalidArgumentException('history');
  $edit=json_decode($last,true,32,JSON_THROW_ON_ERROR);
 }elseif(($body['action']??'')==='publish'&&is_array($body['config']??null))$edit=$body['config'];
 else throw new InvalidArgumentException('action');
 $after=normalizeGroup210($group,$edit,catalogue(true),$staff);
 $keys=diff210($before,$after);
 if(!$keys){$db->rollBack();return;}
 $config[$group]=$after;$serialized=encode210($config);
 if(strlen($serialized)>1500000)throw new InvalidArgumentException('size');
 $version=$ver+1;$at=nowms();
 // A restore has the same retention effects as publishing a change.
 if($group==='documents')resumeDocumentExpiry234($before,$after,$at);
 query('UPDATE fg_rules SET version=?,config=? WHERE id=1',[$version,$serialized]);
 query('INSERT INTO fg_rules_history (version,area,actor,created,previous_config,changed_keys,restored_from) VALUES (?,?,?,?,?,?,?)',[$version,$group,$user['id'],$at,encode210($before),encode210($keys),$restore]);
 query('INSERT INTO admin_audit (id,actor,action,target,data,created) VALUES (?,?,?,?,?,?)',[uid(),$user['id'],$restore?'rulesRestored':'rulesPublished',$group,encode210(['version'=>$version,'fields'=>$keys,'restored'=>$restore]),$at]);
 $db->commit();
}
