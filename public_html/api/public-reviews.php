<?php
// Public testimonials only include explicit sharing consent; no user or booking IDs.
function publicReviewShortName(string $name):string {
 $parts=preg_split('/\s+/u',trim(strip_tags($name)),-1,PREG_SPLIT_NO_EMPTY)?:[];
 if(!$parts)return '';
 $initial='';if(isset($parts[1])&&preg_match('/^./us',$parts[1],$match))$initial=' '.$match[0].'.';
 return $parts[0].$initial;
}
function publicReviewProjection(array $r):array {
 $result=['service'=>(string)$r['service'],'rating'=>(int)$r['rating'],'text'=>strip_tags((string)($r['text']??'')),'created'=>(int)($r['created']??0)];
 if(($r['public_name']??'')==='true' && trim((string)($r['author_name']??''))!=='')$result['authorName']=publicReviewShortName((string)$r['author_name']);
 return $result;
}
function publicReviews():array {
 $rules=function_exists('rules210')?rules210('reviews'):[];
 if(!($rules['home_reviews']??true))return ['available'=>false,'total'=>0,'average'=>null,'items'=>[]];
 $limit=max(1,min(48,(int)($rules['home_limit']??12)));
 $where="status='completed' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.moderation.status'))='approved' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.public'))='true' AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.hidden')),'false')<>'true' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.rating')) AS UNSIGNED) BETWEEN 1 AND 5";
 try{
  $stats=query("SELECT COUNT(*) total, AVG(CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.rating')) AS DECIMAL(2,0))) average FROM bookings WHERE $where")->fetch();
  $rows=query("SELECT service,JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.public_name')) public_name,JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.author_name')) author_name,JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.rating')) rating,JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.text')) text,COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.created')),0) created FROM bookings WHERE $where ORDER BY CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.review.created')),0) AS UNSIGNED) DESC,id DESC LIMIT $limit")->fetchAll();
  return ['available'=>true,'total'=>(int)$stats['total'],'average'=>$stats['average']===null?null:round((float)$stats['average'],1),'items'=>array_map('publicReviewProjection',$rows)];
 }catch(Throwable $e){error_log('FavoraGo public reviews unavailable');return ['available'=>false,'total'=>0,'average'=>null,'items'=>[]];}
}
