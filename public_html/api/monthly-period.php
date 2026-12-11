<?php
// Preview only; paid schedules always use Stripe invoice period boundaries.
function previewMonthlyPeriodEnd(int $start):int {
 $utc=new DateTimeImmutable('@'.$start);$next=$utc->modify('first day of next month');
 return $next->setDate((int)$next->format('Y'),(int)$next->format('n'),min((int)$utc->format('j'),(int)$next->format('t')))->getTimestamp();
}
function validateMonthlySchedule(array $snap,int $now):void {
 $dates=packageDates($snap,$now,previewMonthlyPeriodEnd($now),$now);
 if(count($dates)!==(int)$snap['plan']['visits'])throw new RuntimeException('packageDateInvalid');
}
