<?php
function publicInsurancePolicy(array $cfg):array{
 $p=$cfg['insurance_policy']??json_decode(file_get_contents(__DIR__.'/insurance-policy.json'),true);
 if(!is_array($p)||($p['active']??false)!==true)return ['active'=>false];
 foreach(['per_claim_chf','annual_limit_chf','deductible_chf'] as $key)if(!isset($p[$key])||!is_numeric($p[$key])||$p[$key]<0)return ['active'=>false];
 return ['active'=>true,'insurer'=>is_string($p['insurer']??null)?mb_substr(trim($p['insurer']),0,80):'','per_claim_chf'=>(float)$p['per_claim_chf'],'annual_limit_chf'=>(float)$p['annual_limit_chf'],'deductible_chf'=>(float)$p['deductible_chf']];
}
