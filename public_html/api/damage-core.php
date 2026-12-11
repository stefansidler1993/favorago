<?php
function damageFields(array $b, string $today):array {
 $date=$b['date']??'';$parsed=is_string($date)?DateTimeImmutable::createFromFormat('!Y-m-d',$date):false;
 if(!$parsed||$parsed->format('Y-m-d')!==$date||$date>$today||$date<'2020-01-01')throw new InvalidArgumentException('damageInvalid');
 $kind=$b['category']??'';if(!in_array($kind,['property','work','custody','keys','injury','financial','other'],true))throw new InvalidArgumentException('damageInvalid');
 $text=$b['text']??'';if(!is_string($text)||mb_strlen(trim($text))<20||mb_strlen($text)>4000)throw new InvalidArgumentException('damageInvalid');
 $photos=$b['photos']??[];if(!is_array($photos)||!array_is_list($photos)||count($photos)>4||count(array_unique($photos,SORT_REGULAR))!==count($photos))throw new InvalidArgumentException('damageInvalid');
 foreach($photos as $id)if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('damageInvalid');
 $amount=$b['amount']??null;if($amount!==null&&(!is_int($amount)||$amount<0||$amount>1000000000))throw new InvalidArgumentException('damageInvalid');
 return ['incident_date'=>$date,'category'=>$kind,'text'=>trim($text),'photos'=>$photos,'estimated_cents'=>$amount];
}
function damageBookingAllowed(array $u,array $b):bool{return in_array($u['id'],[$b['customer'],$b['provider']],true);}
