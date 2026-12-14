<?php
function validate210_marketing(array $values): void {
 $codes=[];
 foreach($values['campaigns'] as $row){
  $code=strtoupper(trim($row['code']));
  if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,31}$/D',$code)||isset($codes[$code]))throw new InvalidArgumentException('campaigns');
  $codes[$code]=true;
  if($row['starts_on']&&$row['ends_on']&&$row['starts_on']>$row['ends_on'])throw new InvalidArgumentException('campaigns');
  $zone=trim($row['postcodes']);
  if(($row['trigger']==='zone'&&!$zone)||($zone!==''&&!preg_match('/^[1-9][0-9]{3}(?:\s*,\s*[1-9][0-9]{3})*$/D',$zone)))throw new InvalidArgumentException('campaigns');
 }
 foreach($values['banners'] as $row){
  if($row['starts_on']&&$row['ends_on']&&$row['starts_on']>$row['ends_on'])throw new InvalidArgumentException('banners');
  if($row['enabled']&&!array_filter($row['title'],'trim'))throw new InvalidArgumentException('banners');
 }
}
