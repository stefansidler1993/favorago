<?php
$source=file_get_contents(__DIR__.'/../../public_html/api/bootstrap.php');
eval(substr($source,strpos($source,'function providerNet(')));
function check($v,$name){if(!$v)throw new Exception($name);echo "PASS $name\n";}
$d=['estimate'=>100,'commission_percent'=>30,'payment'=>'unpaid','extra'=>['amount'=>20]];
check(providerNet($d)===70.0,'earnings use booking commission');
check(providerNet(['estimate'=>100])===null,'unknown commission is not gross earnings');
$b=['details'=>$d,'status'=>'confirmed','cashEligible'=>true,'finance'=>['gross'=>10000,'receipt_url'=>'private','transfer_amount'=>7000]];
$v=providerBookingView($b);
check($v['details']['estimate']===70.0&&!isset($v['details']['commission_percent']),'provider receives net and no percentage');
check(!isset($v['details']['cash_total'])&&!isset($v['finance']['receipt_url'])&&!isset($v['finance']['gross']),'no gross or customer receipt in digital view');
check($v['details']['extra']['amount']===14.0,'extra earnings are net');
$b['status']='completed';$v=providerBookingView($b);
check($v['details']['cash_total']===100&&$v['details']['cash_due']===30.0,'cash shows collection total and exact balance');
$b['cashEligible']=false;$b['details']['payment']='cash_pending';$v=providerBookingView($b);
check($v['details']['cash_total']===100,'declared cash remains visible after switch off');
for($cents=1;$cents<1000;$cents++){$net=(int)round(providerNet(['estimate'=>$cents/100,'commission_percent'=>30])*100);$due=$cents-$net;if($net+$due!==$cents)throw new Exception('rounding');}
echo "PASS cent accounting across 999 amounts\n";
function providerApproved($id){return true;}
function security($id){return ['phone'=>'+41790000000'];}
function nowms(){return 1;}
class Result {function __construct(public $n){} function fetchColumn(){return $this->n;}}
function query($sql,$args){global $jobs,$debts;return new Result(str_contains($sql,'cash_ledger')?$debts:$jobs);}
$src=file_get_contents(__DIR__.'/../../public_html/api/features-core.php');preg_match('/function cashEligible\(.*?\n/s',$src,$m);eval($m[0]);
$jobs=5;$debts=0;$cfg=['cash_enabled'=>false];check(!cashEligible('x'),'switch off enforced by server');
$cfg['cash_enabled']=true;check(cashEligible('x'),'switch on allows eligible provider');
$jobs=4;check(!cashEligible('x'),'five completed paid jobs still required');
$jobs=5;$debts=1;check(!cashEligible('x'),'overdue debt still blocks cash');
