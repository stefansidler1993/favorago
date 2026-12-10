<?php
function businessContact(mixed $input):array {
 if(!is_array($input))throw new InvalidArgumentException('businessContactInvalid');
 $out=[];foreach(['company'=>160,'person'=>120,'email'=>254,'phone'=>40] as $key=>$max){
  $v=$input[$key]??null;if(!is_string($v)||!trim($v)||mb_strlen($v)>$max||preg_match('/[\x00-\x1F\x7F]/',$v))throw new InvalidArgumentException('businessContactInvalid');
  $out[$key]=trim($v);
 }
 if(!filter_var($out['email'],FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('businessContactInvalid');
 $out['phone']=preg_replace('/[\s().-]/','',$out['phone']);
 if(!preg_match('/^\+[1-9][0-9]{6,14}$/',$out['phone']))throw new InvalidArgumentException('businessContactInvalid');
 return $out;
}
