<?php
// Distinguish an unavailable optional widget from an uncertain tip transaction.
function tipFailure(Throwable $error,bool $reading):array {
 if(in_array($error->getMessage(),tipErrors(),true))return ['status'=>$error->getMessage()==='forbidden'?403:409,'body'=>['error'=>$error->getMessage()]];
 $driver=$error instanceof PDOException?(int)($error->errorInfo[1]??0):0;
 $schema=in_array($driver,[1054,1146],true);$collation=in_array($driver,[1267,1271],true);
 $diagnostic=$error instanceof PDOException?'TIP-'.($schema?'SCHEMA':($collation?'COLLATION':'DB')).'-'.$driver:'TIP-PHP';
 return ['status'=>$schema?503:500,'body'=>['error'=>$reading?'tipLoadFailed':'tipReview','diagnostic'=>$diagnostic]];
}
function logTipFailure(Throwable $error,array $failure):void {
 if(($failure['status']??0)<500)return;
 $message=preg_replace('/[\r\n\x00]+/',' ',substr($error->getMessage(),0,1000));
 error_log('FavoraGo tips ['.($failure['body']['diagnostic']??'TIP-UNKNOWN').'] '.get_class($error).' at '.basename($error->getFile()).':'.$error->getLine().' '.$message);
}
