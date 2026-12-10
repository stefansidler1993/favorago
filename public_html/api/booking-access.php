<?php
function bookingContactPhone(mixed $phone):string {
 if(!is_string($phone)||strlen($phone)>40)throw new InvalidArgumentException('contactPhoneInvalid');
 $phone=preg_replace('/[\s().-]+/u','',trim($phone));$phone=preg_replace('/^00/','+',$phone);
 if(!preg_match('/^\+[1-9][0-9]{6,14}$/D',$phone))throw new InvalidArgumentException('contactPhoneInvalid');return $phone;
}
function bookingAccess(mixed $access):array {
 if(!is_array($access)||!is_string($access['method']??null)||!in_array($access['method'],['customer','someone','keybox','outside','other'],true))throw new InvalidArgumentException('accessRequired');
 $notes=$access['notes']??'';if(!is_string($notes)||mb_strlen($notes)>1000)throw new InvalidArgumentException('accessNotesRequired');$notes=trim($notes);
 if(in_array($access['method'],['someone','keybox','other'],true)&&$notes==='')throw new InvalidArgumentException('accessNotesRequired');return ['method'=>$access['method'],'notes'=>$notes];
}

// Explicit projection for unassigned/open jobs: never expose access or phone.
function openJobDetails(array $d):array {
 return ['text'=>$d['text']??'','photos'=>$d['photos']??[],'time_window'=>$d['time_window']??null,'hours'=>$d['hours'],'estimate'=>providerNet($d),'provider_earnings'=>providerNet($d)];
}
