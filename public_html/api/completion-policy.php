<?php
// The clock starts when the collaborator reports finishing, never at booking time.
function confirmationHours210(array $data):int {
 $value=$data['routing']['confirm_hours']??24;
 return is_int($value)&&$value>=1&&$value<=168?$value:24;
}
function reportedCompletion(array $details,int $now):array {
 $details['completed_reported_at']=$now;
 $details['auto_confirm_hours']=confirmationHours210($details);
 $details['auto_confirm_at']=$now+confirmationHours210($details)*3600000;
 return $details;
}
function completionDeadline(array $details):?int {
 $reported=(int)($details['completed_reported_at']??0);
 if($reported>0)return $reported+confirmationHours210($details)*3600000;
 $deadline=(int)($details['auto_confirm_at']??0);
 return ($details['auto_confirm_hours']??0)===24&&$deadline>0?$deadline:null;
}
function completionCanAutoConfirm(array $row,int $now,bool $openIssue,bool $fundsReady):bool {
 $d=json_decode($row['data'],true)?:[];$deadline=completionDeadline($d);
 return $row['status']==='completion'&&$deadline!==null&&$deadline<=$now&&empty($d['completion_hold'])&&!$openIssue&&$fundsReady&&($d['extra']['status']??'')!=='pending';
}
