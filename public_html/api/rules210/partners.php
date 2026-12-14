<?php
function validate210_partners(array $v):void {
 $seen=[];foreach($v['documents'] as $doc){
  $name=mb_strtolower(trim($doc['document']));
  if(!preg_match('/^[a-f0-9]{32}$/D',$doc['provider'])||!$name||!$doc['valid_until']||isset($seen[$doc['provider']][$name]))throw new InvalidArgumentException('documents');
  $seen[$doc['provider']][$name]=true;
 }
}
