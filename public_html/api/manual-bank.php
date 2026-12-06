<?php
function manualBankReady():bool {try{query('SELECT provider FROM provider_bank_details LIMIT 1');query('SELECT withdrawal FROM manual_bank_receipts LIMIT 1');return true;}catch(Throwable $e){return false;}}
function bankCipherKey():string {global $cfg;$key=base64_decode($cfg['bank_details_key']??'',true);if($key===false||strlen($key)!==32||!function_exists('openssl_encrypt'))throw new RuntimeException('manualBankSetup');return $key;}
function sealBank(array $data):string {$iv=random_bytes(12);$tag='';$cipher=openssl_encrypt(json_encode($data,JSON_THROW_ON_ERROR),'aes-256-gcm',bankCipherKey(),OPENSSL_RAW_DATA,$iv,$tag,'favorago-bank-v1');if($cipher===false)throw new RuntimeException('manualBankSetup');return base64_encode($iv.$tag.$cipher);}
function openBank(string $data):array {$raw=base64_decode($data,true);if($raw===false||strlen($raw)<29)throw new RuntimeException('manualBankSetup');$plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',bankCipherKey(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'favorago-bank-v1');if($plain===false)throw new RuntimeException('manualBankSetup');return json_decode($plain,true,16,JSON_THROW_ON_ERROR);}
function normaliseSwissIban(string $value):string {
 $iban=strtoupper(preg_replace('/\s+/','',$value));if(!preg_match('/^(CH|LI)[0-9]{2}[A-Z0-9]{17}$/',$iban))throw new RuntimeException('manualBankInvalid');
 $rot=substr($iban,4).substr($iban,0,4);$rest=0;foreach(str_split($rot) as $char){$digits=($char>='A'&&$char<='Z')?(string)(ord($char)-55):$char;foreach(str_split($digits) as $digit)$rest=($rest*10+(int)$digit)%97;}
 if($rest!==1)throw new RuntimeException('manualBankInvalid');return $iban;
}
function providerBank(string $provider):?array {if(!manualBankReady())return null;$row=query('SELECT details,updated FROM provider_bank_details WHERE provider=?',[$provider])->fetch();if(!$row)return null;$b=openBank($row['details']);return ['holder'=>$b['holder'],'masked'=>substr($b['iban'],0,2).' •••• '.substr($b['iban'],-4),'updated'=>(int)$row['updated']];}
function manualBatchDetail(string $id):array {$b=query("SELECT * FROM bank_withdrawals WHERE id=? AND account='manual'",[$id])->fetch();if(!$b)throw new RuntimeException('invalid');$p=json_decode($b['payload'],true);return ['id'=>$b['id'],'amount'=>(int)$b['amount'],'status'=>$b['status'],'bank'=>openBank($p['manual_bank']),'reference'=>query('SELECT reference FROM manual_bank_receipts WHERE withdrawal=?',[$id])->fetchColumn()?:''];}
function handleManualBank(string $op,array $input,array $u):void {
 global $db;
 if(!manualBankReady())throw new RuntimeException('manualBankMigration');
 if($op==='manualBankSave'){
  verifiedPhone($u['id']);throttle('bank-save:'.$u['id'],5,900);
  if(!query("SELECT id FROM profiles WHERE id=? AND JSON_EXTRACT(data,'$.provider')=true",[$u['id']])->fetch())throw new RuntimeException('ineligible');
  $row=query('SELECT password FROM users WHERE id=?',[$u['id']])->fetch();if(!$row||!password_verify($input['password']??'',$row['password']))throw new RuntimeException('authInvalid');
  $holder=clean($input['holder']??'',150);if(mb_strlen($holder)<3)throw new RuntimeException('manualBankInvalid');$iban=normaliseSwissIban($input['iban']??'');
  $db->beginTransaction();query('SELECT id FROM profiles WHERE id=? FOR UPDATE',[$u['id']]);
  if(query("SELECT id FROM bank_withdrawals WHERE provider=? AND account='manual' AND status='manual_ready'",[$u['id']])->fetch())throw new RuntimeException('bankWithdrawalActive');
  query('INSERT INTO provider_bank_details(provider,details,updated) VALUES(?,?,?) ON DUPLICATE KEY UPDATE details=VALUES(details),updated=VALUES(updated)',[$u['id'],sealBank(['holder'=>$holder,'iban'=>$iban]),nowms()]);featureAudit($u['id'],'manualBankSaved',$u['id']);$db->commit();out(['ok'=>true]);
 }
 if(!allowStaff($u,'finance'))out(['error'=>'forbidden'],403);
 $id=clean($input['id']??'',32);
 if($op==='manualBankDetail')out(['manualDetail'=>manualBatchDetail($id)]);
 if(!in_array($op,['manualBankPaid','manualBankCancel'],true))throw new RuntimeException('invalid');
 if(($input['confirmed']??false)!==true)throw new RuntimeException('invalid');
 $batch=query("SELECT * FROM bank_withdrawals WHERE id=? AND account='manual'",[$id])->fetch();if(!$batch)throw new RuntimeException('invalid');
 $db->beginTransaction();query('SELECT id FROM profiles WHERE id=? FOR UPDATE',[$batch['provider']]);$batch=query('SELECT * FROM bank_withdrawals WHERE id=? FOR UPDATE',[$id])->fetch();
 if($batch['status']!=='manual_ready')throw new RuntimeException('conflict');
 $items=query('SELECT * FROM bank_withdrawal_items WHERE withdrawal=? ORDER BY booking',[$id])->fetchAll();if(!$items||array_sum(array_column($items,'amount'))!==(int)$batch['amount'])throw new RuntimeException('conflict');
 foreach($items as $item){query('SELECT id FROM bookings WHERE id=? FOR UPDATE',[$item['booking']]);if(query('SELECT id FROM manual_settlements WHERE booking=?',[$item['booking']])->fetch()||query("SELECT id FROM money_operations WHERE booking=? AND kind='transfer'",[$item['booking']])->fetch())throw new RuntimeException('reconciliationRequired');}
 if($op==='manualBankCancel'){
  foreach($items as $item){$booking=$item['booking'];$s=query('SELECT * FROM cash_offset_settlements WHERE booking=? FOR UPDATE',[$booking])->fetch();
   foreach(query('SELECT * FROM cash_offset_items WHERE earning_booking=? ORDER BY cash_booking',[$booking])->fetchAll() as $offset){$left=(int)$offset['amount']-(int)$offset['restored'];$cash=query('SELECT * FROM cash_ledger WHERE booking=? FOR UPDATE',[$offset['cash_booking']])->fetch();if(!$cash||!empty($cash['session_id']))throw new RuntimeException('cashOffsetReview');if($left)query("UPDATE cash_ledger SET commission=commission+?,status=IF(status='review','review','due') WHERE booking=?",[$left,$offset['cash_booking']]);}
   query('DELETE FROM cash_offset_items WHERE earning_booking=?',[$booking]);query('DELETE FROM cash_offset_settlements WHERE booking=?',[$booking]);$f=financial($booking);unset($f['cash_offset_amount'],$f['cash_offset_restored'],$f['cash_offset_only']);saveFinancial($booking,$f);
   query("UPDATE withdrawal_requests SET status='requested',version=version+1,updated=? WHERE booking=?",[nowms(),$booking]);
  }
  query('DELETE FROM bank_withdrawal_items WHERE withdrawal=?',[$id]);query("UPDATE bank_withdrawals SET status='canceled',updated=? WHERE id=?",[nowms(),$id]);featureAudit($u['id'],'manualBankCancelled',$id);$db->commit();out(['ok'=>true]);
 }
 if(!is_int($input['amount']??null)||$input['amount']!==(int)$batch['amount'])throw new RuntimeException('conflict');
 $ref=clean($input['reference']??'',150);if((int)$batch['amount']===0)$ref='OFFSET-'.$id;if(strlen($ref)<3)throw new RuntimeException('invalid');
 if(query('SELECT withdrawal FROM manual_bank_receipts WHERE reference=?',[$ref])->fetch())throw new RuntimeException('conflict');
 foreach($items as $item){if(!batchFundsSafe($item['booking']))throw new RuntimeException('paymentReview');$f=financial($item['booking']);if(!empty($f['cash_offset_restored']))throw new RuntimeException('paymentReview');}
 query('INSERT INTO manual_bank_receipts(withdrawal,reference,actor,recorded) VALUES(?,?,?,?)',[$id,$ref,$u['id'],nowms()]);
 foreach($items as $item){query('INSERT INTO manual_settlements VALUES(?,?,?,?,?,?,?)',[uid(),$item['booking'],$batch['provider'],(int)$item['amount'],'MANUAL-'.$id.'-'.$item['booking'],nowms(),$u['id']]);query("UPDATE withdrawal_requests SET status='transferred',version=version+1,updated=? WHERE booking=?",[nowms(),$item['booking']]);}
 query("UPDATE bank_withdrawals SET status='paid',reason='manualRecorded',updated=? WHERE id=?",[nowms(),$id]);featureAudit($u['id'],'manualBankPaymentRecorded',$id,['amount'=>(int)$batch['amount'],'reference'=>$ref]);$db->commit();out(['ok'=>true]);
}
