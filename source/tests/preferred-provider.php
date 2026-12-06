<?php
$source=file_get_contents(__DIR__.'/../../public_html/api/bootstrap.php');
$start=strpos($source,'function preferredAllows(');$end=strpos($source,'function providerChecklist(');
if($start===false||$end===false)throw new Exception('Missing policy');
eval(substr($source,$start,$end-$start));
function check($value,$name){if(!$value)throw new Exception($name);echo "PASS $name\n";}
$b=['date'=>'2027-01-01T10:00:00Z','data'=>json_encode(['preferred_provider'=>'regular'])];
check(preferredAllows('any',['date'=>$b['date']]),'legacy booking unrestricted');
check(preferredAllows('regular',$b),'regular allowed');
check(!preferredAllows('other',$b),'replacement blocked without consent');
$d=['preferred_provider'=>'regular','substitute_consent'=>['provider'=>'other','date'=>$b['date']]];
$b['data']=json_encode($d);check(preferredAllows('other',$b),'named substitute approved');
check(!preferredAllows('third',$b),'approval never applies to third party');
$b['date']='2027-01-02T10:00:00Z';check(!preferredAllows('other',$b),'consent invalid for new date');
$b=['date'=>'2027-01-01T10:00:00Z','details'=>$d];check(preferredAllows('other',$b),'unpacked admin booking respects named approval');
check(!preferredAllows('third',$b),'unpacked admin booking blocks unapproved substitute');
