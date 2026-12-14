<?php
declare(strict_types=1);
function validate210_documents(array $v):void{
 // New labels are localised. Prevent ambiguous duplicate categories.
 $names=[];
 foreach(['specialty','safety','other'] as $k){
  foreach($v['cert_'.$k.'_name'] as $lang=>$txt){
   $normal=mb_strtolower(trim($txt));
   if(preg_match('/[\x00-\x1F<>]/u',$txt)||isset($names[$lang][$normal]))
    throw new InvalidArgumentException('cert_'.$k.'_name');
   $names[$lang][$normal]=true;
  }
 }
}

// Run under the same transaction and rules lock as the settings publication.
// Starting the clock when the administrator switches off retention avoids
// immediate deletion of older originals. Existing deadlines never move.
function resumeDocumentExpiry234(array $before,array $after,int $now):void {
 $next=$after['global']??[];
 foreach(['record'=>false,'permit'=>true,'ahv'=>'ahv','cert'=>'cert'] as $family=>$kind){
  $flag=$family.'_keep';
  if(($before['global'][$flag]??false)!==true||($next[$flag]??false)===true)continue;
  require_once dirname(__DIR__).'/provider-record227.php';
  $months=documentMonths233($family,$next,[]);
  $set='?';$params=[];
  if($family==='cert'){
   require_once dirname(__DIR__).'/service-certifications232.php';
   if(!certReady232())continue;
   $table='fg_service_certifications';
   $cases='';
   foreach($after['services']??[] as $id=>$options){
    $term=$options['cert_months']??$months;
    if($term===$months)continue;
    $cases.=' WHEN ? THEN ?';
    $params[]=$id;
    $params[]=recordExpiration227($now,$term);
   }
   if($cases)$set="CASE service$cases ELSE ? END";
  }else{
   if(!providerDocumentReady229($kind,true))continue;
   $table=providerDocumentTable229($kind);
  }
  $params[]=recordExpiration227($now,$months);
  query("UPDATE $table SET expires_at=$set WHERE ".keptOriginalSQL234(),$params);
 }
}
