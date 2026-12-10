<?php
require_once __DIR__.'/task-overlap.php';
// Pure task configuration and estimates. Never trust a browser-supplied duration or price.
function defaultTaskPlan(string $service):array {
 static $defaults=null;if($defaults===null)$defaults=json_decode(file_get_contents(__DIR__.'/task-defaults.json'),true,512,JSON_THROW_ON_ERROR);
 return $defaults[$service]??['preparation'=>0,'tasks'=>[['id'=>'other','names'=>['es'=>'Otra tarea','en'=>'Other task','de'=>'Andere Aufgabe','fr'=>'Autre tâche','it'=>'Altra attività'],'unit'=>'each','minutes'=>null,'complex_minutes'=>null]]];
}
function validateTaskPlan(mixed $plan):array {
 if(!is_array($plan)||!is_int($plan['preparation']??null)||$plan['preparation']<0||$plan['preparation']>120||!is_array($plan['tasks']??null)||count($plan['tasks'])<1||count($plan['tasks'])>50)throw new InvalidArgumentException('invalid');
 $out=['preparation'=>$plan['preparation'],'tasks'=>[]];$seen=[];
 foreach($plan['tasks'] as $t){
  if(!is_array($t)||!is_string($t['id']??null)||!preg_match('/^[a-z0-9_-]{1,60}$/',$t['id'])||isset($seen[$t['id']])||!in_array($t['unit']??'', ['each','m2','room'],true))throw new InvalidArgumentException('invalid');$seen[$t['id']]=true;
  $row=['id'=>$t['id'],'unit'=>$t['unit'],'names'=>[]];
  foreach(['de','en','es','fr','it'] as $l){$v=$t['names'][$l]??null;if(!is_string($v)||!trim($v)||strlen($v)>600)throw new InvalidArgumentException('translationsRequired');$row['names'][$l]=trim($v);}
  foreach(['minutes','complex_minutes'] as $key){$v=$t[$key]??null;if($v!==null&&((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0.01||$v>480||abs($v*100-round($v*100))>0.00001))throw new InvalidArgumentException('invalid');$row[$key]=$v;}
  if(array_key_exists('size_minutes',$t)){$v=$t['size_minutes'];if(!is_array($v)||count($v)!==3)throw new InvalidArgumentException('invalid');foreach(['small','medium','large'] as $key){if(!isset($v[$key])||(!is_int($v[$key])&&!is_float($v[$key]))||!is_finite((float)$v[$key])||$v[$key]<=0||$v[$key]>480||abs($v[$key]*100-round($v[$key]*100))>0.00001)throw new InvalidArgumentException('invalid');}if(!($v['small']<$v['medium']&&$v['medium']<$v['large']))throw new InvalidArgumentException('invalid');$row['size_minutes']=$v;}
  $out['tasks'][]=$row;
 }
 return $out;
}
function legacyEstimateTaskSelection(array $plan,mixed $picks,string $lang,string $service=''):array {
 if(!is_array($picks)||!array_is_list($picks)||!count($picks)||count($picks)>50)throw new InvalidArgumentException('taskSelectRequired');
 static $visualKinds=null,$visualAssets=null;if($visualKinds===null){$visualKinds=json_decode(file_get_contents(__DIR__.'/task-visuals.json'),true,512,JSON_THROW_ON_ERROR);$visualAssets=json_decode(file_get_contents(__DIR__.'/visual-assets.json'),true,512,JSON_THROW_ON_ERROR);}
 $propertyConfig=json_decode(file_get_contents(__DIR__.'/property-cleaning.json'),true,512,JSON_THROW_ON_ERROR);$wholeCount=0;$hasIncluded=false;
 if($service==='cleaning'){foreach($picks as $p){if(!is_array($p))throw new InvalidArgumentException('taskSelectRequired');$whole=in_array($p['id']??'',$propertyConfig['whole'],true);if($whole){$wholeCount++;$counts=$p['property_counts']??null;if(!is_array($counts)||count($counts)!==3)throw new InvalidArgumentException('taskSelectRequired');foreach(['rooms','bathrooms','kitchens'] as $key){if(!is_int($counts[$key]??null)||$counts[$key]<0||$counts[$key]>50)throw new InvalidArgumentException('taskSelectRequired');}if(($p['quantity']??null)!==1||!is_int($p['property_levels']??null)||$p['property_levels']<0||$p['property_levels']>$propertyConfig['max_levels']||!in_array($p['size_hint']??'', ['small','medium','large','xl','unknown'],true))throw new InvalidArgumentException('taskSelectRequired');}elseif(array_key_exists('property_levels',$p)||array_key_exists('property_counts',$p))throw new InvalidArgumentException('taskSelectRequired');if(in_array($p['id']??'',$propertyConfig['included'],true))$hasIncluded=true;}if($wholeCount>1||($wholeCount&&$hasIncluded))throw new InvalidArgumentException('taskSelectRequired');}
 $map=array_column($plan['tasks'],null,'id');$seen=[];$minutes=$plan['preparation'];$quote=false;$snapshot=[];$lines=[];
 foreach($picks as $pick){
  if(!is_array($pick)||!is_string($pick['id']??null)||!isset($map[$pick['id']])||isset($seen[$pick['id']])||!is_int($pick['quantity']??null)||$pick['quantity']<1||$pick['quantity']>1000||!in_array($pick['complexity']??'', ['standard','complex'],true))throw new InvalidArgumentException('taskSelectRequired');
  $apartment=$pick['apartment_ref']??null;if(array_key_exists('apartment_ref',$pick)&&(!is_string($apartment)||!in_array($apartment,['studio','one','two','three','other'],true)||$service!=='cleaning'||$pick['id']!=='task_08'))throw new InvalidArgumentException('taskSelectRequired');
  $t=$map[$pick['id']];$size=$pick['size_hint']??null;
  if(array_key_exists('size_hint',$pick)){
   if(!is_string($size)||!in_array($size,['small','medium','large','xl','unknown','exact'],true))throw new InvalidArgumentException('taskSelectRequired');
   if(in_array($size,['xl','unknown'],true))$quote=true;
   elseif($size==='exact'&&$t['unit']==='room'){$area=$pick['exact_area']??null;if(!is_int($area)||$area<1||$area>1000)throw new InvalidArgumentException('taskSelectRequired');if($area>30)$quote=true;$pick['complexity']=$area>20?'complex':'standard';}
   elseif(in_array($size,['small','medium','large'],true)){if($t['unit']==='m2')$pick['quantity']=($visualAssets[$visualKinds[$service][$t['id']]??'']['area']??($service==='garden'?[25,75,150]:[10,20,30]))[array_search($size,['small','medium','large'],true)];else $pick['complexity']=$size==='large'?'complex':'standard';}
  }
  $unknown=array_key_exists('quantity_unknown',$pick)?$pick['quantity_unknown']:false;if(!is_bool($unknown)||($unknown&&$t['unit']!=='m2'))throw new InvalidArgumentException('taskSelectRequired');if($unknown)$quote=true;$seen[$pick['id']]=true;$per=$t[$pick['complexity']==='complex'?'complex_minutes':'minutes'];if($per===null)$quote=true;else $minutes+=$per*$pick['quantity'];
  $snapshot[]=['id'=>$t['id'],'names'=>$t['names'],'quantity'=>$unknown?null:$pick['quantity'],'quantity_unknown'=>$unknown,'unit'=>$t['unit'],'complexity'=>$pick['complexity'],'minutes_per_unit'=>$per,'apartment_ref'=>$apartment,'property_levels'=>$pick['property_levels']??null,'property_counts'=>$pick['property_counts']??null,'size_hint'=>$size,'exact_area'=>$size==='exact'&&$t['unit']==='room'?($pick['exact_area']??null):null];
  $complex=['es'=>'más complejo','en'=>'more complex','de'=>'aufwendiger','fr'=>'plus complexe','it'=>'più complesso'][$lang]??'more complex';
  $unit=$t['unit']==='m2'?'m²':($t['unit']==='room'?(['es'=>'habitaciones','en'=>'rooms','de'=>'Zimmer','fr'=>'pièces','it'=>'stanze'][$lang]??'rooms'):'');
  if($service==='cleaning'&&$t['unit']==='each'){static $quantityLabels=null;if($quantityLabels===null)$quantityLabels=json_decode(file_get_contents(__DIR__.'/task-quantity-labels.json'),true,512,JSON_THROW_ON_ERROR);$original=array_values(array_filter(defaultTaskPlan('cleaning')['tasks'],fn($v)=>$v['id']===$t['id']))[0]??null;if($original&&$original['names']==$t['names']&&isset($quantityLabels[$t['id']])){$unit=$quantityLabels[$t['id']][$lang]??$quantityLabels[$t['id']]['en'];$snapshot[array_key_last($snapshot)]['quantity_label']=$unit;}}
  $areaPending=['es'=>'Superficie por confirmar','en'=>'Area to be confirmed','de'=>'Fläche noch offen','fr'=>'Surface à confirmer','it'=>'Superficie da confermare'][$lang]??'Area to be confirmed';
  $apartmentWords=['es'=>['studio'=>'estudio','one'=>'1 dormitorio','two'=>'2 dormitorios','three'=>'3 dormitorios','other'=>'otra distribución'],'en'=>['studio'=>'studio','one'=>'1 bedroom','two'=>'2 bedrooms','three'=>'3 bedrooms','other'=>'other layout'],'de'=>['studio'=>'Studio','one'=>'1 Schlafzimmer','two'=>'2 Schlafzimmer','three'=>'3 Schlafzimmer','other'=>'anderer Grundriss'],'fr'=>['studio'=>'studio','one'=>'1 chambre','two'=>'2 chambres','three'=>'3 chambres','other'=>'autre disposition'],'it'=>['studio'=>'monolocale','one'=>'1 camera','two'=>'2 camere','three'=>'3 camere','other'=>'altra disposizione']];
  $sizeWords=['es'=>['small'=>'pequeño','medium'=>'mediano','large'=>'grande','xl'=>'muy grande','unknown'=>'tamaño por confirmar','exact'=>'medidas indicadas'],'en'=>['small'=>'small','medium'=>'medium','large'=>'large','xl'=>'extra large','unknown'=>'size to confirm','exact'=>'measurements provided'],'de'=>['small'=>'klein','medium'=>'mittel','large'=>'gross','xl'=>'sehr gross','unknown'=>'Grösse noch offen','exact'=>'Masse angegeben'],'fr'=>['small'=>'petit','medium'=>'moyen','large'=>'grand','xl'=>'très grand','unknown'=>'taille à confirmer','exact'=>'dimensions indiquées'],'it'=>['small'=>'piccolo','medium'=>'medio','large'=>'grande','xl'=>'molto grande','unknown'=>'dimensione da confermare','exact'=>'misure indicate']];
  $kind=$visualKinds[$service][$t['id']]??null;
  if($kind){static $sizeLabels=null;if($sizeLabels===null)$sizeLabels=json_decode(file_get_contents(__DIR__.'/task-size-labels.json'),true,512,JSON_THROW_ON_ERROR);$sizeWords[$lang]=array_replace($sizeWords[$lang]??$sizeWords['en'],$sizeLabels[$kind][$lang]??$sizeLabels[$kind]['en']??[]);}
  $levelsText='';if(array_key_exists('property_levels',$pick)){$levelLabel=['es'=>'Plantas','en'=>'Floors','de'=>'Etagen','fr'=>'Niveaux','it'=>'Piani'][$lang]??'Floors';$unknownLevel=['es'=>'por confirmar','en'=>'to confirm','de'=>'noch offen','fr'=>'à confirmer','it'=>'da confermare'][$lang]??'to confirm';$levelsText=' · '.$levelLabel.': '.($pick['property_levels']?:$unknownLevel);}
  if(isset($pick['property_counts'])){$labels=json_decode(file_get_contents(__DIR__.'/property-count-labels.json'),true);$words=$labels[$lang]??$labels['en'];foreach(['rooms','bathrooms','kitchens'] as $index=>$key){$label=$key==='rooms'&&$pick['id']==='clean_office'?$words[3]:$words[$index];$levelsText.=' · '.$label.': '.$pick['property_counts'][$key];}}
  $lines[]=($unknown?$areaPending:$pick['quantity']).($unit?' '.$unit:'').' × '.($t['names'][$lang]??$t['names']['en']).($pick['complexity']==='complex'?' ('.$complex.')':'').($size?' · '.($sizeWords[$lang][$size]??$sizeWords['en'][$size]):'').($size==='exact'&&$t['unit']==='room'?' · '.$pick['exact_area'].' m²':'').($apartment?' · '.($apartmentWords[$lang][$apartment]??$apartmentWords['en'][$apartment]):'').$levelsText;
 }
 if($service==='garden'&&in_array('garden_hedge',array_column($picks,'id'),true))$quote=true;
 if($wholeCount)$quote=true;
 $minutes=round($minutes,2);if(floor($minutes)===$minutes)$minutes=(int)$minutes;
 if($minutes>480)$quote=true;
 return ['quote'=>$quote,'minutes'=>$quote?null:$minutes,'hours'=>$quote?1:max(1,(int)ceil($minutes/60)),'preparation'=>$plan['preparation'],'tasks'=>$snapshot,'text'=>implode("\n",$lines)];
}

function needsBookedHours(string $service,array $task,array $pick):bool{
 $c=json_decode(file_get_contents(__DIR__.'/booking-pricing.json'),true);
 return $task['id']==='other'||($service==='custom'&&in_array($task['id'],$c['open_custom'],true))||!is_numeric($task['minutes'])||$task['minutes']<=0||(!in_array($task['id'],$c['property_ids'],true)&&(!empty($pick['quantity_unknown'])||in_array($pick['size_hint']??'', ['unknown','xl'],true)));
}
function estimateTaskSelection(array $plan,mixed $picks,string $lang,string $service=''):array{
 $result=legacyEstimateTaskSelection($plan,$picks,$lang,$service);
 if(duplicateTaskSelection($plan,$picks))throw new InvalidArgumentException('duplicateTaskSelection');
 $c=json_decode(file_get_contents(__DIR__.'/booking-pricing.json'),true);$kinds=json_decode(file_get_contents(__DIR__.'/task-visuals.json'),true);$assets=json_decode(file_get_contents(__DIR__.'/visual-assets.json'),true);$map=array_column($plan['tasks'],null,'id');$allManual=true;foreach($picks as $p){if(!needsBookedHours($service,$map[$p['id']],$p))$allManual=false;}$total=$allManual?0:$plan['preparation'];$result['preparation']=$total;
 foreach($picks as $i=>$p){$t=$map[$p['id']];$manual=needsBookedHours($service,$t,$p);$size=$p['size_hint']??'';
  if($manual){$h=$p['booked_hours']??null;if(!is_int($h)||$h<1||$h>$c['max_hours']||$p['quantity']!==1)throw new InvalidArgumentException('pricedHoursRequired');$value=$h*60;$result['tasks'][$i]['booked_hours']=$h;$result['tasks'][$i]['pricing_mode']='booked_hours';}
  elseif($service==='cleaning'&&in_array($t['id'],$c['property_ids'],true)){$counts=$p['property_counts'];if($p['property_levels']<1)throw new InvalidArgumentException('taskSelectRequired');$value=round(max($c['min_property_minutes'],$t['minutes']+($counts['rooms']-2)*$c['room_minutes']+($counts['bathrooms']-1)*$c['bath_minutes']+($counts['kitchens']-1)*$c['kitchen_minutes']+($p['property_levels']-1)*$c['level_minutes'])*$c['size_factor'][$size],2);$result['tasks'][$i]['pricing_mode']='property';}
  elseif(in_array($size,['small','medium','large'],true)&&$t['unit']!=='m2'){if(empty($kinds[$service][$t['id']]))throw new InvalidArgumentException('taskSelectRequired');$sizes=$t['size_minutes']??['small'=>round($t['minutes']*.75,2),'medium'=>$t['minutes'],'large'=>max($t['complex_minutes']??0,round($t['minutes']*1.5,2))];foreach(['small','medium','large'] as $k){if(!isset($sizes[$k])||(!is_int($sizes[$k])&&!is_float($sizes[$k]))||!is_finite((float)$sizes[$k])||$sizes[$k]<=0||$sizes[$k]>480)throw new InvalidArgumentException('taskSelectRequired');}if(!($sizes['small']<$sizes['medium']&&$sizes['medium']<$sizes['large']))throw new InvalidArgumentException('taskSelectRequired');$value=$sizes[$size]*$p['quantity'];$result['tasks'][$i]['minutes_per_unit']=$sizes[$size];$result['tasks'][$i]['pricing_mode']='size';$result['tasks'][$i]['size_minutes']=$sizes;}
  else{$q=$p['quantity'];$complex=$p['complexity']==='complex';if(in_array($size,['small','medium','large'],true)){if($t['unit']==='m2')$q=($assets[$kinds[$service][$t['id']]??'']['area']??($service==='garden'?[25,75,150]:[10,20,30]))[array_search($size,['small','medium','large'],true)];else $complex=$size==='large';}if($size==='exact'&&$t['unit']==='room')$complex=$p['exact_area']>20;$per=$t[$complex?'complex_minutes':'minutes'];if(!is_numeric($per)||$per<=0)throw new InvalidArgumentException('pricedHoursRequired');$value=$per*$q*($size==='exact'&&$t['unit']==='room'?max(1,ceil($p['exact_area']/30)):1);}
  $result['tasks'][$i]['priced_minutes']=round($value,2);$total+=$value;
  if($manual){$labels=['es'=>'Horas reservadas','en'=>'Booked hours','de'=>'Gebuchte Stunden','fr'=>'Heures réservées','it'=>'Ore prenotate'];$result['text'].="\n".($labels[$lang]??$labels['en']).': '.$p['booked_hours'].' · '.($t['names'][$lang]??$t['names']['en']);}
 }
 $total=round($total,2);if(floor($total)===$total)$total=(int)$total;$hours=max(1,(int)ceil($total/60));if($hours>$c['max_hours'])throw new InvalidArgumentException('pricedTooLong');
 $result['quote']=false;$result['minutes']=$total;$result['hours']=$hours;return $result;
}
