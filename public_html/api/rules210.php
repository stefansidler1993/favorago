<?php
declare(strict_types=1);
// Configuration is immutable within a request. The worker reloads on every invocation.
const FG210_AREAS=['booking','pricing','coverage','partners','documents','policy','marketing','reviews','catalog','communications','general'];
const FG210_LANGS=['de','es','en','fr','it'];

function schema210(string $group):array {
 static $cache=[];
 if(!in_array($group,FG210_AREAS,true))throw new InvalidArgumentException('area');
 return $cache[$group]??=json_decode(file_get_contents(__DIR__."/rules210/$group.json"),true,32,JSON_THROW_ON_ERROR);
}
function read210(bool $lock=false):?array {
 try{$r=query('SELECT version,config FROM fg_rules WHERE id=1'.($lock?' FOR UPDATE':''))->fetch();}
 catch(PDOException $e){if($e->getCode()==='42S02'&&!$lock)return null;throw $e;}
 if(!$r)return null;
 return ['version'=>(int)$r['version'],'config'=>json_decode($r['config'],true,40,JSON_THROW_ON_ERROR)];
}
function reload210():void {
 $GLOBALS['fg210']=read210();
 $GLOBALS['fg210cache']=[];
}
function rules210(string $group,?string $service=null):array {
 $key=$group.'@'.$service;
 if(isset($GLOBALS['fg210cache'][$key]))return $GLOBALS['fg210cache'][$key];
 $stored=$GLOBALS['fg210']['config'][$group]??[];
 $rules=array_column210(schema210($group));
 $rules=array_replace($rules,$stored['global']??[]);
 if($service!==null&&$service!=='')$rules=array_replace($rules,$stored['services'][$service]??[]);
 return $GLOBALS['fg210cache'][$key]=$rules;
}
function array_column210(array $spec):array{
 $data=[];foreach($spec as $k=>$field)$data[$k]=$field['default'];return $data;
}
function filterPublic210(array $data,array $fields):array{
 $out=[];
 foreach($data as $k=>$value){
  if(!isset($fields[$k])||!empty($fields[$k]['private']))continue;
  if($fields[$k]['type']==='rows')$value=array_map(fn($row)=>filterPublic210($row,$fields[$k]['columns']),$value);
  $out[$k]=$value;
 }
 return $out;
}
function public210():array{
 $result=[];
 foreach(FG210_AREAS as $group){
  $fields=schema210($group);$result[$group]=['global'=>filterPublic210(rules210($group),$fields),'services'=>[]];
  foreach(($GLOBALS['fg210']['config'][$group]['services']??[]) as $service=>$overrides){
   $safe=filterPublic210($overrides,$fields);
   if($safe)$result[$group]['services'][$service]=$safe;
  }
 }
 return $result;
}
function staffAreas210(array $user,string $role):array{
 $base=['support'=>['tickets','export'],'operations'=>['overview','bookings','providers','users','services','export'],'finance'=>['payments','finance','overview','export']][$role]??[];
 if(!$base)return [];
 foreach(rules210('general')['permissions']??[] as $rule)if(($rule['person']??'')===$user['id']){
  $allowed=array_values(array_filter($base,fn($a)=>!empty($rule[$a])));
  return array_diff($allowed,['export'])?$allowed:[];
 }
 return $base;
}
function guardNew210(string $op,?array $user):void{
 $r=rules210('general');
 if($op==='register'||(!$user&&in_array($op,['phoneSend','phoneCheck'],true))){
  if(!empty($r['maintenance'])||empty($r['registration']))out(['error'=>'registrationClosed210'],409);
 }
 if(in_array($op,['create','automaticMonthlySubscribe','packageSubscribe'],true)&&(!empty($r['maintenance'])||empty($r['bookings'])))out(['error'=>'bookingClosed210'],409);
}
function testKey210(array $cfg):bool{
 $key=(string)($cfg['stripe_secret']??'');
 return ($key===''&&empty($cfg['payments_enabled']))||str_starts_with($key,'sk_test_')||str_starts_with($key,'rk_test_');
}
function imageResponse210(string $digest):never{
 if(!preg_match('/^[a-f0-9]{64}$/D',$digest))out(['error'=>'invalid'],400);
 $img=query('SELECT mime,content FROM fg_rules_images WHERE digest=?',[$digest])->fetch();
 if(!$img||!in_array($img['mime'],['image/webp','image/jpeg','image/png'],true))out(['error'=>'notFound'],404);
 header('Cache-Control: public, max-age=31536000, immutable');header('X-Content-Type-Options: nosniff');
 header('Content-Type: '.$img['mime']);echo $img['content'];exit;
}
