<?php
function validate210_general(array $a):void{
 global $cfg;
 if(!array_filter(FG210_LANGS,fn($l)=>!empty($a['lang_'.$l]))||($a['language']!=='auto'&&empty($a['lang_'.$a['language']])))throw new InvalidArgumentException('language');
 if($a['test_mode']&&!testKey210($cfg??[]))throw new InvalidArgumentException('test_mode');
 $seen=[];
 foreach($a['faqs'] as $f){
  if($f['topic']==='new'){
   if(!array_filter($f['answer'])||!array_filter($f['question']))throw new InvalidArgumentException('faqs');
  }elseif(isset($seen[$f['topic']]))throw new InvalidArgumentException('faqs');
  $seen[$f['topic']]=1;
 }
 if(count(array_unique(array_column($a['permissions'],'person')))!==count($a['permissions']))throw new InvalidArgumentException('permissions');
}
