<?php
// Public display requires both customer consent and an explicit moderation decision.
function moderateReviewData(array $data,string $state,string $reason,string $actor,int $at):array {
 if(!in_array($state,['pending','approved','rejected'],true)||empty($data['review']))throw new RuntimeException('invalid');
 if($state==='approved'&&(($data['review']['public']??false)!==true))throw new RuntimeException('invalid');
 if($state==='rejected'&&trim($reason)==='')throw new RuntimeException('reasonRequired');
 $data['review']['moderation']=['status'=>$state,'reason'=>$reason,'actor'=>$actor,'at'=>$at];
 $data['review']['hidden']=$state!=='approved';
 return $data;
}
