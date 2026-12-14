<?php
declare(strict_types=1);

/** Translation fallback must match catalog210Text on the booking client. */
function catalog210Text(array $copy,string $lang):string {
 foreach(array_unique([$lang,'en','de','es','fr','it']) as $locale){
  $value=trim((string)($copy[$locale]??''));
  if($value!=='')return $value;
 }
 return '';
}
function catalog210Conflicts(array $rules,array $ids):bool {
 foreach($rules['incompatible']??[] as $row){
  if(count(array_intersect($ids,$row['tasks']))>1)return true;
 }
 return false;
}
/** Reject combinations that the built-in package or property picker would silently replace. */
function catalog210Overlaps(array $ids):bool {
 static $properties=null,$washes=null;
 $properties??=json_decode(file_get_contents(dirname(__DIR__).'/property-cleaning.json'),true,512,JSON_THROW_ON_ERROR);
 $washes??=json_decode(file_get_contents(dirname(__DIR__).'/carwash-packages.json'),true,512,JSON_THROW_ON_ERROR);
 if(array_intersect($properties['whole'],$ids)&&count(array_intersect([...$properties['whole'],...$properties['included']],$ids))>1)return true;
 $seen=[];
 foreach($ids as $id){
  $expanded=[$id,...($washes[$id]??[])];
  if(array_intersect($seen,$expanded))return true;
  $seen=array_merge($seen,$expanded);
 }
 return false;
}
function validate210_catalog(array $values):void {
 if(!empty($values['starts'])&&!empty($values['ends'])&&$values['ends']<$values['starts'])throw new InvalidArgumentException('ends');
 $cards=array_column($values['cards']??[],'task');
 if(count(array_unique($cards))!==count($cards))throw new InvalidArgumentException('cards');
 $moved=[];
 foreach(['groups','bundles','questions','incompatible'] as $field){
  foreach($values[$field]??[] as $row){
   if($field!=='incompatible'&&catalog210Text($row['title']??[],'en')==='')throw new InvalidArgumentException($field);
   if($field==='questions')continue;
   $ids=$row['tasks'];
   if(count($ids)<($field==='groups'?1:2)||count($ids)!==count(array_unique($ids)))throw new InvalidArgumentException($field);
   if($field==='groups'){
    if(array_intersect($ids,$moved))throw new InvalidArgumentException('groups');
    $moved=array_merge($moved,$ids);
   }
   if($field==='bundles'&&(catalog210Conflicts($values,$ids)||catalog210Overlaps($ids)))throw new InvalidArgumentException('bundles');
  }
 }
}
/** Snapshot answers and task copy from server-side rules, never from the card payload. */
function catalog210Snapshot(array $rules,array &$tasks,array $draft,string $lang):array {
 $ids=array_column($tasks,'id');
 if(catalog210Conflicts($rules,$ids))throw new InvalidArgumentException('duplicateTaskSelection');
 $cards=array_column($rules['cards']??[],null,'task');
 foreach($tasks as &$task){
  $card=$cards[$task['id']]??null;
  if(!$card)continue;
  foreach(['description','excluded'] as $field){
   if(catalog210Text($card[$field]??[],$lang)!=='')$task['catalog_scope'][$field]=$card[$field];
  }
 }
 unset($task);
 $answers=[];
 foreach($rules['questions']??[] as $i=>$question){
  if(($question['task']??'')!==''&&!in_array($question['task'],$ids,true))continue;
  $label=catalog210Text($question['title'],$lang);
  $entry=$draft['catalog_answers'][$i]??null;
  if($entry!==null&&(!is_array($entry)||($entry['question']??null)!==$label))throw new InvalidArgumentException('conflict');
  $answer=$entry['value']??'';
  if(!is_string($answer)||mb_strlen($answer)>400)throw new InvalidArgumentException('serviceRequirementsRequired');
  $answer=trim($answer);
  if($answer===''){
   if($question['required'])throw new InvalidArgumentException('serviceRequirementsRequired');
   continue;
  }
  $answers[]=['task'=>$question['task']??'','title'=>$question['title'],'question'=>$label,'value'=>$answer];
 }
 return $answers;
}
