<?php
require __DIR__.'/bootstrap.php';
require_once __DIR__.'/runtime-config.php';
startSession();$u=user();if(!$u)out(['error'=>'signIn'],401);
if(staffRole($u)!=='owner')out(['error'=>'forbidden'],403);
try{
 if($_SERVER['REQUEST_METHOD']==='GET')out(runtimePublic($cfg,$configPath));
 if($_SERVER['REQUEST_METHOD']!=='POST')out(['error'=>'invalid'],405);
 mutationGuard();$body=json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);
 $saved=runtimeSave($configPath,$body);$auditLogged=true;
 if($saved['keys'])try{featureAudit($u['id'],'operationalSettings','configuration',['keys'=>$saved['keys']]);}catch(Throwable $e){$auditLogged=false;error_log('FavoraGo operational settings saved; audit unavailable');}
 out(runtimePublic($saved['config'],$configPath)+['saved'=>true,'auditLogged'=>$auditLogged]);
}catch(Throwable $e){$allowed=['runtimeInvalid','runtimeStorageError','runtimePrivatePath','runtimeConflict','runtimeStripeMismatch'];$key=in_array($e->getMessage(),$allowed,true)?$e->getMessage():'runtimeStorageError';error_log('FavoraGo operational settings: '.$key);out(['error'=>$key],$key==='runtimeConflict'?409:400);}
