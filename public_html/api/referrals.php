<?php
require __DIR__.'/bootstrap.php';
require_once __DIR__.'/finance-core.php';
require_once __DIR__.'/recurring-core.php';
require_once __DIR__.'/referrals-core.php';
require_once __DIR__.'/referrals-errors.php';
startSession();$u=user();if(!$u)out(['error'=>'signIn'],401);
try{
 if($_SERVER['REQUEST_METHOD']==='GET')out(referralAccount($u));
 if($_SERVER['REQUEST_METHOD']!=='POST')out(['error'=>'invalid'],405);
 mutationGuard();$body=json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);
 if(!in_array($body['op']??'',['apply','remove'],true))throw new RuntimeException('invalid');
 applyReferralReward($u,$body);out(['ok'=>true]);
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();$failure=referralFailure($e);logReferralFailure($e,$failure);out($failure['body'],$failure['status']);}
