<?php
// Fixed-origin, bounded proxy for interactive Swiss address suggestions.
require __DIR__.'/bootstrap.php';
startSession();
if($_SERVER['REQUEST_METHOD']!=='GET')out(['error'=>'invalid'],405);
$q=clean($_GET['q']??'',160);$kind=($_GET['kind']??'')==='address'?'address':'zipcode';
if(mb_strlen($q)<3||count(preg_split('/\s+/u',$q))>10)out(['results'=>[]]);
try{throttle('locations:'.($_SERVER['REMOTE_ADDR']??'unknown'),150,300);}catch(Throwable $e){out(['error'=>'unavailable'],429);}
session_write_close();
$url='https://api3.geo.admin.ch/rest/services/api/SearchServer?'.http_build_query(['searchText'=>$q,'type'=>'locations','origins'=>$kind,'limit'=>6,'returnGeometry'=>'false']);
$ch=curl_init($url);$raw='';
curl_setopt_array($ch,[CURLOPT_CONNECTTIMEOUT=>6,CURLOPT_TIMEOUT=>12,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_USERAGENT=>'FavoraGo/1.0 (https://favorago.ch)',CURLOPT_WRITEFUNCTION=>static function($ch,$part)use(&$raw){if(strlen($raw)+strlen($part)>262144)return 0;$raw.=$part;return strlen($part);}]);
$ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
if($ok===false||$status!==200)out(['error'=>'unavailable'],in_array($status,[403,429],true)?$status:503);
$data=json_decode($raw,true);if(!is_array($data)||!isset($data['results']))out(['error'=>'unavailable'],503);
$results=[];
foreach(array_slice($data['results'],0,6) as $row){
 $a=$row['attrs']??[];if(($a['origin']??'')!==$kind)continue;
 $label=trim(html_entity_decode(strip_tags($a['label']??''),ENT_QUOTES|ENT_HTML5,'UTF-8'));
 if($kind==='zipcode'&&preg_match('/^(\d{4})\s*[-–]\s*(.+)$/u',$label,$m))$results[]=['label'=>$label,'address'=>'','postcode'=>$m[1],'city'=>$m[2]];
 elseif($kind==='address'&&preg_match('/^(.+)\s+(\d{4})\s+(.+)$/u',$label,$m))$results[]=['label'=>$label,'address'=>trim($m[1]),'postcode'=>$m[2],'city'=>trim($m[3])];
}
out(['results'=>$results]);
