<?php
function bookingSchedule(array $details):array {
 $hours=$details['hours']??null;if(!is_int($hours)||$hours<1||$hours>8)throw new InvalidArgumentException('invalidSchedule');
 if(!array_key_exists('booking_day',$details)){
  $start=strtotime($details['date']??'');if(!$start)throw new InvalidArgumentException('invalidSchedule');
  return ['date'=>gmdate('c',$start),'start'=>$start,'end'=>$start+$hours*3600,'window'=>null];
 }
 $day=$details['booking_day'];$slot=$details['time_slot']??'';$windows=json_decode(file_get_contents(__DIR__.'/booking-windows.json'),true);
 if(!is_string($day)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$day))throw new InvalidArgumentException('invalidSchedule');
 if($slot==='exact'){$from=$details['exact_time']??'';$to=$from;}
 elseif(isset($windows[$slot])){[$from,$to]=$windows[$slot];}else throw new InvalidArgumentException('invalidSchedule');
 $tz=new DateTimeZone('Europe/Zurich');$times=[];
 foreach([$from,$to] as $clock){
  if(!is_string($clock)||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$clock))throw new InvalidArgumentException('invalidSchedule');
  $dt=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$day.' '.$clock,$tz);
  if(!$dt||$dt->format('Y-m-d H:i')!==$day.' '.$clock)throw new InvalidArgumentException('invalidSchedule');$times[]=$dt;
 }
 return ['date'=>$times[0]->format('c'),'start'=>$times[0]->getTimestamp(),'end'=>$times[1]->getTimestamp()+$hours*3600,
 'window'=>$slot==='exact'?null:['slot'=>$slot,'day'=>$day,'from'=>$from,'to'=>$to,'timezone'=>'Europe/Zurich']];
}
