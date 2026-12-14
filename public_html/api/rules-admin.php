<?php
require __DIR__.'/bootstrap.php';
require_once __DIR__.'/rules-editor.php';
if($_SERVER['REQUEST_METHOD']==='GET'&&isset($_GET['image']))imageResponse210(clean($_GET['image'],80));
startSession();$u=user();
if(!$u)out(['error'=>'signIn'],401);
if(!ownerAdmin($u))out(['error'=>'forbidden'],403);
try{
 if(!adminTablesReady()||empty($GLOBALS['fg210'])||!featuresReady())out(['error'=>'migrationRequired'],503);
 if(!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true))out(['error'=>'invalid'],405);
 $staff=query("SELECT r.id,r.role,u.name,u.email FROM staff_roles r JOIN users u ON u.id=r.id WHERE r.role IN ('support','operations','finance') ORDER BY u.name")->fetchAll();
 if($_SERVER['REQUEST_METHOD']==='POST'){
  mutationGuard();
  if(empty($_SESSION['csrf'])||(int)($_SERVER['CONTENT_LENGTH']??0)>7000000)throw new InvalidArgumentException('size');
  $body=json_decode(file_get_contents('php://input',false,null,0,7000001),true,40,JSON_THROW_ON_ERROR);
  if(!is_array($body))throw new InvalidArgumentException('area');
  saveArea210($body,$u,$staff);reload210();
 }
 $schema=[];$labels=[];$language=clean($_GET['lang']??'es',4);
 foreach(FG210_AREAS as $group){
  $schema[$group]=schema210($group);
  $path=__DIR__."/rules210/$group.i18n.json";
  if(is_file($path))$labels[$group]=json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR)[$language]??[];
 }
 $history=query('SELECT h.version,h.area,h.created,h.changed_keys,h.restored_from,u.name FROM fg_rules_history h LEFT JOIN users u ON u.id=h.actor ORDER BY h.version DESC LIMIT 200')->fetchAll();
 foreach($history as &$r){$r['version']=(int)$r['version'];$r['created']=(int)$r['created'];$r['fields']=json_decode($r['changed_keys'],true);unset($r['changed_keys']);}unset($r);
 $cat=[];
 foreach(catalogue(true) as $c){
  $c['details']=array_intersect_key($c['details'],array_flip(['rate','task_plan','names','descriptions','frequency_settings']));
  $cat[]=$c;
 }
 require_once __DIR__.'/marketing210.php';
 try{$budgetReport=marketingBudgetReport210();}catch(Throwable $e){$budgetReport=['ready'=>false,'rows'=>[]];}
 out($GLOBALS['fg210']+['marketingBudget'=>$budgetReport,'schema'=>$schema,'labels'=>$labels,'catalogue'=>$cat,'staff'=>$staff,'history'=>$history,'testAllowed'=>testKey210($cfg)]);
}catch(Throwable $e){
 if($db->inTransaction())$db->rollBack();
 if($e instanceof InvalidArgumentException)out(['error'=>'invalid','field'=>$e->getMessage()],422);
 if($e instanceof JsonException)out(['error'=>'invalid'],400);
 if($e->getMessage()==='conflict')out(['error'=>'conflict'],409);
 if($e->getMessage()==='migrationRequired'||$e->getCode()==='42S02')out(['error'=>'migrationRequired'],503);
 error_log('FavoraGo V210 configuration failed: '.get_class($e).' code '.$e->getCode());out(['error'=>'serverError'],500);
}
