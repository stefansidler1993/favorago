<?php
function taskNameKey(mixed $name):string{return is_string($name)?mb_strtolower(trim(preg_replace('/\s+/u',' ',$name)),'UTF-8'):'';}
function tasksEquivalent(array $a,array $b):bool{if(($a['id']??null)===($b['id']??null))return true;foreach(['de','en','es','fr','it'] as $l){$key=taskNameKey($a['names'][$l]??null);if($key!==''&&$key===taskNameKey($b['names'][$l]??null))return true;}return false;}
function validateUniqueTaskNames(array $plan):void{$seen=[];foreach($plan['tasks'] as $t){foreach($seen as $other)if(tasksEquivalent($other,$t))throw new InvalidArgumentException('duplicateTaskCatalog');$seen[]=$t;}}
function duplicateTaskSelection(array $plan,array $picks):bool{$map=array_column($plan['tasks'],null,'id');$seen=[];foreach($picks as $p){$t=$map[$p['id']]??null;if(!$t)continue;foreach($seen as $other)if(selectionOverlap($other,$t))return true;$seen[]=$t;}return false;}

function selectionOverlap(array $a,array $b):bool{if(tasksEquivalent($a,$b))return true;static $packs=null;$packs??=json_decode(file_get_contents(__DIR__.'/carwash-packages.json'),true);$pa=$packs[$a['id']]??[];$pb=$packs[$b['id']]??[];return in_array($b['id'],$pa,true)||in_array($a['id'],$pb,true)||count(array_intersect($pa,$pb))>0;}
