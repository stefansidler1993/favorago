<?php
// Public diagnostics contain only fixed labels and numeric driver codes, never SQL or user data.
function referralFailure(Throwable $error):array {
 $message=$error->getMessage();
 if(in_array($message,array_merge(referralErrors(),['forbidden','invalid','conflict']),true))return ['status'=>$message==='forbidden'?403:409,'body'=>['error'=>$message]];
 $driver=$error instanceof PDOException?(int)($error->errorInfo[1]??0):0;
 $schema=in_array($driver,[1054,1146],true);$collation=in_array($driver,[1267,1271],true);
 $diagnostic=$error instanceof PDOException?'REF-'.($schema?'SCHEMA':($collation?'COLLATION':'DB')).'-'.$driver:'REF-PHP';
 return ['status'=>$schema?503:500,'body'=>['error'=>$schema?'referralUnavailable':'serverError','diagnostic'=>$diagnostic]];
}
function logReferralFailure(Throwable $error,array $failure):void {
 if(($failure['status']??0)<500)return;
 $info=$error instanceof PDOException?$error->errorInfo:[];
 $message=preg_replace('/[\r\n\x00]+/',' ',substr($error->getMessage(),0,1000));
 error_log('FavoraGo referrals ['.($failure['body']['diagnostic']??'REF-UNKNOWN').'] '.get_class($error).' SQLSTATE='.($info[0]??'n/a').' at '.basename($error->getFile()).':'.$error->getLine().' '.$message);
}
