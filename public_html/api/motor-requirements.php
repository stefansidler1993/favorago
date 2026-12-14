<?php
declare(strict_types=1);
require_once __DIR__.'/motor-policy.php';

function currentMotorMode(string $service,array $tasks=[]):string {
 global $cfg;
 $policy=$cfg['service_motor_policy'][$service]??motorPolicy($service);
 return motorMode($policy,$tasks);
}

// Use a current, locking read in decisions that bind a provider to a job.
// A concurrent edit cannot silently disable the gate between checking and writing.
function lockMotorPolicy(string $service):void {
 global $cfg;
 if(!featuresReady())return;
 $raw=query('SELECT data FROM service_catalog WHERE id=? LOCK IN SHARE MODE',[$service])->fetchColumn();
 if($raw===false)return;
 $cfg['service_motor_policy'][$service]=motorPolicy($service,json_decode($raw,true,512,JSON_THROW_ON_ERROR));
}

// A requirement already agreed to cannot be removed by relaxing catalogue settings.
// Enforcing a newly required task also covers older requests still waiting for a match.
function motorRequired(string $service,array $details):bool {
 $r=$details['service_requirements']??[];
 return !empty($details['motor_required']) || !empty($r['motor_required'])
  || ($r['answers']['motor_use']??null)==='yes'
  || currentMotorMode($service,$details['task_selection']??[])==='required';
}

// Build a clean answer from the authoritative service/task mode. Client input
// cannot turn off a compulsory licence, grant approval or change a review.
function motorAnswers(string $mode,array $answers):array {
 if($mode==='none'){
  if(array_key_exists('motor_use',$answers)||array_key_exists('motor_gearbox',$answers))
   throw new RuntimeException('serviceRequirementsRequired');
  return [];
 }
 $use=array_key_exists('motor_use',$answers)?$answers['motor_use']:($mode==='required'?'yes':null);
 if(!in_array($mode,['optional','required'],true)||!in_array($use,['yes','no'],true)
    ||($mode==='required'&&$use!=='yes'))throw new RuntimeException('serviceRequirementsRequired');
 if($use==='no'){
  if(array_key_exists('motor_gearbox',$answers))throw new RuntimeException('serviceRequirementsRequired');
  return ['motor_use'=>'no'];
 }
 $gearbox=array_key_exists('motor_gearbox',$answers)?$answers['motor_gearbox']:'any';
 if(!in_array($gearbox,['any','automatic','manual'],true))throw new RuntimeException('serviceRequirementsRequired');
 return ['motor_use'=>'yes','motor_gearbox'=>$gearbox];
}

function driverLicenceValid(array $profile,string $gearbox,int $until):bool {
 $d=isset($profile['data'])?json_decode($profile['data'],true):$profile;
 $license=$d['driver_license']??null;
 if(!is_array($license)||($license['status']??null)!=='approved'||($license['checked']??null)!==true)return false;
 $reviewer=$license['reviewed_by']??null;
 $expiry=$license['valid_until']??null;
 $allowed=$license['transmissions']??null;
 if(!is_string($reviewer)||trim($reviewer)===''||$reviewer===($profile['id']??null)
    ||!is_int($expiry)||$expiry<max(time(),$until)||!is_array($allowed))return false;
 if($gearbox==='any')return in_array('automatic',$allowed,true)||in_array('manual',$allowed,true);
 return in_array($gearbox,['manual','automatic'],true)&&in_array($gearbox,$allowed,true);
}

function serviceProviderEligible(array $profile,array $booking,bool $starting=false):bool {
 $d=$booking['details']??json_decode($booking['data']??'{}',true);
 if(!is_array($d))return false;
 $r=$d['service_requirements']??[];
 $legacy=!empty($r['driving']);
 if(!$legacy&&!motorRequired($booking['service']??'',$d))return true;
 $gearbox=$legacy?($r['answers']['gearbox']??''):($r['answers']['motor_gearbox']??'any');
 if(!is_string($gearbox)||($legacy&&$gearbox==='any'))return false;
 $duration=(int)ceil((float)($d['hours']??0)*3600);
 $start=(int)($booking['start_at']??strtotime($booking['date']??''));
 $end=(int)($booking['end_at']??0);
 if($start>0&&$duration>0)$end=max($end,$start+$duration);
 if($end<=0)return false;
 if($starting)$end=max($end,time()+$duration);
 return driverLicenceValid($profile,$gearbox,$end);
}
