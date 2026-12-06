<?php
function earningsHistoryEntry(array $row,string $bucket,int $amount):array {
 $d=json_decode($row['data'],true);$f=json_decode($row['finance']??'{}',true)?:[];
 $stamp=$d['completed_reported_at']??$d['confirmed_at']??null;
 $date=$stamp?new DateTimeImmutable('@'.(int)floor((float)$stamp/1000)):new DateTimeImmutable($row['date']);
 $day=$date->setTimezone(new DateTimeZone('Europe/Zurich'))->format('Y-m-d');
 $eligible=in_array($bucket,['available','requested','transferred','manualPaid','cashReceived'],true)&&empty($f['disputed'])&&empty($f['risk_hold'])&&empty($f['refunded'])&&empty($d['completion_hold'])&&!in_array($row['pay_status']??'', ['refunded','partially_refunded','disputed'],true);
 return ['booking'=>$row['id'],'service'=>$row['service'],'day'=>$day,'date_estimated'=>!$stamp,'amount'=>max(0,$amount),'earned'=>$eligible?max(0,$amount):0,'bucket'=>$bucket];
}
