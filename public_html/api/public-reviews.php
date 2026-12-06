<?php
// Public testimonials only include explicit sharing consent; no user or booking IDs.
function publicReviewProjection(array $r):array {
 return ['service'=>(string)$r['service'],'rating'=>(int)$r['rating'],'text'=>strip_tags((string)($r['text']??'')),'created'=>(int)($r['created']??0)];
}
function publicReviews():array {
 $where="status='completed' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.public'))='true' AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.hidden')),'false')<>'true' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.rating')) AS UNSIGNED) BETWEEN 1 AND 5";
 try{
  $stats=query("SELECT COUNT(*) total, AVG(CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.rating')) AS DECIMAL(2,0))) average FROM bookings WHERE $where")->fetch();
  $rows=query("SELECT service,JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.rating')) rating,JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.text')) text,COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.created')),0) created FROM bookings WHERE $where ORDER BY CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.created')),0) AS UNSIGNED) DESC,id DESC LIMIT 12")->fetchAll();
  return ['available'=>true,'total'=>(int)$stats['total'],'average'=>$stats['average']===null?null:round((float)$stats['average'],1),'items'=>array_map('publicReviewProjection',$rows)];
 }catch(Throwable $e){error_log('FavoraGo public reviews unavailable');return ['available'=>false,'total'=>0,'average'=>null,'items'=>[]];}
}
